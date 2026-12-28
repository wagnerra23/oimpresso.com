<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Motivo do ajuste de estoque (UC-VLOJ-237). "Normal/anormal" não dizia quanto saiu por furto e quanto por avaria.
 * Opcional: ajuste antigo, contagem e remessa ficam em "Sem motivo".
 */
final class MotivoDoAjuste
{
    public const MOTIVOS = ['perda' => 'Perda', 'furto' => 'Furto', 'avaria' => 'Avaria', 'uso_interno' => 'Uso interno', 'outro' => 'Outro'];

    public static function nome(?string $motivo): ?string
    {
        return self::MOTIVOS[$motivo ?? ''] ?? null;
    }

    /** Motivo e observação numa linha, para as listas. */
    public static function comObservacao(?string $motivo, ?string $observacao): string
    {
        return implode(': ', array_filter([self::nome($motivo), trim((string) $observacao)], fn ($t) => $t !== null && $t !== ''));
    }

    /**
     * Total por motivo dos mesmos ajustes do relatório.
     *
     * @param  Builder<\App\Transaction>  $ajustes  já filtrado por empresa, loja e período
     * @return list<array{motivo: string, nome: string, ajustes: int, pecas: float, total: float}>
     */
    public function totais(Builder $ajustes): array
    {
        $pecas = DB::table('stock_adjustment_lines')->selectRaw('transaction_id, SUM(quantity) as pecas')->groupBy('transaction_id');

        return $ajustes->clone()->leftJoinSub($pecas, 'l', 'l.transaction_id', '=', 'transactions.id')->toBase()
            ->selectRaw('transactions.motivo_do_ajuste as motivo, COUNT(*) as ajustes, COALESCE(SUM(l.pecas), 0) as pecas, COALESCE(SUM(transactions.final_total), 0) as total')
            ->groupBy('transactions.motivo_do_ajuste')->orderByDesc('total')->get()
            ->map(fn (object $r) => ['motivo' => (string) ($r->motivo ?? ''), 'nome' => self::nome($r->motivo) ?? 'Sem motivo',
                'ajustes' => (int) $r->ajustes, 'pecas' => (float) $r->pecas, 'total' => round((float) $r->total, 2)])->values()->all();
    }
}
