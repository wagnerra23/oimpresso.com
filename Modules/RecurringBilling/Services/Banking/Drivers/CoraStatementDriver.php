<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services\Banking\Drivers;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Drivers\CoraDriver;
use Modules\RecurringBilling\Contracts\BankStatementDriverContract;
use Modules\RecurringBilling\Dto\StatementLineDto;

/**
 * Driver de extrato da Cora — adapta `CoraDriver::extrato()` para `StatementLineDto`, que o
 * `StatementPersister` grava em `fin_extrato_lancamentos` (a tabela da Conciliação).
 *
 * - `amount` vem em CENTAVOS inteiros; vira reais com 2 casas (o DTO é em reais, como no Inter).
 * - `type` CREDIT = entrada (C), DEBIT = saída (D). BLOCK/UNBLOCK são bloqueio e desbloqueio de
 *   saldo (ex. bloqueio judicial), não dinheiro entrando ou saindo: ficam fora da conciliação.
 * - Chave = `id` do lançamento (`ent_…`); sem ele, o `id` da transação (`trx_…`).
 * - Data = `createdAt` (vem em UTC, `+00`) convertido para o horário de Brasília antes de tirar o
 *   dia — um Pix às 23h de Brasília cai no dia certo, não no seguinte.
 * - A Cora traz a contraparte (nome e CPF/CNPJ só dígitos).
 */
class CoraStatementDriver implements BankStatementDriverContract
{
    private const FUSO = 'America/Sao_Paulo';

    public function __construct(
        private readonly CoraDriver $driver,
        private readonly PaymentGatewayCredential $credencial,
    ) {}

    public function fetchStatement(Carbon $from, Carbon $to): Collection
    {
        return collect($this->driver->extrato($this->credencial, $from, $to))
            ->filter(fn (array $l) => in_array($l['type'] ?? '', ['CREDIT', 'DEBIT'], true))
            ->filter(fn (array $l) => $this->chave($l) !== '')
            ->map(fn (array $l) => $this->parse($l))
            ->values();
    }

    private function parse(array $l): StatementLineDto
    {
        $transacao = is_array($l['transaction'] ?? null) ? $l['transaction'] : [];
        $contraparte = is_array($transacao['counterParty'] ?? null) ? $transacao['counterParty'] : [];
        $documento = preg_replace('/\D/', '', (string) ($contraparte['identity'] ?? ''));

        return new StatementLineDto(
            data: Carbon::parse((string) ($l['createdAt'] ?? 'now'))->setTimezone(self::FUSO)->startOfDay(),
            valor: round(abs((int) ($l['amount'] ?? 0)) / 100, 2),
            tipo: $l['type'] === 'CREDIT' ? 'C' : 'D',
            descricao: mb_substr(trim((string) ($transacao['description'] ?? $transacao['type'] ?? 'Cora')), 0, 500) ?: 'Cora',
            contraparteDocumento: $documento !== '' ? mb_substr($documento, 0, 20) : null,
            contraparteNome: ($nome = trim((string) ($contraparte['name'] ?? ''))) !== '' ? mb_substr($nome, 0, 255) : null,
            idempotencyKey: mb_substr($this->chave($l), 0, 100),
            raw: $l,
        );
    }

    private function chave(array $l): string
    {
        return trim((string) ($l['id'] ?? $l['transaction']['id'] ?? ''));
    }
}
