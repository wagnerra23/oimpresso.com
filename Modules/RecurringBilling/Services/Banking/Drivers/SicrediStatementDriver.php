<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services\Banking\Drivers;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Drivers\SicrediApiDriver;
use Modules\RecurringBilling\Contracts\BankStatementDriverContract;
use Modules\RecurringBilling\Dto\StatementLineDto;

/**
 * Driver de extrato do Sicredi — adapta `SicrediApiDriver::liquidados()` para `StatementLineDto`,
 * que o `StatementPersister` grava em `fin_extrato_lancamentos` (a tabela da Conciliação).
 *
 * A API de Cobrança não traz o extrato da conta: traz os boletos liquidados. Cada boleto pago vira
 * uma ENTRADA (C) na Conciliação, que é o que ela precisa casar com os títulos a receber. Saídas
 * e outros créditos da conta não chegam por aqui.
 *
 * - `valorLiquidado` vem em REAIS (com juros e multa, sem desconto); sem ele, `valor`.
 * - Data = `dataPagamento` (AAAA-MM-DD), não o dia consultado: o Pix de fim de semana é informado
 *   no dia útil seguinte.
 * - Chave = nossoNumero + dataPagamento — o boleto liquida uma vez.
 * - O Sicredi não informa o pagador nesta consulta: a contraparte fica vazia.
 */
class SicrediStatementDriver implements BankStatementDriverContract
{
    private const FUSO = 'America/Sao_Paulo';

    public function __construct(
        private readonly SicrediApiDriver $driver,
        private readonly PaymentGatewayCredential $credencial,
    ) {}

    public function fetchStatement(Carbon $from, Carbon $to): Collection
    {
        return collect($this->driver->liquidados($this->credencial, $from, $to))
            ->filter(fn (array $l) => $this->nossoNumero($l) !== '' && $this->data($l) !== null)
            ->map(fn (array $l) => $this->parse($l))
            ->filter(fn (StatementLineDto $d) => $d->valor > 0)
            ->values();
    }

    private function parse(array $l): StatementLineDto
    {
        $nossoNumero = $this->nossoNumero($l);
        $tipo = trim((string) ($l['tipoLiquidacao'] ?? ''));

        return new StatementLineDto(
            data: $this->data($l) ?? throw new \LogicException('Sicredi: item sem dataPagamento passou do filtro.'),
            valor: self::reais($l['valorLiquidado'] ?? $l['valor'] ?? 0),
            tipo: 'C',
            descricao: mb_substr("Boleto Sicredi {$nossoNumero} liquidado" . ($tipo !== '' ? " · {$tipo}" : ''), 0, 500),
            contraparteDocumento: null,
            contraparteNome: null,
            idempotencyKey: mb_substr("sicredi:{$nossoNumero}:" . (string) $l['dataPagamento'], 0, 100),
            raw: $l,
        );
    }

    /**
     * Valor em reais vindo como número (`150.5`) ou texto (`"150.50"`, `"1.234,56"`), arredondado a
     * 2 casas. Separador de milhar tem sempre 3 dígitos: com vírgula, o ponto é milhar.
     */
    public static function reais(mixed $v): float
    {
        if (is_int($v) || is_float($v)) {
            return round(abs((float) $v), 2);
        }
        $s = trim((string) $v);
        if (str_contains($s, ',')) {
            $s = str_replace(['.', ','], ['', '.'], $s);
        }

        return is_numeric($s) ? round(abs((float) $s), 2) : 0.0;
    }

    private function nossoNumero(array $l): string
    {
        return preg_replace('/\D/', '', (string) ($l['nossoNumero'] ?? '')) ?? '';
    }

    private function data(array $l): ?Carbon
    {
        $d = (string) ($l['dataPagamento'] ?? '');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d', $d, self::FUSO)->startOfDay();
    }
}
