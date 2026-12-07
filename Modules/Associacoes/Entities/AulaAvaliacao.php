<?php

declare(strict_types=1);

namespace Modules\Associacoes\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Data da avaliação individual que libera a primeira aula em grupo (ADR 0486 D1.3). Só a data: o conteúdo fica no prontuário de quem avaliou.
 * Escopo por empresa (ADR 0093).
 *
 * @property int $id
 * @property int $business_id
 * @property int $associada_id
 * @property \Illuminate\Support\Carbon $avaliada_em
 * @property int|null $registrada_por
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class AulaAvaliacao extends Model
{
    use HasBusinessScope;

    protected $table = 'assoc_aula_avaliacoes';

    protected $fillable = ['business_id', 'associada_id', 'avaliada_em', 'registrada_por'];

    protected $casts = ['avaliada_em' => 'date'];
}
