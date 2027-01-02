<?php

declare(strict_types=1);

namespace App\Services\Sells;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `transactions.payment_status` da venda (e da compra e da despesa, US-FIN-096) depois da baixa feita no
 * Financeiro (UC-SH-19).
 *
 * O problema: a venda final ganha título a receber (`fin_titulos`, origem `venda`). Quem recebe pelo
 * Financeiro (POST /financeiro/unificado/{id}/baixar) grava `fin_titulo_baixas`, mas o núcleo calcula
 * `payment_status` só pelos `transaction_payments` (TransactionUtil::calculatePaymentStatus). A venda
 * seguia `due` e a lista de vendas discordava do Financeiro (GraficaVirtualJornadaTest, passo 8).
 *
 * O que este service faz, e só isto: grava a SITUAÇÃO (`paid` / `partial` / `due`). Não cria
 * `transaction_payments`, não mexe em título, baixa, caixa ou valor nenhum.
 *
 * Por que não lança pagamento na venda (como o boleto do título faz, UC-COB-14 · PG-TIT-): a baixa
 * parcial do Financeiro divide o título (o original cai para o restante e nasce um filho quitado). Um
 * pagamento na venda muda o `payment_status` pelo `save()`, o TransactionObserver re-sincroniza o
 * título e o `sincronizarDeTransacao` devolve o original ao valor cheio da venda — o recebível contaria
 * duas vezes. Na quitação, o mesmo `save()` cancelaria o título que acabou de ser recebido. Por isso a
 * gravação aqui é um UPDATE direto da coluna, sem evento de modelo.
 *
 * Conta (centavos inteiros, Tier 0 em toda consulta):
 *  - recebido no Financeiro = Σ `valor_baixa` (estornos entram negativos) dos títulos da venda e dos
 *    filhos deles (`titulo_pai_id`, até 12 níveis), fora as baixas sem dinheiro
 *    (`MEIOS_SEM_DINHEIRO`, igual a `TituloBaixa::MEIOS_SEM_CAIXA`: a compensação da devolução — o núcleo também não conta
 *    devolução no `payment_status` — e a perda, que quita o título sem o cliente pagar);
 *  - pago no núcleo = Σ pagamentos líquidos de troco, igual `TransactionUtil::getTotalPaid`;
 *  - situação = a mais avançada das duas. Todo pagamento do núcleo já vira baixa no título
 *    (TransactionPaymentObserver), então somar as duas contaria em dobro; tomar a maior, não.
 *
 *  - despesa (US-FIN-096): o pagamento feito em Despesas não vira baixa (ADR 0482 D1), então ali as duas SOMAM;
 *  - conta agrupada (US-FIN-096): conta o que entrou na parcela do agrupamento, na proporção da conta no grupo, e o
 *    que se compensou lá dentro (venda contra compra). Só agrupar não é receber.
 *
 * `manter()` é o outro lado: quando o núcleo recalcula (editar a venda, mexer num pagamento), ele só
 * enxerga os pagamentos e voltaria a venda para `due`. Se a situação gravada está acima do núcleo e o
 * Financeiro ainda a sustenta, ela fica. Fora disso o núcleo decide como sempre — nada muda para venda
 * que o Financeiro não recebeu.
 */
final class PagamentoDaVendaPeloFinanceiro
{
    /**
     * Baixas que quitam sem dinheiro: a compensação da devolução (DevolucaoVendaTituloService::MEIO)
     * e a perda. Cópia de `Modules\Financeiro\Models\TituloBaixa::MEIOS_SEM_CAIXA` — app/ não importa
     * de Modules/ (DependencyDirectionTest); o BaixaPorPerdaTest trava as duas listas iguais.
     */
    public const MEIOS_SEM_DINHEIRO = ['compensacao', 'perda'];

    private const MEIO = "IF(b.meio_pagamento = 'compensacao' AND b.observacoes LIKE '% retido', 'retido', b.meio_pagamento)";

    /** Mesmo limite de "restantes" do DevolucaoVendaTituloService. */
    private const NIVEIS = 12;

    private const ORDEM = ['due' => 0, 'partial' => 1, 'paid' => 2];

    /** Baixas que não são dinheiro que entrou: as de cima e o desconto concedido (que quita a venda, mas ninguém pagou). */
    private const MEIOS_SEM_ENTRADA = ['compensacao', 'perda', 'desconto'];

    /** Tipo da `transactions` => origem do título dela. */
    private const ORIGENS = ['sell' => 'venda', 'purchase' => 'compra', 'expense' => 'despesa'];

    /** Igual a `Modules\Financeiro\Services\AgrupamentoDeTitulos::PREFIXO_CHAVE`. */
    private const CHAVE_DO_GRUPO = 'agrupamento:';

    /** Igual a `LancarPagamentoDaCobrancaNaVenda::PREFIXO_TITULO`: o pagamento que o boleto do título lança na venda. */
    private const PAGAMENTO_DO_BOLETO = 'PG-TIT-';

    /**
     * Depois de uma baixa num título: acha a conta de origem dele (subindo pelos pais e, na parcela de um agrupamento,
     * por todas as contas agrupadas) e acerta a situação de cada uma.
     *
     * @return string|null a situação gravada (na parcela de agrupamento, a da primeira conta), ou null se o título não
     *                     é de venda, compra nem despesa
     */
    public function sincronizarDoTitulo(int $businessId, int $tituloId): ?string
    {
        if (! Schema::hasTable('fin_titulos')) {
            return null;
        }
        $situacoes = array_map(fn (int $id) => $this->sincronizar($businessId, $id), $this->origensDoTitulo($businessId, $tituloId));

        return $situacoes[0] ?? null;
    }

    /**
     * As `transactions` de onde o título veio, em ordem. Quem vai travá-las pergunta ANTES de abrir a transação.
     *
     * @return list<int>
     */
    public function origensDoTitulo(int $businessId, int $tituloId): array
    {
        $origens = [];
        $vistos = [];
        $fila = [$tituloId];
        for ($nivel = 0; $nivel <= self::NIVEIS && $fila !== []; $nivel++) {
            $vistos = array_merge($vistos, $fila);
            $titulos = DB::table('fin_titulos')->where('business_id', $businessId)->whereIn('id', $fila)
                ->get(['origem', 'origem_id', 'origem_chave', 'tipo', 'titulo_pai_id']);
            $fila = [];
            foreach ($titulos as $t) {
                if ($t->origem_id && self::ladoDaOrigem((string) $t->origem) === $t->tipo) {
                    $origens[] = (int) $t->origem_id;
                } elseif ($t->titulo_pai_id) {
                    $fila[] = (int) $t->titulo_pai_id;
                } elseif (str_starts_with((string) $t->origem_chave, self::CHAVE_DO_GRUPO) && $this->temAgrupamento()) {
                    array_push($fila, ...DB::table('fin_titulo_agrupamento_itens')->where('business_id', $businessId)
                        ->where('agrupamento_id', (int) substr((string) $t->origem_chave, strlen(self::CHAVE_DO_GRUPO)))
                        ->orderBy('id')->pluck('titulo_id')->map(fn ($v) => (int) $v)->all());
                }
            }
            $fila = array_values(array_diff(array_unique($fila), $vistos));
        }

        $origens = array_values(array_unique($origens));
        sort($origens);

        return $origens;
    }

    /**
     * Acerta `payment_status` da venda final, da compra ou da despesa pela mais avançada entre Financeiro e núcleo.
     * Idempotente: só escreve se mudou.
     *
     * @return string|null a situação depois, ou null se não é uma dessas contas desta empresa
     */
    public function sincronizar(int $businessId, int $transactionId): ?string
    {
        if (DB::transactionLevel() > 0) {
            return $this->acertar($businessId, $transactionId); // dentro da transação de quem chamou, que já tem as suas travas
        }
        self::temTitulos();

        // Com a conta travada, a situação sai do que o outro pedido acabou de gravar. Sem isso, quem desfazia uma parte
        // enquanto o caixa recebia o resto gravava por cima "a receber" numa venda já paga em parte (US-FIN-106).
        return DB::transaction(function () use ($businessId, $transactionId): ?string {
            $this->travar($businessId, $transactionId);

            return $this->acertar($businessId, $transactionId);
        }, 3);
    }

    private function acertar(int $businessId, int $transactionId): ?string
    {
        $venda = DB::table('transactions')->where('business_id', $businessId)->where('id', $transactionId)
            ->where(fn ($q) => $q->where(fn ($v) => $v->where('type', 'sell')->where('status', 'final'))
                ->orWhereIn('type', ['purchase', 'expense']))
            ->first(['id', 'type', 'payment_status', 'final_total', 'sub_type']);
        if ($venda === null || ($venda->type === 'sell' && $venda->sub_type === 'bonificacao')) {
            return null;
        }
        $total = self::centavos($venda->final_total);
        $financeiro = $this->situacaoNoFinanceiro($businessId, $transactionId, $total);
        if ($financeiro === null) {
            return (string) $venda->payment_status;
        }
        $nucleo = self::situacao($this->pagoNoNucleo($businessId, $transactionId), $total);
        $nova = self::ORDEM[$financeiro] > self::ORDEM[$nucleo] ? $financeiro : $nucleo;

        if ($nova !== $venda->payment_status) {
            // UPDATE direto, sem evento de modelo: o save() dispararia a re-sincronização do título
            // (ver o cabeçalho). Só a coluna da situação; nenhum valor.
            DB::table('transactions')->where('business_id', $businessId)->where('id', $transactionId)
                ->where('type', $venda->type)->update(['payment_status' => $nova]);
        }

        return $nova;
    }

    /**
     * Para `TransactionUtil::updatePaymentStatus`: a mais avançada entre a do núcleo e a do Financeiro, a mesma regra
     * do `sincronizar`. Assim a venda recebida em parte no Financeiro não volta a `due` quando um pagamento é
     * desfeito, e fica `paid` quando o resto entra pela venda. Sem consulta extra quando o núcleo dá `paid` ou quando
     * nada tinha sido recebido.
     */
    public function manter(int $businessId, int $transactionId, string $gravada, string $doNucleo, float|string|null $finalTotal): string
    {
        if (! isset(self::ORDEM[$gravada], self::ORDEM[$doNucleo]) || $doNucleo === 'paid' || $gravada === 'due') {
            return $doNucleo;
        }
        $financeiro = $this->situacaoNoFinanceiro($businessId, $transactionId, self::centavos($finalTotal));

        return $financeiro !== null && self::ORDEM[$financeiro] > self::ORDEM[$doNucleo] ? $financeiro : $doNucleo;
    }

    /**
     * Quanto falta receber da venda, em centavos: total menos o maior entre o pago no núcleo e o recebido no
     * Financeiro (a mesma conta da situação; somar contaria em dobro). Nunca negativo por causa do Financeiro.
     *
     * @param  array<int, int>  $saldoNoNucleo  venda => final_total − pago no núcleo, em centavos
     * @param  array<int, int>  $totais  venda => final_total, em centavos
     * @return array<int, int>
     */
    public function saldos(int $businessId, array $saldoNoNucleo, array $totais): array
    {
        // Para cobrar, a compensação também abate: a dívida passou para o agrupamento, ou a devolução já a reduziu.
        foreach ($this->partesRecebidas($businessId, array_keys($saldoNoNucleo)) as $id => $p) {
            $saldoNoNucleo[$id] = min($saldoNoNucleo[$id], $totais[$id] - $p['proprio'] - $p['compensado']);
        }

        return $saldoNoNucleo;
    }

    /**
     * Quanto cada venda mostra como pago, em centavos: o maior entre o pago no núcleo e o que entrou no Financeiro. É a
     * mesma conta da situação; sem ela a venda recebida pelo Financeiro dizia "Pago" e "Falta" o total ao mesmo tempo.
     *
     * @param  array<int, int>  $pagoNoNucleo  venda => pagamentos líquidos de troco, em centavos
     * @return array<int, int>
     */
    public function pagos(int $businessId, array $pagoNoNucleo): array
    {
        foreach ($this->partesRecebidas($businessId, array_keys($pagoNoNucleo)) as $id => $p) {
            $pagoNoNucleo[$id] = max($pagoNoNucleo[$id], $p['proprio'] + $p['pelo_grupo']);
        }

        return $pagoNoNucleo;
    }

    /** O que a venda mostra como pago, em reais: `pagos()` de uma só. */
    public function pago(int $businessId, int $transactionId, float $pagoNoNucleo): float
    {
        return $this->pagos($businessId, [$transactionId => self::centavos($pagoNoNucleo)])[$transactionId] / 100;
    }

    /**
     * O pago que toda tela mostra (lista, ficha, recibo, fatura, mensagem): `pago()`, sem passar do total por causa do
     * Financeiro. Vale para venda e compra. É a única regra; quem soma vendas usa `soNoFinanceiro()`, que parte dela.
     */
    public function pagoNaTela(int $businessId, int $transactionId, float $pagoNoNucleo, float $finalTotal): float
    {
        return $pagoNoNucleo >= $finalTotal ? $pagoNoNucleo
            : max($pagoNoNucleo, min($finalTotal, $this->pago($businessId, $transactionId, $pagoNoNucleo)));
    }

    /** Quanto do pago que a tela mostra é devolução abatida da conta, em reais: o cliente não pagou essa parte (UC-VSHOW-55). */
    public function porDevolucao(int $businessId, int $transactionId): float
    {
        $p = $this->partesRecebidas($businessId, [$transactionId])[$transactionId] ?? null;

        return $p === null ? 0.0 : max(0, $p['por_devolucao']) / 100;
    }

    /**
     * `completarPago()` numa lista antiga (DataTables), que lê a página dentro dela: a consulta já devolve as linhas com
     * o pago certo, em poucas consultas por página, e nenhuma por linha.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<\App\Transaction>  $consulta
     * @return \Illuminate\Database\Eloquent\Builder<\App\Transaction>
     */
    public function naConsulta(int $businessId, \Illuminate\Database\Eloquent\Builder $consulta, string $campo = 'total_paid'): \Illuminate\Database\Eloquent\Builder
    {
        return $consulta->afterQuery(function ($linhas) use ($businessId, $campo): void {
            $this->completarPago($businessId, $linhas, $campo);
        });
    }

    /**
     * `pagoNaTela()` numa lista inteira, numa consulta por lote: troca o campo do pago em cada linha.
     *
     * @param  \Illuminate\Support\Collection<int, \App\Transaction>  $linhas  com `id`, `final_total` e o campo do pago
     */
    public function completarPago(int $businessId, $linhas, string $campo = 'total_paid'): void
    {
        foreach ($linhas->chunk(500) as $lote) {
            $nucleo = $lote->mapWithKeys(fn ($r) => [(int) $r->getAttribute('id') => self::centavos($r->getAttribute($campo))])->all();
            $pagos = $this->pagos($businessId, $nucleo);
            foreach ($lote as $r) {
                $id = (int) $r->getAttribute('id');
                $pago = max($nucleo[$id], min(self::centavos($r->getAttribute('final_total')), $pagos[$id]));
                if ($pago !== $nucleo[$id]) {
                    $r->setAttribute($campo, $pago / 100);
                }
            }
        }
    }

    /**
     * Quanto, nas vendas (ou compras) de um filtro, já entrou (ou saiu) pelo Financeiro e o núcleo ainda conta em aberto.
     * Em reais, para abater do "a receber" e do "a pagar" dos totais.
     *
     * A conta agrupada com a parcela de uma devolução fica coberta por ela. Onde a devolução tem linha ou desconto
     * próprio (extrato, ficha, painel, relatórios), essa parte não entra aqui, ou descontaria duas vezes. Onde a
     * devolução não aparece (rodapé da lista, saldo do cliente), `$comDevolucao` a conta, como `pagoNaTela()` na linha.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<\App\Transaction>|\Illuminate\Database\Query\Builder  $contas  já filtrado pela empresa; não é alterado
     */
    public function recebidoSoNoFinanceiro(int $businessId, $contas, bool $comDevolucao = false): float
    {
        return array_sum(array_column($this->soNoFinanceiro($businessId, $contas, $comDevolucao), 'valor')) / 100;
    }

    /**
     * O mesmo, venda a venda, em reais. Só vêm as que têm algum valor.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<\App\Transaction>|\Illuminate\Database\Query\Builder  $contas  já filtrado pela empresa; não é alterado
     * @return array<int, float> conta => valor
     */
    public function recebidoSoNoFinanceiroPorConta(int $businessId, $contas, bool $comDevolucao = false): array
    {
        return array_map(fn (int $v): float => $v / 100, array_filter(array_map(fn (array $c): int => $c['valor'], $this->soNoFinanceiro($businessId, $contas, $comDevolucao))));
    }

    /**
     * Para fechar o dia: o que entrou só pelo Financeiro e o que a devolução abateu, cada um com quantas contas.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<\App\Transaction>|\Illuminate\Database\Query\Builder  $contas  já filtrado pela empresa; não é alterado
     * @return array{recebido: array{contas: int, valor: float}, devolvido: array{contas: int, valor: float}}
     */
    public function recebidoEDevolvido(int $businessId, $contas): array
    {
        $recebido = array_filter(array_map(fn (array $c): int => $c['valor'], $this->soNoFinanceiro($businessId, $contas)));
        $devolvido = [];
        foreach ($this->soNoFinanceiro($businessId, $contas, true) as $id => $c) {
            $devolvido[$id] = $c['valor'] - ($recebido[$id] ?? 0);
        }
        $devolvido = array_filter($devolvido);

        return [
            'recebido' => ['contas' => count($recebido), 'valor' => array_sum($recebido) / 100],
            'devolvido' => ['contas' => count($devolvido), 'valor' => array_sum($devolvido) / 100],
        ];
    }

    /**
     * O mesmo, separado por cliente ou fornecedor, em reais. Conta sem contato fica no zero.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<\App\Transaction>|\Illuminate\Database\Query\Builder  $contas  já filtrado pela empresa; não é alterado
     * @return array<int, float> contato => valor
     */
    public function recebidoSoNoFinanceiroPorContato(int $businessId, $contas, bool $comDevolucao = false): array
    {
        $porContato = [];
        foreach ($this->soNoFinanceiro($businessId, $contas, $comDevolucao) as $c) {
            $porContato[$c['contato']] = ($porContato[$c['contato']] ?? 0) + $c['valor'];
        }

        return array_map(fn (int $v): float => $v / 100, $porContato);
    }

    /**
     * Os mesmos valores como lançamentos com dia, para o extrato do contato. Quando as baixas da conta explicam o valor,
     * vai uma linha por baixa; senão (parcela de um agrupamento, por exemplo), uma só, no dia da última.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<\App\Transaction>|\Illuminate\Database\Query\Builder  $contas  já filtrado pela empresa; não é alterado
     * @return list<array{conta: int, dia: string, valor: float}>
     */
    public function lancamentosSoNoFinanceiro(int $businessId, $contas): array
    {
        $so = array_filter($this->soNoFinanceiro($businessId, $contas), fn (array $c) => $c['valor'] > 0);
        if ($so === []) {
            return [];
        }
        $contaDe = $this->titulosDaVenda($businessId, array_keys($so));
        $baixas = [];
        DB::table('fin_titulo_baixas as b')->where('b.business_id', $businessId)->whereIn('b.titulo_id', array_keys($contaDe))
            ->whereNull('b.transaction_payment_id')->whereNull('b.estorno_de_id')
            ->where(fn ($q) => $q->whereNull('b.meio_pagamento')->orWhereNotIn('b.meio_pagamento', self::MEIOS_SEM_DINHEIRO))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('fin_titulo_baixas as e')->whereColumn('e.estorno_de_id', 'b.id'))
            ->orderBy('b.data_baixa')->orderBy('b.id')->get(['b.titulo_id', 'b.data_baixa', 'b.valor_baixa'])
            ->each(function ($b) use (&$baixas, $contaDe): void {
                $baixas[$contaDe[(int) $b->titulo_id]][] = ['dia' => substr((string) $b->data_baixa, 0, 10), 'valor' => self::centavos($b->valor_baixa)];
            });
        $saida = [];
        foreach ($so as $id => $c) {
            $linhas = $baixas[$id] ?? [];
            if (array_sum(array_column($linhas, 'valor')) !== $c['valor']) {
                $linhas = [['dia' => $linhas === [] ? $c['dia'] : end($linhas)['dia'], 'valor' => $c['valor']]];
            }
            foreach ($linhas as $l) {
                $saida[] = ['conta' => $id, 'dia' => $l['dia'], 'valor' => $l['valor'] / 100];
            }
        }

        return $saida;
    }

    /**
     * Só olha conta cuja situação está paga (inteira ou em parte) sem o pagamento no núcleo que a explique; as outras o
     * núcleo já soma certo.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<\App\Transaction>|\Illuminate\Database\Query\Builder  $contas
     * @return array<int, array{contato: int, dia: string, valor: int}> conta => centavos
     */
    private function soNoFinanceiro(int $businessId, $contas, bool $comDevolucao = false): array
    {
        if (! Schema::hasTable('fin_titulos')) {
            return [];
        }
        $noNucleo = '(SELECT COALESCE(SUM(IF(rf.is_return = 1, -1 * rf.amount, rf.amount)), 0) FROM transaction_payments AS rf WHERE rf.transaction_id = transactions.id)';
        // Quem chama pode ter lido um total antes (`first()` deixa `limit 1` na consulta): aqui valem todas as contas do filtro.
        $todas = (clone $contas)->reorder();
        $consulta = $todas instanceof \Illuminate\Database\Eloquent\Builder ? $todas->toBase() : $todas;
        $consulta->limit = null;
        $consulta->offset = null;
        $saida = [];
        $consulta->where('transactions.business_id', $businessId)
            ->whereIn('transactions.payment_status', ['paid', 'partial'])
            ->whereRaw("transactions.final_total > {$noNucleo}")
            ->select(['transactions.id', 'transactions.final_total', 'transactions.contact_id', 'transactions.transaction_date'])->selectRaw("{$noNucleo} AS no_nucleo")
            ->get()->unique('id')->chunk(500)
            ->each(function ($lote) use ($businessId, $comDevolucao, &$saida): void {
                $lote = $lote->keyBy('id');
                $nucleo = $lote->map(fn ($v) => self::centavos($v->no_nucleo))->all();
                foreach ($this->partesRecebidas($businessId, array_keys($nucleo)) as $id => $p) {
                    $v = $lote[$id];
                    $pago = max($nucleo[$id], $p['proprio'] + $p['pelo_grupo'] - ($comDevolucao ? 0 : $p['por_devolucao']));
                    $saida[$id] = ['contato' => (int) $v->contact_id, 'dia' => substr((string) $v->transaction_date, 0, 10),
                        'valor' => max(0, min($pago, self::centavos($v->final_total)) - $nucleo[$id])];
                }
            });

        return $saida;
    }

    /** O que esta conta ainda aceita receber (ou pagar) na própria tela, em centavos: `saldos()` de uma só. */
    public function falta(int $businessId, int $transactionId, mixed $finalTotal): int
    {
        return $this->saldos($businessId, [$transactionId => $this->saldoNoNucleo($businessId, $transactionId, $finalTotal)],
            [$transactionId => self::centavos($finalTotal)])[$transactionId];
    }

    /**
     * Quanto o cliente ainda deve de verdade, por venda, em centavos. Diferente de `saldos()` na venda agrupada: a
     * dívida só mudou de parcela, então continua devida até o grupo ser recebido (limite de crédito, US-FIN-096).
     *
     * @param  array<int, int>  $saldoNoNucleo  venda => final_total − pago no núcleo, em centavos
     * @param  array<int, int>  $totais  venda => final_total, em centavos
     * @return array<int, int>
     */
    public function dividas(int $businessId, array $saldoNoNucleo, array $totais): array
    {
        foreach ($this->partesRecebidas($businessId, array_keys($saldoNoNucleo)) as $id => $p) {
            $saldoNoNucleo[$id] = min($saldoNoNucleo[$id], $totais[$id] - $p['proprio'] - $p['pelo_grupo'] - $p['devolvido']);
        }

        return $saldoNoNucleo;
    }

    /** `dividas()` de uma só. */
    public function divida(int $businessId, int $transactionId, mixed $finalTotal): int
    {
        return $this->dividas($businessId, [$transactionId => $this->saldoNoNucleo($businessId, $transactionId, $finalTotal)],
            [$transactionId => self::centavos($finalTotal)])[$transactionId];
    }

    /**
     * O Financeiro está instalado? Chamar ANTES de abrir a transação que vai `travar()`: esta pergunta é uma leitura
     * comum, e feita entre as duas travas fixava a foto do banco antes de o outro pedido gravar. Aí o "quanto falta"
     * vinha velho e a venda recebia de novo o que o Financeiro acabou de baixar (US-FIN-102).
     */
    public static function temTitulos(): bool
    {
        $tem = self::$temTitulos || Schema::hasTable('fin_titulos');
        self::$temTitulos = $tem && DB::connection()->getDriverName() === 'mysql'; // no sqlite dos testes a tabela vai e volta

        return $tem;
    }

    private static bool $temTitulos = false;

    /**
     * Trava a conta e os títulos dela, nesta ordem, para o "quanto falta" ser lido já com o que outro pedido gravou.
     * A baixa do Financeiro trava o título e solta antes de mexer na conta, então as duas entram em fila sem impasse.
     * Chamar dentro da transação e ANTES de qualquer leitura comum: é ela que fixa a foto do banco.
     */
    public function travar(int $businessId, int $transactionId): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return; // o sqlite dos testes não tem trava de linha
        }
        $this->travarConta($businessId, $transactionId);
        if (! self::temTitulos()) {
            return;
        }
        $vistos = [];
        $fronteira = DB::table('fin_titulos')->where('business_id', $businessId)->whereIn('origem', array_values(self::ORIGENS))
            ->where('origem_id', $transactionId)->orderBy('id')->lockForUpdate()->pluck('id')->all();
        for ($nivel = 0; $nivel < self::NIVEIS && $fronteira !== []; $nivel++) {
            $vistos = array_merge($vistos, $fronteira);
            $fronteira = array_values(array_diff(DB::table('fin_titulos')->where('business_id', $businessId)
                ->whereIn('titulo_pai_id', $fronteira)->orderBy('id')->lockForUpdate()->pluck('id')->all(), $vistos));
        }
    }

    /**
     * Para quem vai mexer em títulos (agrupar, renegociar, dar destino a um pagamento): as contas de onde eles vieram,
     * sem repetir e em ordem. Perguntar ANTES de abrir a transação e passar cada uma por `travarConta()` dentro dela.
     *
     * @param  list<int>  $tituloIds
     * @return list<int>
     */
    public function origensDosTitulos(int $businessId, array $tituloIds): array
    {
        self::temTitulos();
        $origens = array_unique(array_merge(...array_map(fn (int $id) => $this->origensDoTitulo($businessId, $id), $tituloIds)));
        sort($origens);

        return $origens;
    }

    /**
     * Só a linha da conta, sem os títulos: para quem vai esperar uma resposta de fora com ela travada. Título travado
     * segura a numeração do próximo, e com ela toda venda, compra e despesa nova da empresa. Por isso quem recebe no
     * Financeiro passa por aqui ANTES de travar o título: espera a cobrança do cartão acabar e lê o que sobrou.
     */
    public function travarConta(int $businessId, int $transactionId): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::table('transactions')->where('business_id', $businessId)->where('id', $transactionId)->lockForUpdate()->value('id');
        }
    }

    /**
     * A venda por trás de uma cobrança, para o aviso do banco travá-la antes de ler quanto falta (US-FIN-103). Perguntar
     * ANTES de abrir a transação: é leitura comum.
     */
    public function vendaDaCobranca(int $businessId, ?string $origemTipo, mixed $origemId): ?int
    {
        $venda = match (true) {
            ! $origemId => null,
            $origemTipo === 'sale' => (int) $origemId,
            $origemTipo === 'fin_titulo' && self::temTitulos() => $this->origensDoTitulo($businessId, (int) $origemId)[0] ?? null,
            default => null,
        };
        self::temTitulos();

        return $venda;
    }

    /**
     * O agrupamento vivo em que a conta está, para dizer onde receber: o número do grupo e o da parcela dele (null
     * quando tudo se compensou). null = não está agrupada.
     *
     * @return array{grupo: string, parcela: ?string}|null
     */
    public function agrupamento(int $businessId, int $transactionId): ?array
    {
        $titulos = array_keys($this->titulosDaVenda($businessId, [$transactionId]));
        if ($titulos === [] || ! $this->temAgrupamento()) {
            return null;
        }
        $g = $this->itensDeGrupoVivo($businessId, $titulos)
            ->leftJoin('fin_titulos as n', fn ($j) => $j->on('n.id', '=', 'g.titulo_id')->on('n.business_id', '=', 'g.business_id'))
            ->orderByDesc('g.id')->first(['g.numero as grupo', 'n.numero as parcela']);

        return $g === null ? null : ['grupo' => (string) $g->grupo, 'parcela' => $g->parcela === null ? null : (string) $g->parcela];
    }

    /** A frase que a tela mostra quando a conta se recebe no acordo ou no agrupamento, e não nela; nula se não está em nenhum. */
    public function ondeReceber(int $businessId, int $transactionId): ?string
    {
        $g = $this->agrupamento($businessId, $transactionId);
        if ($g === null) {
            return null;
        }

        return "Esta conta está no agrupamento {$g['grupo']}: "
            .($g['parcela'] === null ? 'desfaça o agrupamento no Financeiro antes de mexer nela.' : "dê a baixa na parcela {$g['parcela']}, no Financeiro.");
    }

    /** null = sem título de venda (Financeiro desligado ou venda sem título): quem decide é o núcleo. */
    private function situacaoNoFinanceiro(int $businessId, int $transactionId, int $total): ?string
    {
        if ($total <= 0) {
            return null;
        }
        $p = $this->partesRecebidas($businessId, [$transactionId])[$transactionId] ?? null;

        return $p === null ? null : self::situacao($p['proprio'] + $p['pelo_grupo'], $total);
    }

    /**
     * O que o Financeiro sabe de cada conta, em centavos. Conta sem título não vem.
     *  - proprio: baixas dos títulos dela e dos filhos (fora `MEIOS_SEM_DINHEIRO`); na despesa, mais o pago em Despesas;
     *  - compensado: baixas de compensação (agrupamento e devolução);
     *  - devolvido: a parte da compensação que é devolução (o resto é agrupamento);
     *  - pelo_grupo: o que já foi coberto na parcela do agrupamento, na proporção da conta;
     *  - por_devolucao: quanto do `pelo_grupo` foi coberto por uma parcela de devolução, e não por dinheiro.
     *
     * @param  list<int>  $transactionIds
     * @return array<int, array{proprio: int, compensado: int, devolvido: int, pelo_grupo: int, por_devolucao: int}>
     */
    private function partesRecebidas(int $businessId, array $transactionIds): array
    {
        if ($transactionIds === [] || ! Schema::hasTable('fin_titulos') || ! Schema::hasTable('fin_titulo_baixas')) {
            return [];
        }
        $vendaDe = $this->titulosDaVenda($businessId, $transactionIds);
        if ($vendaDe === []) {
            return [];
        }
        $contas = array_values(array_unique($vendaDe));
        $partes = array_fill_keys($contas, ['proprio' => 0, 'compensado' => 0, 'devolvido' => 0, 'pelo_grupo' => 0, 'por_devolucao' => 0]);
        foreach ($this->baixasDosTitulos($businessId, array_keys($vendaDe)) as $b) {
            if (! in_array($b['meio'], self::MEIOS_SEM_DINHEIRO, true)) {
                $partes[$vendaDe[$b['titulo']]]['proprio'] += $b['valor'];
            } elseif ($b['meio'] === 'compensacao') {
                $partes[$vendaDe[$b['titulo']]]['compensado'] += $b['valor'];
                $partes[$vendaDe[$b['titulo']]]['devolvido'] += $b['valor'];
            }
        }
        foreach ($this->pelosGrupos($businessId, array_keys($vendaDe)) as $titulo => $g) {
            $partes[$vendaDe[$titulo]]['devolvido'] -= $g['no_grupo'];
            $partes[$vendaDe[$titulo]]['pelo_grupo'] += $g['coberto'];
            $partes[$vendaDe[$titulo]]['por_devolucao'] += $g['por_devolucao'];
        }

        $despesas = DB::table('transactions')->where('business_id', $businessId)->whereIn('id', $contas)->where('type', 'expense')->pluck('id');
        if ($despesas->isNotEmpty()) {
            DB::table('transaction_payments')->whereIn('transaction_id', $despesas)->groupBy('transaction_id')
                ->selectRaw('transaction_id, SUM(IF(is_return = 1, -amount, amount)) AS pago')->get()
                ->each(function ($r) use (&$partes): void {
                    $partes[(int) $r->transaction_id]['proprio'] += self::centavos($r->pago);
                });
        }

        return $partes;
    }

    /**
     * Baixas dos títulos, em centavos, já com o sinal certo: o troco lançado como pagamento de volta (`is_return`) sai
     * da conta, como no núcleo. A baixa dele já nasceu positiva (antes da US-FIN-096) e hoje nasce negativa, daí o ABS.
     * `desconto` é a parte do valor de que se abriu mão na baixa: está no `valor`, que quita o título, mas ninguém pagou.
     *
     * @param  list<int>  $titulos
     * @return list<array{titulo: int, meio: string, valor: int, desconto: int}>
     */
    private function baixasDosTitulos(int $businessId, array $titulos): array
    {
        return array_values(DB::table('fin_titulo_baixas as b')->where('b.business_id', $businessId)->whereIn('b.titulo_id', $titulos)
            ->leftJoin('transaction_payments as tp', fn ($j) => $j->on('tp.id', '=', 'b.transaction_payment_id')->on('tp.business_id', '=', 'b.business_id'))
            // Editar a venda já apagou pagamentos em massa, sem evento: a baixa daquele pagamento ficou, mas o dinheiro não.
            ->where(fn ($q) => $q->whereNull('b.transaction_payment_id')->orWhereNotNull('tp.id'))
            // O imposto retido do fornecedor quita a parte dele: a empresa paga à Receita, e a compra não fica devendo.
            ->groupBy('b.titulo_id', 'b.transaction_payment_id', 'tp.is_return', 'meio')
            ->orderByRaw('MIN(b.id)') // na ordem em que o dinheiro entrou
            ->selectRaw('b.titulo_id, '.self::MEIO.' AS meio, IF(tp.is_return = 1, -ABS(SUM(b.valor_baixa)), SUM(b.valor_baixa)) AS soma, SUM(b.desconto) AS abatido')
            ->get()->map(fn ($r) => ['titulo' => (int) $r->titulo_id, 'meio' => (string) $r->meio, 'valor' => self::centavos($r->soma), 'desconto' => self::centavos($r->abatido)])->all());
    }

    /**
     * Para cada título que está num agrupamento vivo: quanto dele entrou no grupo, quanto disso já foi coberto (dinheiro
     * na parcela do grupo mais o que se compensou lá dentro) e quanto entrou em dinheiro. Centavos.
     *
     * Exemplo: a receber 60 + 40 contra a pagar 20 dá parcela de 80. O lado a pagar está coberto na hora. Do lado a
     * receber, 20 de 100 já se compensaram; recebidos os 80, estão cobertos os 100.
     *
     * @param  list<int>  $titulos
     * `por_devolucao` é a parte do coberto que veio de uma parcela de devolução no outro lado do grupo.
     *
     * `meios` é o `dinheiro` separado por meio de pagamento, na proporção do que entrou na parcela.
     *
     * @return array<int, array{no_grupo: int, coberto: int, dinheiro: int, por_devolucao: int, meios: array<string, int>, so_desconto: int}>
     */
    private function pelosGrupos(int $businessId, array $titulos, int $nivel = 0): array
    {
        if ($titulos === [] || $nivel > self::NIVEIS || ! $this->temAgrupamento()) {
            return [];
        }
        $itens = $this->itensDeGrupoVivo($businessId, $titulos)->get(['i.id', 'i.titulo_id', 'i.tipo', 'i.valor', 'i.agrupamento_id', 'g.titulo_id as parcela']);
        $saida = [];
        foreach ($itens->groupBy('agrupamento_id') as $grupo => $doGrupo) {
            // O grupo inteiro, e não só os títulos pedidos: a sobra de centavos cai sempre na mesma conta.
            $lados = DB::table('fin_titulo_agrupamento_itens')->where('business_id', $businessId)->where('agrupamento_id', $grupo)
                ->orderBy('id')->get(['id', 'tipo', 'valor'])->groupBy('tipo')->map(fn ($l) => $l->mapWithKeys(fn ($i) => [(int) $i->id => self::centavos($i->valor)])->all());
            $receber = array_sum($lados['receber'] ?? []);
            $pagar = array_sum($lados['pagar'] ?? []);
            $maior = max($receber, $pagar);
            $deDevolucao = DB::table('fin_titulo_agrupamento_itens as i')->join('fin_titulos as t', fn ($j) => $j->on('t.id', '=', 'i.titulo_id')->on('t.business_id', '=', 'i.business_id'))
                ->where('i.business_id', $businessId)->where('i.agrupamento_id', $grupo)->where('t.origem_chave', 'like', 'devolucao%')
                ->groupBy('i.tipo')->selectRaw('i.tipo, SUM(i.valor) AS soma')->pluck('soma', 'tipo')->map(fn ($v) => self::centavos($v));
            $naParcela = $this->recebidoNoGrupo($businessId, (int) $grupo, $doGrupo->first()->parcela, abs($receber - $pagar), $nivel + 1);
            $partes = [];
            foreach ($doGrupo->pluck('tipo')->unique() as $tipo) {
                $ehMaior = ($tipo === 'receber' ? $receber : $pagar) === $maior;
                $doOutroLado = (int) ($deDevolucao[$tipo === 'receber' ? 'pagar' : 'receber'] ?? 0);
                $partes[$tipo] = [
                    'coberto' => self::repartir($lados[$tipo], $ehMaior ? min($receber, $pagar) + $naParcela['coberto'] : $maior, $maior),
                    'dinheiro' => self::repartir($lados[$tipo], $ehMaior ? $naParcela['dinheiro'] : 0, $maior),
                    'so_desconto' => self::repartir($lados[$tipo], $ehMaior ? $naParcela['so_desconto'] : 0, $maior),
                    'por_devolucao' => self::repartir($lados[$tipo], $ehMaior ? min($doOutroLado, $receber, $pagar) : $doOutroLado, $maior),
                ];
            }
            foreach ($doGrupo as $i) {
                $meios = $saida[(int) $i->titulo_id]['meios'] ?? [];
                // Acordo com acréscimo recebe mais do que a conta vale: a nota leva só a parte da conta.
                $daConta = min($partes[$i->tipo]['dinheiro'][(int) $i->id], $partes[$i->tipo]['coberto'][(int) $i->id]);
                foreach (self::porMeio($naParcela['meios'], $daConta) as $meio => $v) {
                    $meios[$meio] = ($meios[$meio] ?? 0) + $v;
                }
                $saida[(int) $i->titulo_id] = [
                    'no_grupo' => self::centavos($i->valor) + ($saida[(int) $i->titulo_id]['no_grupo'] ?? 0),
                    'coberto' => $partes[$i->tipo]['coberto'][(int) $i->id] + ($saida[(int) $i->titulo_id]['coberto'] ?? 0),
                    'dinheiro' => $partes[$i->tipo]['dinheiro'][(int) $i->id] + ($saida[(int) $i->titulo_id]['dinheiro'] ?? 0),
                    'por_devolucao' => $partes[$i->tipo]['por_devolucao'][(int) $i->id] + ($saida[(int) $i->titulo_id]['por_devolucao'] ?? 0),
                    'meios' => $meios,
                    'so_desconto' => $partes[$i->tipo]['so_desconto'][(int) $i->id] + ($saida[(int) $i->titulo_id]['so_desconto'] ?? 0),
                ];
            }
        }

        return $saida;
    }

    /**
     * Reparte `$parte` de `$todo` entre as contas de um lado do grupo, na proporção de cada uma, sem perder centavo: o que
     * a divisão deixa sobrar vai um a um, da última conta para trás, e nenhuma passa do próprio valor.
     *
     * Exemplo: 120,00 em 3 contas de 100,00 e um lado de 300,00 dá 40,00 a cada; em 33,33 + 33,33 + 33,34 e 55,00 de 100,00,
     * dá 18,33 + 18,33 + 18,34. Só as partes inteiras somariam 54,99.
     *
     * @template K of array-key
     *
     * @param  array<K, int>  $valores  item => centavos, na ordem do grupo
     * @return array<K, int> item => centavos
     */
    private static function repartir(array $valores, int $parte, int $todo): array
    {
        if ($parte >= $todo) {
            return $valores;
        }
        $parte = max(0, $parte);
        $saida = array_map(fn (int $v): int => intdiv($v * $parte, $todo), $valores);
        $sobra = intdiv(array_sum($valores) * $parte, $todo) - array_sum($saida);
        foreach (array_reverse(array_keys($valores)) as $id) {
            if ($sobra <= 0) {
                break;
            }
            if ($saida[$id] < $valores[$id]) {
                $saida[$id]++;
                $sobra--;
            }
        }

        return $saida;
    }

    /**
     * A parte de uma conta no que entrou na parcela do grupo, separada pelos mesmos meios. O estornado já saiu na soma.
     *
     * @param  array<string, int>  $meios
     * @return array<string, int> meio => centavos
     */
    private static function porMeio(array $meios, int $parte): array
    {
        $meios = array_filter($meios, fn (int $v) => $v > 0);

        return $meios === [] || $parte <= 0 ? [] : array_filter(self::repartir($meios, $parte, array_sum($meios)));
    }

    /**
     * O que entrou na parcela nova do grupo, que também pode estar noutro grupo. A renegociação (`agrupamento:{id}:p1`,
     * `:p2`, entrada `:e`) tem várias, e o total delas muda com o acréscimo e o desconto: o coberto é a proporção do que se
     * trocou (`$trocado`), e só fecha com todas pagas (UC-VLOJ-610).
     *
     * `meios` é o mesmo dinheiro separado por meio de pagamento, com o desconto dado na baixa à parte, na chave `desconto`.
     * `so_desconto` é o quitado por uma baixa só de desconto, que não está no dinheiro.
     *
     * @return array{coberto: int, dinheiro: int, meios: array<string, int>, so_desconto: int}
     */
    private function recebidoNoGrupo(int $businessId, int $grupo, mixed $parcela, int $trocado, int $nivel): array
    {
        $soma = ['coberto' => 0, 'dinheiro' => 0, 'meios' => [], 'so_desconto' => 0];
        $titulos = DB::table('fin_titulos')->where('business_id', $businessId)->whereNull('deleted_at')->where('status', '!=', 'cancelado')
            ->where('origem_chave', 'like', self::CHAVE_DO_GRUPO.$grupo.':%')->pluck('valor_total', 'id');
        $varias = $titulos->isNotEmpty();
        if ($varias && $parcela !== null && ! $titulos->has($parcela)) {
            // Na rotina Renegociar a primeira parcela é a própria conta do grupo, sem `:` na chave (US-FIN-100).
            $titulos->put((int) $parcela, DB::table('fin_titulos')->where('business_id', $businessId)->where('id', $parcela)->value('valor_total'));
        }
        $ids = $varias ? $titulos->keys()->map(fn ($id) => (int) $id)->all() : ($parcela === null ? [] : [(int) $parcela]);
        if ($ids === []) {
            return $soma;
        }
        $total = self::centavos($titulos->sum(fn ($v) => (float) $v));
        if ($varias) {
            // A baixa em partes separa um pedaço da parcela num título novo, que continua sendo do acordo.
            for ($n = 0, $pais = $ids; $n < self::NIVEIS && $pais !== []; $n++) {
                $filhos = DB::table('fin_titulos')->where('business_id', $businessId)->whereNull('deleted_at')->where('status', '!=', 'cancelado')
                    ->whereIn('titulo_pai_id', $pais)->whereNotIn('id', $ids)->pluck('valor_total', 'id');
                $pais = $filhos->keys()->map(fn ($id) => (int) $id)->all();
                $ids = array_merge($ids, $pais);
                $total += self::centavos($filhos->sum(fn ($v) => (float) $v));
            }
        }
        foreach ($this->baixasDosTitulos($businessId, $ids) as $b) {
            $soma['coberto'] += in_array($b['meio'], self::MEIOS_SEM_DINHEIRO, true) ? 0 : $b['valor'];
            if (! in_array($b['meio'], self::MEIOS_SEM_ENTRADA, true)) {
                $soma['dinheiro'] += $b['valor'];
                $desconto = min(max(0, $b['valor']), max(0, $b['desconto']));
                $soma['meios'][$b['meio']] = ($soma['meios'][$b['meio']] ?? 0) + $b['valor'] - $desconto;
                $soma['meios']['desconto'] = ($soma['meios']['desconto'] ?? 0) + $desconto;
            } elseif ($b['meio'] === 'desconto') {
                $soma['so_desconto'] += $b['valor'];
            }
        }
        foreach ($this->pelosGrupos($businessId, $ids, $nivel) as $g) {
            $soma['coberto'] += $g['coberto'];
            $soma['dinheiro'] += $g['dinheiro'];
            $soma['so_desconto'] += $g['so_desconto'];
            foreach ($g['meios'] as $meio => $v) {
                $soma['meios'][$meio] = ($soma['meios'][$meio] ?? 0) + $v;
            }
        }
        if ($varias) {
            $soma['coberto'] = $soma['coberto'] >= $total ? $trocado : intdiv($trocado * max(0, $soma['coberto']), max(1, $total));
        }

        return $soma;
    }

    /** @param list<int> $titulos */
    private function itensDeGrupoVivo(int $businessId, array $titulos): \Illuminate\Database\Query\Builder
    {
        return DB::table('fin_titulo_agrupamento_itens as i')
            ->join('fin_titulo_agrupamentos as g', fn ($j) => $j->on('g.id', '=', 'i.agrupamento_id')->on('g.business_id', '=', 'i.business_id'))
            ->where('i.business_id', $businessId)->whereIn('i.titulo_id', $titulos)
            // O desconto do acordo já é baixa do próprio título: contá-lo aqui também somaria duas vezes.
            ->whereIn('i.tipo', ['receber', 'pagar'])->whereNull('i.estorno_baixa_id')->whereNull('g.desfeito_em');
    }

    private function temAgrupamento(): bool
    {
        return Schema::hasTable('fin_titulo_agrupamentos') && Schema::hasTable('fin_titulo_agrupamento_itens');
    }

    /**
     * Recebido de cada título a receber das vendas, em centavos, com os pedaços da baixa em partes somados a ele
     * (US-FIN-096, comissão por parcela). `coberto` inclui o que se compensou num agrupamento; `dinheiro`, não.
     *
     * @param  list<int>  $transactionIds
     * @return array<int, array{total: int, coberto: int, dinheiro: int, sem_dinheiro: int}> título da venda => partes
     */
    public function recebidoPorTitulo(int $businessId, array $transactionIds): array
    {
        $familia = $this->familiaDosTitulos($businessId, $transactionIds);
        if ($familia === [] || ! Schema::hasTable('fin_titulo_baixas')) {
            return [];
        }
        $saida = array_fill_keys(array_values(array_unique($familia)), ['total' => 0, 'coberto' => 0, 'dinheiro' => 0, 'sem_dinheiro' => 0]);
        DB::table('fin_titulos')->where('business_id', $businessId)->whereIn('id', array_keys($familia))->where('status', '!=', 'cancelado')
            ->get(['id', 'valor_total'])->each(function ($t) use (&$saida, $familia): void {
                $saida[$familia[(int) $t->id]]['total'] += self::centavos($t->valor_total);
            });
        foreach ($this->baixasDosTitulos($businessId, array_keys($familia)) as $b) {
            $semDinheiro = in_array($b['meio'], self::MEIOS_SEM_DINHEIRO, true);
            $saida[$familia[$b['titulo']]]['sem_dinheiro'] += $semDinheiro ? $b['valor'] : 0;
            $saida[$familia[$b['titulo']]]['coberto'] += $semDinheiro ? 0 : $b['valor'];
            $saida[$familia[$b['titulo']]]['dinheiro'] += in_array($b['meio'], self::MEIOS_SEM_ENTRADA, true) ? 0 : $b['valor'];
        }
        foreach ($this->pelosGrupos($businessId, array_keys($familia)) as $titulo => $g) {
            $saida[$familia[$titulo]]['coberto'] += $g['coberto'];
            $saida[$familia[$titulo]]['dinheiro'] += $g['dinheiro'];
        }

        return $saida;
    }

    /**
     * Dinheiro que entrou pelo Financeiro no período, por venda, em centavos: só as baixas que não vieram de um
     * pagamento da venda (essas já estão em `transaction_payments`). O recebido na parcela de um agrupamento é
     * repartido entre as contas a receber dele, sem perder centavo (US-FIN-096, comissão por recebido).
     *
     * @return array<int, int> venda => centavos
     */
    public function entradasForaDaVenda(int $businessId, ?string $inicio, ?string $fim): array
    {
        if (! Schema::hasTable('fin_titulos') || ! Schema::hasTable('fin_titulo_baixas')) {
            return [];
        }
        $baixas = DB::table('fin_titulo_baixas')->where('business_id', $businessId)
            // Parcela de acordo recebida no balcão tem pagamento, mas sem venda: também é entrada fora dela (UC-VLOJ-631).
            ->where(fn ($q) => $q->whereNull('transaction_payment_id')->orWhereExists(fn ($p) => $p->selectRaw('1')->from('transaction_payments as tp')
                ->whereColumn('tp.id', 'fin_titulo_baixas.transaction_payment_id')->where('tp.business_id', $businessId)->whereNull('tp.transaction_id')))
            ->where(fn ($q) => $q->whereNull('meio_pagamento')->orWhereNotIn('meio_pagamento', self::MEIOS_SEM_ENTRADA))
            ->when($inicio !== null && $fim !== null, fn ($q) => $q->whereBetween('data_baixa', [$inicio, $fim]))
            ->groupBy('titulo_id', 'cobranca_id')->selectRaw('titulo_id, cobranca_id, SUM(valor_baixa) AS soma')->get();
        $porTitulo = $this->semOBoletoJaLancado($businessId, $baixas)
            ->groupBy('titulo_id')->map(fn ($bs) => (int) $bs->sum(fn ($b) => self::centavos($b->soma)))->filter()->all();

        $porVenda = [];
        for ($nivel = 0; $nivel <= self::NIVEIS && $porTitulo !== []; $nivel++) {
            $acima = [];
            foreach (array_chunk(array_keys($porTitulo), 1000) as $ids) {
                $titulos = DB::table('fin_titulos')->where('business_id', $businessId)->whereIn('id', $ids)->where('tipo', 'receber')
                    ->where('status', '!=', 'cancelado')->get(['id', 'origem', 'origem_id', 'origem_chave', 'titulo_pai_id']);
                foreach ($titulos as $t) {
                    $valor = $porTitulo[(int) $t->id];
                    if ($t->origem === 'venda' && $t->origem_id) {
                        $porVenda[(int) $t->origem_id] = ($porVenda[(int) $t->origem_id] ?? 0) + $valor;
                    } elseif ($t->titulo_pai_id) {
                        $acima[(int) $t->titulo_pai_id] = ($acima[(int) $t->titulo_pai_id] ?? 0) + $valor;
                    } elseif (str_starts_with((string) $t->origem_chave, self::CHAVE_DO_GRUPO) && $this->temAgrupamento()) {
                        $itens = DB::table('fin_titulo_agrupamento_itens')->where('business_id', $businessId)->where('tipo', 'receber')
                            ->where('agrupamento_id', (int) substr((string) $t->origem_chave, strlen(self::CHAVE_DO_GRUPO)))
                            ->orderBy('id')->get(['titulo_id', 'valor'])->map(fn ($i) => ['titulo' => (int) $i->titulo_id, 'peso' => self::centavos($i->valor)])->all();
                        $peso = array_sum(array_column($itens, 'peso'));
                        $resta = $valor;
                        foreach ($itens as $k => $i) {
                            $parte = $k === count($itens) - 1 ? $resta : intdiv($valor * $i['peso'], max(1, $peso));
                            $resta -= $parte;
                            $acima[$i['titulo']] = ($acima[$i['titulo']] ?? 0) + $parte;
                        }
                    }
                }
            }
            $porTitulo = $acima;
        }

        return $porVenda;
    }

    /**
     * O boleto do título também lança o pagamento na venda (PG-TIT-): contar a baixa dele somaria duas vezes.
     *
     * @param  \Illuminate\Support\Collection<int, \stdClass>  $baixas  com `cobranca_id`
     * @return \Illuminate\Support\Collection<int, \stdClass>
     */
    private function semOBoletoJaLancado(int $businessId, \Illuminate\Support\Collection $baixas): \Illuminate\Support\Collection
    {
        $cobrancas = $baixas->pluck('cobranca_id')->filter()->map(fn ($v) => self::PAGAMENTO_DO_BOLETO.$v)->unique();
        $jaNaVenda = $cobrancas->isEmpty() ? [] : DB::table('transaction_payments')->where('business_id', $businessId)
            ->whereIn('transaction_no', $cobrancas->values()->all())->pluck('transaction_no')->flip()->all();

        return $baixas->reject(fn ($b) => $b->cobranca_id !== null && isset($jaNaVenda[self::PAGAMENTO_DO_BOLETO.$b->cobranca_id]));
    }

    /**
     * As baixas feitas no Financeiro nos títulos de cada venda, para a tela dizer quando, como e quanto entrou. Fora:
     * a que veio de um pagamento da venda ou do boleto que já lançou nela (estão em `transaction_payments`), a estornada
     * e a que quitou sem dinheiro. O recebido na parcela de um agrupamento não vem: a baixa é do grupo, não da venda.
     * Em lote: o mesmo número de consultas para uma venda ou para a página inteira.
     *
     * @param  list<int>  $transactionIds
     * @return array<int, list<array{id: int, data: string, meio: string, valor: float}>> venda => baixas, da mais antiga à mais nova
     */
    public function recebimentosForaDaVenda(int $businessId, array $transactionIds): array
    {
        if ($transactionIds === [] || ! Schema::hasTable('fin_titulos') || ! Schema::hasTable('fin_titulo_baixas')) {
            return [];
        }
        $vendaDe = $this->titulosDaVenda($businessId, $transactionIds);
        if ($vendaDe === []) {
            return [];
        }
        $baixas = $this->baixasForaDaVenda($businessId, array_keys($vendaDe))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('fin_titulo_baixas as e')->whereColumn('e.estorno_de_id', 'b.id'))
            ->orderBy('b.data_baixa')->orderBy('b.id')->get(['b.id', 'b.titulo_id', 'b.data_baixa', 'b.valor_baixa', 'b.meio_pagamento', 'b.cobranca_id']);
        $porVenda = [];
        foreach ($this->semOBoletoJaLancado($businessId, $baixas) as $b) {
            $porVenda[$vendaDe[(int) $b->titulo_id]][] = ['id' => (int) $b->id, 'data' => substr((string) $b->data_baixa, 0, 10),
                'meio' => (string) $b->meio_pagamento, 'valor' => self::centavos($b->valor_baixa) / 100];
        }

        return $porVenda;
    }

    /**
     * Como a venda foi quitada fora dela, para a nota fiscal dizer o pagamento certo (UC-FNFE-149). Parte das mesmas
     * baixas de `recebimentosForaDaVenda()`, que a ficha mostra, e soma a parte da venda no que entrou na parcela de um
     * agrupamento. O desconto dado na baixa sai do recebido: o cliente não pagou essa parte.
     *
     *  - recebido: dinheiro que entrou, por meio; `pelo_banco` = veio de uma cobrança emitida (boleto, Pix com QR próprio);
     *  - sem_dinheiro: o que deixou de ser devido sem o cliente pagar (desconto, devolução, encontro de contas). A perda
     *    não entra: ali o cliente ficou devendo.
     *
     * @return array{recebido: list<array{meio: string, valor: int, pelo_banco: bool}>, sem_dinheiro: array<string, int>} centavos
     */
    public function comoFoiQuitada(int $businessId, int $transactionId): array
    {
        $saida = ['recebido' => [], 'sem_dinheiro' => []];
        if (! Schema::hasTable('fin_titulos') || ! Schema::hasTable('fin_titulo_baixas')) {
            return $saida;
        }
        $titulos = array_keys($this->titulosDaVenda($businessId, [$transactionId]));
        if ($titulos === []) {
            return $saida;
        }
        $vivas = $this->baixasForaDaVenda($businessId, $titulos)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('fin_titulo_baixas as e')->whereColumn('e.estorno_de_id', 'b.id'))
            ->orderBy('b.data_baixa')->orderBy('b.id')->get(['b.valor_baixa', 'b.desconto', 'b.meio_pagamento', 'b.cobranca_id']);
        $semDinheiro = ['desconto' => 0, 'compensacao' => 0];
        foreach ($this->semOBoletoJaLancado($businessId, $vivas) as $b) {
            $valor = self::centavos($b->valor_baixa);
            $desconto = $b->meio_pagamento === 'desconto' ? $valor : min($valor, max(0, self::centavos($b->desconto)));
            $semDinheiro['desconto'] += $desconto;
            if ($valor > $desconto) {
                $saida['recebido'][] = ['meio' => (string) $b->meio_pagamento, 'valor' => $valor - $desconto, 'pelo_banco' => $b->cobranca_id !== null];
            }
        }
        foreach ($this->pelosGrupos($businessId, $titulos) as $g) {
            foreach (array_diff_key($g['meios'], ['desconto' => 0]) as $meio => $v) {
                $saida['recebido'][] = ['meio' => (string) $meio, 'valor' => $v, 'pelo_banco' => false];
            }
            $resto = max(0, $g['coberto'] - array_sum($g['meios']));
            $soDesconto = min($resto, max(0, $g['so_desconto']));
            $semDinheiro['desconto'] += ($g['meios']['desconto'] ?? 0) + $soDesconto;
            $semDinheiro['compensacao'] += $resto - $soDesconto;
        }
        $semDinheiro['compensacao'] += max(0, $this->partesRecebidas($businessId, [$transactionId])[$transactionId]['devolvido'] ?? 0);
        $saida['sem_dinheiro'] = array_filter($semDinheiro);

        return $saida;
    }

    /**
     * Baixas que a venda não tem entre os pagamentos dela, também as que foram desfeitas depois; a linha do estorno não vem.
     *
     * @param  list<int>  $titulos
     */
    private function baixasForaDaVenda(int $businessId, array $titulos): \Illuminate\Database\Query\Builder
    {
        return DB::table('fin_titulo_baixas as b')->where('b.business_id', $businessId)->whereIn('b.titulo_id', $titulos)
            ->whereNull('b.transaction_payment_id')->whereNull('b.estorno_de_id')->whereNotIn('b.meio_pagamento', self::MEIOS_SEM_DINHEIRO);
    }

    /**
     * Para o Histórico da venda (UC-SH-32): os recebimentos de `recebimentosForaDaVenda()`, mais os que foram desfeitos e a
     * linha de cada estorno. O estorno de um pagamento da própria venda não vem, como o pagamento também não veio.
     * `quando` é a hora do registro no fuso da empresa: quem preenche a coluna é o relógio do banco, que em produção é UTC.
     *
     * @return list<array{id: int, desfeito: bool, quando: string, data: string, meio: string, valor: float, acrescimo: float, desconto: float, quem: int}> do mais novo ao mais antigo
     */
    public function historicoForaDaVenda(int $businessId, int $transactionId): array
    {
        $titulos = array_keys($this->titulosDaVenda($businessId, [$transactionId]));
        if ($titulos === [] || ! Schema::hasTable('fin_titulo_baixas')) {
            return [];
        }
        $colunas = 'b.id, b.estorno_de_id, b.data_baixa, b.meio_pagamento, b.cobranca_id, b.created_by, UNIX_TIMESTAMP(b.created_at) AS registrada,'
            .' ABS(b.valor_baixa) AS valor, ABS(b.multa + b.juros) AS acrescimo, ABS(b.desconto) AS desconto';
        $recebidas = $this->semOBoletoJaLancado($businessId, $this->baixasForaDaVenda($businessId, $titulos)->selectRaw($colunas)->get());
        $estornos = DB::table('fin_titulo_baixas as b')->where('b.business_id', $businessId)
            ->whereIn('b.estorno_de_id', $recebidas->pluck('id')->all())->selectRaw($colunas)->get();

        return $recebidas->concat($estornos)->sortByDesc('id')->map(fn ($b) => [
            'id' => (int) $b->id,
            'desfeito' => $b->estorno_de_id !== null,
            'quando' => \Illuminate\Support\Carbon::createFromTimestamp((int) $b->registrada, config('app.timezone'))->format('Y-m-d\TH:i:s'),
            'data' => substr((string) $b->data_baixa, 0, 10),
            'meio' => (string) $b->meio_pagamento,
            'valor' => self::centavos($b->valor) / 100,
            'acrescimo' => self::centavos($b->acrescimo) / 100,
            'desconto' => self::centavos($b->desconto) / 100,
            'quem' => (int) $b->created_by,
        ])->values()->all();
    }

    /**
     * O que falta receber da venda pelos títulos abertos dela, em centavos. A devolução e o agrupamento já saem do
     * aberto. null = venda sem título vivo no Financeiro.
     */
    public function emAberto(int $businessId, int $transactionId): ?int
    {
        $vivos = DB::table('fin_titulos')->where('business_id', $businessId)->where('status', '!=', 'cancelado')
            ->whereIn('id', array_keys($this->titulosDaVenda($businessId, [$transactionId])))->get(['status', 'valor_aberto']);

        return $vivos->isEmpty() ? null
            : self::centavos($vivos->whereIn('status', ['aberto', 'parcial'])->sum(fn ($t) => (float) $t->valor_aberto));
    }

    /**
     * Cobrança ainda pagável (`emitida`/`vencida`) emitida por um título da venda, ou pelo restante dele. A venda que
     * tem uma não ganha outra: o cliente receberia duas para a mesma dívida.
     */
    public function cobrancaPeloTitulo(int $businessId, int $transactionId): ?int
    {
        $ids = array_keys($this->titulosDaVenda($businessId, [$transactionId]));
        $cobranca = $ids === [] || ! Schema::hasTable('cobrancas') || ! Schema::hasTable('fin_pagamentos_sem_destino') ? null
            : DB::table('cobrancas')->where('business_id', $businessId)->where('origem_type', 'fin_titulo')
                ->whereIn('origem_id', $ids)
                ->where(fn ($q) => $q->whereIn('status', ['emitida', 'vencida'])
                    // Paga, mas sem conta bancária para a baixa: o dinheiro entrou e o título ainda parece aberto.
                    ->orWhere(fn ($q) => $q->where('status', 'paga')->whereExists(fn ($p) => $p->from('fin_pagamentos_sem_destino as p')
                        ->whereColumn('p.cobranca_id', 'cobrancas.id')->where('p.business_id', $businessId)
                        ->where('p.motivo', 'sem_conta')->where('p.status', 'pendente'))))
                ->max('id');

        return $cobranca === null ? null : (int) $cobranca;
    }

    /**
     * Os títulos das contas (a receber da venda, a pagar da compra e da despesa) e os que saíram deles na baixa em partes.
     *
     * @param  list<int>  $transactionIds
     * @return array<int, int> título => venda, compra ou despesa
     */
    private function titulosDaVenda(int $businessId, array $transactionIds): array
    {
        $familia = $this->familiaDosTitulos($businessId, $transactionIds);
        if ($familia === []) {
            return [];
        }
        $contaDe = DB::table('fin_titulos')->where('business_id', $businessId)->whereIn('id', array_unique($familia))->pluck('origem_id', 'id');

        return array_map(fn (int $raiz) => (int) $contaDe[$raiz], $familia);
    }

    /**
     * @param  list<int>  $transactionIds
     * @return array<int, int> título => título da conta de onde ele saiu (ele mesmo, se não é filho)
     */
    private function familiaDosTitulos(int $businessId, array $transactionIds): array
    {
        if ($transactionIds === [] || ! Schema::hasTable('fin_titulos')) {
            return [];
        }
        /** @var array<int, int> $raizDe */
        $raizDe = DB::table('fin_titulos')->where('business_id', $businessId)->whereIn('origem_id', $transactionIds)
            ->where(function ($q): void {
                foreach (self::ORIGENS as $origem) {
                    $q->orWhere(fn ($o) => $o->where('origem', $origem)->where('tipo', self::ladoDaOrigem($origem)));
                }
            })
            ->whereNull('deleted_at')->pluck('id', 'id')->map(fn ($v) => (int) $v)->all();
        $fronteira = array_keys($raizDe);
        for ($nivel = 0; $nivel < self::NIVEIS && $fronteira !== []; $nivel++) {
            $filhos = DB::table('fin_titulos')->where('business_id', $businessId)->whereIn('titulo_pai_id', $fronteira)
                ->whereNull('deleted_at')->pluck('titulo_pai_id', 'id')->all();
            $novos = array_diff_key($filhos, $raizDe); // título já visitado não volta (laço na árvore, ou parcela da venda)
            foreach ($novos as $id => $pai) {
                $raizDe[(int) $id] = $raizDe[(int) $pai];
            }
            $fronteira = array_keys($novos);
        }

        return $raizDe;
    }

    /** Lado do título de cada origem: a venda é a receber; compra e despesa, a pagar. */
    private static function ladoDaOrigem(string $origem): ?string
    {
        return match ($origem) {
            'venda' => 'receber',
            'compra', 'despesa' => 'pagar',
            default => null,
        };
    }

    /** Total menos o pago na própria venda, em centavos. */
    public function saldoNoNucleo(int $businessId, int $transactionId, mixed $finalTotal): int
    {
        return self::centavos($finalTotal) - $this->pagoNoNucleo($businessId, $transactionId);
    }

    private function pagoNoNucleo(int $businessId, int $transactionId): int
    {
        // Pela venda, e não pela empresa do pagamento: linha antiga tem `business_id` vazio, e sumir com ela cobraria de novo
        // (o mesmo pago de `TransactionUtil::getTotalPaid`).
        $pago = DB::table('transaction_payments as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')
            ->where('t.business_id', $businessId)->where('p.transaction_id', $transactionId)
            ->selectRaw('COALESCE(SUM(IF(p.is_return = 0, p.amount, -1 * p.amount)), 0) AS pago')->value('pago');

        return self::centavos($pago);
    }

    private static function situacao(int $pago, int $total): string
    {
        if ($pago >= $total) {
            return 'paid';
        }

        return $pago > 0 ? 'partial' : 'due';
    }

    private static function centavos(mixed $valor): int
    {
        return (int) round(((float) $valor) * 100);
    }
}
