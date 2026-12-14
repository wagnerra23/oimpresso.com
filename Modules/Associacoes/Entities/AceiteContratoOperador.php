<?php

declare(strict_types=1);

namespace Modules\Associacoes\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Aceite do termo de operador LGPD pela associação (US-ASSOC-006 · ADR 0463 D1): quem, quando, versão e o hash do texto aceito.
 * Escopo por empresa (ADR 0093).
 *
 * @property int $id
 * @property int $business_id
 * @property int $associacao_id
 * @property string $versao
 * @property string $texto_sha256
 * @property int $aceito_por
 * @property string $aceito_por_nome
 * @property \Illuminate\Support\Carbon $aceito_em
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class AceiteContratoOperador extends Model
{
    use HasBusinessScope;

    protected $table = 'assoc_contrato_operador_aceites';

    protected $fillable = ['business_id', 'associacao_id', 'versao', 'texto_sha256', 'aceito_por', 'aceito_por_nome', 'aceito_em'];

    protected $casts = ['aceito_em' => 'datetime'];
}
