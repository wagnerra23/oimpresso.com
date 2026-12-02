<?php

declare(strict_types=1);

namespace Modules\Fisio\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * `fisio_document_templates` — texto que a clínica ajustou para um tipo de documento
 * (US-FISIO-088). Uma linha por empresa e tipo; sem linha, vale o modelo padrão do código
 * (`Services\Documentos\ModelosDeDocumento::PADRAO`). Escopo por empresa (ADR 0093).
 *
 * Mudar o modelo não muda documento já emitido: a emissão guarda o texto pronto.
 *
 * @property int $id
 * @property int $business_id
 * @property string $kind
 * @property ?string $nome null = modelo principal da clínica (US-FISIO-088)
 * @property ?int $user_id preenchido = modelo só deste profissional
 * @property string $body
 * @property ?int $updated_by
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon $updated_at
 */
class ModeloDocumentoClinica extends Model
{
    use HasBusinessScope;

    protected $table = 'fisio_document_templates';

    protected $guarded = ['id'];
}
