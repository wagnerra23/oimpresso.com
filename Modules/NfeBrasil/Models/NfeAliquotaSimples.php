<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Alíquotas efetivas do Simples que saíram na DAS de um mês (US-PROD-032). Em pontos: "8.0000" = 8%.
 *
 * @property int $id
 * @property int $business_id
 * @property string $competencia AAAA-MM
 * @property string|null $mercadoria
 * @property string|null $servico
 * @property int|null $informado_por
 */
class NfeAliquotaSimples extends Model
{
    use HasBusinessScope; // ADR 0093

    protected $table = 'nfe_aliquotas_simples';

    protected $fillable = ['business_id', 'competencia', 'mercadoria', 'servico', 'informado_por'];

    protected $casts = ['business_id' => 'integer', 'mercadoria' => 'decimal:4', 'servico' => 'decimal:4', 'informado_por' => 'integer'];
}
