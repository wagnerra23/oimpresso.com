<?php

declare(strict_types=1);

namespace Modules\Producao\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * `pcp_pessoas` — horário e setor de quem não segue o turno da empresa (US-PCP-036). Escopo por empresa (ADR 0093).
 * Sem linha, ou com `inicio`/`fim` nulos, vale o turno da empresa.
 *
 * @property int $id
 * @property int $business_id
 * @property int $user_id
 * @property ?string $setor
 * @property ?string $inicio
 * @property ?string $fim
 * @property ?int $updated_by
 */
class PessoaDaProducao extends Model
{
    use HasBusinessScope;

    protected $table = 'pcp_pessoas';

    protected $guarded = ['id'];
}
