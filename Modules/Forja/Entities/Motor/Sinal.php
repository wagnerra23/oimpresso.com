<?php

declare(strict_types=1);

namespace Modules\Forja\Entities\Motor;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Sinal observado num ciclo (um por empresa, dia, tipo e chave).
 *
 * Tier 0 (ADR 0093): HasBusinessScope filtra pela empresa da sessão. Em CLI o
 * escopo não filtra — o ciclo passa `business_id` explícito em toda consulta.
 *
 * @see memory/decisions/0496-motor-de-decisao-regra-medida-ia-so-escreve.md
 *
 * @property int $id
 * @property int $business_id
 * @property \Illuminate\Support\Carbon $ciclo_data
 * @property string $objetivo
 * @property string $tipo
 * @property string $chave
 * @property float $valor
 * @property array<string, mixed>|null $dados
 */
class Sinal extends Model
{
    use HasBusinessScope;

    protected $table = 'forja_motor_sinais';

    protected $fillable = ['business_id', 'ciclo_data', 'objetivo', 'tipo', 'chave', 'valor', 'dados'];

    protected $casts = ['ciclo_data' => 'date', 'valor' => 'float', 'dados' => 'array'];
}
