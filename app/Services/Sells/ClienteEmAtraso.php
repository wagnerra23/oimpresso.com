<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Transaction;
use App\Utils\TransactionUtil;
use Illuminate\Support\Facades\DB;

/**
 * Segura a venda A PRAZO de quem tem conta vencida há mais dias que o limite (US-FIN-101). Só na empresa que ligou a
 * função "bloqueio_atraso" e disse os dias. Paga na hora, passa; recebida a conta vencida, volta a passar sozinho.
 */
final class ClienteEmAtraso
{
    public function __construct(private readonly TransactionUtil $util)
    {
    }

    /** @param array<string, mixed> $input o pedido da tela da venda */
    public function recusa(int $businessId, array $input, ?Transaction $antes = null): ?string
    {
        // Orçamento, pedido e venda que já estava feita não são venda nova.
        if (($input['status'] ?? 'final') !== 'final' || ($input['type'] ?? '') === 'sales_order' || ($antes !== null && $antes->status === 'final') || empty($input['contact_id'])) {
            return null;
        }

        return $this->pagaNaHora($input) ? null : $this->atraso($businessId, (int) $input['contact_id']);
    }

    /** O orçamento virando venda: o que já entrou é o que está gravado nele. */
    public function recusaDaConversao(Transaction $venda): ?string
    {
        $pago = (float) DB::table('transaction_payments')->where('transaction_id', $venda->id)->selectRaw('SUM(IF(is_return = 1, -amount, amount)) AS v')->value('v');

        return $venda->contact_id === null || (float) $venda->final_total <= $pago + 0.004 ? null : $this->atraso((int) $venda->business_id, (int) $venda->contact_id);
    }

    private function atraso(int $businessId, int $contato): ?string
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('fin_recursos')) {
            return null; // código novo no ar, migração ainda não rodou
        }
        $regra = DB::table('fin_recursos')->where('business_id', $businessId)->where('recurso', 'bloqueio_atraso')->where('ligado', true)->value('opcoes');
        $dias = (int) (((array) json_decode((string) $regra, true))['dias'] ?? 0);
        if ($dias <= 0) {
            return null;
        }
        $vencida = DB::table('fin_titulos')->where('business_id', $businessId)->where('cliente_id', $contato)->where('tipo', 'receber')
            ->whereIn('status', ['aberto', 'parcial'])->whereNull('deleted_at')->where('valor_aberto', '>=', 0.01)->min('vencimento');
        $atraso = $vencida === null ? 0 : (int) \Carbon\CarbonImmutable::parse($vencida)->startOfDay()->diffInDays(now()->startOfDay(), false);

        return $atraso >= $dias ? "Este cliente tem conta vencida há {$atraso} dias. Receba na hora ou acerte a conta antes de vender a prazo." : null;
    }

    /** @param array<string, mixed> $input */
    private function pagaNaHora(array $input): bool
    {
        if (! empty($input['is_credit_sale'])) {
            return false;
        }
        $pago = 0.0;
        foreach ((array) ($input['payment'] ?? []) as $p) {
            $pago += is_array($p) ? (float) $this->util->num_uf($p['amount'] ?? 0) : 0.0;
        }

        return isset($input['final_total']) && (float) $this->util->num_uf($input['final_total']) <= $pago + 0.004;
    }
}
