<?php

namespace Modules\Connector\Entities;

use App\Business;
use App\Concerns\HasBusinessScope;
use App\Services\Acesso\ProtecaoDeConta;
use App\Services\Acesso\RegrasDaEmpresa;
use App\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Destino de webhook de saída de uma empresa (US-CONN-021). O segredo assina cada entrega
 * (HMAC-SHA256); fica cifrado no banco e fora do JSON.
 *
 * @property int $id
 * @property int $business_id
 * @property string $url
 * @property string $segredo
 * @property array<int, string>|null $eventos
 * @property bool $ativo
 * @property int|null $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property-read Business|null $empresa
 */
class WebhookDestino extends Model
{
    use HasBusinessScope;

    protected $table = 'connector_webhook_destinos';

    protected $fillable = ['business_id', 'url', 'segredo', 'eventos', 'ativo', 'created_by'];

    protected $hidden = ['segredo'];

    protected $casts = [
        'segredo' => 'encrypted',
        'eventos' => 'array',
        'ativo' => 'boolean',
    ];

    /** @return BelongsTo<Business, $this> */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Business::class, 'business_id');
    }

    /** A plataforma sempre; o administrador da empresa, com `avisos_proprios` liberado para ela. */
    public static function podeGerir(?User $pessoa, int $businessId): bool
    {
        return $pessoa !== null && $businessId > 0 && ($pessoa->can('superadmin')
            || (app(RegrasDaEmpresa::class)->vale('avisos_proprios', $businessId) && app(ProtecaoDeConta::class)->administra($pessoa, $businessId)));
    }

    public function assina(string $evento): bool
    {
        return $this->ativo && in_array($evento, (array) $this->eventos, true);
    }
}
