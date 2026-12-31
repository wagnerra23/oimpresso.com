<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Chave de assinatura das entregas do daemon, por canal (US-WA-338). Regras em `SegredoDoWebhook`.
 *
 * @property int $id
 * @property int $business_id
 * @property int $channel_id
 * @property string $segredo
 * @property ?\Illuminate\Support\Carbon $no_daemon_em
 * @property ?\Illuminate\Support\Carbon $confirmado_em
 * @property ?\Illuminate\Support\Carbon $url_antiga_ate
 * @property ?\Illuminate\Support\Carbon $aceito_ate
 */
class WebhookSegredo extends Model
{
    use HasBusinessScope;

    protected $table = 'whatsapp_webhook_segredos';

    protected $guarded = ['id'];

    protected $hidden = ['segredo'];

    protected $casts = [
        'segredo' => 'encrypted',
        'no_daemon_em' => 'datetime',
        'confirmado_em' => 'datetime',
        'url_antiga_ate' => 'datetime',
        'aceito_ate' => 'datetime',
    ];
}
