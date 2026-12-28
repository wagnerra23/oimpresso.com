<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Agendamento de revisão da Oficina (decisão [W] 2026-10-06): veículo + cliente sugerido + dia e
 * hora + observação. `atendido` quando a OS é aberta a partir dele (os_id); `cancelado` com motivo.
 *
 * Multi-tenant Tier 0 (ADR 0093): trait canônica HasBusinessScope (ScopeByBusiness). A API do app
 * (token, sem sessão) consulta com business_id explícito — o escopo daqui não cobre aquele caminho.
 *
 * @property int $id
 * @property int $business_id
 * @property int $vehicle_id
 * @property int|null $contact_id
 * @property \Illuminate\Support\Carbon $inicio
 * @property string|null $observacao
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $confirmado_em
 * @property int|null $os_id
 * @property string|null $motivo_cancelamento
 * @property int|null $created_by
 */
class Agendamento extends Model
{
    use HasBusinessScope;

    public const AGENDADO = 'agendado';

    public const ATENDIDO = 'atendido';

    public const CANCELADO = 'cancelado';

    protected $table = 'oficina_agendamentos';

    protected $fillable = [
        'business_id',
        'vehicle_id',
        'contact_id',
        'inicio',
        'observacao',
        'status',
        'confirmado_em',
        'os_id',
        'motivo_cancelamento',
        'created_by',
    ];

    protected $casts = [
        'business_id' => 'integer',
        'vehicle_id' => 'integer',
        'contact_id' => 'integer',
        'inicio' => 'datetime',
        'confirmado_em' => 'datetime',
        'os_id' => 'integer',
        'created_by' => 'integer',
        'mecanico_id' => 'integer',
        'duracao_min' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (Agendamento $row) {
            if ($row->business_id === null) {
                $row->business_id = session('user.business_id') ?? session('business.id') ?? 0;
            }
        });
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(\App\Contact::class, 'contact_id');
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class, 'os_id');
    }
}
