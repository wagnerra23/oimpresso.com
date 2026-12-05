<?php

declare(strict_types=1);

namespace Modules\Associacoes\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Aceite do termo de operador LGPD pela associação (US-ASSOC-006 · ADR 0463 D1): quem, quando, versão e o hash do texto aceito.
 * Escopo por empresa (ADR 0093).
 */
class AceiteContratoOperador extends Model
{
    use HasBusinessScope;

    protected $table = 'assoc_contrato_operador_aceites';

    protected $fillable = ['business_id', 'associacao_id', 'versao', 'texto_sha256', 'aceito_por', 'aceito_por_nome', 'aceito_em'];

    protected $casts = ['aceito_em' => 'datetime'];
}
