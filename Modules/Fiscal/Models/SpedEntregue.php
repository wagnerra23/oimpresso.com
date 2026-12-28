<?php

declare(strict_types=1);

namespace Modules\Fiscal\Models;

use App\Concerns\HasBusinessScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Os saldos do EFD-ICMS/IPI que a empresa entregou num mês, lidos do próprio arquivo. São a base do K280.
 *
 * @property int $id
 * @property int $business_id
 * @property CarbonImmutable $competencia primeiro dia do mês
 * @property string $sha256
 * @property array<string,float>|null $saldos código|de quem|com quem => quantidade; nulo = o arquivo foi sem Bloco K
 * @property list<array{dia:string,chave:string,diferenca:float}>|null $correcoes
 * @property int|null $guardado_por
 */
class SpedEntregue extends Model
{
    use HasBusinessScope; // ADR 0093 — multi-tenant Tier 0

    protected $table = 'fiscal_sped_entregues';

    protected $fillable = ['business_id', 'competencia', 'sha256', 'saldos', 'correcoes', 'guardado_por'];

    protected $casts = ['competencia' => 'immutable_date:Y-m-d', 'saldos' => 'array', 'correcoes' => 'array'];
}
