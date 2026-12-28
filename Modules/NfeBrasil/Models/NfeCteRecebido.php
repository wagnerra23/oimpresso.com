<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * CT-e emitido por transportadora em que a empresa aparece (US-FISCAL-029). `pago_por_nos` diz se a empresa é a
 * tomadora, ou seja, se o frete é custo dela.
 *
 * @property int $id
 * @property int $business_id
 * @property string $chave_44
 * @property string $cnpj_emitente
 * @property string|null $nome_emitente
 * @property int|null $numero
 * @property bool $pago_por_nos
 * @property string $valor_prestacao
 * @property string $valor_icms
 * @property string|null $percurso
 * @property array<int, string>|null $chaves_nfe
 * @property \Illuminate\Support\Carbon|null $emitido_em
 * @property \Illuminate\Support\Carbon|null $cancelado_em
 * @property string|null $xml_path
 */
class NfeCteRecebido extends Model
{
    use HasBusinessScope;

    protected $table = 'nfe_cte_recebidos';

    protected $fillable = ['business_id', 'chave_44', 'nsu', 'cnpj_emitente', 'nome_emitente', 'numero', 'cfop', 'pago_por_nos', 'valor_prestacao',
        'valor_icms', 'percurso', 'chaves_nfe', 'emitido_em', 'cancelado_em', 'xml_path'];

    protected $casts = ['pago_por_nos' => 'boolean', 'valor_prestacao' => 'decimal:2', 'valor_icms' => 'decimal:2', 'chaves_nfe' => 'array',
        'emitido_em' => 'datetime', 'cancelado_em' => 'datetime'];
}
