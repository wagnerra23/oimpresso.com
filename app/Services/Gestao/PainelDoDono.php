<?php

declare(strict_types=1);

namespace App\Services\Gestao;

use App\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Ponto\Entities\Colaborador;
use Modules\Ponto\Services\FeriasService;
use Modules\Ponto\Services\JornadaDoDia;

/**
 * Painel do dono e do gestor: o que espera a pessoa, o ritmo do mês, o dinheiro e a equipe.
 *
 * Cada cartão tem a permissão dele, conferida aqui. O gestor de um setor recebe os mesmos cartões de
 * pessoas só com a equipe dele. Nada é escrito por IA: os textos do resumo saem dos números da tela.
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta.
 */
final class PainelDoDono
{
    /** chave => [nome, área] */
    public const CARTOES = [
        'espera' => ['Espera você', 'geral'], 'vendas' => ['Vendas do mês', 'vendas'], 'metas' => ['Metas', 'vendas'], 'dinheiro' => ['A receber e a pagar', 'financeiro'],
        'mudou' => ['O que mudou no mês', 'financeiro'], 'producao' => ['Serviços em aberto', 'produção'], 'equipe' => ['Equipe hoje', 'pessoas'],
    ];

    public function __construct(
        private readonly Equipe $equipe, private readonly Metas $metas, private readonly Pessoas $pessoas,
        private readonly FeriasService $ferias, private readonly FuncoesDaGestao $funcoes,
    ) {
    }

    /** Cartões que a pessoa pode ver. @return list<string> */
    public function permitidos(User $u): array
    {
        $gestor = $this->equipe->setoresDe((int) $u->business_id, (int) $u->id) !== [];

        return array_values(array_filter(array_keys(self::CARTOES), fn ($c) => match ($c) {
            'espera' => true,
            'vendas' => $u->can('dashboard.data'),
            'metas' => $this->funcoes->ligada((int) $u->business_id, 'metas'),
            'dinheiro', 'mudou' => $u->can('profit_loss_report.view'),
            'producao' => $u->can('job_sheet.view_all') || $u->can('dashboard.data'),
            'equipe' => $gestor || $u->can('user.view'),
        }));
    }

    /** Escolha guardada da pessoa, na ordem dela; sem escolha, todos os permitidos. @return list<string> */
    public function escolhidos(User $u): array
    {
        $permitidos = $this->permitidos($u);
        $g = DB::table('gestao_painel_usuario')->where('business_id', $u->business_id)->where('user_id', $u->id)->value('cartoes');

        return $g === null ? $permitidos : array_values(array_intersect((array) json_decode($g, true), $permitidos));
    }

    /** @param list<string> $cartoes */
    public function escolher(User $u, array $cartoes): void
    {
        DB::table('gestao_painel_usuario')->updateOrInsert(['business_id' => $u->business_id, 'user_id' => $u->id],
            ['cartoes' => json_encode(array_values(array_intersect($cartoes, array_keys(self::CARTOES)))), 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Sem período, o mês até hoje. Com período, vendas, "o que mudou" e metas olham para ele e comparam
     * com o período anterior do mesmo tamanho; o que espera a pessoa, o que está em aberto e a equipe
     * são sempre a situação de agora.
     *
     * @param array{0:CarbonImmutable, 1:CarbonImmutable}|null $periodo
     * @return array<string, mixed> só os cartões escolhidos e permitidos
     */
    public function montar(User $u, ?int $loja = null, ?CarbonImmutable $hoje = null, ?array $periodo = null): array
    {
        $hoje ??= CarbonImmutable::now();
        $biz = (int) $u->business_id;
        $lojas = $this->lojas($u, $loja);

        return collect($this->escolhidos($u))->mapWithKeys(fn ($c) => [$c => match ($c) {
            'espera' => $this->espera($u, $hoje),
            'vendas' => $periodo ? $this->vendasEntre($biz, $periodo[0], $periodo[1], $lojas) : $this->vendas($biz, $hoje, $lojas),
            'metas' => $this->metas->doMes($u, $periodo[1] ?? $hoje, $hoje),
            'dinheiro' => $this->dinheiro($biz, $hoje, $lojas),
            'mudou' => $periodo ? $this->oQueMudouEntre($biz, $periodo[0], $periodo[1], $lojas) : $this->oQueMudou($biz, $hoje, $lojas),
            'producao' => $this->producao($biz, $hoje, $lojas),
            'equipe' => $this->equipeHoje($u, $hoje),
            default => null,
        }])->all();
    }

    // ---- cartões --------------------------------------------------------------------------------

    /** @return list<array{o_que:string, quantos:int, desde:?string, onde:string}> */
    public function espera(User $u, CarbonImmutable $hoje): array
    {
        $biz = (int) $u->business_id;
        $equipe = $this->equipe->setoresDe($biz, (int) $u->id) ? array_values(array_diff($this->equipe->visiveis($u) ?? [], [(int) $u->id])) : [];
        $itens = [];
        $junta = function (string $oQue, $q, string $data, string $onde) use (&$itens) {
            $r = $q->selectRaw("COUNT(*) as n, MIN({$data}) as desde")->first();
            if ($r && $r->n) {
                $itens[] = ['o_que' => $oQue, 'quantos' => (int) $r->n, 'desde' => $r->desde ? substr((string) $r->desde, 0, 10) : null, 'onde' => $onde];
            }
        };

        if ($u->can('essentials.approve_leave') || $equipe !== []) {
            $junta('Pedidos de férias e licença', DB::table('essentials_leaves')->where('business_id', $biz)->where('status', 'pending')->where('user_id', '!=', $u->id)
                ->when(! $u->can('essentials.approve_leave'), fn ($q) => $q->whereIn('user_id', $equipe)), 'created_at', $u->can('essentials.approve_leave') ? '/hrm/leave?status=pending' : '/gestao/pessoas?aba=pedidos');
        }
        if ($u->can('ponto.aprovacoes.manage') || $equipe !== []) {
            $junta('Ajustes de ponto', DB::table('ponto_intercorrencias as i')->join('ponto_colaborador_config as c', 'c.id', '=', 'i.colaborador_config_id')->where('i.business_id', $biz)->where('c.business_id', $biz)
                ->where('i.estado', 'PENDENTE')->whereNull('i.deleted_at')->where('c.user_id', '!=', $u->id)
                ->when(! $u->can('ponto.aprovacoes.manage'), fn ($q) => $q->whereIn('c.user_id', $equipe)), 'i.created_at', $u->can('ponto.aprovacoes.manage') ? '/ponto/aprovacoes' : '/gestao/pessoas?aba=pedidos');
        }
        $reembolsos = $this->pessoas->esperando($u);
        if ($reembolsos->isNotEmpty()) {
            $itens[] = ['o_que' => 'Reembolsos e adiantamentos', 'quantos' => $reembolsos->count(), 'desde' => substr((string) $reembolsos->min('created_at'), 0, 10), 'onde' => '/gestao/pessoas?aba=pedidos'];
        }
        $junta('Leituras para você confirmar', DB::table('gestao_pessoa_registros')->where('business_id', $biz)->whereNull('deleted_at')->where('tipo', 'leitura')->where('situacao', 'aberto')->where('user_id', $u->id), 'created_at', '/gestao/pessoas?aba=minha');
        if ($u->can('commission_agent.manage')) {
            $junta('Contestações de comissão', DB::table('gestao_comissao_ajustes')->where('business_id', $biz)->where('situacao', 'pedido')->where('user_id', '!=', $u->id), 'created_at', '/gestao/comissao');
        }
        if ($u->can('user.view') || $equipe !== []) {
            $v = $this->pessoas->vencendo($u, 30, $hoje);
            if ($v->isNotEmpty()) {
                $itens[] = ['o_que' => 'Documentos e treinamentos vencendo', 'quantos' => $v->count(), 'desde' => (string) $v->first()->vence_em, 'onde' => '/gestao/pessoas?aba=vencendo'];
            }
            $f = $this->feriasVencendo($u, $hoje);
            if ($f !== []) {
                $itens[] = ['o_que' => 'Férias perto de vencer em dobro', 'quantos' => count($f), 'desde' => null, 'onde' => '/gestao/pessoas?aba=ferias'];
            }
        }

        return $itens;
    }

    /** Vendas do mês líquidas de devolução, contra os mesmos dias do mês anterior, e a previsão pelo ritmo. */
    public function vendas(int $biz, CarbonImmutable $hoje, ?array $lojas): array
    {
        $mes = $hoje->startOfMonth();
        $anterior = $mes->subMonth();
        $agora = $this->vendido($biz, $mes, $hoje, $lojas);
        $mesmosDias = $this->vendido($biz, $anterior, $anterior->addDays(min($hoje->day, $anterior->daysInMonth) - 1), $lojas);

        return [
            'vendido' => $agora, 'mesmos_dias_antes' => $mesmosDias, 'mes_anterior' => $this->vendido($biz, $anterior, $anterior->endOfMonth(), $lojas),
            'variacao_pct' => $mesmosDias > 0 ? round(($agora / $mesmosDias - 1) * 100, 1) : null,
            'previsao' => round($agora / $hoje->day * $hoje->daysInMonth, 2), 'dia' => $hoje->day, 'dias' => $hoje->daysInMonth,
        ];
    }

    /** Vendas de um período qualquer, contra o período anterior do mesmo tamanho. */
    public function vendasEntre(int $biz, CarbonImmutable $de, CarbonImmutable $ate, ?array $lojas): array
    {
        $dias = (int) $de->startOfDay()->diffInDays($ate->startOfDay()) + 1;
        $agora = $this->vendido($biz, $de, $ate, $lojas);
        $antes = $this->vendido($biz, $de->subDays($dias), $de->subDay(), $lojas);

        return ['vendido' => $agora, 'mesmos_dias_antes' => $antes, 'mes_anterior' => null, 'variacao_pct' => $antes > 0 ? round(($agora / $antes - 1) * 100, 1) : null, 'previsao' => null, 'dia' => $dias, 'dias' => $dias];
    }

    /**
     * Em aberto agora: a venda menos o pago e o devolvido (o mesmo saldo do relatório de clientes), mais
     * a mensalidade não paga; do outro lado compras, despesas e a folha final. Mensalidade não tem loja,
     * então só entra para quem vê todas.
     */
    public function dinheiro(int $biz, CarbonImmutable $hoje, ?array $lojas): array
    {
        // Vencimento da venda: data + prazo; sem prazo, a própria data.
        $vence = "DATE(CASE WHEN t.pay_term_type = 'months' THEN DATE_ADD(t.transaction_date, INTERVAL COALESCE(t.pay_term_number, 0) MONTH) ELSE DATE_ADD(t.transaction_date, INTERVAL COALESCE(t.pay_term_number, 0) DAY) END)";
        $pagoEm = fn (string $t) => "(SELECT COALESCE(SUM(IF(p.is_return = 1, -p.amount, p.amount)), 0) FROM transaction_payments p WHERE p.transaction_id = {$t}.id)";
        $devolvido = "(SELECT COALESCE(SUM(r.final_total - {$pagoEm('r')}), 0) FROM transactions r WHERE r.business_id = t.business_id AND r.return_parent_id = t.id AND r.type IN ('sell_return', 'purchase_return') AND r.status = 'final')";
        $aberto = fn (array $tipos) => DB::query()->fromSub(
            DB::table('transactions as t')->where('t.business_id', $biz)->whereIn('t.type', $tipos)->whereIn('t.status', ['final', 'received'])->whereIn('t.payment_status', ['due', 'partial'])
                ->whereRaw(\App\Transaction::sqlSemBonificacao('t.sub_type')) // presente não é dívida do cliente
                ->when($lojas !== null, fn ($q) => $q->whereIn('t.location_id', $lojas))
                ->selectRaw("{$vence} as vence, GREATEST(0, t.final_total - {$pagoEm('t')} - {$devolvido}) as falta"), 'x')
            ->selectRaw('COALESCE(SUM(falta), 0) as total, COALESCE(SUM(IF(vence < ?, falta, 0)), 0) as atrasado', [$hoje->toDateString()])->first();
        $receber = $aberto(['sell']);
        $pagar = $aberto(['purchase', 'expense', 'payroll']);
        $mensal = $lojas !== null ? null : DB::table('rb_invoices')->where('business_id', $biz)->whereNull('deleted_at')->whereIn('status', ['open', 'overdue'])
            ->selectRaw('COALESCE(SUM(valor), 0) as total, COALESCE(SUM(IF(vencimento < ?, valor, 0)), 0) as atrasado', [$hoje->toDateString()])->first();

        return ['receber' => round((float) $receber->total + (float) ($mensal->total ?? 0), 2), 'receber_atrasado' => round((float) $receber->atrasado + (float) ($mensal->atrasado ?? 0), 2), 'mensalidade' => round((float) ($mensal->total ?? 0), 2), 'pagar' => round((float) $pagar->total, 2), 'pagar_atrasado' => round((float) $pagar->atrasado, 2)];
    }

    /**
     * Por que o mês está diferente do anterior: as maiores variações de despesa por categoria e de venda
     * por cliente, cada uma com os lançamentos que a formam.
     */
    public function oQueMudou(int $biz, CarbonImmutable $hoje, ?array $lojas, bool $mesInteiro = false): array
    {
        $mes = $hoje->startOfMonth();
        $antes = $mes->subMonth();

        return $this->variacoes($biz, $lojas, [$mes, $mesInteiro ? $mes->endOfMonth() : $hoje],
            [$antes, $mesInteiro ? $antes->endOfMonth() : $antes->addDays(min($hoje->day, $antes->daysInMonth) - 1)]);
    }

    /** O mesmo para um período qualquer, contra o anterior do mesmo tamanho. */
    public function oQueMudouEntre(int $biz, CarbonImmutable $de, CarbonImmutable $ate, ?array $lojas): array
    {
        $dias = (int) $de->startOfDay()->diffInDays($ate->startOfDay()) + 1;

        return $this->variacoes($biz, $lojas, [$de, $ate], [$de->subDays($dias), $de->subDay()]);
    }

    /**
     * @param array{0:CarbonImmutable, 1:CarbonImmutable} $agoraEntre
     * @param array{0:CarbonImmutable, 1:CarbonImmutable} $antesEntre
     */
    private function variacoes(int $biz, ?array $lojas, array $agoraEntre, array $antesEntre): array
    {
        $soma = fn (string $tipo, CarbonImmutable $de, CarbonImmutable $ate) => DB::table('transactions as t')
            ->leftJoin('expense_categories as c', fn ($j) => $j->on('c.id', '=', 't.expense_category_id')->where('c.business_id', $biz))
            ->leftJoin('contacts as k', fn ($j) => $j->on('k.id', '=', 't.contact_id')->where('k.business_id', $biz))
            ->where('t.business_id', $biz)->where('t.type', $tipo)->where('t.status', 'final')->whereRaw(\App\Transaction::sqlSemBonificacao('t.sub_type'))->whereBetween('t.transaction_date', [$de->startOfDay(), $ate->endOfDay()])
            ->when($lojas !== null, fn ($q) => $q->whereIn('t.location_id', $lojas))
            ->selectRaw($tipo === 'expense' ? "COALESCE(c.name, 'Sem categoria') as nome" : "COALESCE(k.supplier_business_name, k.name, 'Sem cliente') as nome")
            ->selectRaw('t.id, COALESCE(t.invoice_no, t.ref_no) as numero, t.final_total as valor')->get()->groupBy('nome');
        $saida = [];
        foreach (['expense' => 'despesa', 'sell' => 'venda'] as $tipo => $rotulo) {
            $a = $soma($tipo, ...$agoraEntre);
            $b = $soma($tipo, ...$antesEntre);
            $a->keys()->merge($b->keys())->unique()->map(function ($nome) use ($a, $b) {
                $agora = round((float) $a->get($nome, collect())->sum('valor'), 2);
                $era = round((float) $b->get($nome, collect())->sum('valor'), 2);

                return ['nome' => $nome, 'agora' => $agora, 'antes' => $era, 'diferenca' => round($agora - $era, 2),
                    'lancamentos' => ($agora >= $era ? $a : $b)->get($nome, collect())->sortByDesc('valor')->take(3)->map(fn ($l) => ['id' => (int) $l->id, 'numero' => (string) $l->numero, 'valor' => round((float) $l->valor, 2)])->values()->all()];
            })->filter(fn ($v) => $v['diferenca'] != 0.0)->sortByDesc(fn ($v) => abs($v['diferenca']))->take(3)->each(function ($v) use (&$saida, $rotulo) {
                $saida[] = ['tipo' => $rotulo] + $v;
            });
        }

        return $saida;
    }

    /** Serviços em aberto de cada área que a empresa usa: assistência, oficina e comunicação visual. */
    public function producao(int $biz, CarbonImmutable $hoje, ?array $lojas): array
    {
        $areas = [
            'Assistência' => ['repair_job_sheets', fn () => DB::table('repair_job_sheets as j')->leftJoin('repair_statuses as s', 's.id', '=', 'j.status_id')->where('j.business_id', $biz)->where(fn ($q) => $q->whereNull('s.id')->orWhere('s.is_completed_status', 0))
                ->when($lojas !== null, fn ($q) => $q->whereIn('j.location_id', $lojas)), 'j.delivery_date'],
            // A loja da OS da oficina e da comunicação visual é a da venda dela; sem venda, só quem vê todas as lojas.
            'Oficina' => ['service_orders', fn () => DB::table('service_orders as o')->leftJoin('transactions as t', fn ($j) => $j->on('t.id', '=', 'o.transaction_id')->where('t.business_id', $biz))->where('o.business_id', $biz)->whereNull('o.deleted_at')
                ->whereNotIn('o.status', ['orcamento', 'concluida', 'entregue', 'cancelada'])->when($lojas !== null, fn ($q) => $q->whereIn('t.location_id', $lojas)), 'o.expected_completion'],
            'Comunicação visual' => ['cv_ordens_producao', fn () => DB::table('cv_ordens_producao as o')->leftJoin('transactions as t', fn ($j) => $j->on('t.id', '=', 'o.transaction_id')->where('t.business_id', $biz))->where('o.business_id', $biz)->whereNull('o.deleted_at')
                ->whereNull('o.completed_at')->when($lojas !== null, fn ($q) => $q->whereIn('t.location_id', $lojas)), 'o.prazo_prometido'],
        ];
        $r = collect($areas)->filter(fn ($a) => Schema::hasTable($a[0]))->map(function ($a, $nome) use ($hoje) {
            $l = $a[1]()->selectRaw("COUNT(*) as abertos, COALESCE(SUM({$a[2]} IS NOT NULL AND DATE({$a[2]}) < ?), 0) as atrasados", [$hoje->toDateString()])->first();

            return ['area' => $nome, 'abertos' => (int) $l->abertos, 'atrasados' => (int) $l->atrasados];
        })->filter(fn ($a) => $a['abertos'] > 0)->values();

        return ['abertos' => (int) $r->sum('abertos'), 'atrasados' => (int) $r->sum('atrasados'), 'por_area' => $r->all()];
    }

    /** Quem está fora hoje e nos próximos 7 dias, quem não bateu o ponto e marcação que parece faltar. */
    public function equipeHoje(User $u, CarbonImmutable $hoje): array
    {
        $biz = (int) $u->business_id;
        $pessoas = $this->pessoas->lista($u, $hoje);
        $ids = $pessoas->pluck('id')->all();
        $fora = DB::table('essentials_leaves as l')->join('essentials_leave_types as t', 't.id', '=', 'l.essentials_leave_type_id')->join('users as p', 'p.id', '=', 'l.user_id')
            ->where('l.business_id', $biz)->where('l.status', 'approved')->whereIn('l.user_id', $ids)->whereDate('l.start_date', '<=', $hoje->addDays(7)->toDateString())->whereDate('l.end_date', '>=', $hoje->toDateString())
            ->orderBy('l.start_date')->get(['l.user_id', 'p.first_name as pessoa', 't.ferias_clt', 'l.start_date', 'l.end_date'])
            // O motivo da licença não aparece: só férias ou licença.
            ->map(fn ($l) => ['user_id' => (int) $l->user_id, 'pessoa' => $l->pessoa, 'tipo' => $l->ferias_clt ? 'férias' : 'licença', 'de' => substr($l->start_date, 0, 10), 'ate' => substr($l->end_date, 0, 10), 'hoje' => substr($l->start_date, 0, 10) <= $hoje->toDateString()]);

        return [
            'pessoas' => $pessoas->count(), 'fora_hoje' => $fora->where('hoje', true)->unique('user_id')->count(), 'fora' => $fora->values()->all(),
            'aniversarios' => $pessoas->where('faz_anos_no_mes', true)->map(fn ($p) => ['nome' => $p['nome'], 'dia' => substr((string) $p['aniversario'], 3)])->sortBy('dia')->values()->all(),
            'marcacao_faltando' => $this->marcacaoFaltando($biz, $ids, $hoje),
        ];
    }

    /**
     * Dia com número ímpar de marcações: compara com os horários de costume da pessoa e diz qual parece
     * faltar, com a justificativa pronta. Só sugere: quem pede é a pessoa e quem aprova é o gestor.
     *
     * @param list<int> $ids
     * @return list<array<string, mixed>>
     */
    public function marcacaoFaltando(int $biz, array $ids, CarbonImmutable $hoje, int $dias = 7): array
    {
        $colabs = DB::table('ponto_colaborador_config as c')->join('users as u', 'u.id', '=', 'c.user_id')->where('c.business_id', $biz)->whereNull('c.deleted_at')->whereIn('c.user_id', $ids ?: [0])
            ->get(['c.id', 'c.user_id', 'c.escala_atual_id', 'u.first_name as pessoa'])->keyBy('id');
        // Pelo dia da jornada, e não do calendário: o turno da noite termina no dia seguinte e está completo.
        $marcas = array_map(fn ($d) => collect($d), app(JornadaDoDia::class)->porPessoaEDia($biz, $colabs->map(fn ($c) => $c->escala_atual_id ? (int) $c->escala_atual_id : null)->all(), $hoje->subDays(60), $hoje->subDay()));
        $minuto = fn (string $dia) => fn ($m) => (int) CarbonImmutable::parse($dia)->diffInMinutes($m->momento->startOfMinute());
        $pedidos = DB::table('ponto_intercorrencias')->where('business_id', $biz)->whereNull('deleted_at')->whereIn('estado', ['PENDENTE', 'APROVADA', 'APLICADA'])->where('data', '>=', $hoje->subDays($dias)->toDateString())
            ->get(['colaborador_config_id', 'data'])->map(fn ($i) => $i->colaborador_config_id . '|' . substr((string) $i->data, 0, 10))->flip();
        $nomes = ['a entrada', 'a saída para o intervalo', 'a volta do intervalo', 'a saída'];
        $saida = [];
        foreach ($marcas as $colab => $porDia) {
            // Costume: mediana de cada marcação nos dias completos com o número mais comum de marcações.
            $completos = $porDia->filter(fn ($ms) => $ms->count() % 2 === 0);
            $comum = $completos->countBy(fn ($ms) => $ms->count())->sortDesc()->keys()->first();
            $costume = $comum ? array_map(fn ($i) => (int) $completos->filter(fn ($ms) => $ms->count() === $comum)->map(fn ($ms, $d) => $minuto($d)($ms->values()[$i]))->median(), range(0, $comum - 1)) : [];
            foreach ($porDia as $dia => $ms) {
                // Turno que começou ontem à noite e ainda está em andamento não falta nada.
                $emAndamento = $dia === $hoje->subDay()->toDateString() && $ms->first()->momento->gt($hoje->subHours(14));
                if ($ms->count() % 2 === 0 || $emAndamento || $dia < $hoje->subDays($dias)->toDateString() || $pedidos->has("{$colab}|{$dia}")) {
                    continue;
                }
                $feitas = $ms->map($minuto($dia))->all();
                $falta = null;
                if (count($costume) === $ms->count() + 1) {
                    // O horário de costume que está mais longe de qualquer marcação do dia.
                    $longe = array_map(fn ($c) => min(array_map(fn ($f) => abs($f - $c), $feitas)), $costume);
                    $falta = array_search(max($longe), $longe, true);
                }
                $hora = $falta === null ? null : sprintf('%02d:%02d', intdiv($costume[$falta], 60) % 24, $costume[$falta] % 60);
                $qual = $falta === null ? null : (count($costume) === 2 ? [$nomes[0], $nomes[3]][$falta] : ($nomes[$falta] ?? 'uma marcação'));
                $saida[] = ['user_id' => (int) $colabs[$colab]->user_id, 'pessoa' => $colabs[$colab]->pessoa, 'dia' => $dia, 'marcacoes' => $ms->count(), 'falta' => $qual, 'hora' => $hora,
                    'justificativa' => $qual ? "Esqueci de marcar {$qual}. Meu horário de costume é {$hora}." : null];
            }
        }

        return $saida;
    }

    /** @return list<array{user_id:int, vence:string, dias:?int}> */
    public function feriasVencendo(User $u, CarbonImmutable $hoje): array
    {
        $ids = $this->equipe->visiveis($u);
        $alertas = collect($this->ferias->alertas((int) $u->business_id, Carbon::parse($hoje->toDateString())));
        $donos = Colaborador::where('business_id', $u->business_id)->whereIn('id', $alertas->pluck('colaborador_id'))->pluck('user_id', 'id');

        return $alertas->map(fn ($a) => ['user_id' => (int) $donos[$a['colaborador_id']], 'vence' => $a['periodo']['concessivo_fim'], 'dias' => $a['periodo']['dias_para_vencer']])
            ->when($ids !== null, fn ($c) => $c->whereIn('user_id', $ids))->values()->all();
    }

    // ---- resumo da semana e do mês --------------------------------------------------------------

    /**
     * Resumo pronto da semana (segunda a domingo) ou do mês, com o texto e os números de onde ele saiu.
     * Guardado uma vez por período, no comando diário.
     */
    public function gerarResumo(int $biz, string $tipo, CarbonImmutable $inicio): array
    {
        $de = $tipo === 'mes' ? $inicio->startOfMonth() : $inicio->startOfWeek();
        $ate = $tipo === 'mes' ? $de->endOfMonth() : $de->addDays(6);
        $antesDe = $tipo === 'mes' ? $de->subMonth() : $de->subWeek();
        $n = [
            'vendido' => $this->vendido($biz, $de, $ate, null), 'vendido_antes' => $this->vendido($biz, $antesDe, $de->subDay(), null),
            'recebido' => $this->pago($biz, ['sell'], $de, $ate), 'pago' => $this->pago($biz, ['expense', 'purchase', 'payroll'], $de, $ate),
        ] + $this->dinheiro($biz, $ate, null);
        $r = fn (float $v) => 'R$ ' . number_format($v, 2, ',', '.');
        $var = $n['vendido_antes'] > 0 ? round(($n['vendido'] / $n['vendido_antes'] - 1) * 100, 1) : null;
        $frases = [
            "Vendas: {$r($n['vendido'])}" . ($var === null ? '.' : ', ' . number_format(abs($var), 1, ',', '.') . '% ' . ($var >= 0 ? 'acima' : 'abaixo') . ($tipo === 'mes' ? ' do mês anterior.' : ' da semana anterior.')),
            "Entrou {$r($n['recebido'])} e saiu {$r($n['pago'])}.",
            "Em atraso: {$r($n['receber_atrasado'])} a receber e {$r($n['pagar_atrasado'])} a pagar.",
        ];
        $mudou = $tipo === 'mes' ? $this->oQueMudou($biz, $ate, null, true) : [];
        foreach (array_slice($mudou, 0, 4) as $m) {
            $frases[] = ($m['tipo'] === 'despesa' ? "Despesa com {$m['nome']}" : "Venda para {$m['nome']}") . ($m['diferenca'] > 0 ? ' subiu ' : ' caiu ') . $r(abs($m['diferenca']))
                . ' (' . implode(', ', array_map(fn ($l) => "{$l['numero']}: {$r($l['valor'])}", $m['lancamentos'])) . ').';
        }

        return ['tipo' => $tipo, 'de' => $de->toDateString(), 'ate' => $ate->toDateString(), 'texto' => $frases, 'numeros' => $n, 'mudou' => $mudou];
    }

    public function guardarResumo(int $biz, string $tipo, CarbonImmutable $inicio): bool
    {
        $r = $this->gerarResumo($biz, $tipo, $inicio);

        return (bool) DB::table('gestao_resumos')->insertOrIgnore(['business_id' => $biz, 'tipo' => $tipo, 'inicio' => $r['de'], 'conteudo' => Crypt::encryptString(json_encode($r, JSON_UNESCAPED_UNICODE)), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function resumos(int $biz, int $quantos = 6): Collection
    {
        return DB::table('gestao_resumos')->where('business_id', $biz)->orderByDesc('inicio')->orderByDesc('id')->limit($quantos)->pluck('conteudo')->map(fn ($c) => json_decode(Crypt::decryptString($c), true));
    }

    // ---- miúdos ---------------------------------------------------------------------------------

    private function vendido(int $biz, CarbonImmutable $de, CarbonImmutable $ate, ?array $lojas): float
    {
        // Venda com imposto e desconto, menos o que voltou: o mesmo "Vendas" do Lucro e prejuízo.
        $q = fn (string $tipo) => (float) DB::table('transactions')->where('business_id', $biz)->where('type', $tipo)->where('status', 'final')
            ->whereRaw(\App\Transaction::sqlSemBonificacao())
            ->whereBetween('transaction_date', [$de->startOfDay(), $ate->endOfDay()])->when($lojas !== null, fn ($w) => $w->whereIn('location_id', $lojas))->sum('final_total');

        return round($q('sell') - $q('sell_return'), 2);
    }

    private function pago(int $biz, array $tipos, CarbonImmutable $de, CarbonImmutable $ate): float
    {
        return round((float) DB::table('transaction_payments as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')->where('t.business_id', $biz)->whereIn('t.type', $tipos)
            ->whereBetween('p.paid_on', [$de->startOfDay(), $ate->endOfDay()])->sum(DB::raw('IF(p.is_return = 1, -p.amount, p.amount)')), 2);
    }

    /** Lojas do cartão: a escolhida, se a pessoa pode vê-la; senão as dela. `null` = todas. @return list<int>|null */
    private function lojas(User $u, ?int $loja): ?array
    {
        $dela = self::lojasDe($u);
        if ($loja) {
            return $dela === null || in_array($loja, $dela, true) ? [$loja] : [0];
        }

        return $dela;
    }

    /** Lojas que a pessoa pode ver; `null` = todas, `[0]` = nenhuma. @return list<int>|null */
    public static function lojasDe(User $u): ?array
    {
        // O docblock do User diz string; vem lista quando não é 'all'.
        $l = collect(\Illuminate\Support\Arr::wrap($u->permitted_locations($u->business_id)));

        return $l->contains('all') ? null : ($l->map(fn ($i) => (int) $i)->values()->all() ?: [0]);
    }
}
