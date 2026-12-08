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
 * @property string $status pendente | liberado | recusado | usado
 * @property string|null $codigo_uso 6 números que o associado informa ao parceiro (US-ASSOC-049)
 * @property \Illuminate\Support\Carbon|null $usado_em
 * @property int $tentativas_uso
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

    public const USADO = 'usado';

    protected $table = 'assoc_vouchers';

    protected $fillable = ['business_id', 'associacao_id', 'associada_id', 'parceiro_exame_id', 'codigo', 'codigo_uso', 'status', 'valido_ate', 'usado_em', 'tentativas_uso', 'motivo_recusa', 'decidido_por', 'decidido_em'];

    protected $casts = ['valido_ate' => 'date', 'decidido_em' => 'datetime', 'usado_em' => 'datetime', 'tentativas_uso' => 'integer'];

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
