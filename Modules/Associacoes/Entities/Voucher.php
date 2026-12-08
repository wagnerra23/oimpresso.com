<?php

declare(strict_types=1);

namespace Modules\Associacoes\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Voucher de um parceiro da associação, pedido pelo associado (US-ASSOC-048). Escopo por empresa (ADR 0093).
 *
 * @property int $id
 * @property int $business_id
 * @property int $associacao_id
 * @property int $associada_id
 * @property int $parceiro_exame_id
 * @property string $codigo
 * @property string $status pendente | liberado | recusado
 * @property \Illuminate\Support\Carbon|null $valido_ate
 * @property string|null $motivo_recusa
 * @property int|null $decidido_por
 * @property \Illuminate\Support\Carbon|null $decidido_em
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Voucher extends Model
{
    use HasBusinessScope;

    public const PENDENTE = 'pendente';

    public const LIBERADO = 'liberado';

    public const RECUSADO = 'recusado';

    protected $table = 'assoc_vouchers';

    protected $fillable = ['business_id', 'associacao_id', 'associada_id', 'parceiro_exame_id', 'codigo', 'status', 'valido_ate', 'motivo_recusa', 'decidido_por', 'decidido_em'];

    protected $casts = ['valido_ate' => 'date', 'decidido_em' => 'datetime'];

    /** @return BelongsTo<ParceiroExame, $this> */
    public function parceiro(): BelongsTo
    {
        // SUPERADMIN: o voucher já foi alcançado pela empresa certa; o parceiro é da mesma empresa (FK).
        return $this->belongsTo(ParceiroExame::class, 'parceiro_exame_id')->withoutGlobalScopes();
    }

    public function vencido(): bool
    {
        return $this->valido_ate !== null && $this->valido_ate->lt(now()->startOfDay());
    }
}
