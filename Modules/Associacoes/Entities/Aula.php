<?php

declare(strict_types=1);

namespace Modules\Associacoes\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Aula em grupo do plano Premium (US-ASSOC-046 · ADR 0483/0486): até 6 associados e 1 fisioterapeuta.
 * Escopo por empresa (ADR 0093).
 *
 * @property int $id
 * @property int $business_id
 * @property int $associacao_id
 * @property \Illuminate\Support\Carbon $inicio
 * @property string $titulo
 * @property string|null $profissional
 * @property int $vagas
 * @property \Illuminate\Support\Carbon|null $cancelada_em
 * @property int|null $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Aula extends Model
{
    use HasBusinessScope;

    protected $table = 'assoc_aulas';

    protected $fillable = ['business_id', 'associacao_id', 'inicio', 'titulo', 'profissional', 'vagas', 'cancelada_em', 'created_by'];

    protected $casts = ['inicio' => 'datetime', 'cancelada_em' => 'datetime', 'vagas' => 'integer'];
}
