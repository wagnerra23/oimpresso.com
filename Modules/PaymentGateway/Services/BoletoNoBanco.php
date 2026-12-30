<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services;

use Modules\PaymentGateway\Exceptions\CredentialMisconfiguredException;
use Modules\PaymentGateway\Exceptions\GatewayUnavailableException;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Drivers\C6Driver;

/**
 * O boleto que a tela da Cobrança e a rotina conferem direto no banco: PDF e situação (UC-COB-32, 33 e 35).
 *
 * Só o C6 por enquanto: é o único medido no banco de verdade (sandbox, 2026-12-30). Um banco novo entra em
 * GATEWAYS depois da mesma medição.
 *
 * Valor: só dá baixa com o valor que o banco informou. Pago sem valor (a listagem do C6 não trouxe o
 * pagamento) não vira baixa pelo valor original, que perderia os juros: devolve `sem_valor` para alguém conferir.
 */
final class BoletoNoBanco
{
    public const GATEWAYS = ['c6'];

    public const EM_ABERTO = ['emitida', 'vencida'];

    public function __construct(
        private C6Driver $c6,
        private ReconciliarCobrancaService $reconciliar,
    ) {
    }

    public static function atende(Cobranca $boleto): bool
    {
        return $boleto->getAttribute('tipo') === 'boleto'
            && trim((string) $boleto->getAttribute('gateway_external_id')) !== ''
            && in_array($boleto->credential?->gateway_key, self::GATEWAYS, true);
    }

    public static function emAberto(Cobranca $boleto): bool
    {
        return self::atende($boleto) && in_array($boleto->getAttribute('status'), self::EM_ABERTO, true);
    }

    /** Cancelado não tem 2ª via: o cliente pagaria um boleto que não vale mais. */
    public static function temPdf(Cobranca $boleto): bool
    {
        return self::atende($boleto) && in_array($boleto->getAttribute('status'), [...self::EM_ABERTO, 'paga'], true);
    }

    /** @throws GatewayUnavailableException o banco não respondeu ou não mandou um PDF */
    public function pdf(Cobranca $boleto): string
    {
        $pdf = $this->c6->pdf($boleto, $this->credencial($boleto));
        if (! str_starts_with($pdf, '%PDF')) {
            throw new GatewayUnavailableException('C6 não devolveu um PDF');
        }

        return $pdf;
    }

    /**
     * Pergunta ao banco e aplica a resposta. Com $simular, só diz o que mudaria. Sem $baixar, o pago no banco é
     * só informado (`paga_sem_baixa`), e o resto vale.
     *
     * @return 'aberta'|'paga'|'paga_sem_baixa'|'sem_valor'|'cancelada'|'sem_mudanca'
     */
    public function conferir(Cobranca $boleto, bool $simular = false, bool $baixar = true): string
    {
        $noBanco = $this->c6->consultar($boleto, $this->credencial($boleto));

        if ($noBanco->status === 'paga') {
            if ((int) $noBanco->valorPagoCentavos <= 0) {
                return 'sem_valor';
            }
            if (! $baixar) {
                return 'paga_sem_baixa';
            }
            $marcou = $simular || $this->reconciliar->marcarPaga(
                cobranca: $boleto,
                businessId: (int) $boleto->getAttribute('business_id'),
                valorPagoCentavos: (int) $noBanco->valorPagoCentavos,
                pagaEm: $noBanco->pagaEm ?? new \DateTimeImmutable(),
                formaPagamento: (string) ($noBanco->formaPagamento ?? 'boleto'),
            );

            return $marcou ? 'paga' : 'sem_mudanca';
        }

        if ($noBanco->status === 'cancelada') {
            // Condicional à situação lida: se o pagamento entrou por outro caminho no meio, não desfaz.
            // SUPERADMIN: a rotina roda sem sessão; a empresa da própria cobrança filtra.
            $mudou = $simular || Cobranca::withoutGlobalScopes()
                ->where('business_id', $boleto->getAttribute('business_id'))
                ->whereKey($boleto->getKey())
                ->whereIn('status', self::EM_ABERTO)
                ->update(['status' => 'cancelada']) > 0;

            return $mudou ? 'cancelada' : 'sem_mudanca';
        }

        return 'aberta';
    }

    private function credencial(Cobranca $boleto): PaymentGatewayCredential
    {
        $cred = $boleto->credential;
        if (! $cred instanceof PaymentGatewayCredential || ! self::atende($boleto)) {
            throw new CredentialMisconfiguredException('Boleto sem banco que se consulte por aqui.');
        }

        return $cred;
    }
}
