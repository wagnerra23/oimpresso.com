<?php

declare(strict_types=1);

namespace Modules\Forja\Entities\Motor;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Quem responde por uma área das tarefas do motor nesta empresa (ADR 0506).
 *
 * Uma pessoa por área. Sem linha, a área fica com o dono. Só o dono grava.
 * Tier 0 (ADR 0093): HasBusinessScope; em CLI quem lê passa `business_id` explícito.
 *
 * @property int $id
 * @property int $business_id
 * @property string $area
 * @property int $user_id
 * @property int|null $mudado_por
 */
class Responsavel extends Model
{
    use HasBusinessScope;

    protected $table = 'forja_motor_responsaveis';

    protected $fillable = ['business_id', 'area', 'user_id', 'mudado_por'];

    protected $casts = ['user_id' => 'integer', 'mudado_por' => 'integer'];
}
