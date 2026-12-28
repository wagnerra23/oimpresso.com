<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\RecurringBilling\Services\FuncoesDaMensalidade;

/**
 * US-RB-072 — ver a migration `2026_12_24_180000_contrato_da_mensalidade`. Tier 0: business_id em toda linha.
 *
 * @property int $id
 * @property int $business_id
 * @property int $subscription_id
 * @property string $tipo
 * @property string $descricao
 * @property int $valor_centavos
 * @property string|null $percentual
 * @property int|null $vezes
 * @property int $usadas
 * @property int $consumido_centavos
 * @property \Illuminate\Support\Carbon|null $a_partir_de
 * @property \Illuminate\Support\Carbon|null $encerrado_em
 * @property bool $aguarda_aprovacao
 * @property int|null $aprovado_por
 * @property string|null $origem
 * @property int|null $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Lancamento extends Model
{
    use HasBusinessScope;

    protected $table = 'rb_lancamentos';

    protected $guarded = ['id'];

    protected $casts = [
        'valor_centavos' => 'integer', 'consumido_centavos' => 'integer', 'vezes' => 'integer', 'usadas' => 'integer',
        'a_partir_de' => 'date', 'encerrado_em' => 'datetime', 'aguarda_aprovacao' => 'boolean',
    ];

    /**
     * Itens e descontos que valem em toda fatura, sem prazo: fazem parte da receita mensal do contrato.
     *
     * @param  array<int>  $contratos
     * @return Collection<int|string, \Illuminate\Database\Eloquent\Collection<int, self>> chave = contrato
     */
    public static function permanentes(int $businessId, array $contratos): Collection
    {
        if ($contratos === [] || ! FuncoesDaMensalidade::esquemaPronto()) {
            return collect();
        }

        // SUPERADMIN: também no agendamento, sem sessão; a empresa recebida filtra.
        return self::withoutGlobalScopes()->where('business_id', $businessId)->whereIn('subscription_id', $contratos)->whereIn('tipo', ['item', 'desconto'])->whereNull('vezes')
            ->whereNull('encerrado_em')->where('aguarda_aprovacao', false)->where(fn ($q) => $q->whereNull('a_partir_de')->orWhereDate('a_partir_de', '<=', now()->toDateString()))->get()->groupBy('subscription_id')->toBase();
    }

    /** A mensalidade com o que se soma e se abate nela toda vez, em centavos. */
    public static function comPermanentes(int $mensalidade, Collection $lancados): int
    {
        $abate = fn (self $l) => $l->percentual !== null ? (int) round($mensalidade * (float) $l->percentual / 100) : $l->valor_centavos;

        return max(0, $mensalidade + (int) $lancados->where('tipo', 'item')->sum('valor_centavos') - (int) $lancados->where('tipo', 'desconto')->sum($abate));
    }
}
