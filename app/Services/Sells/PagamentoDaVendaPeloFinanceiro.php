<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Services\Loja\AcordosDaVenda;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `transactions.payment_status` da venda depois da baixa feita no Financeiro (UC-SH-19).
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

    /** Mesmo limite de "restantes" do DevolucaoVendaTituloService. */
    private const NIVEIS = 12;

    private const ORDEM = ['due' => 0, 'partial' => 1, 'paid' => 2];

    /**
     * Depois de uma baixa num título: acha a venda dele (subindo pelos pais) e acerta a situação.
     *
     * @return string|null a situação gravada, ou null se o título não é de venda
     */
    public function sincronizarDoTitulo(int $businessId, int $tituloId): ?string
    {
        if (! Schema::hasTable('fin_titulos')) {
            return null;
        }
        $id = $tituloId;
        for ($nivel = 0; $nivel <= self::NIVEIS; $nivel++) {
            $t = DB::table('fin_titulos')->where('business_id', $businessId)->where('id', $id)
                ->first(['origem', 'origem_id', 'tipo', 'titulo_pai_id', 'origem_chave']);
            if ($t === null) {
                return null;
            }
            // Parcela de um acordo: quem muda de situação são as vendas que ele renegociou.
            if ($t->origem_chave !== null && str_starts_with((string) $t->origem_chave, 'agrupamento:')) {
                $situacao = null;
                foreach (app(AcordosDaVenda::class)->vendasDaParcela($businessId, (string) $t->origem_chave) as $venda) {
                    $situacao = $this->sincronizar($businessId, $venda);
                }

                return $situacao;
            }
            if ($t->origem === 'venda' && $t->tipo === 'receber' && $t->origem_id) {
                return $this->sincronizar($businessId, (int) $t->origem_id);
            }
            if (! $t->titulo_pai_id) {
                return null;
            }
            $id = (int) $t->titulo_pai_id;
        }

        return null;
    }

    /**
     * Acerta `payment_status` da venda final pela mais avançada entre Financeiro e núcleo. Idempotente:
     * só escreve se mudou.
     *
     * @return string|null a situação depois, ou null se não é venda final desta empresa
     */
    public function sincronizar(int $businessId, int $transactionId): ?string
    {
        $venda = DB::table('transactions')->where('business_id', $businessId)->where('id', $transactionId)
            ->where('type', 'sell')->where('status', 'final')
            ->first(['id', 'payment_status', 'final_total', 'sub_type']);
        if ($venda === null || $venda->sub_type === 'bonificacao') {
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
                ->where('type', 'sell')->update(['payment_status' => $nova]);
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
        $recebido = $this->recebidoPorVenda($businessId, array_keys($saldoNoNucleo), array_diff(self::MEIOS_SEM_DINHEIRO, ['compensacao']));
        foreach ($saldoNoNucleo as $id => $saldo) {
            if (isset($recebido[$id])) {
                $saldoNoNucleo[$id] = min($saldo, $totais[$id] - $recebido[$id]);
            }
        }

        return $saldoNoNucleo;
    }

    /** null = sem título de venda (Financeiro desligado ou venda sem título): quem decide é o núcleo. */
    private function situacaoNoFinanceiro(int $businessId, int $transactionId, int $total): ?string
    {
        if ($total <= 0) {
            return null;
        }
        $recebido = $this->recebidoPorVenda($businessId, [$transactionId])[$transactionId] ?? null;

        return $recebido === null ? null : self::situacao($recebido, $total);
    }

    /**
     * Recebido no Financeiro por venda, em centavos (títulos da venda e os filhos deles). Venda sem título não vem.
     *
     * O troco lançado como pagamento de volta (`is_return`) sai da conta, como no núcleo.
     *
     * @param  list<int>  $transactionIds
     * @param  array<int, string>  $semDinheiro  meios de baixa que não contam
     * @return array<int, int>
     */
    private function recebidoPorVenda(int $businessId, array $transactionIds, array $semDinheiro = self::MEIOS_SEM_DINHEIRO): array
    {
        if ($transactionIds === [] || ! Schema::hasTable('fin_titulos') || ! Schema::hasTable('fin_titulo_baixas')) {
            return [];
        }
        $vendaDe = $this->titulosDaVenda($businessId, $transactionIds);
        if ($vendaDe === []) {
            return [];
        }

        $porTitulo = DB::table('fin_titulo_baixas as b')->where('b.business_id', $businessId)->whereIn('b.titulo_id', array_keys($vendaDe))
            ->where(fn ($q) => $q->whereNull('b.meio_pagamento')->orWhereNotIn('b.meio_pagamento', $semDinheiro))
            ->leftJoin('transaction_payments as tp', fn ($j) => $j->on('tp.id', '=', 'b.transaction_payment_id')->on('tp.business_id', '=', 'b.business_id'))
            // Editar a venda apaga pagamentos em massa, sem evento: a baixa daquele pagamento fica, mas o dinheiro não.
            ->where(fn ($q) => $q->whereNull('b.transaction_payment_id')->orWhereNotNull('tp.id'))
            ->groupBy('b.titulo_id')->selectRaw('b.titulo_id, SUM(IF(tp.is_return = 1, -b.valor_baixa, b.valor_baixa)) AS soma')->pluck('soma', 'titulo_id');
        $recebido = array_fill_keys(array_values($vendaDe), 0);
        foreach ($porTitulo as $titulo => $soma) {
            $recebido[$vendaDe[(int) $titulo]] += self::centavos($soma);
        }
        // Renegociada: a compensação não é dinheiro, mas vale como recebida quando o acordo inteiro foi pago.
        if (in_array('compensacao', $semDinheiro, true)) {
            foreach (app(AcordosDaVenda::class)->quitadoPorAcordo($businessId, array_keys($vendaDe)) as $titulo => $centavos) {
                $recebido[$vendaDe[$titulo]] += $centavos;
            }
        }

        return $recebido;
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
     * Os títulos a receber das vendas e os que saíram deles na baixa em partes.
     *
     * @param  list<int>  $transactionIds
     * @return array<int, int> título => venda
     */
    private function titulosDaVenda(int $businessId, array $transactionIds): array
    {
        if ($transactionIds === [] || ! Schema::hasTable('fin_titulos')) {
            return [];
        }
        /** @var array<int, int> $vendaDe título => venda */
        $vendaDe = DB::table('fin_titulos')->where('business_id', $businessId)
            ->where('origem', 'venda')->whereIn('origem_id', $transactionIds)->where('tipo', 'receber')
            ->whereNull('deleted_at')->pluck('origem_id', 'id')->map(fn ($v) => (int) $v)->all();
        if ($vendaDe === []) {
            return [];
        }
        $fronteira = array_keys($vendaDe);
        for ($nivel = 0; $nivel < self::NIVEIS && $fronteira !== []; $nivel++) {
            $filhos = DB::table('fin_titulos')->where('business_id', $businessId)->whereIn('titulo_pai_id', $fronteira)
                ->whereNull('deleted_at')->pluck('titulo_pai_id', 'id')->all();
            $novos = array_diff_key($filhos, $vendaDe); // título já visitado não volta (laço na árvore)
            foreach ($novos as $id => $pai) {
                $vendaDe[(int) $id] = $vendaDe[(int) $pai];
            }
            $fronteira = array_keys($novos);
        }

        return $vendaDe;
    }

    /** Total menos o pago na própria venda, em centavos. */
    public function saldoNoNucleo(int $businessId, int $transactionId, mixed $finalTotal): int
    {
        return self::centavos($finalTotal) - $this->pagoNoNucleo($businessId, $transactionId);
    }

    private function pagoNoNucleo(int $businessId, int $transactionId): int
    {
        $pago = DB::table('transaction_payments')->where('business_id', $businessId)->where('transaction_id', $transactionId)
            ->selectRaw('COALESCE(SUM(IF(is_return = 0, amount, -1 * amount)), 0) AS pago')->value('pago');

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
