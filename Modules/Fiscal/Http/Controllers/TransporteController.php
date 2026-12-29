<?php

declare(strict_types=1);

namespace Modules\Fiscal\Http\Controllers;

use App\Services\FeatureFlagService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\NfeBrasil\Models\NfeCte;
use Modules\NfeBrasil\Models\NfeCteRecebido;
use Modules\NfeBrasil\Models\NfeMdfe;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\Transporte\CteDoFrete;
use Modules\NfeBrasil\Services\Transporte\CteEmissao;
use Modules\NfeBrasil\Services\Transporte\DocumentoDeTransporte;
use Modules\NfeBrasil\Services\Transporte\MdfeEmissao;
use Modules\NfeBrasil\Services\Transporte\TransporteRascunhoService;
use Modules\NfeBrasil\Support\ArquivoFiscal;

/**
 * MDF-e · CT-e (US-FISCAL-029 · ADR 0444) — lista, rascunho, transmissão e o frete que a empresa contratou.
 *
 * Transmitir pede a função `mdfe` ou `cte` ligada na empresa, e vai só para a homologação enquanto
 * `fiscal.transporte_producao` for false. A tela aparece com a flag `useV2FiscalTransporte` ou com uma das funções.
 * Multi-tenant Tier 0 (ADR 0093): o business vem da sessão, nunca do request.
 */
class TransporteController extends Controller
{
    /** Flag por empresa no GrowthBook (canary). Desconhecida ou OFF → 404. */
    public const FLAG = 'useV2FiscalTransporte';

    /** Funções por empresa que abrem a tela e liberam cada parte dela. */
    public const FUNCOES = ['mdfe', 'cte', 'cte_do_frete'];

    /** MDF-e autorizado há mais que isto pede encerramento (aviso do protótipo). */
    public const DIAS_PARA_ENCERRAR = 25;

    public function index(Request $request, TransporteRascunhoService $svc): Response
    {
        $biz = $this->entrar($request, 'fiscal.access');

        return Inertia::render('Fiscal/Transporte', [
            // Listas com join e contagem: adiadas (RUNBOOK-inertia-defer-pattern).
            'mdfes' => Inertia::defer(fn () => $this->mdfes($biz), 'listas'),
            'ctes' => Inertia::defer(fn () => $this->ctes($biz), 'listas'),
            'semMdfe' => Inertia::defer(fn () => $svc->notasSemMdfe($biz), 'listas'),
            'fretes' => Inertia::defer(fn () => $this->fretes($biz), 'listas'),
            'podeCriar' => $this->pode($request, 'fiscal.nfe.acoes'),
            'funcoes' => array_values(array_intersect(self::FUNCOES, FuncoesDoFiscal::ligadas($biz))),
            'producao' => DocumentoDeTransporte::ambiente($biz) === 1,
            'cadastro' => [
                'simples' => in_array(CteEmissao::regime($biz), [1, 4], true),
                'rntrc' => NfeCte::query()->where('business_id', $biz)->whereNotNull('rntrc')->latest('id')->value('rntrc'),
                'rodados' => MdfeEmissao::RODADOS, 'carrocerias' => MdfeEmissao::CARROCERIAS, 'csts' => CteEmissao::CSTS,
            ],
        ]);
    }

    public function storeMdfe(Request $request, TransporteRascunhoService $svc): RedirectResponse
    {
        $biz = $this->entrar($request, 'fiscal.nfe.acoes');
        $uf = ['required', 'string', 'size:2', 'alpha'];
        $dados = $request->validate([
            'nfe_ids' => ['required', 'array', 'min:1', 'max:200'],
            'nfe_ids.*' => ['integer'],
            'uf_carregamento' => $uf,
            'municipio_carregamento' => ['required', 'string', 'max:100'],
            'ufs_percurso' => ['nullable', 'array', 'max:25'],
            'ufs_percurso.*' => ['string', 'size:2', 'alpha'],
            'uf_descarregamento' => $uf,
            'placa' => ['required', 'string', 'regex:/^[A-Za-z]{3}-?[0-9][A-Za-z0-9][0-9]{2}$/'],
            'tara_kg' => ['required', 'integer', 'min:1', 'max:999999'],
            'condutor_nome' => ['required', 'string', 'max:60'],
            'condutor_cpf' => ['nullable', 'string', 'regex:/^\d{3}\.?\d{3}\.?\d{3}-?\d{2}$/'],
            'peso_bruto_kg' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999999'],
            'tipo_rodado' => ['nullable', Rule::in(array_map('strval', array_keys(MdfeEmissao::RODADOS)))],
            'tipo_carroceria' => ['nullable', Rule::in(array_map('strval', array_keys(MdfeEmissao::CARROCERIAS)))],
        ]);

        $mdfe = $svc->criarMdfe($biz, $dados, $dados['nfe_ids'], (int) $request->user()->id);

        return back()->with('status', ['success' => 1, 'msg' => "MDF-e salvo em rascunho com {$mdfe->notas()->count()} nota(s). Nada foi enviado à SEFAZ."]);
    }

    public function storeCte(Request $request, TransporteRascunhoService $svc): RedirectResponse
    {
        $biz = $this->entrar($request, 'fiscal.nfe.acoes');
        $dados = $request->validate([
            'tomador' => ['required', 'in:'.implode(',', NfeCte::TOMADORES)],
            'remetente_contact_id' => ['required', 'integer'],
            'destinatario_contact_id' => ['required', 'integer'],
            'cfop' => ['required', 'digits:4'],
            'municipio_inicio' => ['required', 'string', 'max:100'],
            'municipio_fim' => ['required', 'string', 'max:100'],
            'produto_predominante' => ['required', 'string', 'max:120'],
            // Valor digitado, gravado como chega (sem conta). Ponto decimal, até 2 casas.
            'valor_carga' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999'],
            'chave_nfe_44' => ['nullable', 'digits:44'],
            'expedidor_contact_id' => ['nullable', 'integer', 'required_if:tomador,expedidor'],
            'recebedor_contact_id' => ['nullable', 'integer', 'required_if:tomador,recebedor'],
            'rntrc' => ['nullable', 'digits:8'],
            'peso_kg' => ['nullable', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999999'],
            'valor_prestacao' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999999'],
            'cst_icms' => ['nullable', Rule::in(array_map('strval', array_keys(CteEmissao::CSTS)))],
            'aliquota_icms' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
        ]);

        $svc->criarCte($biz, $dados, (int) $request->user()->id);

        return back()->with('status', ['success' => 1, 'msg' => 'CT-e salvo em rascunho. Nada foi enviado à SEFAZ.']);
    }

    /** Permissão + flag da empresa. Devolve o business da sessão. */
    private function entrar(Request $request, string $permissao): int
    {
        abort_unless($this->pode($request, $permissao), 403, "Sem permissão {$permissao}");
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless(self::ligadoPara($biz), 404);

        return $biz;
    }

    /** A tela existe para a empresa que tem a flag ou alguma das três funções. */
    public static function ligadoPara(int $businessId): bool
    {
        return app(FeatureFlagService::class)->isOn(self::FLAG, ['business_id' => $businessId])
            || array_intersect(self::FUNCOES, FuncoesDoFiscal::ligadas($businessId)) !== [];
    }

    /** Transmitir, cancelar, encerrar ou incluir condutor. A função tem de estar ligada na empresa. */
    public function acao(Request $request, string $tipo, int $id, string $acao, MdfeEmissao $mdfe, CteEmissao $cte): RedirectResponse
    {
        $biz = $this->entrar($request, 'fiscal.nfe.acoes');
        abort_unless(FuncoesDoFiscal::ligada($biz, $tipo), 404);
        abort_if($tipo === 'cte' && in_array($acao, ['encerrar', 'condutor'], true), 404);
        $d = $request->validate(match ($acao) {
            'cancelar' => ['justificativa' => ['required', 'string', 'min:15', 'max:255']],
            'encerrar' => ['uf' => ['nullable', 'string', 'size:2', 'alpha'], 'municipio' => ['nullable', 'required_with:uf', 'string', 'max:100']],
            'condutor' => ['nome' => ['required', 'string', 'min:2', 'max:60'], 'cpf' => ['required', 'string', 'regex:/^\d{3}\.?\d{3}\.?\d{3}-?\d{2}$/']],
            default => [],
        });
        $quem = (int) $request->user()->id;
        $servico = $tipo === 'mdfe' ? $mdfe : $cte;
        $nome = $tipo === 'mdfe' ? 'MDF-e' : 'CT-e';
        try {
            $msg = match ($acao) {
                'transmitir' => $this->resultado($nome, $servico->transmitir($biz, $id)),
                'cancelar' => [$servico->cancelar($biz, $id, $d['justificativa'], $quem)->status === 'cancelado', "{$nome} cancelado na SEFAZ."],
                'encerrar' => [$mdfe->encerrar($biz, $id, $d['uf'] ?? null, $d['municipio'] ?? null, $quem)->status === 'encerrado', 'MDF-e encerrado na SEFAZ.'],
                default => [$mdfe->incluirCondutor($biz, $id, $d['nome'], $d['cpf'], $quem)->aceito, 'Condutor incluído no MDF-e.'],
            };
        } catch (\RuntimeException $e) {
            $msg = [false, $e->getMessage()];
        }

        return back()->with('status', ['success' => $msg[0] ? 1 : 0, 'msg' => $msg[1]]);
    }

    /** @return array{bool, string} */
    private function resultado(string $nome, NfeMdfe|NfeCte $doc): array
    {
        return $doc->status === 'autorizado'
            ? [true, "{$nome} {$doc->numero} autorizado" . ($doc->ambiente === 2 ? ' em homologação, sem valor fiscal.' : '.')]
            : [false, "A SEFAZ recusou o {$nome}: {$doc->motivo} ({$doc->cstat})"];
    }

    /** DAMDFE, DACTE ou o XML guardado. */
    public function arquivo(Request $request, string $tipo, int $id, string $formato, MdfeEmissao $mdfe, CteEmissao $cte): HttpResponse
    {
        $biz = $this->entrar($request, 'fiscal.access');
        $servico = $tipo === 'mdfe' ? $mdfe : $cte;
        try {
            $conteudo = $formato === 'xml' ? $servico->xml($biz, $id) : $servico->pdf($biz, $id);
        } catch (\RuntimeException) {
            abort(404);
        }
        abort_if($conteudo === null, 404);

        return $formato === 'xml' ? $this->baixarXml($conteudo, "{$tipo}-{$id}.xml")
            : response($conteudo, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"{$tipo}-{$id}.pdf\""]);
    }

    public function buscarFretes(Request $request, CteDoFrete $fretes): RedirectResponse
    {
        $biz = $this->entrar($request, 'fiscal.nfe.acoes');
        abort_unless(FuncoesDoFiscal::ligada($biz, 'cte_do_frete'), 404);
        try {
            $r = $fretes->buscar($biz);
            $msg = [1, $r['espera'] ? 'A SEFAZ pede uma hora entre uma busca e outra. Nada novo por enquanto.' : ($r['novos'] === 0 ? 'Nenhum CT-e novo.' : "{$r['novos']} CT-e novo(s).")];
        } catch (\RuntimeException $e) {
            $msg = [0, $e->getMessage()];
        }

        return back()->with('status', ['success' => $msg[0], 'msg' => $msg[1]]);
    }

    public function xmlDoFrete(Request $request, int $id): HttpResponse
    {
        $biz = $this->entrar($request, 'fiscal.access');
        $frete = NfeCteRecebido::query()->where('business_id', $biz)->findOrFail($id);
        $xml = ArquivoFiscal::ler($frete->xml_path);
        abort_if($xml === null, 404);

        return $this->baixarXml($xml, "{$frete->chave_44}.xml");
    }

    private function baixarXml(string $xml, string $nome): HttpResponse
    {
        return response($xml, 200, ['Content-Type' => 'application/xml', 'Content-Disposition' => "attachment; filename=\"{$nome}\""]);
    }

    /** @return list<array<string, mixed>> */
    private function fretes(int $biz): array
    {
        return array_values(NfeCteRecebido::query()->where('business_id', $biz)->latest('emitido_em')->limit(100)->get()
            ->map(fn (NfeCteRecebido $f) => [
                'id' => $f->id, 'numero' => $f->numero, 'transportadora' => $f->nome_emitente ?: $f->cnpj_emitente, 'percurso' => $f->percurso,
                'valor' => (float) $f->valor_prestacao, 'nosso' => $f->pago_por_nos, 'notas' => count($f->chaves_nfe ?? []),
                'emitido_em' => $f->emitido_em?->toIso8601String(), 'cancelado' => $f->cancelado_em !== null,
            ])->all());
    }

    private function pode(Request $request, string $permissao): bool
    {
        $u = $request->user();

        return $u->can('superadmin') || $u->can($permissao);
    }

    private function mdfes(int $biz): array
    {
        return NfeMdfe::query()->where('business_id', $biz)->withCount('notas')
            ->latest('id')->limit(100)->get()
            ->map(fn (NfeMdfe $m) => [
                'id' => $m->id, 'serie' => $m->serie, 'numero' => $m->numero, 'status' => $m->status,
                'uf_ini' => $m->uf_carregamento, 'uf_fim' => $m->uf_descarregamento,
                'municipio' => $m->municipio_carregamento, 'placa' => $m->placa, 'condutor' => $m->condutor_nome,
                'notas' => $m->notas_count, 'peso' => (float) $m->peso_bruto_kg,
                'criado_em' => $m->created_at?->toIso8601String(), 'motivo' => $m->status === 'autorizado' ? null : $m->motivo,
                'arquivo' => $m->chave_44 !== null, 'cidade_fim' => $m->municipio_descarregamento,
                'para_encerrar' => $m->status === 'autorizado' && $m->emitido_em?->lt(now()->subDays(self::DIAS_PARA_ENCERRAR)),
            ])->all();
    }

    private function ctes(int $biz): array
    {
        $ctes = NfeCte::query()->where('business_id', $biz)->latest('id')->limit(100)->get();
        $nomes = DB::table('contacts')->where('business_id', $biz)
            ->whereIn('id', $ctes->pluck('remetente_contact_id')->merge($ctes->pluck('destinatario_contact_id'))->unique())
            ->pluck('name', 'id');

        return $ctes->map(fn (NfeCte $c) => [
            'id' => $c->id, 'serie' => $c->serie, 'numero' => $c->numero, 'status' => $c->status, 'tomador' => $c->tomador,
            'remetente' => $nomes[$c->remetente_contact_id] ?? '—', 'destinatario' => $nomes[$c->destinatario_contact_id] ?? '—',
            'percurso' => "{$c->municipio_inicio} → {$c->municipio_fim}", 'criado_em' => $c->created_at?->toIso8601String(),
            'valor' => $c->valor_prestacao === null ? null : (float) $c->valor_prestacao, 'motivo' => $c->status === 'autorizado' ? null : $c->motivo, 'arquivo' => $c->chave_44 !== null,
        ])->all();
    }
}
