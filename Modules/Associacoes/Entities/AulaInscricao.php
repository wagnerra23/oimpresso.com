<?php

declare(strict_types=1);

namespace Modules\Associacoes\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Inscrição de um associado numa aula em grupo (US-ASSOC-046). Os inscritos não se veem.
 * Escopo por empresa (ADR 0093).
 *
 * @property int $id
 * @property int $business_id
 * @property int $aula_id
 * @property int $associada_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class AulaInscricao extends Model
{
    use HasBusinessScope;

    protected $table = 'assoc_aula_inscricoes';

    protected $fillable = ['business_id', 'aula_id', 'associada_id'];

    protected $casts = [];
}
