<?php

namespace Modules\Financeiro\Http\Controllers;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Financeiro\Events\TituloCriado;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Financeiro\Services\Recursos\SoDinheiro;
use Modules\Financeiro\Services\LancamentoDeTitulo;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\Tributacao\ApuracaoDasService;

/**
 * Impostos & obrigações — sub-tela do Financeiro (PACOTE-FINANCEIRO-F2 PR-2,
 * [W] "aprovado" 2026-06-10 · referência F1: TelaImpostos em
 * financeiro-telas-extras.jsx do protótipo Cowork).
 *
 * ESTIMATIVA VISUAL (Simples Nacional, regime caixa) — a apuração oficial,
 * cálculo por anexo e emissão de guia moram no módulo Fiscal. Censo 2026-06-09
 * validado @main 2026-06-10: "impostos a recolher + calendário" não existia em
 * nenhum módulo (Fiscal = cockpit de emissão NF-e/NFS-e, sem guias).
 *
 * Dados 100% derivados (zero tabela nova):
 *  - DAS estimado sobre o RECEBIDO do mês, com a alíquota efetiva do Fiscal quando o contador já informou lá a receita
 *    de 12 meses e o anexo; sem isso, ≈6% (baixas regime caixa, espelha
 *    kpisCore: exclui estornos e títulos cancelados, soma juros+multa-desconto)
 *  - Guias FGTS/DCTFWeb/INSS/DAS históricas = títulos payable já lançados cujo
 *    descritivo bate o vocabulário de guia (o sistema não tem folha — honesto)
 *  - "Lançar a pagar" cria título payable no Unificado (costura do protótipo),
 *    idempotente por metadata.guia = "das-YYYY-MM"
 *
 * Multi-tenant Tier 0 (ADR 0093): business_id da session em TODAS as queries.
 */
class ImpostosController extends Controller
{
    private const DAS_RATE = 0.06; // só para quem ainda não informou anexo e receita de 12 meses no Fiscal

    public function __construct()
    {
        $this->middleware('can:financeiro.dashboard.view');
    }

    public function index(): Response
    {
        $businessId = (int) session('user.business_id');
        $hoje = now()->toDateString();
        $start = now()->startOfMonth();
        $end = now()->endOfMonth();
        $comp = now()->format('Y-m');

        $receitaRecebida = $this->receitaRecebidaMes($businessId, $start, $end);
        $das = $this->das($businessId, $receitaRecebida, (int) $start->year);
        $dasEstimado = $das['valor'];

        // Título payable já lançado pra guia DAS desta competência (idempotência da costura).
        $dasLancado = $this->tituloDaGuia($businessId, "das-{$comp}");

        // DAS vence dia 20 do mês seguinte à competência (calendário Simples Nacional).
        $dasVenc = now()->addMonthNoOverflow()->setDay(20)->toDateString();

        $guias = [[
            'id' => "das-{$comp}",
            'nome' => 'DAS · Simples Nacional',
            'det' => ($das['anexo'] === null ? '≈ 6%' : 'Anexo '.$das['anexo'].', '.$this->pct($das['taxa'])).' s/ recebido no mês · regime caixa',
            'competencia' => $comp,
            'competencia_label' => $this->compLabel($comp),
            'vencimento' => $dasVenc,
            'valor' => $dasLancado ? (float) $dasLancado->valor_total : $dasEstimado,
            'status' => $dasLancado && $dasLancado->status === 'quitado' ? 'paga'
                : ($dasVenc < $hoje ? 'atrasada' : 'a_vencer'),
            'estimado' => ! $dasLancado,
            'lancavel' => ! $dasLancado && $dasEstimado > 0,
            'lanc' => $dasLancado?->numero,
        ]];

        // Histórico: guias já lançadas como título payable (FGTS · DCTFWeb/INSS ·
        // DAS de competências anteriores). Últimos 6 meses por vencimento.
        $historico = Titulo::where('business_id', $businessId)
            ->where('tipo', 'pagar')
            ->whereNull('deleted_at')
            ->where('status', '!=', 'cancelado')
            ->where('vencimento', '>=', now()->subMonths(6)->toDateString())
            ->where(function ($q) {
                foreach (['FGTS', 'DCTF', 'INSS', 'DAS', 'Simples Nacional'] as $termo) {
                    $q->orWhere('cliente_descricao', 'like', "%{$termo}%");
                }
                $q->orWhereNotNull('metadata->guia');
            })
            ->when($dasLancado, fn ($q) => $q->where('id', '!=', $dasLancado->id))
            ->orderByDesc('vencimento')
            ->get(['id', 'numero', 'cliente_descricao', 'valor_total', 'valor_aberto', 'vencimento', 'competencia_mes', 'status', 'metadata'])
            // O LIKE só peneira: "das" está em "Bebidas" e em "Casa das Tintas". Quem decide é ehGuia().
            ->filter(fn (Titulo $t) => $this->ehGuia($t))
            ->take(24);

        foreach ($historico as $t) {
            $guias[] = [
                'id' => 'titulo-'.$t->id,
                'nome' => (string) $t->cliente_descricao,
                'det' => 'título '.$t->numero.' no caixa unificado',
                'competencia' => (string) $t->competencia_mes,
                'competencia_label' => $this->compLabel((string) $t->competencia_mes),
                // Legacy WR traz vencimento com timestamp ("2026-12-18 00:00:00") —
                // normaliza pra date-only senão o front renderiza "18 00:00:00/12".
                'vencimento' => substr((string) $t->vencimento, 0, 10),
                'valor' => (float) $t->valor_total,
                'status' => $t->status === 'quitado' ? 'paga'
                    : ((string) $t->vencimento < $hoje ? 'atrasada' : 'a_vencer'),
                'estimado' => false,
                'lancavel' => false,
                'lanc' => $t->numero,
            ];
        }

        $abertas = array_values(array_filter($guias, fn ($g) => $g['status'] !== 'paga'));
        usort($abertas, fn ($a, $b) => strcmp($a['vencimento'], $b['vencimento']));
        $aRecolher = array_sum(array_column($abertas, 'valor'));

        // Costura NF ↔ título: recebíveis do mês sem NF vinculada distorcem a base
        // do DAS (aviso pré-fechamento). NF vive em metadata (nfe_numero/nfe_chave).
        $recebiveis = Titulo::where('business_id', $businessId)
            ->where('tipo', 'receber')
            ->whereNull('deleted_at')
            ->where('status', '!=', 'cancelado')
            ->whereBetween('vencimento', [$start->toDateString(), $end->toDateString()])
            ->limit(500)
            ->get(['id', 'numero', 'cliente_descricao', 'valor_total', 'metadata']);

        $temNf = fn (Titulo $t) => ! empty(($t->metadata ?? [])['nfe_numero'] ?? null)
            || ! empty(($t->metadata ?? [])['nfe_chave'] ?? null);
        $semNf = $recebiveis->reject($temNf);
        $pctComNf = $recebiveis->isEmpty()
            ? 100
            : (int) round(($recebiveis->count() - $semNf->count()) / $recebiveis->count() * 100);

        return Inertia::render('Financeiro/Impostos/Index', [
            'kpis' => [
                'a_recolher' => ['valor' => round($aRecolher, 2), 'qtd' => count($abertas)],
                'proxima' => $abertas[0] ?? null,
                'pct_com_nf' => $pctComNf,
                'sem_nf_qtd' => $semNf->count(),
            ],
            'guias' => $guias,
            'calendario' => $abertas,
            'sem_nf' => $semNf->take(5)->map(fn (Titulo $t) => [
                'id' => $t->id,
                'numero' => $t->numero,
                'contraparte' => (string) ($t->cliente_descricao ?: '—'),
                'valor' => (float) $t->valor_total,
            ])->values(),
            'receita_recebida' => $receitaRecebida,
            'das_rate' => $das['taxa'],
            'das_anexo' => $das['anexo'],
            'das_acima_sublimite' => $das['acima_sublimite'],
            'periodLabel' => ucfirst($start->locale('pt_BR')->isoFormat('MMMM YYYY')),
            'businessName' => (string) session('business.name', ''),
        ]);
    }

    /**
     * POST /financeiro/impostos/lancar
     * "Lançar a pagar" — cria o título payable da guia DAS estimada no caixa
     * unificado (costura, espelha o protótipo). Valor SEMPRE recalculado no
     * servidor (anti tampering). Idempotente por metadata.guia.
     */
    public function lancar(Request $request): RedirectResponse
    {
        $businessId = (int) session('user.business_id');
        $userId = (int) $request->user()->id;

        $validated = $request->validate([
            'competencia' => ['required', 'regex:/^\d{4}-\d{2}$/'],
        ]);
        $comp = $validated['competencia'];
        $guiaKey = "das-{$comp}";

        if ($existente = $this->tituloDaGuia($businessId, $guiaKey)) {
            return back()->with('success', "Guia já lançada como {$existente->numero}.");
        }

        $start = Carbon::createFromFormat('Y-m-d', $comp.'-01')->startOfMonth();
        $end = (clone $start)->endOfMonth();
        $das = $this->das($businessId, $this->receitaRecebidaMes($businessId, $start, $end), (int) $start->year);
        $valor = $das['valor'];
        $aliquota = $das['anexo'] === null ? '≈6%' : "Anexo {$das['anexo']}, {$this->pct($das['taxa'])}";

        if ($valor <= 0) {
            return back()->with('error', 'Sem receita recebida na competência — nada a lançar.');
        }

        $vencimento = (clone $start)->addMonthNoOverflow()->setDay(20)->toDateString();

        // A guia é conferida de novo DEPOIS da trava na linha da empresa: dois cliques ao mesmo tempo entram
        // um de cada vez e o segundo já encontra a guia do primeiro. Sem `origem_chave` de propósito: ela impediria
        // pagar a guia em partes (Titulo::bloqueioDeBaixaParcial) e relançar depois de cancelar.
        [$titulo, $nova] = DB::transaction(function () use ($businessId, $userId, $comp, $guiaKey, $valor, $vencimento, $aliquota) {
            DB::table('business')->where('id', $businessId)->lockForUpdate()->value('id');
            if ($existente = $this->tituloDaGuia($businessId, $guiaKey)) {
                return [$existente, false];
            }

            // US-FIN-085: número R-/P- com lock e padrões do título vêm do LancamentoDeTitulo (mesma receita de antes).
            return [app(LancamentoDeTitulo::class)->criar([
                'business_id' => $businessId,
                'tipo' => 'pagar',
                'status' => 'aberto',
                'cliente_descricao' => 'DAS · Simples Nacional',
                'valor_total' => $valor,
                'valor_aberto' => $valor,
                'moeda' => 'BRL',
                'emissao' => now()->toDateString(),
                'vencimento' => $vencimento,
                'competencia_mes' => $comp,
                'origem' => 'manual',
                'origem_id' => null,
                'observacoes' => "Guia DAS estimada ({$aliquota} s/ recebido, regime caixa) — competência {$comp}. Estimativa: apuração oficial no módulo Fiscal.",
                'metadata' => [
                    'guia' => $guiaKey,
                    'descricao' => "DAS · Simples Nacional · {$this->compLabel($comp)} (estimado {$aliquota})",
                ],
                'created_by' => $userId,
                'updated_by' => $userId,
            ]), true];
        });

        if (! $nova) {
            return back()->with('success', "Guia já lançada como {$titulo->numero}.");
        }

        TituloCriado::dispatch($titulo);

        return back()->with('success', "Guia DAS lançada a pagar como {$titulo->numero} (vence ".Carbon::parse($vencimento)->format('d/m').').');
    }

    /**
     * DAS do mês sobre a receita recebida. A alíquota é a efetiva da tabela do Simples (LC 123, art. 18, § 1º-A), com o
     * anexo e a receita de 12 meses que o contador informou no Fiscal. O anexo sozinho não vale: a tela grava "I" por
     * padrão. Sem a receita, ou fora do teto, fica a estimativa de 6%.
     *
     * @return array{valor: float, taxa: float, anexo: ?string, acima_sublimite: bool}
     */
    private function das(int $businessId, float $receita, int $ano): array
    {
        $ajustes = FuncoesDoFiscal::ajustes($businessId);
        if ((float) $ajustes['simples_rbt12'] > 0) {
            $r = app(ApuracaoDasService::class)->calcular((string) $ajustes['simples_anexo'], (float) $ajustes['simples_rbt12'], $receita, $ano);
            if ($r['das'] !== null) {
                return ['valor' => (float) $r['das'], 'taxa' => (float) $r['aliquota_efetiva'], 'anexo' => $r['anexo'], 'acima_sublimite' => $r['acima_sublimite']];
            }
        }

        return ['valor' => round($receita * self::DAS_RATE, 2), 'taxa' => self::DAS_RATE, 'anexo' => null, 'acima_sublimite' => false];
    }

    private function pct(float $taxa): string
    {
        return number_format($taxa * 100, 2, ',', '.').'%';
    }

    /**
     * Receita RECEBIDA no período — base do DAS (regime caixa). Espelha o card
     * "Recebido" do kpisCore: baixas sem a linha do estorno e sem a baixa estornada, título receber não-cancelado,
     * valor real (valor_baixa + juros + multa - desconto). A perda não é receita
     * recebida (TituloBaixa::semPerda).
     */
    private function receitaRecebidaMes(int $businessId, Carbon $start, Carbon $end): float
    {
        return SoDinheiro::trocado($businessId, $start->toDateString(), $end->toDateString()) // US-FIN-104
            + (float) SoDinheiro::recebidas(TituloBaixa::semEstornadas(TituloBaixa::where('business_id', $businessId)), $businessId)
            ->whereBetween('data_baixa', [$start->toDateString(), $end->toDateString()])
            ->whereHas('titulo', fn ($t) => $t->where('tipo', 'receber')->where('status', '!=', 'cancelado'))
            ->selectRaw('COALESCE(SUM(valor_baixa + juros + multa - desconto), 0) as total')
            ->value('total');
    }

    private function tituloDaGuia(int $businessId, string $guiaKey): ?Titulo
    {
        return Titulo::where('business_id', $businessId)
            ->where('tipo', 'pagar')
            ->whereNull('deleted_at')
            ->where('status', '!=', 'cancelado')
            ->where('metadata->guia', $guiaKey)
            ->first();
    }

    /**
     * O título é guia de imposto? Lançado por esta tela (metadata.guia) ou com o nome da guia como
     * PALAVRA. "DAS" sozinho também é artigo ("CASA DAS TINTAS"): só vale no começo do texto (aceita
     * "Guia" ou "Pagamento" antes) e seguido de nada, número, pontuação ou palavra de guia.
     */
    private function ehGuia(Titulo $t): bool
    {
        if (! empty(($t->metadata ?? [])['guia'] ?? null)) {
            return true;
        }
        $texto = trim((string) $t->cliente_descricao);

        return preg_match('/\b(?:FGTS|DCTF(?:\s*-?\s*Web)?|INSS|Simples\s+Nacional)\b/iu', $texto) === 1
            || preg_match('/^(?:(?:guia|pagamento|pagto|pgto|imposto)\s+(?:d[aeo]\s+)?)?DAS(?:$|\s*[^\p{L}\s]|\s+(?:MEI|Simples|ref(?:er\p{L}*)?|comp(?:et\p{L}*)?|mensal|parcela(?:mento)?|janeiro|fevereiro|mar[cç]o|abril|maio|junho|julho|agosto|setembro|outubro|novembro|dezembro|jan|fev|mar|abr|mai|jun|jul|ago|set|out|nov|dez)\b)/iu', $texto) === 1;
    }

    private function compLabel(string $comp): string
    {
        try {
            return Carbon::createFromFormat('Y-m-d', $comp.'-01')->locale('pt_BR')->isoFormat('MMMM YYYY');
        } catch (\Throwable) {
            return $comp ?: '—';
        }
    }
}
