<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * "Motivo → depósito" de uma empresa (ADR 0465 decisão 6, onda 1 passo 2b).
 *
 * Uma linha por motivo que a empresa mudou. Sem linha, vale o padrão de
 * DevolucaoOcorrenciaItem::MOTIVOS. `destino_location_id` nulo = o local da venda.
 *
 * Multi-tenant Tier 0 (ADR 0093) via HasBusinessScope.
 *
 * @property int $id
 * @property int $business_id
 * @property string $motivo
 * @property string $destino_tipo
 * @property int|null $destino_location_id
 */
class DevolucaoMotivoDestino extends Model
{
    use HasBusinessScope;

    protected $table = 'devolucao_motivo_destinos';

    protected $guarded = ['id'];
}
