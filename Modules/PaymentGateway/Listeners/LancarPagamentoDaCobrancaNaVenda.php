<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Listeners;

use App\Events\TransactionPaymentAdded;
use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use App\TransactionPayment;
use App\Utils\TransactionUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Financeiro\Models\PagamentoSemDestino;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Financeiro\Services\CobrancaNoFinanceiro;
use Modules\Financeiro\Services\TituloAutoService;
use Modules\PaymentGateway\Events\CobrancaPaga;
use Modules\PaymentGateway\Jobs\CancelarCobrancasDaVendaJob;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Services\DescontoPontualidade;

/**
 * Retorno do banco → pagamento na venda (US-PCP-025 · UC-FLX-28 "Retorno do banco → Pago").
 *
 * Até aqui a cobrança paga de uma venda (`cobrancas.origem_type = 'sale'`) só mudava o status da
 * cobrança: a venda seguia "a receber" e o app pedia para registrar o pagamento à mão. Este
 * listener grava o `transaction_payments` da venda, atualiza o `payment_status` e, pelo
 * `TransactionPayment::saved` da Produção (#9639), libera a OS que esperava o sinal.
 *
 * VALOR (regra mestre) — o que ele grava e o que ele recusa:
 * - Valor = `valor_pago_centavos` (ou `valor_centavos`) convertido a texto decimal sem float.
 * - Na venda entra no máximo o valor do BOLETO. O que passou dele (juros e multa do atraso) não é
 *   venda: vai para "Pagamentos sem destino" (US-FIN-097). A venda fica paga e a régua para.
 * - Só lança se esse valor couber no saldo em aberto da venda (conta em DECIMAL no MySQL). Não
 *   couber = alguém já registrou à mão: não lança e vira pendência, para nunca contar o mesmo
 *   dinheiro duas vezes.
 * - Desconto de pontualidade do boleto, pago no prazo: o pagamento entra pelo que o cliente pagou e o
 *   desconto baixa o resto da conta da venda, sem entrar como dinheiro.
 * - Venda cancelada não recebe pagamento: o dinheiro vira pendência, com alerta para a empresa (US-FIN-116).
 * - Idempotente: `transaction_no = PG-COB-<id>` sob trava da venda; retorno repetido não duplica.
 * - Ligado por padrão desde 2026-12-11 (`paymentgateway.lancar_pagamento_na_venda`, decisão [W]).
 *   Desligar: `PAYMENTGATEWAY_LANCAR_PAGAMENTO_NA_VENDA=false` no .env.
 * - Vale também na empresa dona do SaaS (US-FIN-097): lá o `OnCobrancaPagaCreateFinanceiroTitulo` não
 *   cria mais um título `PG-` para a cobrança que este listener cuida (`cuidaDe`). A que já tem `PG-` de
 *   antes fica como está.
 *
 * Boleto do TÍTULO da venda (`origem_type = fin_titulo`, título `origem = venda`) — UC-COB-14: o
 * pagamento entra marcado `PG-TIT-<cobrança>`, no máximo o valor do título (juros não são venda), e
 * o TituloAutoService não baixa o título por ele: a baixa já vem do OnCobrancaPagaCreateFinanceiroTitulo,
 * que chama depoisDaBaixaDoTitulo() logo após a baixa (a venda paga cancela o título; a ordem é essa).
 *
 * Tier 0 (ADR 0093): a cobrança e a venda são lidas com o `business_id` do evento, e o pagamento
 * nasce nesse mesmo business. Falha só vai para o log: o webhook do banco nunca cai por isto.
 */
final class LancarPagamentoDaCobrancaNaVenda
{
    public const PREFIXO = \App\Contracts\Financeiro\RecebimentoDeFora::MARCA_DA_COBRANCA;

    /**
     * Boleto gerado pelo TÍTULO da venda (`origem_type = fin_titulo`). O Financeiro já dá a baixa no
     * título (OnCobrancaPagaCreateFinanceiroTitulo); o pagamento com este prefixo só leva a venda a
     * "paga" e o TituloAutoService NÃO gera outra baixa para ele — o dinheiro entra uma vez só.
     */
    public const PREFIXO_TITULO = \App\Contracts\Financeiro\RecebimentoDeFora::MARCA_DA_PARCELA;

    public function __construct(private readonly TransactionUtil $transactionUtil) {}

    public function handle(CobrancaPaga $event): void
    {
        if (! (bool) config('paymentgateway.lancar_pagamento_na_venda', false)) {
            return;
        }
        if ($event->businessId === (int) config('app.saas_owner_business_id') && $this->jaVirouTituloDaDona($event)) {
            return;
        }

        try {
            $this->lancar($event);
        } catch (\Throwable $e) {
            Log::error('paymentgateway.venda: falha ao lançar o pagamento da cobrança na venda', [
                'cobranca_id' => $event->cobrancaId, 'business_id' => $event->businessId, 'erro' => $e->getMessage(),
            ]);
        }
    }

    /** A cobrança é de uma venda desta empresa e o retorno do banco vira pagamento nela. */
    public function cuidaDe(Cobranca $cobranca): bool
    {
        return (bool) config('paymentgateway.lancar_pagamento_na_venda', false)
            && $cobranca->origem_type === 'sale' && $cobranca->origem_id
            && DB::table('transactions')->where('id', (int) $cobranca->origem_id)
                ->where('business_id', (int) $cobranca->business_id)->where('type', 'sell')->exists();
    }

    /** Cobrança paga antes do conserto da US-FIN-097: o recebimento já está num título `PG-` da empresa dona. */
    private function jaVirouTituloDaDona(CobrancaPaga $event): bool
    {
        return DB::table('fin_titulos')->where('business_id', $event->businessId)
            ->where('origem', 'manual')->where('origem_id', $event->cobrancaId)->where('numero', 'PG-'.$event->cobrancaId)->exists();
    }

    /**
     * UC-COB-14 — chamado pelo OnCobrancaPagaCreateFinanceiroTitulo DEPOIS da baixa do título, nunca
     * pelo evento: a venda paga cancela o título, então a baixa tem de vir antes. Mesmas travas do
     * handle (chave ligada, empresa dona do SaaS de fora); falha só vai ao log.
     */
    public function depoisDaBaixaDoTitulo(CobrancaPaga $event): string
    {
        if (! (bool) config('paymentgateway.lancar_pagamento_na_venda', false)
            || $event->businessId === (int) config('app.saas_owner_business_id')) {
            return 'ignorado';
        }
        try {
            return $this->lancar($event, true);
        } catch (\Throwable $e) {
            Log::error('paymentgateway.venda: falha ao lançar na venda o boleto do título', [
                'cobranca_id' => $event->cobrancaId, 'business_id' => $event->businessId, 'erro' => $e->getMessage(),
            ]);

            return 'ignorado';
        }
    }

    /**
     * @param bool $depoisDaBaixa o boleto do título só é lançado pelo caminho depoisDaBaixaDoTitulo
     * @return string o que aconteceu: lancado | ja_lancado | sem_saldo | venda_cancelada | ignorado
     */
    public function lancar(CobrancaPaga $event, bool $depoisDaBaixa = false): string
    {
        $biz = $event->businessId;
        // SUPERADMIN: roda no webhook, sem sessão; o business vem do evento e filtra a busca.
        $cob = Cobranca::withoutGlobalScopes()->where('business_id', $biz)->find($event->cobrancaId);
        if ($cob === null || ! $cob->origem_id || $cob->status !== 'paga') {
            return 'ignorado';
        }
        $pago = (int) ($cob->valor_pago_centavos ?? $cob->valor_centavos);
        $centavos = $pago;

        if ($cob->origem_type === 'sale') {
            $vendaId = (int) $cob->origem_id;
            $marca = self::PREFIXO . $cob->id;
            // Juros pagos não são venda, como no boleto do título: na venda entra no máximo o valor do boleto.
            $centavos = (int) $cob->valor_centavos > 0 ? min($pago, (int) $cob->valor_centavos) : $pago;
        } elseif ($cob->origem_type === 'fin_titulo' && $depoisDaBaixa) {
            // SUPERADMIN: webhook sem sessão; título lido pelo business do evento.
            $titulo = DB::table('fin_titulos')->where('business_id', $biz)->where('id', (int) $cob->origem_id)
                ->where('origem', 'venda')->first(['origem_id', 'valor_total']);
            if ($titulo === null || ! $titulo->origem_id) {
                return 'ignorado';
            }
            $vendaId = (int) $titulo->origem_id;
            $marca = self::PREFIXO_TITULO . $cob->id;
            // Juros pagos não são venda: na venda entra no máximo o valor do título (o principal).
            $centavos = min($centavos, (int) round(((float) $titulo->valor_total) * 100));
        } else {
            return 'ignorado';
        }

        if ($centavos <= 0) {
            return 'ignorado';
        }
        $valor = sprintf('%d.%02d', intdiv($centavos, 100), $centavos % 100);

        $resultado = DB::transaction(function () use ($biz, $cob, $pago, $centavos, $valor, $marca, $event, $vendaId) {
            $venda = DB::table('transactions')->where('id', $vendaId)->where('business_id', $biz)
                ->where('type', 'sell')->lockForUpdate()->first(['id', 'final_total', 'contact_id', 'created_by', 'status', 'cancelled_at', 'invoice_no']);
            if ($venda === null) {
                return ['ignorado', null];
            }
            $jaLancado = DB::table('transaction_payments')->where('business_id', $biz)
                ->where('transaction_id', $venda->id)->where('transaction_no', $marca)->exists();
            if ($jaLancado) {
                return ['ja_lancado', null];
            }
            // UC-COB-31: a venda foi cancelada antes de o aviso chegar. O dinheiro entrou, mas não é dela: espera alguém decidir.
            // No boleto da conta quem registra a pendência é o Financeiro, que já a encontra cancelada.
            if ($venda->status === 'cancelled' || $venda->cancelled_at !== null) {
                if ($cob->origem_type === 'sale') {
                    $this->semDestino($cob, $event, $pago, null, PagamentoSemDestino::MOTIVO_VENDA_CANCELADA);
                }

                return ['venda_cancelada', $venda];
            }
            // UC-FBT-18: o Financeiro sabe de um abatimento que a venda não mostra (parte recebida, devolução,
            // agrupamento). Entra só o que falta; a sobra é do cliente e vai para "Pagamentos sem destino".
            $lancado = $centavos;
            $desconto = 0;
            if ($cob->origem_type === 'sale') {
                $servico = app(PagamentoDaVendaPeloFinanceiro::class);
                $naVenda = $servico->saldoNoNucleo($biz, (int) $venda->id, $venda->final_total);
                $falta = $servico->emAberto($biz, (int) $venda->id);
                if ($falta !== null && $falta < $naVenda && $centavos > $falta) {
                    if ($falta === 0) {
                        $this->semDestino($cob, $event, $pago, $pago);

                        return ['sem_saldo', $venda];
                    }
                    $lancado = $falta;
                    $valor = sprintf('%d.%02d', intdiv($falta, 100), $falta % 100);
                }
                // Só com conta no Financeiro o desconto tem onde ser baixado; sem ela, a venda segue parcial.
                if ($falta !== null) {
                    $desconto = $this->descontoDePontualidade($cob, min($naVenda, $falta, (int) $cob->valor_centavos), $lancado, $event);
                }
            }
            $cabe = (bool) DB::selectOne(
                'SELECT (t.final_total - COALESCE((SELECT SUM(IF(tp.is_return = 0, tp.amount, -tp.amount)) FROM transaction_payments tp
                    WHERE tp.transaction_id = t.id AND tp.business_id = t.business_id), 0)) >= CAST(? AS DECIMAL(22,4)) AS cabe
                 FROM transactions t WHERE t.id = ? AND t.business_id = ?',
                [$valor, $venda->id, $biz],
            )->cabe;
            if (! $cabe) {
                // Não é lançado (pode já ter sido registrado à mão), mas também não some: fica para alguém decidir.
                if ($cob->origem_type === 'sale') {
                    $this->semDestino($cob, $event, $pago, null);
                }

                return ['sem_saldo', $venda];
            }

            $refCount = $this->transactionUtil->setAndGetReferenceCount('sell_payment', $biz);
            $tp = TransactionPayment::create([
                'business_id' => $biz,
                'transaction_id' => $venda->id,
                'amount' => $valor,
                'is_return' => 0,
                'method' => 'bank_transfer',
                'transaction_no' => $marca,
                'paid_on' => $event->pagaEm->format('Y-m-d H:i:s'),
                'created_by' => $venda->created_by,
                'payment_for' => $venda->contact_id,
                'note' => "Retorno do banco: cobrança #{$cob->id} ({$event->formaPagamento})",
                'payment_ref_no' => $this->transactionUtil->generateReferenceNumber('sell_payment', $refCount, $biz),
            ]);
            event(new TransactionPaymentAdded($tp, ['transaction_type' => 'sell', 'amount' => $valor, 'method' => 'bank_transfer']));
            $this->transactionUtil->updatePaymentStatus($venda->id, $venda->final_total);
            if ($desconto > 0) {
                $this->baixarDesconto($cob, $event, (int) $venda->id, $desconto, (int) $venda->created_by);
            }
            if ($cob->origem_type === 'sale' && $pago > $lancado) {
                $this->semDestino($cob, $event, $pago, $pago - $lancado);
            }

            return ['lancado', $venda];
        });

        if ($resultado[0] === 'venda_cancelada') {
            CancelarCobrancasDaVendaJob::avisarPagamento($cob);
        }
        if ($resultado[0] === 'sem_saldo') {
            Log::warning('paymentgateway.venda: cobrança paga maior que o saldo da venda — não lançada, conferir à mão', [
                'cobranca_id' => $cob->id, 'business_id' => $biz, 'transaction_id' => $resultado[1]->id, 'valor' => $valor,
            ]);
        }

        return $resultado[0];
    }

    /**
     * O desconto que o próprio sistema mandou ao banco na emissão, se o cliente pagou no prazo e o valor certo.
     * A mesma regra da baixa do boleto do título (P-086).
     */
    private function descontoDePontualidade(Cobranca $cob, int $devido, int $pago, CobrancaPaga $event): int
    {
        $gravado = $cob->payload_gateway['desconto_pontualidade'] ?? null;

        return is_array($gravado) ? DescontoPontualidade::reconhecidoNaBaixaCentavos($gravado, $devido, $pago, $event->pagaEm) : 0;
    }

    /**
     * O desconto quita o que sobrou da conta da venda sem virar dinheiro: `valor_baixa` = `desconto`, então o
     * recebido (valor_baixa + juros + multa − desconto) é zero. Na venda o pagamento segue pelo que entrou, e a
     * situação dela sobe pela conta quitada.
     */
    private function baixarDesconto(Cobranca $cob, CobrancaPaga $event, int $vendaId, int $desconto, int $autor): void
    {
        $biz = $event->businessId;
        // SUPERADMIN: webhook sem sessão; o business_id vem explícito do evento.
        $titulos = Titulo::withoutGlobalScopes()->where('business_id', $biz)->where('tipo', 'receber')
            ->where('origem', 'venda')->where('origem_id', $vendaId)->whereIn('status', ['aberto', 'parcial'])
            ->orderBy('vencimento')->orderBy('id')->lockForUpdate()->get();
        $conta = app(CobrancaNoFinanceiro::class);

        foreach ($titulos as $titulo) {
            $parte = min($desconto, (int) round(((float) $titulo->valor_aberto) * 100));
            if ($parte <= 0) {
                continue;
            }
            $h = md5('paymentgateway.venda.desconto.cobranca-'.$cob->id.'.titulo-'.$titulo->id);
            TituloBaixa::create([
                'business_id' => $biz,
                'titulo_id' => $titulo->id,
                'conta_bancaria_id' => $conta->contaBancaria($cob, $biz),
                'valor_baixa' => $parte / 100,
                'juros' => 0,
                'multa' => 0,
                'desconto' => $parte / 100,
                'data_baixa' => $event->pagaEm->format('Y-m-d'),
                'meio_pagamento' => $conta->meioPagamento($cob->tipo, $cob->forma_pagamento),
                'idempotency_key' => sprintf('%s-%s-%s-%s-%s', substr($h, 0, 8), substr($h, 8, 4), substr($h, 12, 4), substr($h, 16, 4), substr($h, 20, 12)),
                'cobranca_id' => $cob->id,
                'observacoes' => 'Desconto de pontualidade do boleto · cobrança #'.$cob->id,
                'created_by' => $autor,
            ]);
            app(TituloAutoService::class)->recalcularTitulo($titulo);
            $desconto -= $parte;
        }

        app(PagamentoDaVendaPeloFinanceiro::class)->sincronizar($biz, $vendaId);
    }

    /** Dinheiro que entrou e não coube na venda. Idempotente por (empresa, cobrança), como no boleto do título. */
    private function semDestino(Cobranca $cob, CobrancaPaga $event, int $pago, ?int $sobra, string $motivo = PagamentoSemDestino::MOTIVO_PAGO_A_MAIS): void
    {
        // SUPERADMIN: webhook sem sessão; o business_id vem explícito do evento.
        PagamentoSemDestino::withoutGlobalScopes()->firstOrCreate(['business_id' => $event->businessId, 'cobranca_id' => $cob->id], [
            'motivo' => $motivo,
            'valor_pago' => $pago / 100,
            'valor_restante' => $sobra === null ? null : $sobra / 100,
            'paga_em' => $event->pagaEm->format('Y-m-d'),
            'status' => PagamentoSemDestino::STATUS_PENDENTE,
        ]);
    }
}
