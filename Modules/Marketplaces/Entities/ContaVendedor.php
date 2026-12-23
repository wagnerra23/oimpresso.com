<?php

namespace Modules\Marketplaces\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Conta do vendedor num marketplace (mkt_account_credentials). Uma empresa pode ter mais de
 * uma conta no mesmo marketplace (padrão da ADR 0117). Tokens cifrados no banco pelo cast
 * `encrypted` e fora de toArray()/JSON.
 *
 * Trilha (activity_log, lida pelo Modules/Auditoria): mudança de situação e de LOCAL DE VENDA —
 * o local decide onde a venda entra e de onde sai o estoque — grava antes→depois, quem e quando.
 * Token nunca entra na trilha (`logOnly`). A conexão em si é registrada pelo ContasVendedor.
 *
 * @property int $id
 * @property int $business_id
 * @property int $marketplace_id
 * @property string $seller_id_external
 * @property string|null $seller_nickname
 * @property string|null $access_token
 * @property string|null $refresh_token
 * @property \Illuminate\Support\Carbon|null $access_token_expires_at
 * @property \Illuminate\Support\Carbon|null $refresh_token_expires_at
 * @property array|null $oauth_state
 * @property \Illuminate\Support\Carbon|null $last_sync_at
 * @property \Illuminate\Support\Carbon|null $last_refresh_at
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int|null $location_id
 * @property-read Marketplace|null $marketplace
 */
class ContaVendedor extends Model
{
    use HasBusinessScope, LogsActivity;

    /** Só alteração: a conexão (criação ou reconexão) tem registro próprio, com quem conectou. */
    protected static $recordEvents = ['updated'];

    public const STATUS_ATIVA = 'active';
    public const STATUS_TOKEN_EXPIRADO = 'token_expired';
    public const STATUS_REVOGADA = 'revoked';

    protected $table = 'mkt_account_credentials';

    protected $fillable = [
        'business_id', 'marketplace_id', 'seller_id_external', 'seller_nickname', 'location_id',
        'access_token', 'refresh_token', 'access_token_expires_at', 'refresh_token_expires_at',
        'oauth_state', 'last_sync_at', 'last_refresh_at', 'status',
    ];

    protected $hidden = ['access_token', 'refresh_token'];

    protected $casts = [
        'access_token' => 'encrypted',
        'refresh_token' => 'encrypted',
        'oauth_state' => 'array',
        'access_token_expires_at' => 'datetime',
        'refresh_token_expires_at' => 'datetime',
        'last_sync_at' => 'datetime',
        'last_refresh_at' => 'datetime',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'location_id'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('marketplaces.conta')
            ->setDescriptionForEvent(fn (string $evento) => $evento === 'updated' ? 'conta de marketplace alterada' : $evento);
    }

    /** @return BelongsTo<Marketplace, $this> */
    public function marketplace(): BelongsTo
    {
        return $this->belongsTo(Marketplace::class, 'marketplace_id');
    }
}
