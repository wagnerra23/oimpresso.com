<?php

declare(strict_types=1);

namespace App\Services\Gestao;

use App\Business;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Resumo do mês por pessoa para mandar ao contador, e o custo de pessoal.
 *
 * Não calcula imposto nem encargo: junta horas do ponto, faltas, férias, licenças, comissão, verbas e
 * adiantamentos. Fechar grava o resumo como foi enviado; o que mudar depois aparece como diferença.
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta.
 */
final class FolhaDoContador
{
    /** campo => [cabeçalho, unidade] ; a ordem é a da planilha. */
    public const CAMPOS = [
        'salario' => ['Salário', 'valor'], 'trabalhado' => ['Trabalhado', 'min'], 'extra' => ['Extra', 'min'], 'extra_noturna' => ['Extra noturna', 'min'],
        'extra_feriado' => ['Extra em feriado ou folga', 'min'], 'noturno' => ['Adicional noturno', 'min'], 'banco' => ['Foi para o banco de horas', 'min'], 'banco_vencido' => ['Banco de horas vencido, a pagar', 'min'], 'saldo_banco' => ['Saldo do banco de horas', 'min'], 'atraso' => ['Atraso e saída antecipada', 'min'],
        'faltas' => ['Faltas (dias)', 'dias'], 'ferias' => ['Férias (dias)', 'dias'], 'ferias_vendidas' => ['Férias vendidas (dias)', 'dias'], 'licencas' => ['Licenças (dias)', 'dias'],
        'comissao' => ['Comissão', 'valor'], 'proventos' => ['Outros proventos', 'valor'], 'descontos' => ['Descontos', 'valor'], 'adiantamentos' => ['Adiantamentos', 'valor'],
    ];

    public function __construct(private readonly ComissaoDoMes $comissao, private readonly CustoDaPessoa $custo, private readonly FuncoesDaGestao $funcoes)
    {
    }

    /** @return array{mes:string, fechado_em:?string, fechado_por:?string, pessoas:list<array<string,mixed>>, mudou:list<string>} */
    public function resumo(int $biz, CarbonImmutable $mes): array
    {
        $agora = $this->calcular($biz, $mes->startOfMonth());
        $f = DB::table('gestao_folha_fechamentos as f')->leftJoin('users as u', 'u.id', '=', 'f.fechado_por')->where('f.business_id', $biz)->where('f.mes', $mes->startOfMonth()->toDateString())
            ->first(['f.resumo', 'f.created_at', 'u.first_name']);
        if (! $f) {
            return ['mes' => $mes->format('Y-m'), 'fechado_em' => null, 'fechado_por' => null, 'pessoas' => $agora, 'mudou' => []];
        }
        $enviado = json_decode(Crypt::decryptString($f->resumo), true);
        $antes = collect($enviado)->keyBy('user_id');
        // `==`: o JSON devolve inteiro onde havia decimal redondo.
        $mudou = collect($agora)->filter(fn ($p) => ! $antes->has($p['user_id']) || array_intersect_key($p, self::CAMPOS) != array_intersect_key($antes[$p['user_id']], self::CAMPOS))
            ->pluck('nome')->merge($antes->diffKeys(collect($agora)->keyBy('user_id'))->pluck('nome'))->values()->all();

        return ['mes' => $mes->format('Y-m'), 'fechado_em' => (string) $f->created_at, 'fechado_por' => $f->first_name, 'pessoas' => $enviado, 'mudou' => $mudou];
    }

    /** Soma por setor do que tem hora ou dia; o saldo do banco soma o de cada pessoa. */
    public static function porSetor(array $pessoas): array
    {
        $campos = array_keys(array_filter(self::CAMPOS, fn ($c) => $c[1] !== 'valor'));

        return collect($pessoas)->groupBy(fn ($p) => $p['setor'] ?: 'Sem setor')->sortKeys()
            ->map(fn (Collection $ps, $setor) => ['setor' => $setor, 'pessoas' => $ps->count()] + array_combine($campos, array_map(fn ($c) => (int) $ps->sum($c), $campos)))->values()->all();
    }

    public function fechar(int $biz, CarbonImmutable $mes, int $quem): void
    {
        $mes = $mes->startOfMonth();
        if ($mes->endOfMonth()->isFuture()) {
            throw new DomainException('O mês ainda não terminou.');
        }
        $criou = DB::table('gestao_folha_fechamentos')->insertOrIgnore([
            'business_id' => $biz, 'mes' => $mes->toDateString(), 'resumo' => Crypt::encryptString(json_encode($this->calcular($biz, $mes), JSON_UNESCAPED_UNICODE)),
            'fechado_por' => $quem, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if (! $criou) {
            throw new DomainException('Este mês já está fechado.');
        }
    }

    public function planilha(array $resumo): string
    {
        return Planilha::csv(
            ['Matrícula', 'Pessoa', 'Setor', 'Admissão', 'Desligamento', ...array_column(self::CAMPOS, 0)],
            array_map(fn ($p) => [$p['matricula'], $p['nome'], $p['setor'], $p['admissao'], $p['desligamento'],
                ...array_map(fn ($c, $k) => $c[1] === 'min' ? self::hm((int) $p[$k]) : ($c[1] === 'valor' ? ($p[$k] === null ? null : (float) $p[$k]) : (int) $p[$k]), self::CAMPOS, array_keys(self::CAMPOS))], $resumo['pessoas'])
        );
    }

    /**
     * Uma linha por pessoa e rubrica, com o código que o contador da empresa usa. Campo sem código
     * cadastrado não sai, e a tela lista quais são.
     *
     * @return array{csv:string, sem_codigo:list<string>}
     */
    public function porRubrica(int $biz, array $resumo): array
    {
        $codigos = array_filter($this->rubricas($biz));
        $linhas = [];
        $sem = [];
        foreach ($resumo['pessoas'] as $p) {
            foreach (self::CAMPOS as $campo => [$rotulo, $unidade]) {
                $codigo = $codigos[$campo] ?? null;
                if (empty($p[$campo]) || $codigo === null) {
                    $sem = empty($p[$campo]) ? $sem : [$rotulo => $rotulo] + $sem;

                    continue;
                }
                $linhas[] = [$p['matricula'], $p['nome'], $codigo, $unidade === 'min' ? self::hm((int) $p[$campo]) : null, $unidade === 'dias' ? (int) $p[$campo] : null, $unidade === 'valor' ? (float) $p[$campo] : null];
            }
        }

        return ['csv' => Planilha::csv(['Matrícula', 'Pessoa', 'Rubrica', 'Horas', 'Dias', 'Valor'], $linhas), 'sem_codigo' => array_values($sem)];
    }

    /** @return array<string, string> campo => código da rubrica do contador */
    public function rubricas(int $biz): array
    {
        $s = json_decode((string) DB::table('business')->where('id', $biz)->value('common_settings'), true);

        return array_intersect_key(is_array($s) ? (array) ($s['gestao_rubricas'] ?? []) : [], self::CAMPOS);
    }

    public function salvarRubricas(int $biz, array $codigos): void
    {
        DB::transaction(function () use ($biz, $codigos) {
            $e = Business::whereKey($biz)->lockForUpdate()->firstOrFail();
            $e->common_settings = ['gestao_rubricas' => array_filter(array_intersect_key($codigos, self::CAMPOS))] + (array) $e->common_settings;
            $e->save();
        });
    }

    /** Custo de pessoal por setor, com o peso na receita do mês, e o total por pessoa. */
    public function custo(int $biz, ?float $receita): array
    {
        $custos = $this->custo->porMes($biz);
        $pessoas = DB::table('users as u')->leftJoin('categories as s', fn ($j) => $j->on('s.id', '=', 'u.essentials_department_id')->where('s.business_id', $biz))
            ->where('u.business_id', $biz)->where('u.status', 'active')->whereNull('u.deleted_at')->whereIn('u.id', array_keys($custos) ?: [0])->orderBy('u.first_name')
            ->get(['u.id', 'u.first_name', 'u.last_name', 's.name as setor'])
            ->map(fn ($u) => ['user_id' => (int) $u->id, 'nome' => trim("{$u->first_name} {$u->last_name}"), 'setor' => $u->setor ?: 'Sem setor'] + $custos[$u->id]);
        $total = round((float) $pessoas->sum('total'), 2);

        return [
            'pessoas' => $pessoas->all(), 'total' => $total, 'provisao' => round((float) $pessoas->sum('decimo') + (float) $pessoas->sum('ferias'), 2),
            'pct_receita' => $receita > 0 ? round($total / $receita * 100, 1) : null,
            'setores' => $pessoas->groupBy('setor')->map(fn (Collection $ps, $s) => ['setor' => $s, 'pessoas' => $ps->count(), 'total' => round((float) $ps->sum('total'), 2),
                'pct_receita' => $receita > 0 ? round((float) $ps->sum('total') / $receita * 100, 1) : null])->sortByDesc('total')->values()->all(),
        ];
    }

    /** Efeito de contratar e de reajustar, por mês e até dezembro. Não grava nada. */
    public function simular(int $biz, float $salarioNovo, int $quantas, float $reajustePct, CarbonImmutable $aPartirDe): array
    {
        $config = $this->custo->config($biz);
        $hoje = round((float) array_sum(array_column($this->custo($biz, null)['pessoas'], 'total')), 2);
        $contratar = round(CustoDaPessoa::partes($salarioNovo, $config)['total'] * $quantas, 2);
        $reajuste = round($hoje * $reajustePct / 100, 2);
        $meses = 13 - $aPartirDe->month;

        return ['hoje_mes' => $hoje, 'contratar_mes' => $contratar, 'reajuste_mes' => $reajuste, 'novo_mes' => round($hoje + $contratar + $reajuste, 2),
            'meses' => $meses, 'no_ano' => round(($contratar + $reajuste) * $meses, 2), 'em_doze_meses' => round(($contratar + $reajuste) * 12, 2)];
    }

    /** Faltas e licenças do período por setor, com o custo dos dias (custo do mês ÷ 30). */
    public function ausencias(int $biz, CarbonImmutable $de, CarbonImmutable $ate): array
    {
        $custos = $this->custo->porMes($biz);
        $faltas = $this->ponto($biz, $de, $ate)->map(fn ($p) => $p['faltas']);
        $licencas = $this->licencas($biz, $de, $ate);

        return DB::table('users as u')->leftJoin('categories as s', fn ($j) => $j->on('s.id', '=', 'u.essentials_department_id')->where('s.business_id', $biz))
            ->where('u.business_id', $biz)->whereIn('u.id', $faltas->keys()->merge($licencas->keys())->unique())->get(['u.id', 's.name as setor'])
            ->groupBy(fn ($u) => $u->setor ?: 'Sem setor')->map(fn ($us, $setor) => [
                'setor' => $setor, 'faltas' => (int) $us->sum(fn ($u) => $faltas[$u->id] ?? 0), 'licencas' => (int) $us->sum(fn ($u) => $licencas[$u->id]['licencas'] ?? 0),
                'custo' => round((float) $us->sum(fn ($u) => (($faltas[$u->id] ?? 0) + ($licencas[$u->id]['licencas'] ?? 0)) * ($custos[$u->id]['total'] ?? 0) / 30), 2),
            ])->filter(fn ($s) => $s['faltas'] + $s['licencas'] > 0)->sortByDesc('custo')->values()->all();
    }

    /** Tira os valores em dinheiro para quem não tem acesso a salário. */
    public static function semValores(array $resumo): array
    {
        $valores = array_keys(array_filter(self::CAMPOS, fn ($c) => $c[1] === 'valor'));
        $resumo['pessoas'] = array_map(fn ($p) => array_fill_keys($valores, null) + $p, $resumo['pessoas']);

        return $resumo;
    }

    // ---- conta ----------------------------------------------------------------------------------

    /** @return list<array<string, mixed>> */
    private function calcular(int $biz, CarbonImmutable $mes): array
    {
        $fim = $mes->endOfMonth();
        $ponto = $this->ponto($biz, $mes, $fim);
        $licencas = $this->licencas($biz, $mes, $fim);
        $comissoes = $this->funcoes->ligada($biz, 'comissao') ? collect($this->comissao->doMes($biz, $mes)['pessoas'])->pluck('total', 'user_id') : collect();
        $abonos = DB::table('gestao_abonos')->where('business_id', $biz)->whereBetween('created_at', [$mes, $fim])->groupBy('user_id')->selectRaw('user_id, SUM(dias) as d')->pluck('d', 'user_id');
        $saldos = DB::table('ponto_banco_horas_saldo as b')->join('ponto_colaborador_config as c', 'c.id', '=', 'b.colaborador_config_id')->where('b.business_id', $biz)->where('c.business_id', $biz)->pluck('b.saldo_minutos', 'c.user_id');
        // Crédito que passou do prazo sem compensar: é hora extra a pagar (CLT art. 59, §§ 2º e 5º).
        $vencidos = DB::table('ponto_banco_horas_movimentos as m')->join('ponto_colaborador_config as c', 'c.id', '=', 'm.colaborador_config_id')->where('m.business_id', $biz)->where('c.business_id', $biz)
            ->where('m.tipo', 'EXPIRACAO')->whereBetween('m.data_referencia', [$mes->toDateString(), $fim->toDateString()])->groupBy('c.user_id')->selectRaw('c.user_id, -SUM(m.minutos) as d')->pluck('d', 'user_id');
        $adiant = DB::table('gestao_pessoa_registros')->where('business_id', $biz)->where('tipo', 'adiantamento')->where('situacao', 'aceito')->whereNull('deleted_at')
            ->whereBetween('data', [$mes->toDateString(), $fim->toDateString()])->get(['user_id', 'dados'])
            ->groupBy('user_id')->map(fn ($rs) => $rs->sum(fn ($r) => (float) (json_decode(Crypt::decryptString($r->dados), true)['valor'] ?? 0)));
        $verbas = DB::table('essentials_allowances_and_deductions as v')->join('essentials_user_allowance_and_deductions as uv', 'uv.allowance_deduction_id', '=', 'v.id')
            ->where('v.business_id', $biz)->where(fn ($q) => $q->whereNull('v.applicable_date')->orWhereBetween('v.applicable_date', [$mes->toDateString(), $fim->toDateString()]))
            ->get(['uv.user_id', 'v.type', 'v.amount', 'v.amount_type'])->groupBy('user_id');

        return DB::table('users as u')
            ->leftJoin('ponto_colaborador_config as p', fn ($j) => $j->on('p.user_id', '=', 'u.id')->where('p.business_id', $biz)->whereNull('p.deleted_at'))
            ->leftJoin('categories as s', fn ($j) => $j->on('s.id', '=', 'u.essentials_department_id')->where('s.business_id', $biz))
            ->where('u.business_id', $biz)->where('u.user_type', 'user')
            // Quem trabalha na empresa: tem cadastro no ponto, salário ou comissão. Desligado sai no mês seguinte.
            ->where(fn ($q) => $q->whereNotNull('p.id')->orWhere('u.essentials_salary', '>', 0)->orWhereIn('u.id', $comissoes->keys()))
            ->where(fn ($q) => $q->whereNull('p.admissao')->orWhere('p.admissao', '<=', $fim->toDateString()))
            ->where(fn ($q) => $q->where('p.desligamento', '>=', $mes->toDateString())->orWhere(fn ($w) => $w->whereNull('p.desligamento')->where('u.status', 'active')))
            ->orderBy('p.matricula')->orderBy('u.first_name')->orderBy('u.id')
            ->get(['u.id', 'u.first_name', 'u.last_name', 'u.essentials_salary', 'u.essentials_pay_period', 'p.matricula', 'p.admissao', 'p.desligamento', 's.name as setor'])
            ->map(function ($u) use ($ponto, $licencas, $comissoes, $abonos, $adiant, $verbas, $saldos, $vencidos) {
                $salario = round(CustoDaPessoa::mensal((float) $u->essentials_salary, $u->essentials_pay_period), 2);
                $soma = fn (string $tipo) => round((float) $verbas->get($u->id, collect())->where('type', $tipo)->sum(fn ($v) => $v->amount_type === 'percent' ? $salario * (float) $v->amount / 100 : (float) $v->amount), 2);

                return [
                    'user_id' => (int) $u->id, 'nome' => trim("{$u->first_name} {$u->last_name}"), 'matricula' => (string) $u->matricula, 'setor' => $u->setor, 'admissao' => $u->admissao, 'desligamento' => $u->desligamento,
                    'salario' => $salario,
                ] + $ponto->get($u->id, ['trabalhado' => 0, 'extra' => 0, 'extra_noturna' => 0, 'extra_feriado' => 0, 'banco' => 0, 'noturno' => 0, 'atraso' => 0, 'faltas' => 0]) + [
                    'banco_vencido' => (int) ($vencidos[$u->id] ?? 0),
                    'saldo_banco' => (int) ($saldos[$u->id] ?? 0),
                    'ferias' => (int) ($licencas[$u->id]['ferias'] ?? 0), 'ferias_vendidas' => (int) ($abonos[$u->id] ?? 0), 'licencas' => (int) ($licencas[$u->id]['licencas'] ?? 0),
                    'comissao' => round((float) ($comissoes[$u->id] ?? 0), 2), 'proventos' => $soma('allowance'), 'descontos' => $soma('deduction'), 'adiantamentos' => round((float) ($adiant[$u->id] ?? 0), 2),
                ];
            })->all();
    }

    /** Somas do ponto por usuário no período. Extra que foi para o banco de horas não entra como extra a pagar. */
    private function ponto(int $biz, CarbonImmutable $de, CarbonImmutable $ate): Collection
    {
        return DB::table('ponto_apuracao_dia as a')->join('ponto_colaborador_config as c', fn ($j) => $j->on('c.id', '=', 'a.colaborador_config_id')->where('c.business_id', $biz))
            ->where('a.business_id', $biz)->whereBetween('a.data', [$de->toDateString(), $ate->toDateString()])->groupBy('c.user_id')
            ->selectRaw('c.user_id, SUM(realizada_trabalhada_minutos) as trabalhado, SUM(IF(banco_horas_credito_minutos > 0, 0, he_diurna_minutos)) as extra, SUM(IF(banco_horas_credito_minutos > 0, 0, he_noturna_minutos)) as extra_noturna,'
                . ' SUM(IF(banco_horas_credito_minutos > he_diurna_minutos + he_noturna_minutos, 0, he_feriado_minutos)) as extra_feriado, SUM(banco_horas_credito_minutos) as banco, SUM(adicional_noturno_minutos) as noturno, SUM(atraso_minutos + saida_antecipada_minutos) as atraso,'
                . ' SUM(prevista_carga_minutos > 0 AND realizada_trabalhada_minutos = 0 AND falta_minutos >= prevista_carga_minutos) as faltas')
            ->get()->mapWithKeys(fn ($l) => [(int) $l->user_id => array_map('intval', array_diff_key((array) $l, ['user_id' => 1]))]);
    }

    /** Dias corridos de férias e de outras licenças aprovadas dentro do período. */
    private function licencas(int $biz, CarbonImmutable $de, CarbonImmutable $ate): Collection
    {
        return DB::table('essentials_leaves as l')->join('essentials_leave_types as t', 't.id', '=', 'l.essentials_leave_type_id')
            ->where('l.business_id', $biz)->where('l.status', 'approved')->whereDate('l.start_date', '<=', $ate->toDateString())->whereDate('l.end_date', '>=', $de->toDateString())
            ->get(['l.user_id', 'l.start_date', 'l.end_date', 't.ferias_clt'])->groupBy('user_id')
            ->map(function ($ls) use ($de, $ate) {
                $dias = fn ($l) => (int) CarbonImmutable::parse($l->start_date)->startOfDay()->max($de->startOfDay())->diffInDays(CarbonImmutable::parse($l->end_date)->startOfDay()->min($ate->startOfDay())) + 1;

                return ['ferias' => $ls->where('ferias_clt', 1)->sum($dias), 'licencas' => $ls->where('ferias_clt', '!=', 1)->sum($dias)];
            });
    }

    private static function hm(int $m): string
    {
        return ($m < 0 ? '-' : '') . sprintf('%02d:%02d', intdiv(abs($m), 60), abs($m) % 60);
    }
}
