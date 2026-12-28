<?php

namespace Modules\Ponto\Http\Controllers;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ponto\Entities\ApuracaoDia;
use Modules\Ponto\Entities\Colaborador;
use Modules\Ponto\Entities\Marcacao;
use Modules\Ponto\Services\ReportService;

class EspelhoController extends Controller
{
    protected $reports;

    public function __construct(ReportService $reports)
    {
        $this->reports = $reports;
    }

    /**
     * Ordens aceitas na lista (whitelist — onda F backend, 2026-12-14). Chave da query
     * string → o que ordena. Qualquer outro valor cai no default `matricula`: o parâmetro
     * nunca chega cru ao `orderBy`.
     */
    public const ORDENS = ['matricula', 'nome', 'divergencias'];

    public function index(Request $request): Response
    {
        $businessId = (int) (session('business.id') ?: $request->user()->business_id);
        $mes = self::mesValido($request->input('mes'));
        $filtros = self::filtrosDaLista($request);

        // Wave 26 D6 Inertia::defer DEFAULT — paginate() heavy vira closure lazy
        // (RUNBOOK-inertia-defer-pattern.md). Filters UI state (`mes`, `filtros`) eager.
        return Inertia::render('Ponto/Espelho/Index', [
            'colaboradores' => Inertia::defer(fn () => $this->buildColaboradoresPagina($businessId, $mes, $filtros)),
            'mes'           => $mes,
            'filtros'       => $filtros,
        ]);
    }

    /**
     * `mes` só no formato `AAAA-MM`; fora disso, o mês corrente. Antes o valor ia cru para a
     * prop e para os links — agora ele também entra numa query (contagem de divergências).
     */
    private static function mesValido($mes): string
    {
        return is_string($mes) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes) ? $mes : now()->format('Y-m');
    }

    /**
     * Filtros da lista lidos da query string, já normalizados (whitelist).
     *
     * @return array{q: string|null, ordem: string, divergencia: bool}
     */
    private static function filtrosDaLista(Request $request): array
    {
        $q = trim((string) $request->input('q', ''));
        $ordem = (string) $request->input('ordem', 'matricula');

        return [
            'q'           => $q !== '' ? mb_substr($q, 0, 100) : null,
            'ordem'       => in_array($ordem, self::ORDENS, true) ? $ordem : 'matricula',
            'divergencia' => $request->boolean('divergencia'),
        ];
    }

    /**
     * Paginação 25 colaboradores ativos — eager `user`. Wave 26 extraído pra
     * closure `Inertia::defer` (pattern Dashboard Wave 25 replicado).
     *
     * Onda F backend (2026-12-14): busca, filtro "só com divergência" e ordem no SERVIDOR,
     * valendo para todas as páginas (`withQueryString` leva os filtros na paginação).
     *
     * `divergencias` = quantos dias do mês têm `ponto_apuracao_dia.estado = DIVERGENCIA` —
     * LEITURA do que o ApuracaoService já gravou, o mesmo critério do `totais.divergencias`
     * do Show (US-PONTO-012). Nada é recalculado aqui.
     *
     * @param  array{q: string|null, ordem: string, divergencia: bool}  $filtros
     */
    private function buildColaboradoresPagina(int $businessId, string $mes, array $filtros)
    {
        [$ano, $mesNum] = array_map('intval', explode('-', $mes));

        // Tier 0 (ADR 0093): `business_id` explícito também na subquery da apuração — o global
        // scope do ApuracaoDia não pode ser a única defesa de uma contagem que vai pra tela.
        $diasDivergentes = function ($q) use ($businessId, $ano, $mesNum) {
            $q->where('business_id', $businessId)
                ->where('estado', ApuracaoDia::ESTADO_DIVERGENCIA)
                ->whereYear('data', $ano)
                ->whereMonth('data', $mesNum);
        };

        $query = Colaborador::where('business_id', $businessId)
            ->where('controla_ponto', true)
            // Quem saiu no mês, ou depois dele, ainda tem espelho a conferir.
            ->where(fn ($q) => $q->whereNull('desligamento')->orWhere('desligamento', '>=', "{$mes}-01"))
            ->with('user:id,first_name,last_name,email')
            ->withCount(['apuracoes as divergencias' => $diasDivergentes])
            // Grupo PRÓPRIO (mesmo motivo do ColaboradorController@index): sem ele o
            // `orWhere` deixaria o `where('business_id')` do lado esquerdo de um OR.
            ->when($filtros['q'], function ($q) use ($filtros) {
                $termo = '%' . $filtros['q'] . '%';
                $q->where(function ($sub) use ($termo) {
                    $sub->whereHas('user', fn ($u) => $u->where('first_name', 'like', $termo)->orWhere('last_name', 'like', $termo))
                        ->orWhere('matricula', 'like', $termo);
                });
            })
            ->when($filtros['divergencia'], fn ($q) => $q->whereHas('apuracoes', $diasDivergentes));

        match ($filtros['ordem']) {
            'nome' => $query->orderBy(
                DB::table('users')->select('first_name')
                    ->whereColumn('users.id', 'ponto_colaborador_config.user_id')
                    ->limit(1)
            ),
            'divergencias' => $query->orderByDesc('divergencias'),
            default => null,
        };

        $paginated = $query
            ->orderBy('matricula')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        $paginated->getCollection()->transform(fn ($c) => [
            'id'           => $c->id,
            'matricula'    => $c->matricula,
            'cpf'          => $c->cpf,
            'nome'         => trim(optional($c->user)->first_name . ' ' . optional($c->user)->last_name) ?: '—',
            'email'        => optional($c->user)->email,
            // `divergencias` vem do withCount (atributo agregado, não coluna do Model)
            'divergencias' => (int) $c->getAttribute('divergencias'),
        ]);

        return $paginated;
    }

    public function show(Request $request, $colaboradorId): Response
    {
        $businessId = session('business.id') ?: $request->user()->business_id;
        $mes = $request->input('mes', now()->format('Y-m'));
        [$ano, $mesNum] = explode('-', $mes);

        $colaborador = Colaborador::where('business_id', $businessId)
            ->with(['user:id,first_name,last_name,email', 'escalaAtual'])
            ->findOrFail($colaboradorId);

        // Wave 26 D6 Inertia::defer — sums + loop construção `linhas` (até 31 dias)
        // viram closures lazy. Cabeçalho `colaborador` eager (já materializado acima
        // pra findOrFail validar tenant).
        return Inertia::render('Ponto/Espelho/Show', [
            'colaborador' => [
                'id'        => $colaborador->id,
                'matricula' => $colaborador->matricula,
                'cpf'       => $colaborador->cpf,
                'nome'      => trim(optional($colaborador->user)->first_name . ' ' . optional($colaborador->user)->last_name) ?: '—',
                'email'     => optional($colaborador->user)->email,
                'admissao'  => optional($colaborador->admissao)->format('Y-m-d'),
                'escala'    => optional($colaborador->escalaAtual)->nome,
                // Cabecalho legal do espelho (contrato ponto-espelho, secao
                // espelho-dados-colaborador): sem matricula/CPF/PIS o documento
                // nao serve pra fiscalizacao (Portaria MTP 671/2021 Art. 85).
                // PII: sai pra TELA do RH, NUNCA pra log (o Colaborador ja
                // exclui cpf/pis do log por LGPD — nao reintroduzir).
                'pis'          => $colaborador->pis,
                'desligamento' => optional($colaborador->desligamento)->format('Y-m-d'),
                'carga_diaria_minutos' => (int) optional($colaborador->escalaAtual)->carga_diaria_minutos,
            ],
            'mes'    => $mes,
            'totais' => Inertia::defer(fn () => $this->buildTotaisEspelho((int) $businessId, (int) $colaboradorId, (int) $ano, (int) $mesNum)),
            'linhas' => Inertia::defer(fn () => $this->buildLinhasEspelho((int) $businessId, (int) $colaboradorId, (int) $ano, (int) $mesNum)),
            // US-PONTO-020: o colaborador deu ciência deste mês? Deferido — conferir recalcula o espelho.
            'ciencia' => Inertia::defer(fn () => app(\Modules\Ponto\Services\EspelhoCienciaService::class)->estado($colaborador, (int) $ano, (int) $mesNum)),
        ]);
    }

    /**
     * Totalizadores mensais (8 sums + 1 count). Wave 26 extraído pra closure lazy.
     *
     * @return array<string,int>
     */
    // Tier 0 (ADR 0093): `business_id` explícito. Público desde a thread 06 (REP-P reusa), e
    // chamado também sem sessão web — o global scope não pode ser a única defesa.
    public function buildTotaisEspelho(int $businessId, int $colaboradorId, int $ano, int $mesNum): array
    {
        $apuracoes = ApuracaoDia::where('business_id', $businessId)
            ->where('colaborador_config_id', $colaboradorId)
            ->whereYear('data', $ano)
            ->whereMonth('data', $mesNum)
            ->get();

        return [
            'trabalhado'    => (int) $apuracoes->sum('realizada_trabalhada_minutos'),
            'atraso'        => (int) $apuracoes->sum('atraso_minutos'),
            'falta'         => (int) $apuracoes->sum('falta_minutos'),
            'he_diurna'     => (int) $apuracoes->sum('he_diurna_minutos'),
            'he_noturna'    => (int) $apuracoes->sum('he_noturna_minutos'),
            'adicional_not' => (int) $apuracoes->sum('adicional_noturno_minutos'),
            'bh_credito'    => (int) $apuracoes->sum('banco_horas_credito_minutos'),
            'bh_debito'     => (int) $apuracoes->sum('banco_horas_debito_minutos'),
            // US-PONTO-012 (SDD §9 D-1): era `where('tem_divergencia', true)` — atributo
            // que NÃO existe (nem coluna, nem accessor, nem $appends), então resolvia
            // null e o contador dava 0 SEMPRE. Quem grava a verdade é o ApuracaoService:
            // `count($apuracao->divergencias) > 0` → `estado = DIVERGENCIA`. A Blade
            // legada contava exatamente assim; a migração para React perdeu a feature em
            // silêncio, e com ela o aviso de violação de Art. 66 e Art. 71 §4º.
            'divergencias'  => $apuracoes->where('estado', ApuracaoDia::ESTADO_DIVERGENCIA)->count(),
        ];
    }

    /**
     * Linhas dia-a-dia do espelho (até 31). Wave 26 extraído pra closure lazy.
     *
     * @return array<int,array<string,mixed>>
     */
    public function buildLinhasEspelho(int $businessId, int $colaboradorId, int $ano, int $mesNum): array
    {
        $apuracoes = ApuracaoDia::where('business_id', $businessId)
            ->where('colaborador_config_id', $colaboradorId)
            ->whereYear('data', $ano)
            ->whereMonth('data', $mesNum)
            ->orderBy('data')
            ->get();

        $marcacoes = Marcacao::where('business_id', $businessId)
            ->where('colaborador_config_id', $colaboradorId)
            ->whereYear('momento', $ano)
            ->whereMonth('momento', $mesNum)
            ->whereNotIn('origem', [Marcacao::ORIGEM_ANULACAO])
            // A batida anulada também sai — mesma escolha do `ApuracaoService` e do
            // `PresencaDoDiaService` (UC-ESPSH-03).
            ->whereNotIn('id', Marcacao::idsAnuladas($businessId))
            ->orderBy('momento')
            ->get();

        $marcacoesPorDia = $marcacoes->groupBy(fn ($m) => $m->momento->toDateString());
        // US-PONTO-012 — 6º achado, e o mais caro da tela: `ApuracaoDia::$casts` tem
        // `'data' => 'date'`, então `$a->data` é Carbon e `(string) $carbon` produz
        // "2019-03-11 00:00:00" (Carbon::__toString usa Y-m-d H:i:s). O lookup abaixo
        // usa `$cursor->toDateString()` → "2019-03-11". As chaves NUNCA casavam, então
        // `$a` era null em TODA linha: `trabalhado`, `atraso`, `falta`, `he` e
        // `divergencia` saíam zerados no mês inteiro — a apuração era invisível na
        // tabela dia-a-dia, que é o coração do espelho.
        //
        // A linha logo acima já fazia certo para marcações (`->toDateString()`); só
        // esta divergia. Isso é o que fazia o UC-ESPSH-01 seguir vermelho mesmo
        // depois de corrigir o `tem_divergencia` dos totais: eram DOIS defeitos
        // empilhados no mesmo caso, e o de cima escondia o de baixo.
        $apuracoesPorData = $apuracoes->keyBy(fn ($a) => optional($a->data)->toDateString());

        $inicio = Carbon::createFromDate($ano, $mesNum, 1)->startOfMonth();
        $fim = $inicio->copy()->endOfMonth();
        $cursor = $inicio->copy();
        $linhas = [];

        while ($cursor <= $fim) {
            $dataStr = $cursor->toDateString();
            $a = $apuracoesPorData[$dataStr] ?? null;
            $mgs = $marcacoesPorDia[$dataStr] ?? collect();

            $linhas[] = [
                'data'      => $dataStr,
                'dow'       => $cursor->locale('pt_BR')->isoFormat('ddd'),
                'dia'       => $cursor->day,
                'is_weekend'=> $cursor->isWeekend(),
                'trabalhado'=> $a ? (int) $a->realizada_trabalhada_minutos : 0,
                'atraso'    => $a ? (int) $a->atraso_minutos : 0,
                'falta'     => $a ? (int) $a->falta_minutos : 0,
                'he'        => $a ? ((int) $a->he_diurna_minutos + (int) $a->he_noturna_minutos) : 0,
                // US-PONTO-012 (SDD §9 D-1): idem — `tem_divergencia` não existe, então
                // o realce da linha era `false` sempre. Fonte da verdade: `estado`.
                'divergencia' => $a ? $a->estado === ApuracaoDia::ESTADO_DIVERGENCIA : false,
                // Colunas da apuracao diaria do contrato (espelho-apuracao-diaria).
                // Sao as do Blade legado, campo a campo — paridade, nao redesenho:
                // prevista_carga_minutos, banco_horas_credito/debito, estado.
                'previsto'   => $a ? (int) $a->prevista_carga_minutos : 0,
                'bh_credito' => $a ? (int) $a->banco_horas_credito_minutos : 0,
                'bh_debito'  => $a ? (int) $a->banco_horas_debito_minutos : 0,
                // Sem apuracao no dia nao ha estado: string vazia deixa a tela
                // decidir o rotulo (folga/–), em vez de inventar PENDENTE aqui.
                'estado'     => $a ? (string) $a->estado : '',
                'marcacoes' => $mgs->map(fn ($m) => [
                    'hora'   => $m->momento->format('H:i'),
                    'tipo'   => $m->tipo,
                    'origem' => $m->origem,
                ])->values()->toArray(),
            ];
            $cursor->addDay();
        }

        return $linhas;
    }

    public function imprimir(Request $request, $colaboradorId)
    {
        $businessId = session('business.id') ?: $request->user()->business_id;
        $mes = $request->input('mes', now()->format('Y-m'));

        $colaborador = Colaborador::where('business_id', $businessId)
            ->with(['user', 'escalaAtual'])
            ->findOrFail($colaboradorId);

        $pdf = $this->reports->espelhoPdf($colaborador, $mes);
        $nome = $this->reports->espelhoPdfNome($colaborador, $mes);

        // stream() abre inline no browser; download() força save
        return $pdf->stream($nome);
    }
}
