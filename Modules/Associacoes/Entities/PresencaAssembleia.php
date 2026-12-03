<?php

namespace Modules\Associacoes\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Presença de uma associada (um `contact`) numa assembleia (assoc_assembleia_presencas · ADR
 * 0470). Uma linha por associada por assembleia (UNIQUE). Escopo por empresa (ADR 0093).
 *
 * @property int $id
 * @property int $business_id
 * @property int $assembleia_id
 * @property int $contact_id
 */
class PresencaAssembleia extends Model
{
    use HasBusinessScope;

    protected $table = 'assoc_assembleia_presencas';

    protected $fillable = ['business_id', 'assembleia_id', 'contact_id'];

    public function assembleia(): BelongsTo
    {
        return $this->belongsTo(Assembleia::class, 'assembleia_id');
    }
}