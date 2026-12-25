<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Models\Lancamento;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Support\CicloDaAssinatura;
use Modules\RecurringBilling\Support\DiaDoVencimento;
use Modules\RecurringBilling\Support\DocumentoDoCliente;
use Modules\Whatsapp\Entities\Conversation;

/**
 * US-RB-072 — os números e as listas do painel dos contratos. Só lê (menos `fotografar`, que grava a foto do mês uma
 * vez e nunca mais a muda). Valores em centavos inteiros. Tier 0: toda consulta filtra a empresa recebida.
 */
final class NumerosDosContratos
{
    private const VIVOS = ['active', 'trialing', 'past_due', 'paused'];

    /** faixa => [de, até] em dias de atraso */
    public const FAIXAS = ['1 a 30' => [1, 30], '31 a 60' => [31, 60], '61 a 90' => [61, 90], 'mais de 90' => [91, PHP_INT_MAX]];

    public function __construct(
        private readonly FuncoesDaMensalidade $funcoes,
        private readonly ContratoDaMensalidade $contratos,
        private readonly FaturaEmAberto $faturas,
        private readonly ReajusteDosContratos $reajuste,
    ) {}

    /** Quem deve, quanto, desde quando e há quantos dias, com o total por faixa de atraso. */
    public function atrasados(int $businessId, Carbon $hoje): array
    {
        $linhas = Invoice::query()->where('business_id', $businessId)->foraDeAcordo()->whereIn('status', ['open', 'overdue'])->whereDate('vencimento', '<', $hoje->toDateString())
            ->orderBy('vencimento')->get()->groupBy('contact_id');
        $nomes = $this->nomes($businessId, $linhas->keys()->all());
        $faixas = array_fill_keys(array_keys(self::FAIXAS), ['clientes' => 0, 'centavos' => 0]);
        $saida = [];
        foreach ($linhas as $contato => $fs) {
            $dias = (int) $fs->first()->vencimento->startOfDay()->diffInDays($hoje);
            $soma = (int) $fs->sum(fn (Invoice $f) => FaturaEmAberto::devido($f));
            $faixa = (string) collect(self::FAIXAS)->search(fn ($l) => $dias >= $l[0] && $dias <= $l[1]);
            $faixas[$faixa]['clientes']++;
            $faixas[$faixa]['centavos'] += $soma;
            $saida[] = ['contato' => (int) $contato, 'cliente' => $nomes[$contato] ?? 'cliente sem cadastro', 'faturas' => $fs->map(fn (Invoice $f) => ['id' => (int) $f->id,
                'numero' => $f->numero_documento, 'vencimento' => $f->vencimento->toDateString(), 'centavos' => FaturaEmAberto::devido($f)])->values()->all(),
                'desde' => $fs->first()->vencimento->toDateString(), 'dias' => $dias, 'faixa' => $faixa, 'centavos' => $soma,
                'encargos' => (int) $fs->sum(fn (Invoice $f) => $this->faturas->encargos($businessId, $f, $hoje)['total'])];
        }
        usort($saida, fn ($a, $b) => $b['dias'] <=> $a['dias'] ?: $a['cliente'] <=> $b['cliente']);

        return ['faixas' => $faixas, 'clientes' => $saida];
    }

    /** O que vem aí: reajuste, fim de contrato, teste grátis, cancelamento marcado, nos próximos dias. */
    public function agenda(int $businessId, Carbon $hoje): array
    {
        $ate = $hoje->copy()->addDays((int) $this->funcoes->parametro($businessId, 'avisar_dias_antes'))->toDateString();
        $lista = fn (string $coluna, ?\Closure $mais = null) => Subscription::query()->where('business_id', $businessId)->whereIn('status', self::VIVOS)
            ->whereDate($coluna, '>=', $hoje->toDateString())->whereDate($coluna, '<=', $ate)->when($mais !== null, $mais)->with('plan')->orderBy($coluna)->get();
        // Reajuste atrasado também aparece: ficou para trás e ninguém fez.
        $reajustes = Subscription::query()->where('business_id', $businessId)->whereIn('status', self::VIVOS)->whereDate('reajuste_em', '<=', $ate)
            ->where(fn ($q) => $q->whereNull('reajuste_indice')->orWhere('reajuste_indice', '!=', 'nenhum'))->with('plan')->orderBy('reajuste_em')->get();
        $fins = $lista('vigencia_fim');
        $testes = $lista('trial_ends_at', fn ($q) => $q->where('status', 'trialing'));
        $saidas = $lista('cancelar_em');
        $nomes = $this->nomes($businessId, $reajustes->concat($fins)->concat($testes)->concat($saidas)->pluck('contact_id')->all());
        $linha = fn (Subscription $s, string $coluna) => ['id' => (int) $s->id, 'cliente' => $nomes[$s->contact_id] ?? 'cliente sem cadastro',
            'em' => $s->{$coluna}->toDateString(), 'centavos' => $this->contratos->mensalidade($s)];

        return [
            'reajustes' => $reajustes->map(function (Subscription $s) use ($linha): array {
                $c = $this->reajuste->conta($s);

                // Índice negativo aparece, mas o valor sugerido não cai sozinho: baixar é escolha de quem reajusta.
                return $linha($s, 'reajuste_em') + ['indice' => $s->reajuste_indice, 'percentual' => $c['percentual'], 'periodo' => $c['periodo'], 'motivo' => $c['motivo'], 'sugerido' => $c['do_indice'] === null ? null : $c['depois']];
            })->all(),
            'terminando' => $fins->map(fn ($s) => $linha($s, 'vigencia_fim') + ['renovacao' => $s->renovacao])->all(),
            'testes' => $testes->map(fn ($s) => $linha($s, 'trial_ends_at'))->all(),
            'cancelamentos' => $saidas->map(fn ($s) => $linha($s, 'cancelar_em') + ['motivo' => $s->churn_reason])->all(),
        ];
    }

    /** Cancelamentos por motivo, com a receita mensal que saiu. */
    public function motivos(int $businessId, Carbon $de, Carbon $ate): array
    {
        [$inicio, $fim] = [$de->copy()->startOfDay(), $ate->copy()->endOfDay()];
        // Quem desistiu no teste grátis entra na contagem e não no valor: ele nunca pagou.
        $saidas = Subscription::query()->where('business_id', $businessId)->where('status', 'canceled')->whereBetween('canceled_at', [$inicio, $fim])->with('plan')->get()
            ->map(fn (Subscription $s) => ['motivo' => $s->churn_reason, 'centavos' => $s->desistiuNoTeste() ? 0 : $this->porMes($s)])->toBase();
        // Quem saiu no período e voltou depois: a saída aconteceu, e o motivo dela segue contando.
        $voltaram = Subscription::query()->where('business_id', $businessId)->whereNotNull('metadata->'.ClientesDaCarteira::SAIDAS)->with('plan')->get()
            ->flatMap(fn (Subscription $s) => collect((array) $s->metadata[ClientesDaCarteira::SAIDAS])->filter(fn ($f) => Carbon::parse($f['de'])->betweenIncluded($inicio, $fim))
                ->map(fn ($f) => ['motivo' => $f['motivo'] ?? null, 'centavos' => ! empty($f['no_teste']) ? 0 : $this->porMes($s)]));

        return $saidas->concat($voltaram)->groupBy(fn ($s) => $s['motivo'] ?: 'sem motivo')
            ->map(fn (Collection $g, $motivo) => ['motivo' => (string) $motivo, 'quantidade' => $g->count(), 'centavos' => (int) $g->sum('centavos')])
            ->sortByDesc('quantidade')->values()->all();
    }

    /**
     * A foto do mês: cada contrato com a situação e a mensalidade em que o mês fechou. Tirada uma vez; depois disso não
     * muda, mesmo que o contrato mude.
     */
    public function fotografar(int $businessId, string $mes): int
    {
        if (DB::table('rb_carteira_mensal')->where('business_id', $businessId)->where('mes', $mes)->exists()) {
            return 0;
        }
        $inicio = Carbon::createFromFormat('!Y-m', $mes);
        $fim = $inicio->copy()->endOfMonth();
        $n = 0;
        Subscription::query()->where('business_id', $businessId)->where('start_date', '<=', $fim->toDateString())
            ->where(fn ($q) => $q->where('status', '!=', 'canceled')->orWhere('canceled_at', '>=', $inicio))->with('plan')->chunkById(500, function ($subs) use ($businessId, $mes, $fim, &$n): void {
                $n += DB::table('rb_carteira_mensal')->insertOrIgnore($subs->map(fn (Subscription $s) => ['business_id' => $businessId, 'mes' => $mes,
                    'subscription_id' => $s->id, 'contact_id' => $s->contact_id,
                    // Cancelou depois do fim do mês: na foto ele ainda estava vivo.
                    'situacao' => $s->status === 'canceled' && $s->canceled_at?->gt($fim) ? 'active' : $s->status,
                    'mensal_centavos' => $this->porMes($s), 'motivo_saida' => $s->status === 'canceled' && ! $s->canceled_at?->gt($fim) ? ($s->churn_reason ?: 'sem motivo') : null])->all());
            });

        return $n;
    }

    /** Receita mensal nova, ampliada, reduzida e perdida entre duas fotos. Sem uma das duas, null. */
    public function movimento(int $businessId, string $mes): ?array
    {
        $anterior = Carbon::createFromFormat('!Y-m', $mes)->subMonthNoOverflow()->format('Y-m');
        $foto = fn (string $m) => DB::table('rb_carteira_mensal')->where('business_id', $businessId)->where('mes', $m)->get(['subscription_id', 'situacao', 'mensal_centavos'])
            ->mapWithKeys(fn ($l) => [$l->subscription_id => in_array($l->situacao, ['active', 'past_due'], true) ? (int) $l->mensal_centavos : 0]);
        [$antes, $depois] = [$foto($anterior), $foto($mes)];
        if ($antes->isEmpty() || $depois->isEmpty()) {
            return null;
        }
        // Voltou: não pagava no mês anterior, mas já tinha pago em algum mês mais antigo.
        $jaPagou = DB::table('rb_carteira_mensal')->where('business_id', $businessId)->where('mes', '<', $anterior)->whereIn('situacao', ['active', 'past_due'])->where('mensal_centavos', '>', 0)->distinct()->pluck('contact_id')->flip();
        $contato = DB::table('rb_carteira_mensal')->where('business_id', $businessId)->whereIn('mes', [$anterior, $mes])->pluck('contact_id', 'subscription_id');
        $por = fn (Collection $f) => $f->groupBy(fn ($v, $id) => (int) $contato[$id], true)->map->sum()->filter();
        [$clientesAntes, $clientesDepois] = [$por($antes), $por($depois)];
        $r = ['inicio' => (int) $antes->sum(), 'nova' => 0, 'volta' => 0, 'ampliada' => 0, 'reduzida' => 0, 'perdida' => 0, 'fim' => (int) $depois->sum()];
        foreach ($antes->keys()->merge($depois->keys())->unique() as $id) {
            [$a, $d] = [$antes[$id] ?? 0, $depois[$id] ?? 0];
            $r[match (true) { $a === $d => 'nova', $a === 0 => isset($jaPagou[$contato[$id]]) && ! isset($clientesAntes[(int) $contato[$id]]) ? 'volta' : 'nova', $d === 0 => 'perdida', $d > $a => 'ampliada', default => 'reduzida' }] += abs($d - $a);
        }
        $sairam = $clientesAntes->diffKeys($clientesDepois)->count();
        $pct = fn (int $parte, int $todo) => $todo === 0 ? null : round($parte / $todo * 100, 1);

        return $r + ['clientes_inicio' => $clientesAntes->count(), 'clientes_sairam' => $sairam, 'perda_clientes' => $pct($sairam, $clientesAntes->count()), 'perda_receita' => $pct($r['perdida'], $r['inicio'])];
    }

    /** As faturas que os contratos de hoje geram nos próximos 12 meses, no mês do vencimento. @return array<string, int> */
    public function previsao(int $businessId, Carbon $hoje): array
    {
        return array_map(fn (array $m) => $m['contratado'] + $m['suposto'], $this->previsaoSeparada($businessId, $hoje));
    }

    /**
     * O que está assinado e o que só se supõe: contrato sem prazo, renovação automática depois do prazo e teste grátis
     * que pode virar cliente.
     *
     * @return array<string, array{contratado: int, suposto: int}>
     */
    public function previsaoSeparada(int $businessId, Carbon $hoje): array
    {
        $meses = [];
        for ($i = 0; $i < 12; $i++) {
            $meses[$hoje->copy()->startOfMonth()->addMonths($i)->format('Y-m')] = ['contratado' => 0, 'suposto' => 0];
        }
        $limite = $hoje->copy()->startOfMonth()->addMonths(12);
        Subscription::query()->where('business_id', $businessId)->whereIn('status', ['active', 'trialing', 'past_due'])->whereNotNull('next_due_date')->with('plan')
            ->chunkById(500, function ($subs) use (&$meses, $limite, $businessId): void {
                // O que se repete todo mês e o que vale por um número de faturas; cobrança de uma vez e crédito ficam de fora.
                $lancados = Lancamento::query()->where('business_id', $businessId)->whereIn('subscription_id', $subs->modelKeys())->whereIn('tipo', ['item', 'desconto'])
                    ->whereNull('encerrado_em')->where('aguarda_aprovacao', false)->orderBy('id')->get()->groupBy('subscription_id');
                foreach ($subs as $s) {
                    $fim = $s->cancelar_em ?? ($s->renovacao === 'encerra' ? $s->vigencia_fim : null);
                    $mensalidade = $this->contratos->mensalidade($s);
                    $futuros = (array) ($s->metadata['valores_futuros'] ?? []);
                    $dele = $lancados[$s->id] ?? collect();
                    $dia = DiaDoVencimento::de($s) ?? $s->next_due_date->day;
                    $emDias = CicloDaAssinatura::dias($s);
                    $passo = CicloDaAssinatura::meses(CicloDaAssinatura::de($s));
                    for ($n = 0, $usos = [], $v = $s->next_due_date->copy(); $v->lt($limite) && ($fim === null || $v->lt($fim)); $n++) {
                        $valor = self::comLancamentos(self::valorEm($s, $mensalidade, $futuros, $v), $dele, $v, $usos);
                        if (isset($meses[$v->format('Y-m')])) {
                            $meses[$v->format('Y-m')][$s->status !== 'trialing' && $s->vigencia_fim !== null && $v->lt($s->vigencia_fim) ? 'contratado' : 'suposto'] += $valor;
                        }
                        $v = $emDias !== null ? $v->copy()->addDays($emDias) : CicloDaAssinatura::avancar($s->next_due_date, $passo * ($n + 1), $dia);
                    }
                }
            });

        return $meses;
    }

    /** O valor já combinado para uma data vale da fatura daquele dia em diante; antes dela, o de hoje. */
    private static function valorEm(Subscription $s, int $hoje, array $futuros, Carbon $vencimento): int
    {
        $vale = array_filter($futuros, fn ($f) => $f['a_partir_de'] <= $vencimento->toDateString());
        $ultimo = end($vale);

        return $ultimo === false ? $hoje : (int) $ultimo['valor_centavos'] * (empty($ultimo['por_licenca']) ? 1 : max(1, (int) $s->licencas_contratadas));
    }

    /**
     * A mensalidade com os itens e descontos que valem neste vencimento. `$usos` conta as faturas em que cada um já entrou na
     * previsão: desconto por 3 vezes que começa em abril vale abril, maio e junho.
     *
     * @param  array<int, int>  $usos
     */
    private static function comLancamentos(int $mensalidade, Collection $lancados, Carbon $vencimento, array &$usos): int
    {
        $valem = $lancados->filter(fn (Lancamento $l) => ($l->vezes === null || $l->usadas + ($usos[$l->id] ?? 0) < $l->vezes) && ($l->a_partir_de === null || $l->a_partir_de->lte($vencimento)));
        $valem->each(function (Lancamento $l) use (&$usos): void {
            $usos[$l->id] = ($usos[$l->id] ?? 0) + 1;
        });

        return Lancamento::comPermanentes($mensalidade, $valem);
    }

    /** Clientes por mês de entrada: quantos entraram, quantos seguem e quanto já pagaram. */
    public function porEntrada(int $businessId): array
    {
        $pago = DB::table('rb_invoices')->where('business_id', $businessId)->where('status', 'paid')->whereNull('deleted_at')->whereNotNull('subscription_id')
            ->selectRaw('subscription_id, SUM(ROUND(valor * 100)) as c')->groupBy('subscription_id')->pluck('c', 'subscription_id');

        return collect(app(ClientesDaCarteira::class)->lista($businessId))->map(fn (array $c) => ['mes' => $c['entrou']->format('Y-m'), 'vivo' => $c['saiu'] === null,
            'pago' => array_sum(array_map(fn (Subscription $s) => (int) ($pago[$s->id] ?? 0), $c['contratos']))])
            ->groupBy('mes')->map(fn (Collection $g, $mes) => ['mes' => (string) $mes, 'entraram' => $g->count(), 'seguem' => $g->where('vivo', true)->count(),
                'recebido' => (int) $g->sum('pago'), 'por_cliente' => (int) round($g->sum('pago') / $g->count())])->sortKeys()->values()->all();
    }

    /**
     * Plano pago adiantado separado mês a mês: a fatura anual paga em março pertence a 12 meses, de março a fevereiro.
     * O centavo que não divide fica no primeiro mês.
     *
     * @return array<string, int> mês => centavos que pertencem a ele
     */
    public function porCompetencia(int $businessId, string $de, string $ate): array
    {
        $r = [];
        for ($m = Carbon::createFromFormat('!Y-m', $de); $m->format('Y-m') <= $ate; $m->addMonth()) {
            $r[$m->format('Y-m')] = 0;
        }
        Invoice::query()->where('business_id', $businessId)->where('status', 'paid')->whereDate('vencimento', '>=', Carbon::createFromFormat('!Y-m', $de)->subMonths(11)->toDateString())
            ->whereDate('vencimento', '<=', Carbon::createFromFormat('!Y-m', $ate)->endOfMonth()->toDateString())->chunkById(500, function ($fs) use (&$r): void {
                foreach ($fs as $f) {
                    $n = CicloDaAssinatura::meses($f->metadata['plan_ciclo'] ?? null);
                    $total = (int) round((float) $f->valor * 100);
                    $base = intdiv($total, $n);
                    for ($i = 0; $i < $n; $i++) {
                        $m = $f->vencimento->copy()->startOfMonth()->addMonths($i)->format('Y-m');
                        if (isset($r[$m])) {
                            $r[$m] += $base + ($i === 0 ? $total - $base * $n : 0);
                        }
                    }
                }
            });

        return $r;
    }

    /** O que não bate: contrato que devia ter faturado, fatura sem conta a receber, paga sem nota. */
    public function conferencia(int $businessId, Carbon $hoje): array
    {
        $parados = Subscription::query()->where('business_id', $businessId)->where('status', 'active')->where(fn ($q) => $q->whereNull('next_due_date')
            ->orWhereDate('next_due_date', '<', $hoje->toDateString()))->orderBy('id')->limit(200)->get();
        // Contrato de antes que parou por fatura cancelada tem lista própria: só volta quando alguém manda.
        $voltaveis = app(ContratosParados::class)->lista($businessId, $hoje);
        $parados = $parados->whereNotIn('id', array_column($voltaveis, 'id'))->values();
        $semTitulo = collect();
        if (app(TituloDaFatura::class)->habilitado($businessId) && Schema::hasTable('fin_titulos')) {
            $semTitulo = Invoice::query()->where('business_id', $businessId)->whereIn('status', ['open', 'overdue'])->whereNotNull('subscription_id')
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('fin_titulos as t')->whereColumn('t.origem_id', 'rb_invoices.id')->where('t.business_id', $businessId)
                    ->where('t.origem', 'recurring')->whereNull('t.deleted_at'))->orderBy('id')->limit(200)->get();
        }
        $semNota = app(PainelDasMensalidades::class)->pagasSemNfse($businessId, $hoje->copy()->subDays(60)->toImmutable(), $hoje->copy()->endOfDay()->toImmutable());
        $comNfse = array_flip(app(PainelDasMensalidades::class)->assinaturasComNfse($businessId));
        $semNota = array_values(array_filter($semNota, fn ($p) => isset($comNfse[$p['subscription_id']])));
        // Fatura que entrou num acordo e o banco não cancelou, ou que o cliente pagou depois: o valor está também nas parcelas.
        $noAcordo = Invoice::query()->where('business_id', $businessId)->whereNotNull('metadata->no_acordo')->whereIn('status', ['open', 'overdue', 'paid'])
            ->whereIn('metadata->no_acordo', DB::table('rb_acordos')->where('business_id', $businessId)->where('status', '!=', 'cancelado')->select('id'))->orderBy('id')->limit(200)->get();
        $nomes = $this->nomes($businessId, $parados->pluck('contact_id')->merge(array_column($voltaveis, 'contact_id'))->merge($noAcordo->pluck('contact_id'))->merge($semTitulo->pluck('contact_id'))->merge(array_column($semNota, 'contact_id'))->all());

        return [
            'contrato_parado' => array_map(fn (array $l) => ['id' => $l['id'], 'cliente' => $nomes[$l['contact_id']] ?? 'cliente sem cadastro', 'atrasados' => $l['atrasados'], 'volta_em' => $l['volta_em']], $voltaveis),
            'contrato_sem_fatura' => $parados->map(fn ($s) => ['id' => (int) $s->id, 'cliente' => $nomes[$s->contact_id] ?? 'cliente sem cadastro', 'desde' => $s->next_due_date?->toDateString()])->all(),
            'fatura_sem_conta' => $semTitulo->map(fn ($f) => ['id' => (int) $f->id, 'cliente' => $nomes[$f->contact_id] ?? 'cliente sem cadastro', 'numero' => $f->numero_documento])->values()->all(),
            'fatura_do_acordo_viva' => $noAcordo->map(fn ($f) => ['id' => (int) $f->id, 'cliente' => $nomes[$f->contact_id] ?? 'cliente sem cadastro', 'numero' => $f->numero_documento, 'paga' => $f->status === 'paid'])->values()->all(),
            'paga_sem_nota' => array_map(fn ($p) => ['id' => $p['fatura_id'], 'cliente' => $nomes[$p['contact_id']] ?? 'cliente sem cadastro', 'numero' => $p['numero']], $semNota),
        ];
    }

    /** Comissão do vendedor e repasse da revenda sobre o que foi recebido no mês. Encargo e multa não entram. */
    public function comissoes(int $businessId, string $mes): array
    {
        $inicio = Carbon::createFromFormat('!Y-m', $mes);
        $faturas = Invoice::query()->where('business_id', $businessId)->where('status', 'paid')->whereBetween('pago_em', [$inicio, $inicio->copy()->endOfMonth()])
            ->where(fn ($q) => $q->whereNull('metadata->tipo')->orWhere('metadata->tipo', '!=', 'multa'))->whereNotNull('subscription_id')->get();
        // Na fatura única, cada contrato tem as suas linhas: a comissão da filial é de quem vendeu a filial.
        $partes = $faturas->flatMap(function (Invoice $f): array {
            $linhas = collect((array) ($f->metadata['linhas'] ?? []))->whereIn('tipo', ['mensalidade', 'item', 'desconto']);

            return $linhas->isEmpty() ? [[(int) $f->subscription_id, (int) round((float) $f->valor * 100)]]
                : $linhas->groupBy(fn ($l) => (int) ($l['contrato'] ?? $f->subscription_id))->map(fn ($g, $id) => [(int) $id, (int) $g->sum('centavos')])->values()->all();
        });
        $contratos = Subscription::query()->where('business_id', $businessId)->whereIn('id', $partes->pluck(0)->unique()->all())
            ->where(fn ($w) => $w->whereNotNull('vendedor_id')->orWhereNotNull('revenda_contact_id'))->get()->keyBy('id');
        $r = ['vendedores' => [], 'revendas' => []];
        foreach ($partes as [$id, $base]) {
            if (($s = $contratos[$id] ?? null) === null) {
                continue;
            }
            foreach ([['vendedores', $s->vendedor_id, $s->comissao_percentual], ['revendas', $s->revenda_contact_id, $s->repasse_percentual]] as [$grupo, $id, $p]) {
                if ($id === null || $p === null) {
                    continue;
                }
                $r[$grupo][$id] ??= ['id' => (int) $id, 'faturas' => 0, 'base' => 0, 'centavos' => 0];
                $r[$grupo][$id]['faturas']++;
                $r[$grupo][$id]['base'] += (int) $base;
                $r[$grupo][$id]['centavos'] += (int) round($base * (float) $p / 100);
            }
        }
        // A carteira da revenda aparece mesmo no mês em que ninguém pagou.
        $carteira = Subscription::query()->where('business_id', $businessId)->whereIn('status', self::VIVOS)->whereNotNull('revenda_contact_id')->with('plan')->get()->groupBy('revenda_contact_id')
            ->map(fn (Collection $g) => ['contratos' => $g->count(), 'por_mes' => (int) $g->sum(fn ($s) => $this->porMes($s)), 'lista' => $g->all()])->all();
        $clientes = $this->nomes($businessId, collect($carteira)->pluck('lista')->flatten()->pluck('contact_id')->all());
        // Quem são os clientes de cada revenda, com a situação e o que cada um paga por mês.
        $carteira = array_map(fn (array $c) => ['lista' => array_map(fn (Subscription $s) => ['id' => (int) $s->id, 'cliente' => $clientes[(int) $s->contact_id] ?? 'cliente sem cadastro',
            'situacao' => $s->status, 'por_mes' => $this->porMes($s), 'repasse' => $s->repasse_percentual === null ? null : (float) $s->repasse_percentual], $c['lista'])] + $c, $carteira);
        foreach ($r['revendas'] as $id => $_) {
            $carteira[$id] ??= ['contratos' => 0, 'por_mes' => 0, 'lista' => []];
        }
        foreach (array_diff_key($carteira, $r['revendas']) as $id => $_) {
            $r['revendas'][$id] = ['id' => (int) $id, 'faturas' => 0, 'base' => 0, 'centavos' => 0];
        }
        $gente = DB::table('users')->where('business_id', $businessId)->whereIn('id', array_keys($r['vendedores']))->pluck('first_name', 'id');
        $contatos = $this->nomes($businessId, array_keys($r['revendas']));

        return ['vendedores' => array_values(array_map(fn ($l) => $l + ['nome' => (string) ($gente[$l['id']] ?? 'sem nome')], $r['vendedores'])),
            'revendas' => array_values(array_map(fn ($l) => $l + ['nome' => $contatos[$l['id']] ?? 'sem nome'] + $carteira[$l['id']], $r['revendas']))];
    }

    /** Dívida pronta para protesto ou negativação, dizendo o que falta no cadastro. Não envia nada. */
    public function paraProtesto(int $businessId, Carbon $hoje, int $dias = 60): array
    {
        $lista = array_values(array_filter($this->atrasados($businessId, $hoje)['clientes'], fn ($c) => $c['dias'] >= $dias));
        $cad = DB::table('contacts')->where('business_id', $businessId)->whereIn('id', array_column($lista, 'contato'))->selectRaw('*, '.DocumentoDoCliente::sql().' as documento')->get()->keyBy('id');

        return array_map(function (array $c) use ($cad): array {
            $k = $cad[$c['contato']] ?? null;
            $falta = array_keys(array_filter(['CPF ou CNPJ' => ! DocumentoDoCliente::serve($k->documento ?? null), 'endereço' => empty($k->address_line_1), 'cidade' => empty($k->city),
                'estado' => empty($k->state), 'CEP' => empty($k->zip_code)]));

            return ['contato' => $c['contato'], 'cliente' => $c['cliente'], 'documento' => DocumentoDoCliente::serve($k->documento ?? null) ? (string) $k->documento : '', 'desde' => $c['desde'], 'dias' => $c['dias'],
                'centavos' => $c['centavos'], 'faturas' => array_column($c['faturas'], 'numero'), 'falta' => $falta];
        }, $lista);
    }

    /** Licenças em uso acima das contratadas. Só faz sentido na empresa que cobra as licenças do sistema. */
    public function licencasAcima(int $businessId): array
    {
        if ($businessId !== (int) config('officeimpresso.mensalidade_business_id', 0) || ! Schema::hasTable('licenca_computador')) {
            return [];
        }
        $soDigitos = DocumentoDoCliente::soDigitos(...);
        $contratadas = DB::table('rb_subscriptions as s')->join('contacts as c', fn ($j) => $j->on('c.id', '=', 's.contact_id')->where('c.business_id', $businessId))
            ->where('s.business_id', $businessId)->whereIn('s.status', self::VIVOS)->whereNull('s.deleted_at')->whereNotNull('s.licencas_contratadas')->whereRaw(DocumentoDoCliente::sql('c').' IS NOT NULL')
            ->selectRaw(DocumentoDoCliente::digitos('c').' as cnpj, MIN(c.id) as contato, SUM(s.licencas_contratadas) as n')->groupBy('cnpj')->get();
        $emUso = DB::table('licenca_computador as l')->join('business as b', 'b.id', '=', 'l.business_id')->where('l.bloqueado', '!=', 1)->whereNotNull('b.cnpj')
            ->selectRaw($soDigitos('b.cnpj').' as cnpj, COUNT(*) as n')->groupBy('cnpj')->pluck('n', 'cnpj');
        $nomes = $this->nomes($businessId, $contratadas->pluck('contato')->all());

        return $contratadas->filter(fn ($c) => $c->cnpj !== '' && (int) ($emUso[$c->cnpj] ?? 0) > (int) $c->n)
            ->map(fn ($c) => ['contato' => (int) $c->contato, 'cliente' => $nomes[(int) $c->contato] ?? 'cliente sem cadastro', 'contratadas' => (int) $c->n, 'em_uso' => (int) $emUso[$c->cnpj]])->values()->all();
    }

    /** Quem pode sair, com os motivos que o sistema viu. Regra simples e visível, sem adivinhar. */
    public function risco(int $businessId, Carbon $hoje): array
    {
        $subs = Subscription::query()->where('business_id', $businessId)->whereIn('status', self::VIVOS)->with('plan')->get();
        $ids = $subs->modelKeys();
        $desde = $hoje->copy()->subMonths(6)->toDateString();
        $faturas = DB::table('rb_invoices')->where('business_id', $businessId)->whereIn('subscription_id', $ids)->whereNull('deleted_at')->whereDate('vencimento', '>=', $desde)
            ->get(['subscription_id', 'status', 'vencimento', 'pago_em'])->groupBy('subscription_id');
        [$semUso, $semResposta] = [$this->semUso($businessId, $hoje), $this->semResposta($businessId, $subs->pluck('contact_id')->filter()->all(), $hoje)];
        $saida = [];
        foreach ($subs as $s) {
            $parado = $semUso[(int) $s->contact_id] ?? 0;
            $espera = $semResposta[(int) $s->contact_id] ?? 0;
            $fs = $faturas[$s->id] ?? collect();
            $tarde = $fs->filter(fn ($f) => $f->status === 'paid' && $f->pago_em !== null && substr((string) $f->pago_em, 0, 10) > substr((string) $f->vencimento, 0, 10))->count();
            $vencidas = $fs->filter(fn ($f) => in_array($f->status, ['open', 'overdue'], true) && substr((string) $f->vencimento, 0, 10) < $hoje->toDateString())->count();
            $recusou = collect((array) ($s->metadata['ofertas'] ?? []))->contains(fn ($o) => ! ($o['aceita'] ?? false));
            $motivos = array_values(array_filter([
                $vencidas >= 2 ? "{$vencidas} faturas vencidas" : ($vencidas === 1 ? 'uma fatura vencida' : null),
                $tarde >= 3 ? "pagou atrasado {$tarde} vezes em seis meses" : null,
                $parado > 0 ? "não abre o sistema há {$parado} dias" : null,
                $espera > 0 ? "atendimento aberto sem resposta há {$espera} ".($espera === 1 ? 'dia' : 'dias') : null,
                $s->status === 'paused' ? 'contrato pausado' : null,
                $s->cancelar_em !== null ? 'cancelamento marcado para '.$s->cancelar_em->format('d/m/Y') : null,
                $recusou ? 'recusou uma oferta para ficar' : null,
                $s->vigencia_fim !== null && $s->renovacao !== 'automatica' && $s->vigencia_fim->lte($hoje->copy()->addDays(60)) ? 'contrato termina em '.$s->vigencia_fim->format('d/m/Y').' sem renovação automática' : null,
            ]));
            $peso = $vencidas * 2 + ($tarde >= 3 ? 2 : 0) + ($s->status === 'paused' ? 2 : 0) + ($s->cancelar_em !== null ? 5 : 0) + ($recusou ? 3 : 0) + ($parado > 0 ? 2 : 0) + ($espera > 0 ? 2 : 0) + count($motivos);
            if ($motivos !== [] && $peso >= 3) {
                $saida[] = ['id' => (int) $s->id, 'contato' => (int) $s->contact_id, 'peso' => $peso, 'motivos' => $motivos, 'centavos' => $this->porMes($s)];
            }
        }
        $nomes = $this->nomes($businessId, array_column($saida, 'contato'));
        usort($saida, fn ($a, $b) => $b['peso'] <=> $a['peso'] ?: $b['centavos'] <=> $a['centavos']);

        return array_map(fn ($l) => ['cliente' => $nomes[$l['contato']] ?? 'cliente sem cadastro'] + $l, $saida);
    }

    /** Dias sem abrir o Office Impresso, por cliente, a partir de 15. Só para a empresa que cobra as licenças do sistema. @return array<int, int> */
    private function semUso(int $businessId, Carbon $hoje): array
    {
        if ($businessId !== (int) config('officeimpresso.mensalidade_business_id', 0) || ! Schema::hasTable('licenca_computador')) {
            return [];
        }
        $soDigitos = DocumentoDoCliente::soDigitos(...);
        $ultimo = DB::table('licenca_computador as l')->join('business as b', 'b.id', '=', 'l.business_id')->whereNotNull('b.cnpj')->whereNotNull('l.dt_ultimo_acesso')
            ->selectRaw($soDigitos('b.cnpj').' as cnpj, MAX(l.dt_ultimo_acesso) as ultimo')->groupBy('cnpj')->pluck('ultimo', 'cnpj');
        $saida = [];
        foreach (DB::table('contacts')->where('business_id', $businessId)->whereRaw(DocumentoDoCliente::sql().' IS NOT NULL')->selectRaw('id, '.DocumentoDoCliente::digitos().' as cnpj')->get() as $c) {
            $dias = $c->cnpj !== '' && isset($ultimo[$c->cnpj]) ? (int) Carbon::parse($ultimo[$c->cnpj])->startOfDay()->diffInDays($hoje) : 0;
            if ($dias >= 15) {
                $saida[(int) $c->id] = $dias;
            }
        }

        return $saida;
    }

    /** Dias que a última mensagem do cliente espera resposta no atendimento, a partir de um dia. @return array<int, int> */
    private function semResposta(int $businessId, array $contatos, Carbon $hoje): array
    {
        if ($contatos === [] || ! Schema::hasTable('conversations') || ! Schema::hasColumn('conversations', 'last_inbound_at')) {
            return [];
        }

        return Conversation::query()->where('business_id', $businessId)->whereIn('contact_id', $contatos)->whereIn('status', ['open', 'awaiting_human'])->whereNotNull('last_inbound_at')
            ->where(fn ($q) => $q->whereNull('last_outbound_at')->orWhereColumn('last_outbound_at', '<', 'last_inbound_at'))->selectRaw('contact_id, MIN(last_inbound_at) as desde')->groupBy('contact_id')
            ->pluck('desde', 'contact_id')->map(fn ($d) => (int) Carbon::parse($d)->startOfDay()->diffInDays($hoje))->filter(fn (int $d) => $d >= 1)->all();
    }

    public function porMes(Subscription $s): int
    {
        return (int) round(CicloDaAssinatura::porMes($s,
            Lancamento::comPermanentes($this->contratos->mensalidade($s), Lancamento::permanentes((int) $s->business_id, [(int) $s->id])->get($s->id, collect()))));
    }

    /** @return array<int, string> */
    private function nomes(int $businessId, array $ids): array
    {
        return DB::table('contacts')->where('business_id', $businessId)->whereIn('id', array_values(array_unique(array_filter(array_map('intval', $ids)))))
            ->get(['id', 'name', 'supplier_business_name'])->mapWithKeys(fn ($c) => [(int) $c->id => trim((string) ($c->supplier_business_name ?: $c->name))])->all();
    }
}
