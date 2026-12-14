<?php

declare(strict_types=1);

namespace Modules\Forja\Entities\Motor;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Relatório mensal do motor: tratados × grupo de controle, por tipo de ação, um por
 * empresa e por mês. Números e texto montados por regra (RelatorioMensal); a IA não
 * entra. Só afirma ganho quando os dois grupos têm ao menos 10 casos medidos.
 *
 * Tier 0 (ADR 0093): HasBusinessScope filtra pela empresa da sessão. Em CLI o
 * escopo não filtra — quem monta o relatório passa `business_id` explícito em toda consulta.
 *
 * @see memory/decisions/0496-motor-de-decisao-regra-medida-ia-so-escreve.md
 *
 * @property int $id
 * @property int $business_id
 * @property \Illuminate\Support\Carbon $mes primeiro dia do mês
 * @property array{linhas: list<array<string, mixed>>, total_atribuivel: float|null, tratados: int, controle: int} $dados
 * @property string $texto
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Relatorio extends Model
{
    use HasBusinessScope;

    protected $table = 'forja_motor_relatorios';

    protected $fillable = ['business_id', 'mes', 'dados', 'texto'];

    protected $casts = ['mes' => 'date', 'dados' => 'array'];
}
