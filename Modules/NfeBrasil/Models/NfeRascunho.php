<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * NF-e de remessa, retorno ou transferência esperando a pessoa transmitir (UC-VLOJ-650 a 669).
 *
 * O documento fiscal é o `NfeEmissao`, que só nasce quando a pessoa transmite: aqui não há número nem chave.
 *
 * @property int $id
 * @property int $business_id
 * @property string $origem
 * @property int $origem_id
 * @property string $tipo
 * @property string $titulo
 * @property int $location_id
 * @property string $situacao
 * @property array<string, mixed> $pedido
 * @property bool $levar_credito
 * @property string $valor
 * @property string|null $cfop
 * @property list<string>|null $pendencias
 * @property list<string>|null $avisos
 * @property int|null $nfe_emissao_id
 */
class NfeRascunho extends Model
{
    use HasBusinessScope; // ADR 0093 — multi-tenant Tier 0

    public const RASCUNHO = 'rascunho';

    public const EMITIDA = 'emitida';

    public const DESCARTADO = 'descartado';

    protected $table = 'nfe_rascunhos';

    protected $fillable = [
        'business_id', 'origem', 'origem_id', 'tipo', 'titulo', 'location_id', 'situacao', 'pedido', 'levar_credito', 'valor', 'cfop',
        'pendencias', 'avisos', 'nfe_emissao_id', 'created_by', 'transmitida_por',
    ];

    protected $casts = [
        'origem_id' => 'integer', 'location_id' => 'integer', 'pedido' => 'array', 'levar_credito' => 'boolean', 'valor' => 'decimal:2',
        'pendencias' => 'array', 'avisos' => 'array', 'nfe_emissao_id' => 'integer',
    ];
}
