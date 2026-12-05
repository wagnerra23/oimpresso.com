<?php

declare(strict_types=1);

namespace Modules\Associacoes\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Aula em grupo do plano Premium (US-ASSOC-046 · ADR 0483/0486): até 6 associados e 1 fisioterapeuta.
 * Escopo por empresa (ADR 0093).
 */
class Aula extends Model
{
    use HasBusinessScope;

    protected $table = 'assoc_aulas';

    protected $fillable = ['business_id', 'associacao_id', 'inicio', 'titulo', 'profissional', 'vagas', 'cancelada_em', 'created_by'];

    protected $casts = ['inicio' => 'datetime', 'cancelada_em' => 'datetime', 'vagas' => 'integer'];
}
