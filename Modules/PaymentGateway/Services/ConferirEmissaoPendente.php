<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services;

use Illuminate\Support\Facades\Log;
use Modules\PaymentGateway\Contracts\LocalizaBoletoDriver;
use Modules\PaymentGateway\Events\CobrancaEmitida;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;

/**
 * O que aconteceu com o boleto que foi pedido e ficou sem resposta (`pending`)? Pergunta ao banco ANTES
 * de alguém emitir outro: timeout depois de o banco aceitar deixa um boleto válido lá e nada aqui.
 *
 * Só fecha a linha com certeza: um boleto igual no banco → a cobrança recebe os dados dele; nenhum, com a
 * lista completa → `erro`. Mais de um, valor diferente, banco fora do ar ou emissão recente → `pending`.
 *
 * Tier 0 (ADR 0093): cobrança e credencial lidas com o `business_id` de quem chama.
 */
final class ConferirEmissaoPendente
{
    public const CONFIRMADA = 'confirmada';

    public const NAO_SAIU = 'nao_saiu';

    public const CANCELADA = 'cancelada';

    public const SEM_CERTEZA = 'sem_certeza';

    /** O banco da cobrança não tem consulta por aqui: quem decide é gente. */
    public const SEM_CONSULTA = 'sem_consulta';

    /** A emissão pode estar em andamento, ou o banco ainda processando. */
    public const ESPERA_MINUTOS = 15;

    public function __construct(private readonly PaymentGatewayService $gateway) {}

    /** @return self::CONFIRMADA|self::NAO_SAIU|self::CANCELADA|self::SEM_CERTEZA|self::SEM_CONSULTA */
    public function conferir(int $businessId, int $cobrancaId): string
    {
        // SUPERADMIN: CLI sem sessão; o business_id de quem chama filtra a busca.
        $cobranca = Cobranca::withoutGlobalScopes()->where('business_id', $businessId)
            ->where('tipo', 'boleto')->where('status', 'pending')->find($cobrancaId);
        if ($cobranca === null || $cobranca->created_at?->gt(now()->subMinutes(self::ESPERA_MINUTOS))) {
            return self::SEM_CERTEZA;
        }

        // SUPERADMIN: idem; a credencial é a da cobrança e da mesma empresa.
        $cred = PaymentGatewayCredential::withoutGlobalScopes()->where('business_id', $businessId)
            ->find($cobranca->getAttribute('payment_gateway_credential_id'));
        $driver = $cred === null ? null : $this->gateway->driverForKey((string) $cred->getAttribute('gateway_key'));
        if ($cred === null || ! $driver instanceof LocalizaBoletoDriver) {
            return self::SEM_CONSULTA;
        }

        try {
            $achados = $this->semOsJaRegistrados($driver->localizarBoleto($cobranca, $cred));
        } catch (\Throwable $e) {
            Log::warning('paymentgateway.emissao_pendente.sem_resposta', [
                'business_id' => $businessId, 'cobranca_id' => $cobrancaId, 'erro' => $e::class, 'codigo' => $e->getCode(),
            ]);

            return self::SEM_CERTEZA;
        }

        $saiu = array_values(array_filter($achados, fn (array $a) => $a['status'] !== 'erro'));
        if ($saiu === []) {
            $recusado = $achados !== [];

            return $this->fechar($cobranca, 'erro', ['payload_gateway' => ['recusa' => [
                'motivo' => $recusado ? 'O banco não conseguiu emitir' : 'O pedido não chegou ao banco',
                'em' => now()->toIso8601String(),
            ]]]) ? self::NAO_SAIU : self::SEM_CERTEZA;
        }
        if (count($saiu) > 1 || $saiu[0]['valor_centavos'] !== (int) $cobranca->getAttribute('valor_centavos')) {
            return self::SEM_CERTEZA;
        }

        return $this->adotar($cobranca, $saiu[0]);
    }

    /**
     * @param  array{codigo: string, status: string, valor_centavos: int, dados: array<string, ?string>, payload: array<string, mixed>}  $doBanco
     * @return self::CONFIRMADA|self::CANCELADA|self::SEM_CERTEZA
     */
    private function adotar(Cobranca $cobranca, array $doBanco): string
    {
        $cancelada = $doBanco['status'] === 'cancelada';
        // Pago no banco entra como `emitida`: quem dá a baixa é a conferência, com valor e data do banco.
        $status = match ($doBanco['status']) {
            'cancelada', 'vencida' => $doBanco['status'],
            default => 'emitida',
        };
        if (! $this->fechar($cobranca, $status, array_filter($doBanco['dados']) + [
            'gateway_external_id' => $doBanco['codigo'], 'payload_gateway' => $doBanco['payload'],
        ])) {
            return self::SEM_CERTEZA;
        }
        if ($cancelada) {
            return self::CANCELADA;
        }

        // O aviso ao cliente que a emissão teria mandado. Quem já pagou não recebe pedido de pagamento.
        if ($doBanco['status'] !== 'paga') {
            event(new CobrancaEmitida(
                cobrancaId: (int) $cobranca->getKey(),
                businessId: (int) $cobranca->getAttribute('business_id'),
                tipo: 'boleto',
                valorCentavos: (int) $cobranca->getAttribute('valor_centavos'),
                vencimento: new \DateTimeImmutable($cobranca->getAttribute('vencimento')->toDateString()),
                occurredAt: new \DateTimeImmutable(),
                origemType: $cobranca->getAttribute('origem_type'),
                origemId: (int) $cobranca->getAttribute('origem_id'),
            ));
        }

        return self::CONFIRMADA;
    }

    /**
     * Fecha a linha só se ela ainda está `pending`: duas conferências ao mesmo tempo, uma vale.
     *
     * @param  array<string, mixed>  $campos
     */
    private function fechar(Cobranca $cobranca, string $status, array $campos): bool
    {
        return $cobranca->getConnection()->transaction(function () use ($cobranca, $status, $campos): bool {
            // SUPERADMIN: CLI sem sessão; empresa e linha explícitas.
            $atual = Cobranca::withoutGlobalScopes()->where('business_id', $cobranca->getAttribute('business_id'))
                ->where('status', 'pending')->lockForUpdate()->find($cobranca->getKey());

            return $atual !== null && $atual->update(['status' => $status] + $campos);
        });
    }

    /**
     * Boleto que já é de outra cobrança não serve: o `seuNumero` do Inter tem 15 posições e repete entre a
     * 1ª e a 2ª emissão da fatura. Sem filtro de empresa de propósito: duas empresas podem usar a mesma
     * conta do banco, e o boleto de uma não pode ser adotado pela outra. Lê só o código.
     *
     * @param  list<array{codigo: string, status: string, valor_centavos: int, dados: array<string, ?string>, payload: array<string, mixed>}>  $achados
     * @return list<array{codigo: string, status: string, valor_centavos: int, dados: array<string, ?string>, payload: array<string, mixed>}>
     */
    private function semOsJaRegistrados(array $achados): array
    {
        if ($achados === []) {
            return [];
        }
        // SUPERADMIN: só a existência do código, para o boleto de uma empresa não virar o de outra.
        $registrados = Cobranca::withoutGlobalScopes()->whereIn('gateway_external_id', array_column($achados, 'codigo'))
            ->pluck('gateway_external_id')->all();

        return array_values(array_filter($achados, fn (array $a) => ! in_array($a['codigo'], $registrados, true)));
    }
}
