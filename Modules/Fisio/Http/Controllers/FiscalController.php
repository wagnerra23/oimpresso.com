<?php

declare(strict_types=1);

namespace Modules\Fisio\Http\Controllers;

use App\Services\Acesso\ContasDaPessoa;
use App\Services\Pessoas\LojasDaPessoa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Fisio\Entities\ReciboSaude;
use Modules\Fisio\Services\ConfiguracaoClinica;
use Modules\Fisio\Services\Fiscal\FilaFiscalDoDia;
use Modules\Fisio\Services\Fiscal\LoteReceitaSaude;
use Modules\NFSe\Services\PresetsServico;

/**
 * Documentos fiscais do dia (US-FISIO-023): NFS-e (clínica CNPJ) e fila do Receita Saúde
 * (autônomo CPF). Leitura do núcleo; a única escrita é a marca do recibo (enviado ou retificar).
 */
class FiscalController extends Controller
{
    public function __construct(private readonly FilaFiscalDoDia $fila) {}

    public function index(Request $request): Response
    {
        $biz = (int) $request->session()->get('user.business_id');
        $dia = $request->date('dia')?->toDateString() ?? now()->toDateString();

        return Inertia::render('Fisio/Fiscal/Index', [
            'dia' => $dia,
            'pode_editar' => (bool) $request->user()?->can('fisio.editar'),
            'so_parte' => LojasDaPessoa::limitada() || ContasDaPessoa::limitada($biz), // a tela diz que não são todos (US-FIN-102)
            'notas' => Inertia::defer(fn () => $this->fila->notas($biz, $dia)),
            'recibos' => Inertia::defer(fn () => $this->fila->recibos($biz, $dia)),
            // NFS-e de fisioterapia classificada para o leiaute RTC (cTribNac, NBS, IBS/CBS).
            'nfse_fisioterapia' => ['estado' => $this->estadoNfse($biz)],
            // Lote do Receita Saúde (US-FISIO-024): o CPF do profissional nunca vai inteiro à tela.
            'lote' => $this->loteProps($biz, (int) $request->user()?->id),
        ]);
    }

    /**
     * POST /fisio/fiscal/lote-receita-saude — CSV do Receita Saúde no leiaute do manual v2.1
     * (US-FISIO-024, ver LoteReceitaSaude). POST porque leva o CPF do profissional, que nunca vai em
     * query string. CPF, ocupação e registro ficam na preferência do profissional para o próximo lote.
     */
    public function lote(Request $request, LoteReceitaSaude $lote, ConfiguracaoClinica $cfg): HttpResponse|RedirectResponse
    {
        abort_unless((bool) $request->user()?->can('fisio.editar'), 403);
        $biz = (int) $request->session()->get('user.business_id');
        $uid = (int) $request->user()->id;

        $request->merge([
            'cpf_profissional' => (preg_replace('/\D/', '', (string) $request->input('cpf_profissional')) ?? '') ?: null,
            'registro' => trim((string) $request->input('registro')) ?: null,
        ]);
        $dados = $request->validate([
            'dia' => ['required', 'date_format:Y-m-d'],
            'cpf_profissional' => ['nullable', 'digits:11'],
            'ocupacao' => ['required', Rule::in(array_keys(LoteReceitaSaude::OCUPACOES))],
            'registro' => ['nullable', 'string', 'max:15'],
        ], [
            'cpf_profissional.digits' => 'O CPF do profissional tem 11 dígitos.',
            'ocupacao.in' => 'Ocupação fora da tabela do Receita Saúde (231 ou 232).',
            'registro.max' => 'O registro profissional tem até 15 caracteres no Receita Saúde.',
        ]);

        $cpf = $dados['cpf_profissional'] ?? $cfg->ler($biz, 'perfil.cpf', null, $uid);
        if (! is_string($cpf) || ! preg_match('/^\d{11}$/', $cpf)) {
            return back()->withErrors(['cpf_profissional' => 'Informe o CPF do profissional, o mesmo do Carnê-Leão.']);
        }

        $pagamentos = $lote->pagamentos($biz, $dados['dia']);
        if ($pagamentos === []) {
            return back()->withErrors(['lote' => 'Nenhum recibo pendente com CPF do pagador neste dia.']);
        }
        try {
            $csv = LoteReceitaSaude::csv($pagamentos, $cpf, $dados['ocupacao'], $dados['registro'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['lote' => $e->getMessage()]);
        }

        $cfg->gravar($biz, 'perfil.cpf', $cpf, $uid, $uid);
        $cfg->gravar($biz, 'receita_saude.ocupacao', $dados['ocupacao'], $uid, $uid);
        $cfg->gravar($biz, 'receita_saude.registro', $dados['registro'] ?? null, $uid, $uid);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=US-ASCII',
            'Content-Disposition' => 'attachment; filename="receita-saude-'.$dados['dia'].'.csv"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** @return array{tem_cpf: bool, cpf_fim: string|null, ocupacao: string, registro: string|null} */
    private function loteProps(int $biz, int $uid): array
    {
        $cfg = app(ConfiguracaoClinica::class);
        $cpf = $cfg->ler($biz, 'perfil.cpf', null, $uid);
        $ok = is_string($cpf) && strlen($cpf) === 11;
        $ocupacao = $cfg->ler($biz, 'receita_saude.ocupacao', '231', $uid);
        $registro = $cfg->ler($biz, 'receita_saude.registro', null, $uid) ?? $cfg->ler($biz, 'perfil.crefito', null, $uid);

        return [
            'tem_cpf' => $ok,
            // Só os 2 últimos dígitos, como na fila (LGPD art. 6º, III).
            'cpf_fim' => $ok ? substr($cpf, -2) : null,
            'ocupacao' => is_string($ocupacao) && isset(LoteReceitaSaude::OCUPACOES[$ocupacao]) ? $ocupacao : '231',
            'registro' => is_string($registro) ? substr($registro, 0, 15) : null,
        ];
    }

    public function marcarEnviado(Request $request, int $payment): RedirectResponse
    {
        abort_unless((bool) $request->user()?->can('fisio.editar'), 403);
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless($this->fila->pagamentoDePaciente($biz, $payment), 404);
        $dados = $request->validate([
            'receipt_number' => ['nullable', 'string', 'max:40'],
            'marca' => ['nullable', 'in:enviado,retificar'],
        ]);

        // A mesma rota grava as duas marcas do Receita Saúde (US-FISIO-023): "enviado" (padrão) e
        // "retificar", que só vale para recibo já enviado.
        if (($dados['marca'] ?? null) === ReciboSaude::RETIFICAR) {
            if ($this->fila->marcarRetificar($biz, $payment, (int) $request->user()->id) === null) {
                return back()->withErrors(['marca' => 'Só recibo já enviado pode ser marcado para retificar.']);
            }

            return back()->with('success', 'Recibo marcado para retificar.');
        }

        $this->fila->marcarEnviado($biz, $payment, $dados['receipt_number'] ?? null, (int) $request->user()->id);

        return back()->with('success', 'Recibo marcado como enviado.');
    }

    /** As mesmas duas marcas, para o que foi recebido na tela do Financeiro. */
    public function marcarBaixa(Request $request, int $baixa): RedirectResponse
    {
        abort_unless((bool) $request->user()?->can('fisio.editar'), 403);
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless($this->fila->baixaDePaciente($biz, $baixa), 404);
        $dados = $request->validate([
            'receipt_number' => ['nullable', 'string', 'max:40'],
            'marca' => ['nullable', 'in:enviado,retificar'],
        ]);
        $marca = (string) ($dados['marca'] ?? ReciboSaude::ENVIADO);
        if (! $this->fila->marcarBaixa($biz, $baixa, $marca, $dados['receipt_number'] ?? null, (int) $request->user()->id)) {
            return back()->withErrors(['marca' => 'Só recibo já enviado pode ser marcado para retificar.']);
        }

        return back()->with('success', $marca === ReciboSaude::RETIFICAR ? 'Recibo marcado para retificar.' : 'Recibo marcado como enviado.');
    }

    /**
     * Grava na NFS-e da clínica o serviço de fisioterapia já classificado (PresetsServico):
     * LC 116 4.08 · cTribNac 040802 · NBS 1.2301.92.00 · CST 200 / cClassTrib 200029 (redução de
     * 60%, LC 214 art. 130) · cIndOp 030101.
     */
    public function aplicarNfseFisioterapia(Request $request, PresetsServico $presets): RedirectResponse
    {
        abort_unless((bool) $request->user()?->can('fisio.editar'), 403);
        $biz = (int) $request->session()->get('user.business_id');

        if (! $presets->aplicar($biz, PresetsServico::FISIOTERAPIA)) {
            return back()->withErrors(['nfse' => 'Configure a NFS-e da clínica (certificado e município) antes.']);
        }

        return back()->with('success', 'NFS-e pronta para fisioterapia: código do serviço, NBS e IBS/CBS gravados.');
    }

    /** sem_nfse · pendente · pronta */
    private function estadoNfse(int $biz): string
    {
        if (! class_exists(PresetsServico::class)) {
            return 'sem_nfse';
        }

        return match (app(PresetsServico::class)->aplicado($biz, PresetsServico::FISIOTERAPIA)) {
            null => 'sem_nfse',
            true => 'pronta',
            false => 'pendente',
        };
    }
}