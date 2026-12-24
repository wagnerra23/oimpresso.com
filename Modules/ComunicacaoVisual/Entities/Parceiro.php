<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;
use Modules\ComunicacaoVisual\Entities\Concerns\PreencheNegocio;

/**
 * Instalador terceirizado de outra cidade, pago por serviço, com documento em dia (US-COMVIS-054).
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $contato_id
 * @property string $nome
 * @property string|null $cidade
 * @property string|null $telefone
 * @property string $valor_servico
 * @property array<mixed>|null $documentos_json
 * @property bool $ativo
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class Parceiro extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)
    use PreencheNegocio;

    protected $table = 'comvis_parceiros';

    protected $fillable = ['business_id', 'contato_id', 'nome', 'cidade', 'telefone', 'valor_servico', 'documentos_json', 'ativo'];

    protected $casts = ['business_id' => 'integer', 'contato_id' => 'integer', 'valor_servico' => 'decimal:2', 'documentos_json' => 'array', 'ativo' => 'boolean'];
}
