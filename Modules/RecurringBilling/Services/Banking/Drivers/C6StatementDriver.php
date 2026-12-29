<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services\Banking\Drivers;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Drivers\C6Driver;
use Modules\RecurringBilling\Contracts\BankStatementDriverContract;
use Modules\RecurringBilling\Dto\StatementLineDto;

/**
 * Driver de extrato do C6 — adapta `C6Driver::extrato()` (API Saldo & Extrato v2.0.1) para
 * `StatementLineDto`, que o `StatementPersister` grava em `fin_extrato_lancamentos`, a tabela
 * que a Conciliação do Financeiro lê.
 *
 * - `reference` é a chave de conciliação e de-duplicação que a doc do C6 manda usar.
 * - `amount` vem como texto e positivo; o sentido sai de `operation_type` (INCOMING = C).
 * - Data = `entry_date` (data contábil em que entrou na conta), não `created_at`.
 * - O extrato do C6 não traz CPF/CNPJ nem nome da contraparte: ficam nulos.
 */
class C6StatementDriver implements BankStatementDriverContract
{
    public function __construct(
        private readonly C6Driver $driver,
        private readonly PaymentGatewayCredential $credencial,
    ) {}

    public function fetchStatement(Carbon $from, Carbon $to): Collection
    {
        return collect($this->driver->extrato($this->credencial, $from, $to))
            ->filter(fn (array $l) => trim((string) ($l['reference'] ?? '')) !== '')
            ->map(fn (array $l) => $this->parse($l))
            ->values();
    }

    private function parse(array $l): StatementLineDto
    {
        return new StatementLineDto(
            data: Carbon::parse((string) ($l['entry_date'] ?? $l['created_at'] ?? now())),
            valor: round(abs((float) ($l['amount'] ?? 0)), 2),
            tipo: ($l['operation_type'] ?? '') === 'INCOMING' ? 'C' : 'D',
            descricao: mb_substr(trim(($l['title'] ?? '') . ' - ' . ($l['description'] ?? ''), ' -'), 0, 500),
            contraparteDocumento: null,
            contraparteNome: null,
            idempotencyKey: mb_substr(trim((string) $l['reference']), 0, 100),
            raw: $l,
        );
    }
}
