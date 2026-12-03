<?php

namespace Modules\Associacoes\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * "Vou participar" da associada no portal (assoc_assembleia_confirmacoes · ADR 0470). É intenção,
 * não presença: a presença continua marcada no dia. Uma por associada e assembleia.
 *
 * @property int $id
 * @property int $business_id
 * @property int $assembleia_id
 * @property int $contact_id
 * @property \Illuminate\Support\Carbon $confirmada_em
 */
class ConfirmacaoAssembleia extends Model
{
    use HasBusinessScope;

    protected $table = 'assoc_assembleia_confirmacoes';

    protected $fillable = ['business_id', 'assembleia_id', 'contact_id', 'confirmada_em'];

    protected $casts = ['confirmada_em' => 'datetime'];
}