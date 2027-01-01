<?php

namespace Modules\Ponto\Http\Controllers;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ponto\Entities\ApuracaoDia;
use Modules\Ponto\Entities\Colaborador;
use Modules\Ponto\Entities\Escala;
use Modules\Ponto\Entities\EscalaTurno;
use Modules\Ponto\Entities\Intercorrencia;
use Modules\Ponto\Entities\Marcacao;
use Modules\Ponto\Services\ParametrosDaEmpresa;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $businessId = session('business.id') ?: $request->user()->business_id;
        $hoje = now()->toDateString();

        // Wave 25 D6.a Inertia::defer DEFAULT — todas props com aggregate/joinada/sum
        // viram closures lazy (RUNBOOK-inertia-defer-pattern.md). Eager apenas
        // `server_time` (~0ms — string trivial). Pattern valida 300ms → 50ms (-83%)
        // em switch dashboard. Frontend wrap com `<Deferred data="..." fallback={skeleton}>`.
        return Inertia::render('Ponto/Dashboard/Index', [
            'kpis'              => Inertia::defer(fn () => $this->buildKpis($businessId, $hoje)),
            'aprovacoes'        => Inertia::defer(fn () => $this->buildAprovacoes($businessId)),
            'atividade_recente' => Inertia::defer(fn () => $this->buildAtividadeRecente($businessId, $hoje)),
            'serie_7dias'       => Inertia::defer(fn () => $this->buildSerie7dias($businessId, $hoje)),
            'presenca_agora'    => Inertia::defer(fn () => $this->calcularPresenca($businessId, $hoje)),
            'alertas'           => Inertia::defer(fn () => $this->coletarAlertas($businessId, $hoje)),
            'server_time'       => now()->format('H:i'),

            // EAGER de propósito: são 2 leituras de config (zero query), e o
            // RUNBOOK-inertia-defer-pattern lista "config static" entre as exceções
            // que NÃO se defere. Também não entra no `only` do polling de 30s —
            // config não muda a cada meio minuto, e a lista do polling é travada
            // pelo UC-PAINEL-05 contra o charter §Automation hooks.
            'config_clt'        => [
                // O KPI "Atrasos hoje" filtra por `atraso_minutos > tolerancia_maxima_diaria`.
                // A legenda tem de citar ESSA chave, não a `tolerancia_minutos_por_marcacao`
                // (5 min, por marcação) que o protótipo usa no rótulo — senão o texto
                // descreve um número que não é o que a contagem aplicou.
                'tolerancia_diaria_minutos' => (int) app(ParametrosDaEmpresa::class)->valor($businessId, 'clt.tolerancia_maxima_diaria_minutos', 10),
                'limite_he_diaria_horas'    => (int) app(ParametrosDaEmpresa::class)->valor($businessId, 'clt.limite_he_diaria_horas', 2),
            ],
        ]);
    }

    /**
     * KPIs cards — queries aggregate (count/sum). Wave 25 extraído pra closure
     * `Inertia::defer` (RUNBOOK-inertia-defer-pattern.md).
     *
     * O tipo deixou de ser `array<string,int>` quando `ultima_marcacao` entrou: ela é
     * `?string` (H:i, ou null se ainda não houve marcação hoje). Alargar o docblock é o
     * conserto — o contrário seria fingir que o retorno é homogêneo pra calar o analisador.
     *
     * @return array<string,int|string|null>
     */
    private function buildKpis(int $businessId, string $hoje): array
    {
        // Competência = mês corrente DESTE ano, derivada do mesmo `$hoje` (fuso da
        // aplicação) dos KPIs do dia. Até 2026-12-31 era `whereMonth` sem ano: somava o
        // mesmo mês dos anos anteriores. Faixa em vez de YEAR()/MONTH() para usar o
        // índice (business_id, data, estado). UC-PAINEL-09.
        $competencia = [
            Carbon::parse($hoje)->startOfMonth()->toDateString(),
            Carbon::parse($hoje)->endOfMonth()->toDateString(),
        ];

        return [
            'colaboradores_ativos' => Colaborador::where('business_id', $businessId)
                ->noPonto()
                ->count(),
            'presentes_agora' => Marcacao::where('business_id', $businessId)
                ->whereDate('momento', $hoje)
                ->where('tipo', Marcacao::TIPO_ENTRADA)
                ->distinct('colaborador_config_id')
                ->count('colaborador_config_id'),
            'atrasos_hoje' => ApuracaoDia::where('business_id', $businessId)
                ->where('data', $hoje)
                ->where('atraso_minutos', '>', (int) app(ParametrosDaEmpresa::class)->valor($businessId, 'clt.tolerancia_maxima_diaria_minutos', 10))
                ->count(),
            'faltas_hoje' => ApuracaoDia::where('business_id', $businessId)
                ->where('data', $hoje)
                ->where('falta_minutos', '>', 0)
                ->count(),
            'he_mes_minutos' => (int) ApuracaoDia::where('business_id', $businessId)
                ->whereBetween('data', $competencia)
                ->sum(\DB::raw('he_diurna_minutos + he_noturna_minutos')),
            'aprovacoes_pendentes' => Intercorrencia::where('business_id', $businessId)
                ->pendentes()
                ->count(),
            // Legenda do KPI "Aprovações pendentes" no protótipo: "N urgentes" /
            // "nada urgente". Sem este número a legenda teria de ser inventada.
            'aprovacoes_urgentes' => Intercorrencia::where('business_id', $businessId)
                ->pendentes()
                ->where('prioridade', 'URGENTE')
                ->count(),
            // Legenda do KPI "Presentes agora": o protótipo mostra a hora da última
            // marcação do dia. É `max(momento)`, não `now()` — quem olha quer saber
            // há quanto tempo o painel tem dado novo, não que horas são.
            'ultima_marcacao' => $this->horaUltimaMarcacao($businessId, $hoje),
            // Dias em DIVERGENCIA na competencia — alimenta a nota "o que trava o
            // fechamento" (contrato ponto-painel, secao painel-nota-fechamento).
            // Dia divergente impede a apuracao de consolidar e faz o AFD sair com a
            // jornada errada, entao o painel avisa antes de o mes fechar.
            // Mesma janela de competencia do he_mes_minutos, de proposito.
            'divergencias_mes' => ApuracaoDia::where('business_id', $businessId)
                ->whereBetween('data', $competencia)
                ->where('estado', ApuracaoDia::ESTADO_DIVERGENCIA)
                ->count(),
        ];
    }

    /**
     * Hora (H:i) da última marcação registrada hoje neste empregador, ou null.
     *
     * UMA query (`max`), não duas: a 1ª redação chamava o `max()` no teste do
     * ternário E de novo pra formatar, dobrando o custo dentro do ciclo de 30s.
     */
    private function horaUltimaMarcacao(int $businessId, string $hoje): ?string
    {
        $momento = Marcacao::where('business_id', $businessId)
            ->whereDate('momento', $hoje)
            ->max('momento');

        return $momento ? Carbon::parse($momento)->format('H:i') : null;
    }

    /**
     * Série de 7 dias — query groupBy + iteração diária. Wave 25 extraído pra
     * closure `Inertia::defer`.
     *
     * @return array<int,array<string,mixed>>
     */
    private function buildSerie7dias(int $businessId, string $hoje): array
    {
        $inicioSerie = Carbon::today()->subDays(6);
        $raw = ApuracaoDia::where('business_id', $businessId)
            ->whereBetween('data', [$inicioSerie->toDateString(), $hoje])
            ->selectRaw('data, SUM(realizada_trabalhada_minutos) as trabalhado, SUM(he_diurna_minutos + he_noturna_minutos) as he')
            ->groupBy('data')
            ->orderBy('data')
            ->get()
            // US-PONTO-012 — MESMA classe do 6º achado (EspelhoController): `ApuracaoDia`
            // tem cast `'data' => 'date'`, então `$r->data` é Carbon mesmo vindo de
            // `selectRaw`, e `(string) $carbon` produz "2026-08-03 00:00:00". O lookup
            // abaixo usa `$d->toDateString()` → "2026-08-03". As chaves nunca casavam,
            // `$row` era sempre null, e a série de 7 dias do Dashboard mostrava ZERO em
            // todos os dias — inclusive com jornada apurada no banco.
            ->keyBy(fn ($r) => optional($r->data)->toDateString());

        $serie7d = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $inicioSerie->copy()->addDays($i);
            $key = $d->toDateString();
            $row = $raw[$key] ?? null;
            $serie7d[] = [
                'data'       => $d->toDateString(),
                'label'      => $d->isoFormat('ddd D'),
                'trabalhado' => $row ? (int) $row->trabalhado : 0,
                'he'         => $row ? (int) $row->he : 0,
            ];
        }
        return $serie7d;
    }

    /**
     * Top 5 aprovações pendentes — eager `colaborador.user`. Wave 25 extraído.
     *
     * @return \Illuminate\Support\Collection<int,array<string,mixed>>
     */
    private function buildAprovacoes(int $businessId): \Illuminate\Support\Collection
    {
        return Intercorrencia::where('business_id', $businessId)
            ->pendentes()
            ->with(['colaborador.user'])
            ->orderByDesc('prioridade')
            ->orderByDesc('created_at')
            ->limit(5)
            ->get()
            ->map(fn ($i) => [
                'id'             => $i->id,
                'tipo'           => $i->tipo,
                'prioridade'     => $i->prioridade,
                // US-PONTO-012 — 5ª instância do padrão (SDD §9 D-1/D-8), achada ao
                // re-rodar o detector como controle depois de corrigir as outras 4.
                // `data_inicio`/`data_fim` não existem em `ponto_intercorrencias`: a
                // coluna é `data` (a intercorrência é de UM dia; o recorte por hora vem
                // de `intervalo_inicio`/`intervalo_fim`). O `?->` mascarava igual ao
                // `?? 0` do D-8 — `null?->format()` devolve null sem erro, então o
                // Dashboard mostrava a data em branco em toda intercorrência recente.
                'data_inicio'    => optional($i->data)->format('Y-m-d'),
                // Mantida no payload porque o `Dashboard/Index.tsx:42` a tipa, mas fica
                // explicitamente null: a entidade NÃO tem data-fim, e inventar uma
                // (repetir `data`, somar intervalo) seria criar semântica que o domínio
                // não define. Remover a chave é decisão de front, não deste fix.
                'data_fim'       => null,
                // O recorte de HORA da intercorrência — é isto que o protótipo mostra
                // na coluna "Data / intervalo", e o que faltava pra dizer se o pedido
                // é do dia inteiro ou de uma janela. `dia_todo` decide qual dos dois
                // a tela escreve; sem ele o front teria de adivinhar por `null`.
                'dia_todo'         => (bool) $i->dia_todo,
                'intervalo_inicio' => $i->intervalo_inicio,
                'intervalo_fim'    => $i->intervalo_fim,
                'justificativa'  => $i->justificativa,
                'estado'         => $i->estado,
                'created_at'     => $i->created_at?->diffForHumans(),
                'colaborador'    => [
                    'id'   => optional($i->colaborador)->id,
                    'nome' => optional(optional($i->colaborador)->user)->first_name ?? '—',
                    'matricula' => optional($i->colaborador)->matricula,
                ],
            ]);
    }

    /**
     * Marcações criadas hoje (20 últimas) — eager `colaborador.user` + `rep`.
     * Wave 25 extraído pra closure `Inertia::defer`.
     *
     * @return \Illuminate\Support\Collection<int,array<string,mixed>>
     */
    private function buildAtividadeRecente(int $businessId, string $hoje): \Illuminate\Support\Collection
    {
        return Marcacao::where('business_id', $businessId)
            ->with(['colaborador.user', 'rep'])
            ->whereDate('created_at', $hoje)
            ->orderByDesc('created_at')
            ->limit(20)
            ->get()
            ->map(fn ($m) => [
                'id'         => $m->id,
                // NSR — Número Sequencial de Registro por REP (Portaria MTP 671/2021).
                // É o identificador legal da marcação: é por ele que o fiscal amarra a
                // linha do AFD ao evento. O protótipo o mostra no feed; o payload não
                // o expunha, então a tela não tinha como.
                'nsr'        => $m->nsr,
                'tipo'       => $m->tipo,
                'momento'    => $m->momento?->format('H:i'),
                'momento_completo' => $m->momento?->format('Y-m-d H:i:s'),
                'origem'     => $m->origem,
                'tempo'      => $m->created_at?->diffForHumans(['short' => true]),
                'colaborador'=> [
                    'id'   => optional($m->colaborador)->id,
                    'nome' => optional(optional($m->colaborador)->user)->first_name ?? '—',
                    'matricula' => optional($m->colaborador)->matricula,
                ],
                'rep'        => [
                    'identificador' => optional($m->rep)->identificador,
                    'tipo'          => optional($m->rep)->tipo,
                ],
            ]);
    }

    /**
     * Status ao vivo por colaborador: presente / atrasado / ausente / saiu.
     * Baseado nas marcações do dia + escala esperada.
     *
     * ⚖️ "Atrasado" aqui usa a MESMA referência que a apuração (RN-001, Art. 58 §1º CLT,
     * `ApuracaoService::aplicarRegraTolerancia`): o horário previsto é o `hora_entrada` do
     * turno da `escalaAtual` do colaborador para o `dia_semana` de hoje — nunca um horário
     * fixo. Até 2026-08-27 esta função decidia por `now() > '08:15'` hardcoded, o que
     * (a) ignorava a escala — num turno que começa às 13h todo mundo virava "atrasado" às
     * 08:16 — e (b) contradizia o KPI "Atrasos hoje" na mesma tela, que sempre leu
     * `ApuracaoDia.atraso_minutos`.
     *
     * A janela é `hora_entrada + tolerancia_maxima_diaria_minutos` (10). Decisão [W]
     * 2026-08-27, tomada porque a fonte era silente: nem SDD §6, nem SPEC, nem o contrato
     * `ponto-painel` declaram a faixa de presença — a RN-001 só sabe medir DEPOIS que a
     * pessoa bate o ponto, e aqui o veredito é ao vivo, antes de existir marcação. Entre as
     * duas chaves da Art. 58 §1º, vale a de 10 min, que é a mesma que o KPI vizinho filtra
     * (e a que a legenda dele já cita) — assim faixa e KPI concordam no limiar.
     *
     * Sem turno previsto hoje (colaborador sem escala, folga, ou turno que ainda não
     * começou) o status é `ausente`, nunca `atrasado`: sem jornada prevista a apuração não
     * gera atraso nem falta, então a faixa não pode afirmar o que o domínio não afirma.
     * Também decisão [W] 2026-08-27.
     *
     * ⚠️ Não toca valor: esta função não lê nem grava `atraso_minutos`, `falta_minutos` ou
     * qualquer minuto apurado — devolve uma string de status para a faixa. A apuração
     * (`ApuracaoService`) segue sendo a única dona do número.
     */
    private function calcularPresenca(int $businessId, string $hoje): array
    {
        // `escalaAtual.turnos` entra no eager-load pra não pagar N+1 dentro do map: são
        // +2 queries fixas (escalas + turnos) para até 50 colaboradores, e este payload
        // recarrega a cada 30s pelo polling do charter §Automation hooks.
        $colaboradores = Colaborador::where('business_id', $businessId)
            ->where('controla_ponto', true)
            ->whereNull('desligamento')
            ->with(['user', 'escalaAtual.turnos'])
            ->orderBy('id')
            ->limit(50)
            ->get();

        if ($colaboradores->isEmpty()) {
            return [];
        }

        $marcacoesHoje = Marcacao::where('business_id', $businessId)
            ->whereDate('momento', $hoje)
            ->whereIn('colaborador_config_id', $colaboradores->pluck('id'))
            ->orderBy('momento')
            ->get()
            ->groupBy('colaborador_config_id');

        // Referências do veredito ao vivo, calculadas UMA vez fora do map.
        // `dia_semana` é o `Carbon::dayOfWeek` (dom=0..sáb=6) — mesma convenção que
        // `ApuracaoService::carregarHorariosPrevistos` usa pra achar o turno do dia.
        $agora      = now();
        $diaSemana  = $agora->dayOfWeek;
        $tolerancia = (int) app(ParametrosDaEmpresa::class)->valor($businessId, 'clt.tolerancia_maxima_diaria_minutos', 10);

        return $colaboradores->map(function (Colaborador $c) use ($marcacoesHoje, $hoje, $agora, $diaSemana, $tolerancia) {
            $marcs = $marcacoesHoje->get($c->id, collect());
            $entrada = $marcs->firstWhere('tipo', Marcacao::TIPO_ENTRADA);
            $saida   = $marcs->where('tipo', Marcacao::TIPO_SAIDA)->last();
            $ultima  = $marcs->last();

            // Horário previsto de entrada HOJE — o mesmo que a apuração usaria (RN-001).
            // Null quando não há escala, ou quando a escala não tem turno pro dia (folga).
            //
            // As duas variáveis são anotadas de propósito: `escalaAtual()` devolve
            // `BelongsTo` sem generic, então o Larastan resolve a ponta como `Model`
            // cru e acusa `Access to an undefined property Model::$turnos`. Anotar o
            // tipo é o conserto; alargar o baseline seria esconder a falta de generic.
            /** @var Escala|null $escala */
            $escala = $c->escalaAtual;

            /** @var EscalaTurno|null $turno */
            $turno = $escala?->turnos->firstWhere('dia_semana', $diaSemana);

            $previstaEntrada = $turno?->hora_entrada;

            // Status:
            // - saiu: tem saída e essa saída é a última marcação
            // - presente: tem entrada e a última não é saída (pode ser entrada após intervalo)
            // - atrasado: tinha turno hoje, já passou de `hora_entrada` + tolerância, e não entrou
            // - ausente: o resto — inclusive quem não tem turno previsto hoje
            $status = 'ausente';
            if ($saida && $ultima && $ultima->id === $saida->id) {
                $status = 'saiu';
            } elseif ($entrada) {
                $status = 'presente';
            } elseif ($previstaEntrada !== null) {
                $limite = Carbon::parse($hoje . ' ' . $previstaEntrada)->addMinutes($tolerancia);
                if ($agora->greaterThan($limite)) {
                    $status = 'atrasado';
                }
            }

            $nome = optional($c->user)->first_name ?? 'Colab';
            $sobrenome = optional($c->user)->last_name ?? '';
            $iniciais = strtoupper(mb_substr($nome, 0, 1) . mb_substr($sobrenome, 0, 1));

            return [
                'id'        => $c->id,
                'nome'      => trim($nome . ' ' . $sobrenome),
                'matricula' => $c->matricula,
                'iniciais'  => $iniciais ?: '?',
                'status'    => $status,
                'entrada'   => $entrada?->momento?->format('H:i'),
                'saida'     => $status === 'saiu' ? $saida?->momento?->format('H:i') : null,
                'ultima'    => $ultima?->momento?->format('H:i'),
                'marcacoes' => $marcs->count(),
            ];
        })->toArray();
    }

    /**
     * Lista de anomalias do dia — coisas que pedem atenção do gestor.
     */
    private function coletarAlertas(int $businessId, string $hoje): array
    {
        $alertas = [];

        // Atrasos > tolerância (hoje)
        $tolerancia = (int) app(ParametrosDaEmpresa::class)->valor($businessId, 'clt.tolerancia_maxima_diaria_minutos', 10);
        $atrasados = ApuracaoDia::where('business_id', $businessId)
            ->where('data', $hoje)
            ->where('atraso_minutos', '>', $tolerancia)
            ->with(['colaborador.user'])
            ->limit(5)
            ->get();
        foreach ($atrasados as $a) {
            $alertas[] = [
                'tipo'    => 'atraso',
                'titulo'  => "Atraso de {$a->atraso_minutos}min",
                'subtitulo' => optional(optional($a->colaborador)->user)->first_name ?? 'Colaborador',
                'acao_label' => 'Ver espelho',
                'acao_href'  => "/ponto/espelho/" . optional($a->colaborador)->id,
                'severidade' => 'warning',
            ];
        }

        // Aprovações paradas > 24h
        $paradas = Intercorrencia::where('business_id', $businessId)
            ->pendentes()
            ->where('created_at', '<', now()->subDay())
            ->with(['colaborador.user'])
            ->limit(5)
            ->get();
        foreach ($paradas as $p) {
            $alertas[] = [
                'tipo'    => 'aprovacao_parada',
                'titulo'  => "Aprovação parada há " . $p->created_at->diffForHumans(['short' => true]),
                'subtitulo' => optional(optional($p->colaborador)->user)->first_name ?? 'Colaborador',
                'acao_label' => 'Aprovar',
                'acao_href'  => "/ponto/intercorrencias/{$p->id}",
                'severidade' => 'danger',
            ];
        }

        // Faltas hoje
        $faltas = ApuracaoDia::where('business_id', $businessId)
            ->where('data', $hoje)
            ->where('falta_minutos', '>', 0)
            ->with(['colaborador.user'])
            ->limit(5)
            ->get();
        foreach ($faltas as $f) {
            $alertas[] = [
                'tipo'    => 'falta',
                'titulo'  => "Falta de {$f->falta_minutos}min",
                'subtitulo' => optional(optional($f->colaborador)->user)->first_name ?? 'Colaborador',
                'acao_label' => 'Justificar',
                'acao_href'  => "/ponto/intercorrencias/create?colaborador=" . optional($f->colaborador)->id,
                'severidade' => 'danger',
            ];
        }

        return $alertas;
    }
}
