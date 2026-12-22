<?php

declare(strict_types=1);

namespace Modules\Fiscal\Http\Controllers;

use App\Services\FeatureFlagService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\NfeBrasil\Models\NfeCte;
use Modules\NfeBrasil\Models\NfeMdfe;
use Modules\NfeBrasil\Services\Transporte\TransporteRascunhoService;

/**
 * MDF-e · CT-e (US-FISCAL-029 fatia 1 · ADR 0444) — lista e cadastro em RASCUNHO.
 *
 * Não transmite nada: a emissão (sped-mdfe / sped-cte) é fatia própria, com flag própria.
 * A tela fica atrás da flag por empresa `useV2FiscalTransporte` (desligada → 404).
 * Multi-tenant Tier 0 (ADR 0093): o business vem da sessão, nunca do request.
 */
class TransporteController extends Controller
{
    /** Flag por empresa no GrowthBook (canary). Desconhecida ou OFF → 404. */
    public const FLAG = 'useV2FiscalTransporte';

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
            'podeCriar' => $this->pode($request, 'fiscal.nfe.acoes'),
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
        ]);

        $svc->criarCte($biz, $dados, (int) $request->user()->id);

        return back()->with('status', ['success' => 1, 'msg' => 'CT-e salvo em rascunho. Nada foi enviado à SEFAZ.']);
    }

    /** Permissão + flag da empresa. Devolve o business da sessão. */
    private function entrar(Request $request, string $permissao): int
    {
        abort_unless($this->pode($request, $permissao), 403, "Sem permissão {$permissao}");
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless(app(FeatureFlagService::class)->isOn(self::FLAG, ['business_id' => $biz]), 404);

        return $biz;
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
                'criado_em' => $m->created_at?->toIso8601String(),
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
        ])->all();
    }
}
