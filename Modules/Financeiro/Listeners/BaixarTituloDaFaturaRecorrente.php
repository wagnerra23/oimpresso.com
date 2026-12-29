<?php

declare(strict_types=1);

namespace Modules\Financeiro\Listeners;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Financeiro\Services\CobrancaNoFinanceiro;
use Modules\Financeiro\Services\DinheiroDaMensalidadeSemDono;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\RecurringBilling\Events\InvoicePaid;

/**
 * US-RB-058 (item aberto) · fatura recorrente paga → baixa do título a receber dela.
 *
 * O título nasce na geração da fatura (`TituloDaFatura`, origem `recurring:{fatura}`, flag
 * `recurringbilling.titulo_no_financeiro`). Sem esta baixa, a fatura paga deixava o título
 * aberto no contas a receber. A ponte é do Financeiro (decisão b2, auditoria RB 2026-11-23).
 *
 * Fica de fora (não baixa nada):
 *  - fatura sem título `recurring` — flag desligada, empresa dona do SaaS (lá a cobrança paga já
 *    vira título PG- pelo OnCobrancaPagaCreateFinanceiroTitulo) ou fatura anterior à flag;
 *  - título já quitado ou cancelado (alguém baixou à mão ou cancelou com a fatura viva). Se foi um boleto
 *    que pagou agora, o dinheiro dele vira pendência em "Pagamentos sem destino" (US-FIN-103);
 *  - sem conta bancária resolvida: o título fica aberto e marcado, como na US-FIN-088.
 *
 * Valor em centavos inteiros: principal = min(aberto, pago); o que passa do aberto é juros.
 * Idempotente: `idempotency_key` derivada do id da fatura (uk_baixa_idempotency).
 * Tier 0: fatura, título, conta e cobrança são todos lidos no business_id do evento.
 *
 * Falha (US-FIN-103): dentro da transação de quem avisou ela sobe, e o pagamento inteiro volta para ser
 * lido de novo. Fora de transação só vai para o log.
 */
final class BaixarTituloDaFaturaRecorrente
{
    /** Começo da observação da baixa: por ela o saldo da conta sabe que o crédito já veio pelo aviso do banco. */
    public const OBSERVACAO = 'Auto-baixa fatura recorrente #';

    public function handle(InvoicePaid $event): void
    {
        try {
            $this->baixar($event);
        } catch (\Throwable $e) {
            Log::error('[rb-fatura][financeiro] falha ao baixar o título da fatura paga', [
                'business_id' => $event->businessId, 'fatura' => $event->invoiceRef, 'erro' => $e->getMessage(),
            ]);
            if (DB::transactionLevel() > 0) {
                throw $e;
            }
        }
    }

    /** @return string baixado | ja_baixado | sem_titulo | titulo_fechado | sem_conta | sem_autor */
    public function baixar(InvoicePaid $event): string
    {
        $biz = $event->businessId;
        $faturaId = DB::table('rb_invoices')->where('business_id', $biz)
            ->where('numero_documento', $event->invoiceRef)->whereNull('deleted_at')->value('id');
        if ($faturaId === null) {
            return 'sem_titulo';
        }

        // SUPERADMIN: roda no webhook, sem sessão; o business_id vem do evento e filtra a busca.
        $titulo = Titulo::withoutGlobalScopes()->where('business_id', $biz)->where('tipo', 'receber')
            ->where('origem', 'recurring')->where('origem_id', (int) $faturaId)->first();
        if ($titulo === null) {
            return 'sem_titulo';
        }

        $idemKey = self::chave((int) $faturaId);
        // SUPERADMIN: idem — escopo pelo business_id explícito.
        if (TituloBaixa::withoutGlobalScopes()->where('business_id', $biz)->where('idempotency_key', $idemKey)->exists()) {
            return 'ja_baixado';
        }
        // SUPERADMIN: idem — a cobrança paga da fatura, no business do evento.
        $cobranca = Cobranca::withoutGlobalScopes()->where('business_id', $biz)->where('origem_type', 'invoice')
            ->where('origem_id', (int) $faturaId)->where('status', 'paga')->orderByDesc('id')->first();
        if (in_array($titulo->status, ['quitado', 'cancelado'], true)) {
            Log::warning('[rb-fatura][financeiro] fatura paga com o título já '.$titulo->status.' — nada baixado', [
                'business_id' => $biz, 'titulo_id' => $titulo->id, 'fatura_id' => $faturaId,
            ]);

            $this->semDono($cobranca, $titulo);

            return 'titulo_fechado';
        }

        $contaId = $this->conta($biz, (int) $faturaId, $cobranca);
        $pagaEm = substr($event->paidAt, 0, 10);
        if ($contaId === null) {
            $titulo->metadata = array_merge($titulo->metadata ?? [], [
                'fatura_paga' => ['fatura_id' => (int) $faturaId, 'paga_em' => $pagaEm, 'sem_conta' => true],
            ]);
            $titulo->save();
            Log::warning('[rb-fatura][financeiro] título NÃO baixado: conta bancária não resolvida', [
                'business_id' => $biz, 'titulo_id' => $titulo->id, 'fatura_id' => $faturaId,
            ]);

            return 'sem_conta';
        }

        $autor = (int) (DB::table('users')->where('business_id', $biz)->orderBy('id')->value('id') ?? 0);
        if ($autor <= 0) {
            return 'sem_autor';
        }

        $meio = $cobranca !== null
            ? app(CobrancaNoFinanceiro::class)->meioPagamento($cobranca->tipo, $cobranca->forma_pagamento)
            : 'outro';
        // O evento leva reais como float vindos de centavos inteiros: o round devolve os centavos exatos.
        $pagoCentavos = (int) round($event->valor * 100);

        return DB::transaction(function () use ($biz, $titulo, $idemKey, $contaId, $pagoCentavos, $pagaEm, $meio, $cobranca, $faturaId, $autor): string {
            // SUPERADMIN: idem; trava a linha para duas entregas do mesmo aviso não baixarem duas vezes.
            $t = Titulo::withoutGlobalScopes()->where('business_id', $biz)->lockForUpdate()->find($titulo->id);
            if ($t === null || in_array($t->status, ['quitado', 'cancelado'], true)) {
                $this->semDono($cobranca, $t);

                return 'titulo_fechado';
            }
            $abertoCentavos = (int) round(((float) $t->valor_aberto) * 100);
            // Cliente que retém pagou o líquido: a retenção entra antes, como baixa sem caixa.
            $abertoCentavos -= $this->baixarRetencao($t, $biz, (int) $faturaId, $contaId, $pagaEm, $autor, $abertoCentavos);
            $principal = min($abertoCentavos, $pagoCentavos);
            $juros = $pagoCentavos - $principal;

            TituloBaixa::create([
                'business_id'       => $biz,
                'titulo_id'         => $t->id,
                'conta_bancaria_id' => $contaId,
                'valor_baixa'       => $principal / 100,
                'juros'             => $juros / 100,
                'multa'             => 0,
                'desconto'          => 0,
                'data_baixa'        => $pagaEm,
                'meio_pagamento'    => $meio,
                'idempotency_key'   => $idemKey,
                'cobranca_id'       => $cobranca?->id,
                'observacoes'       => self::OBSERVACAO.$faturaId,
                'created_by'        => $autor,
            ]);

            $t->valor_aberto = ($abertoCentavos - $principal) / 100;
            if ($abertoCentavos - $principal === 0) {
                $t->status = 'quitado';
            }
            $t->metadata = array_merge($t->metadata ?? [], [
                'fatura_paga' => ['fatura_id' => (int) $faturaId, 'paga_em' => $pagaEm],
            ]);
            $t->save();

            return 'baixado';
        });
    }

    /**
     * Decisão [W] 2026-12-18: a fatura de cliente que retém IR/PIS/COFINS/CSLL é cobrada pelo líquido,
     * e o título nasce no bruto com `retencao_nfse` pendente (RecurringBilling `TituloDaFatura`). Na
     * fatura paga, o retido vira baixa `meio_pagamento=retencao` (sem movimento de caixa, como na
     * US-FIN-072) e o registro passa a `lancado`. Nunca baixa além do aberto: o resto fica pendente.
     * Roda dentro da transação do pagamento, com o título travado; idempotente pela chave própria.
     *
     * @return int centavos baixados como retenção (0 quando o título não tem retenção pendente)
     */
    private function baixarRetencao(Titulo $t, int $biz, int $faturaId, int $contaId, string $pagaEm, int $autor, int $abertoCentavos): int
    {
        $reg = ($t->metadata ?? [])['retencao_nfse'] ?? null;
        if (! is_array($reg) || ($reg['origem'] ?? null) !== 'fatura_recorrente' || ($reg['estado'] ?? null) !== 'pendente') {
            return 0;
        }
        $retido = (int) ($reg['retido_centavos'] ?? 0);
        $baixa = max(0, min($retido, $abertoCentavos));
        $chave = self::chave($faturaId, 'retencao');
        // SUPERADMIN: escopo pelo business_id explícito do evento.
        if ($baixa > 0 && ! TituloBaixa::withoutGlobalScopes()->where('business_id', $biz)->where('idempotency_key', $chave)->exists()) {
            TituloBaixa::create([
                'business_id' => $biz, 'titulo_id' => $t->id, 'conta_bancaria_id' => $contaId,
                'valor_baixa' => $baixa / 100, 'juros' => 0, 'multa' => 0, 'desconto' => 0,
                'data_baixa' => $pagaEm, 'meio_pagamento' => 'retencao', 'idempotency_key' => $chave,
                'observacoes' => 'Retenção (IR/PIS/COFINS/CSLL) da fatura recorrente #'.$faturaId,
                'created_by' => $autor,
            ]);
        }
        $t->metadata = array_merge($t->metadata ?? [], ['retencao_nfse' => array_merge($reg, [
            'estado' => 'lancado', 'baixado' => $baixa / 100, 'pendente' => ($retido - $baixa) / 100,
            'lancado_em' => now()->toDateTimeString(),
        ])]);

        return $baixa;
    }

    /** O título já estava fechado e o boleto da mensalidade foi pago mesmo assim: o dinheiro espera uma pessoa. */
    private function semDono(?Cobranca $cobranca, ?Titulo $titulo): void
    {
        $pagaEm = $cobranca?->getAttribute('paga_em');
        if ($cobranca !== null && $titulo !== null && $pagaEm !== null) {
            app(DinheiroDaMensalidadeSemDono::class)->registrar($cobranca, Carbon::parse($pagaEm), $titulo);
        }
    }

    /** Conta da fatura (se for da empresa); senão, a conta onde a cobrança paga caiu. */
    private function conta(int $biz, int $faturaId, ?Cobranca $cobranca): ?int
    {
        $daFatura = DB::table('rb_invoices')->where('business_id', $biz)->where('id', $faturaId)->value('conta_bancaria_id');
        if ($daFatura !== null
            // SUPERADMIN: idem — só aceita a conta se ela for do business do evento.
            && ContaBancaria::withoutGlobalScopes()->where('business_id', $biz)->whereKey((int) $daFatura)->exists()) {
            return (int) $daFatura;
        }

        return $cobranca !== null ? app(CobrancaNoFinanceiro::class)->contaBancaria($cobranca, $biz) : null;
    }

    /** UUID determinístico (36 chars) da fatura — uk_baixa_idempotency impede a 2ª baixa. */
    public static function chave(int $faturaId, string $tipo = 'paga'): string
    {
        $h = md5($tipo === 'paga' ? 'rb.fatura-paga-'.$faturaId : 'rb.fatura-'.$tipo.'-'.$faturaId);

        return sprintf('%s-%s-%s-%s-%s', substr($h, 0, 8), substr($h, 8, 4), substr($h, 12, 4), substr($h, 16, 4), substr($h, 20, 12));
    }
}
