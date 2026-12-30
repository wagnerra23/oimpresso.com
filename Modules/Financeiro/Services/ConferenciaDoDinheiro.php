<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Listeners\BaixarTituloDaFaturaRecorrente;
use Modules\Financeiro\Models\TituloBaixa;

/**
 * Conferência do dinheiro de UMA empresa: baixas × títulos × vendas × caixa.
 *
 * SÓ LEITURA. Não corrige, não sincroniza e não chama nenhum service que grave. Recalcula por conta
 * própria (soma de baixas, pagamentos e movimentos) e compara com o que as telas mostram. Não reusa
 * PagamentoDaVendaPeloFinanceiro nem TituloAutoService de propósito: conferir a conta com a mesma
 * função que a fez não pega o erro dela (REGRA MESTRE de valor: dois caminhos independentes).
 *
 * Dois usos:
 *  - `financeiro:conferir-dinheiro` roda por dia e avisa a equipe interna (desligado por padrão);
 *  - os testes de contrato chamam `divergencias()` depois de cada ação que mexe em dinheiro.
 *
 * `$desde` limita ao que mudou a partir daquele momento. Dado antigo importado não vira alarme todo dia.
 *
 * Tier 0 (ADR 0093): toda consulta filtra por `business_id`, recebido por parâmetro.
 */
final class ConferenciaDoDinheiro
{
    /** Diferença até meio centavo é arredondamento, não divergência. */
    private const EPS = 0.005;

    /** Pagamento que o boleto do título lança na venda: a baixa entra pela cobrança (UC-COB-14). */
    private const PREFIXO_BOLETO_DO_TITULO = 'PG-TIT-';

    private const NIVEIS = 12;

    /** @var array<string, string> chave => o que está errado, em português de quem usa */
    public const CHECAGENS = [
        'aberto_do_titulo' => 'O valor em aberto do lançamento não bate com o total menos as baixas',
        'baixa_acima_do_titulo' => 'O lançamento recebeu baixas acima do valor dele',
        'situacao_da_venda' => 'A situação da venda (paga, parcial, a receber) não bate com o que foi recebido',
        'titulo_diferente_da_venda' => 'A soma dos lançamentos da venda ou compra não bate com o total dela',
        'cobranca_de_venda_sem_valor' => 'Há conta a receber em aberto de venda que não está valendo',
        'pagamento_sem_baixa' => 'O pagamento da venda ou compra não virou baixa do mesmo valor',
        'baixa_sem_caixa' => 'A baixa do pagamento não tem o movimento de caixa do mesmo valor',
        'caixa_do_balcao' => 'O caixa do balcão conta dinheiro que a venda não tem',
        'cobranca_paga_sem_baixa' => 'A cobrança foi paga e o dinheiro não entrou em nenhum lançamento',
        'recebido_duas_vezes' => 'O mesmo recebimento entrou por dois caminhos',
        'empresa_trocada' => 'Um registro aponta para dado de outra empresa',
    ];

    /**
     * Só as checagens com divergência; vazio = tudo confere.
     *
     * @return array<string, array{total: int, diferenca: float, exemplos: list<array<string, int|float|string|null>>}>
     */
    public function divergencias(int $businessId, ?string $desde = null, int $exemplos = 5): array
    {
        if ($businessId <= 0 || ! Schema::hasTable('fin_titulos') || ! Schema::hasTable('fin_titulo_baixas')) {
            return [];
        }

        $achados = [
            'aberto_do_titulo' => $this->abertoDoTitulo($businessId, $desde),
            'baixa_acima_do_titulo' => $this->baixaAcimaDoTitulo($businessId, $desde),
            ...$this->vendasEComprasContraTitulos($businessId, $desde),
            'cobranca_de_venda_sem_valor' => $this->cobrancaDeVendaSemValor($businessId, $desde),
            'pagamento_sem_baixa' => $this->pagamentoSemBaixa($businessId, $desde),
            'baixa_sem_caixa' => $this->baixaSemCaixa($businessId, $desde),
            'caixa_do_balcao' => $this->caixaDoBalcao($businessId, $desde),
            'cobranca_paga_sem_baixa' => $this->cobrancaPagaSemBaixa($businessId, $desde),
            'recebido_duas_vezes' => $this->recebidoDuasVezes($businessId, $desde),
            'empresa_trocada' => $this->empresaTrocada($businessId, $desde),
        ];

        $saida = [];
        foreach ($achados as $chave => $linhas) {
            if ($linhas === []) {
                continue;
            }
            $saida[$chave] = [
                'total' => count($linhas),
                'diferenca' => round(array_sum(array_map(
                    fn (array $l) => abs((float) $l['esperado'] - (float) $l['encontrado']),
                    $linhas
                )), 2),
                'exemplos' => array_slice($linhas, 0, $exemplos),
            ];
        }

        return $saida;
    }

    /**
     * Aberto = total − Σ baixas (estorno entra negativo), nunca abaixo de zero. Fica de fora o
     * cancelado (a venda paga no balcão cancela o título e mantém a baixa) e o importado do sistema
     * antigo sem nenhuma baixa aqui.
     *
     * @return list<array<string, int|float|string|null>>
     */
    private function abertoDoTitulo(int $biz, ?string $desde): array
    {
        return $this->linhas(
            $this->titulosComSoma($biz, $desde)
                ->where('t.status', '<>', 'cancelado')
                ->where(fn ($q) => $q->whereNotNull('b.titulo_id')->orWhere(
                    fn ($s) => $s->whereNull('t.legacy_id')->whereIn('t.status', ['aberto', 'parcial'])
                ))
                ->whereRaw('ABS(GREATEST(t.valor_total - COALESCE(b.soma, 0), 0) - t.valor_aberto) > ?', [self::EPS])
                ->selectRaw("'titulo' AS tipo, t.id, GREATEST(t.valor_total - COALESCE(b.soma, 0), 0) AS esperado, t.valor_aberto AS encontrado")
                ->orderBy('t.id')->get()
        );
    }

    /** @return list<array<string, int|float|string|null>> */
    private function baixaAcimaDoTitulo(int $biz, ?string $desde): array
    {
        return $this->linhas(
            $this->titulosComSoma($biz, $desde)
                ->where('t.status', '<>', 'cancelado')
                ->whereRaw('b.soma - t.valor_total > ?', [self::EPS])
                ->selectRaw("'titulo' AS tipo, t.id, t.valor_total AS esperado, b.soma AS encontrado")
                ->orderBy('t.id')->get()
        );
    }

    /**
     * Venda final e compra recebida que têm título: a soma dos títulos vivos (com parcelas e as partes
     * que a baixa parcial separa) fecha com o total, e a situação da venda fecha com o recebido.
     *
     * @return array{situacao_da_venda: list<array<string, int|float|string|null>>, titulo_diferente_da_venda: list<array<string, int|float|string|null>>}
     */
    private function vendasEComprasContraTitulos(int $biz, ?string $desde): array
    {
        $situacao = $soma = [];

        DB::table('transactions as v')
            ->where('v.business_id', $biz)
            ->where(fn ($q) => $q->where(fn ($s) => $s->where('v.type', 'sell')->where('v.status', 'final'))
                ->orWhere(fn ($c) => $c->where('v.type', 'purchase')->where('v.status', 'received')))
            ->where('v.final_total', '>', 0)
            ->where(fn ($q) => $q->whereNull('v.sub_type')->orWhere('v.sub_type', '<>', 'bonificacao'))
            ->whereExists(fn ($e) => $e->selectRaw('1')->from('fin_titulos as f')->whereColumn('f.origem_id', 'v.id')
                ->where('f.business_id', $biz)->whereIn('f.origem', ['venda', 'compra'])->whereNull('f.deleted_at'))
            ->when($desde !== null, fn ($q) => $q->where(fn ($m) => $m->where('v.updated_at', '>=', $desde)
                ->orWhereExists(fn ($e) => $e->selectRaw('1')->from('fin_titulos as f')->whereColumn('f.origem_id', 'v.id')
                    ->where('f.business_id', $biz)->whereIn('f.origem', ['venda', 'compra'])->where('f.updated_at', '>=', $desde))))
            ->select(['v.id', 'v.type', 'v.final_total', 'v.payment_status'])
            ->chunkById(500, function ($vendas) use ($biz, &$situacao, &$soma): void {
                [$titulosDe, $baixadoDe] = $this->arvoreDosTitulos($biz, $vendas);
                $pagoDe = $this->pagoNaTransacao($biz, $vendas->pluck('id')->all());

                foreach ($vendas as $v) {
                    $id = (int) $v->id;
                    $total = round((float) $v->final_total, 2);
                    $tipo = $v->type === 'sell' ? 'venda' : 'compra';
                    $vivos = array_filter($titulosDe[$id] ?? [], fn ($t) => $t->status !== 'cancelado');

                    if ($vivos !== []) {
                        $somaTitulos = round(array_sum(array_map(fn ($t) => (float) $t->valor_total, $vivos)), 2);
                        if (abs($somaTitulos - $total) > self::EPS) {
                            $soma[] = ['tipo' => $tipo, 'id' => $id, 'esperado' => $total, 'encontrado' => $somaTitulos];
                        }
                    }

                    if ($v->type !== 'sell') {
                        continue;
                    }
                    // O pagamento lançado na venda também vira baixa: somar os dois contaria em dobro.
                    $recebido = round(max($baixadoDe[$id] ?? 0.0, $pagoDe[$id] ?? 0.0), 2);
                    $esperada = $recebido >= $total - self::EPS ? 'paid' : ($recebido > self::EPS ? 'partial' : 'due');
                    if ($esperada !== (string) $v->payment_status) {
                        $situacao[] = ['tipo' => 'venda', 'id' => $id, 'esperado' => $recebido,
                            'encontrado' => $v->payment_status === 'paid' ? $total : 0.0,
                            'detalhe' => sprintf('deveria ser %s e está %s', $esperada, $v->payment_status ?: 'vazia')];
                    }
                }
            }, 'v.id', 'id');

        return ['situacao_da_venda' => $situacao, 'titulo_diferente_da_venda' => $soma];
    }

    /**
     * Títulos de cada venda/compra e dos descendentes (`titulo_pai_id`), com o dinheiro já baixado.
     *
     * @param  \Illuminate\Support\Collection<int, \stdClass>  $vendas
     * @return array{0: array<int, list<\stdClass>>, 1: array<int, float>}
     */
    private function arvoreDosTitulos(int $biz, $vendas): array
    {
        $origemDe = $vendas->mapWithKeys(fn ($v) => [(int) $v->id => $v->type === 'sell' ? 'venda' : 'compra'])->all();
        $campos = ['id', 'origem', 'origem_id', 'titulo_pai_id', 'status', 'valor_total'];
        $donoDe = $titulosDe = [];

        $nivel = DB::table('fin_titulos')->where('business_id', $biz)->whereNull('deleted_at')
            ->whereIn('origem', ['venda', 'compra'])->whereIn('origem_id', array_keys($origemDe))->get($campos)
            ->filter(fn ($t) => $origemDe[(int) $t->origem_id] === $t->origem);
        foreach ($nivel as $t) {
            $donoDe[(int) $t->id] = (int) $t->origem_id;
            $titulosDe[(int) $t->origem_id][] = $t;
        }
        for ($n = 0; $n < self::NIVEIS && $nivel->isNotEmpty(); $n++) {
            $nivel = DB::table('fin_titulos')->where('business_id', $biz)->whereNull('deleted_at')
                ->whereIn('titulo_pai_id', $nivel->pluck('id')->all())->get($campos)
                ->reject(fn ($t) => isset($donoDe[(int) $t->id]));
            foreach ($nivel as $t) {
                $dono = $donoDe[(int) $t->titulo_pai_id];
                $donoDe[(int) $t->id] = $dono;
                $titulosDe[$dono][] = $t;
            }
        }

        $baixado = [];
        if ($donoDe !== []) {
            $q = DB::table('fin_titulo_baixas')->where('business_id', $biz)->whereIn('titulo_id', array_keys($donoDe))
                ->where(fn ($w) => $w->whereNull('meio_pagamento')->orWhereNotIn('meio_pagamento', TituloBaixa::MEIOS_SEM_CAIXA))
                ->groupBy('titulo_id')->selectRaw('titulo_id, SUM(valor_baixa) AS soma')->get();
            foreach ($q as $b) {
                $dono = $donoDe[(int) $b->titulo_id];
                $baixado[$dono] = ($baixado[$dono] ?? 0.0) + (float) $b->soma;
            }
        }

        return [$titulosDe, $baixado];
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, float> pago menos troco, por transação
     */
    private function pagoNaTransacao(int $biz, array $ids): array
    {
        return DB::table('transaction_payments')->where('business_id', $biz)->whereIn('transaction_id', $ids)
            ->groupBy('transaction_id')
            ->selectRaw('transaction_id, SUM(IF(is_return = 1, -1 * amount, amount)) AS pago')
            ->pluck('pago', 'transaction_id')->map(fn ($v) => (float) $v)->all();
    }

    /**
     * Orçamento, rascunho, venda cancelada ou apagada não deixa conta a receber em aberto.
     *
     * @return list<array<string, int|float|string|null>>
     */
    private function cobrancaDeVendaSemValor(int $biz, ?string $desde): array
    {
        return $this->linhas(
            DB::table('fin_titulos as t')
                ->leftJoin('transactions as v', fn ($j) => $j->on('v.id', '=', 't.origem_id')->on('v.business_id', '=', 't.business_id'))
                ->where('t.business_id', $biz)->whereNull('t.deleted_at')
                ->where('t.origem', 'venda')->whereIn('t.status', ['aberto', 'parcial'])->where('t.valor_aberto', '>', 0)
                ->where(fn ($q) => $q->whereNull('v.id')->orWhereIn('v.status', ['draft', 'cancelled']))
                ->when($desde !== null, fn ($q) => $q->where(fn ($m) => $m->where('t.updated_at', '>=', $desde)->orWhere('v.updated_at', '>=', $desde)))
                ->selectRaw("'titulo' AS tipo, t.id, 0 AS esperado, t.valor_aberto AS encontrado, COALESCE(v.status, 'venda apagada') AS detalhe")
                ->orderBy('t.id')->get()
        );
    }

    /**
     * Pagamento de venda/compra com título vivo: a baixa ativa dele tem o mesmo valor.
     *
     * @return list<array<string, int|float|string|null>>
     */
    private function pagamentoSemBaixa(int $biz, ?string $desde): array
    {
        return $this->linhas(
            DB::table('transaction_payments as p')
                ->join('transactions as v', fn ($j) => $j->on('v.id', '=', 'p.transaction_id')->on('v.business_id', '=', 'p.business_id'))
                ->leftJoinSub(
                    DB::table('fin_titulo_baixas')->where('business_id', $biz)->whereNotNull('transaction_payment_id')
                        ->groupBy('transaction_payment_id')->selectRaw('transaction_payment_id, SUM(valor_baixa) AS soma'),
                    'b', 'b.transaction_payment_id', '=', 'p.id'
                )
                ->where('p.business_id', $biz)->where('p.is_return', 0)->where('p.amount', '>', 0)
                ->whereIn('v.type', ['sell', 'purchase'])
                ->where(fn ($q) => $q->whereNull('p.transaction_no')->orWhere('p.transaction_no', 'not like', self::PREFIXO_BOLETO_DO_TITULO.'%'))
                ->whereExists(fn ($e) => $e->selectRaw('1')->from('fin_titulos as t')->whereColumn('t.origem_id', 'v.id')
                    ->where('t.business_id', $biz)->whereNull('t.deleted_at')->where('t.status', '<>', 'cancelado')
                    ->whereRaw("t.origem = IF(v.type = 'sell', 'venda', 'compra')"))
                ->whereRaw('ABS(p.amount - COALESCE(b.soma, 0)) > ?', [self::EPS])
                ->when($desde !== null, fn ($q) => $q->where('p.updated_at', '>=', $desde))
                ->selectRaw("'pagamento' AS tipo, p.id, p.amount AS esperado, COALESCE(b.soma, 0) AS encontrado")
                ->orderBy('p.id')->get()
        );
    }

    /**
     * `fin_caixa_movimentos` só recebe o que vem do pagamento da venda/compra (TituloAutoService). A
     * baixa feita direto no Financeiro não gera movimento, e isso não é divergência aqui.
     *
     * @return list<array<string, int|float|string|null>>
     */
    private function baixaSemCaixa(int $biz, ?string $desde): array
    {
        if (! Schema::hasTable('fin_caixa_movimentos')) {
            return [];
        }

        return $this->linhas(
            DB::table('fin_titulo_baixas as b')
                ->join('transaction_payments as p', fn ($j) => $j->on('p.id', '=', 'b.transaction_payment_id')->on('p.business_id', '=', 'b.business_id'))
                ->leftJoinSub(
                    DB::table('fin_caixa_movimentos')->where('business_id', $biz)->where('origem_tipo', 'titulo_baixa')
                        ->groupBy('origem_id')->selectRaw('origem_id, SUM(valor) AS soma'),
                    'm', 'm.origem_id', '=', 'b.id'
                )
                ->where('b.business_id', $biz)
                ->where('p.method', '<>', RetencaoNfseTituloService::METODO)
                ->where('b.meio_pagamento', '<>', TituloBaixa::MEIO_VALE) // US-FIN-104: o vale não é dinheiro novo.
                ->whereRaw('ABS(ABS(b.valor_baixa) - COALESCE(m.soma, 0)) > ?', [self::EPS])
                ->when($desde !== null, fn ($q) => $q->where('b.created_at', '>=', $desde))
                ->selectRaw("'baixa' AS tipo, b.id, ABS(b.valor_baixa) AS esperado, COALESCE(m.soma, 0) AS encontrado")
                ->orderBy('b.id')->get()
        );
    }

    /**
     * Só acusa o caixa que conta MAIS do que a venda recebeu. Menos é normal: o pagamento lançado
     * depois, fora do balcão, não passa pelo caixa de quem vendeu.
     *
     * @return list<array<string, int|float|string|null>>
     */
    private function caixaDoBalcao(int $biz, ?string $desde): array
    {
        if (! Schema::hasTable('cash_register_transactions')) {
            return [];
        }

        return $this->linhas(
            DB::table('cash_register_transactions as c')
                ->join('cash_registers as r', 'r.id', '=', 'c.cash_register_id')
                ->leftJoinSub(
                    DB::table('transaction_payments')->where('business_id', $biz)->groupBy('transaction_id')
                        ->selectRaw('transaction_id, SUM(IF(is_return = 1, -1 * amount, amount)) AS pago'),
                    'p', 'p.transaction_id', '=', 'c.transaction_id'
                )
                ->where('r.business_id', $biz)->whereNotNull('c.transaction_id')->whereIn('c.transaction_type', ['sell', 'refund'])
                ->when($desde !== null, fn ($q) => $q->whereIn('c.transaction_id', DB::table('cash_register_transactions as n')
                    ->join('cash_registers as nr', 'nr.id', '=', 'n.cash_register_id')->where('nr.business_id', $biz)
                    ->where('n.updated_at', '>=', $desde)->whereNotNull('n.transaction_id')->select('n.transaction_id')))
                ->groupBy('c.transaction_id')
                ->selectRaw("'venda' AS tipo, c.transaction_id AS id, MAX(COALESCE(p.pago, 0)) AS esperado, SUM(IF(c.type = 'credit', c.amount, -1 * c.amount)) AS encontrado")
                ->havingRaw('encontrado - esperado > ?', [self::EPS])
                ->orderBy('c.transaction_id')->get()
        );
    }

    /** @return list<array<string, int|float|string|null>> */
    private function cobrancaPagaSemBaixa(int $biz, ?string $desde): array
    {
        if (! Schema::hasTable('cobrancas') || ! Schema::hasColumn('fin_titulo_baixas', 'cobranca_id')) {
            return [];
        }

        return $this->linhas(
            DB::table('cobrancas as c')
                ->where('c.business_id', $biz)->where('c.status', 'paga')
                ->where(fn ($q) => $q->whereIn('c.origem_type', ['fin_titulo', 'sale'])
                    ->orWhere(fn ($m) => $m->where('c.origem_type', 'invoice')->whereExists(fn ($e) => $this->mensalidadeSemEsteDinheiro($e, $biz))))
                ->whereNotExists(fn ($e) => $e->selectRaw('1')->from('fin_titulo_baixas as b')
                    ->whereColumn('b.cobranca_id', 'c.id')->where('b.business_id', $biz))
                ->when(Schema::hasTable('fin_pagamentos_sem_destino'), fn ($q) => $q->whereNotExists(
                    fn ($e) => $e->selectRaw('1')->from('fin_pagamentos_sem_destino as s')
                        ->whereColumn('s.cobranca_id', 'c.id')->where('s.business_id', $biz)
                ))
                // Cobrança de venda baixa pelo pagamento lançado na venda (PG-COB-<id>).
                ->whereNotExists(fn ($e) => $e->selectRaw('1')->from('transaction_payments as p')
                    ->where('p.business_id', $biz)->whereRaw("p.transaction_no = CONCAT('PG-COB-', c.id)"))
                ->when($desde !== null, fn ($q) => $q->where('c.updated_at', '>=', $desde))
                ->selectRaw("'cobranca' AS tipo, c.id, COALESCE(c.valor_pago_centavos, c.valor_centavos) / 100 AS esperado, 0 AS encontrado")
                ->orderBy('c.id')->get()
        );
    }

    /**
     * A conta da mensalidade cuja cobrança `c` foi paga e segue em aberto, ou foi quitada por outro dinheiro: quem marca a
     * fatura paga pelo banco guarda nela qual cobrança pagou. A baixa antiga não guardava o id da cobrança, e essa não acusa.
     */
    private function mensalidadeSemEsteDinheiro(\Illuminate\Database\Query\Builder $q, int $biz): void
    {
        $q->selectRaw('1')->from('fin_titulos as t')->whereColumn('t.origem_id', 'c.origem_id')->where('t.business_id', $biz)
            ->where('t.origem', 'recurring')->whereNotNull('t.origem_chave')->whereNull('t.deleted_at')
            ->where(fn ($w) => $w->whereIn('t.status', ['aberto', 'parcial'])->orWhereNotExists(fn ($f) => $f->selectRaw('1')->from('rb_invoices as f')
                ->whereColumn('f.id', 'c.origem_id')->where('f.business_id', $biz)
                ->whereRaw("CAST(JSON_UNQUOTE(JSON_EXTRACT(f.metadata, '$.paga_pela_cobranca')) AS UNSIGNED) = c.id")))
            ->whereNotExists(fn ($a) => $a->selectRaw('1')->from('fin_titulo_baixas as v')->whereColumn('v.titulo_id', 't.id')
                ->where('v.business_id', $biz)->whereNull('v.cobranca_id')->where('v.observacoes', 'like', BaixarTituloDaFaturaRecorrente::OBSERVACAO.'%'));
    }

    /**
     * O mesmo título baixado pela cobrança e por um pagamento da venda; a mesma cobrança lançada duas
     * vezes na venda.
     *
     * @return list<array<string, int|float|string|null>>
     */
    private function recebidoDuasVezes(int $biz, ?string $desde): array
    {
        $duplicados = $this->linhas(
            DB::table('transaction_payments')->where('business_id', $biz)->where('transaction_no', 'like', 'PG-COB-%')
                ->groupBy('transaction_no')->havingRaw('COUNT(*) > 1')
                ->when($desde !== null, fn ($q) => $q->havingRaw('MAX(updated_at) >= ?', [$desde]))
                ->selectRaw("'pagamento' AS tipo, MAX(id) AS id, MIN(amount) AS esperado, SUM(amount) AS encontrado")->get()
        );
        if (! Schema::hasColumn('fin_titulo_baixas', 'cobranca_id')) {
            return $duplicados;
        }
        // Só conta o que ficou de pé (soma com os estornos) e passou do valor do título.
        $doisCaminhos = $this->linhas(
            $this->titulosComSoma($biz, $desde)
                ->whereRaw('b.pela_cobranca > ? AND b.pelo_pagamento > ?', [self::EPS, self::EPS])
                ->whereRaw('b.soma - t.valor_total > ?', [self::EPS])
                ->selectRaw("'titulo' AS tipo, t.id, t.valor_total AS esperado, b.soma AS encontrado")
                ->orderBy('t.id')->get()
        );

        return [...$duplicados, ...$doisCaminhos];
    }

    /**
     * Registro desta empresa que aponta para dado de outra (Tier 0).
     *
     * @return list<array<string, int|float|string|null>>
     */
    private function empresaTrocada(int $biz, ?string $desde): array
    {
        $pares = [
            ['titulo', DB::table('fin_titulos as a')->join('transactions as o', 'o.id', '=', 'a.origem_id')->whereIn('a.origem', ['venda', 'compra']), 'a.updated_at'],
            ['baixa', DB::table('fin_titulo_baixas as a')->join('fin_titulos as o', 'o.id', '=', 'a.titulo_id'), 'a.created_at'],
            ['baixa', DB::table('fin_titulo_baixas as a')->join('fin_contas_bancarias as o', 'o.id', '=', 'a.conta_bancaria_id'), 'a.created_at'],
            ['pagamento', DB::table('transaction_payments as a')->join('transactions as o', 'o.id', '=', 'a.transaction_id'), 'a.updated_at'],
        ];
        $saida = [];
        foreach ($pares as [$tipo, $q, $quando]) {
            $saida = [...$saida, ...$this->linhas(
                $q->where('a.business_id', $biz)->whereColumn('a.business_id', '<>', 'o.business_id')
                    ->when($desde !== null, fn ($w) => $w->where($quando, '>=', $desde))
                    ->selectRaw('? AS tipo, a.id, 0 AS esperado, 0 AS encontrado', [$tipo])->orderBy('a.id')->get()
            )];
        }

        return $saida;
    }

    /** Títulos da empresa com a soma líquida das baixas (total, pela cobrança e pelo pagamento). */
    private function titulosComSoma(int $biz, ?string $desde): \Illuminate\Database\Query\Builder
    {
        $cobranca = Schema::hasColumn('fin_titulo_baixas', 'cobranca_id') ? 'cobranca_id IS NOT NULL' : '0';

        return DB::table('fin_titulos as t')
            ->leftJoinSub(
                DB::table('fin_titulo_baixas')->where('business_id', $biz)->groupBy('titulo_id')->selectRaw(
                    "titulo_id, SUM(valor_baixa) AS soma, MAX(created_at) AS ultima, SUM(IF({$cobranca}, valor_baixa, 0)) AS pela_cobranca, "
                    .'SUM(IF(transaction_payment_id IS NOT NULL, valor_baixa, 0)) AS pelo_pagamento'
                ),
                'b', 'b.titulo_id', '=', 't.id'
            )
            ->where('t.business_id', $biz)->whereNull('t.deleted_at')
            ->when($desde !== null, fn ($q) => $q->where(fn ($m) => $m->where('t.updated_at', '>=', $desde)->orWhere('b.ultima', '>=', $desde)));
    }

    /**
     * @param  \Illuminate\Support\Collection<int, \stdClass>  $linhas
     * @return list<array<string, int|float|string|null>>
     */
    private function linhas($linhas): array
    {
        return array_values($linhas->map(fn ($l) => [
            'tipo' => (string) $l->tipo,
            'id' => (int) $l->id,
            'esperado' => round((float) $l->esperado, 2),
            'encontrado' => round((float) $l->encontrado, 2),
        ] + (isset($l->detalhe) ? ['detalhe' => (string) $l->detalhe] : []))->all());
    }
}
