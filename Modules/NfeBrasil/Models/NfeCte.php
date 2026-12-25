<?php

namespace Modules\NfeBrasil\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * CT-e emitido, modelo 57 rodoviário (US-FISCAL-029 · ADR 0444), para a empresa que presta o
 * transporte. O CT-e tomado (frete que a empresa paga) não mora aqui: chega por XML na DF-e.
 * Nasce em rascunho; quem numera e transmite é o `CteEmissao`, com a função `cte` ligada na empresa.
 *
 * @property int $id
 * @property int $business_id
 * @property string $serie
 * @property int|null $numero
 * @property string $status
 * @property string $tomador
 * @property int $remetente_contact_id
 * @property int $destinatario_contact_id
 * @property string $cfop
 * @property string $municipio_inicio
 * @property string $municipio_fim
 * @property string $produto_predominante
 * @property string $valor_carga
 * @property string|null $chave_nfe_44
 * @property int|null $expedidor_contact_id
 * @property int|null $recebedor_contact_id
 * @property string|null $uf_inicio
 * @property string|null $uf_fim
 * @property string|null $rntrc
 * @property string|null $peso_kg
 * @property string|null $valor_prestacao
 * @property string|null $cst_icms
 * @property string|null $aliquota_icms
 * @property string|null $valor_icms
 * @property int|null $ambiente
 * @property string|null $xml_path
 * @property string|null $cstat
 * @property string|null $motivo
 * @property string|null $chave_44
 * @property string|null $protocolo
 * @property \Illuminate\Support\Carbon|null $emitido_em
 * @property int|null $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class NfeCte extends Model
{
    use HasBusinessScope;

    public const TOMADORES = ['remetente', 'expedidor', 'recebedor', 'destinatario'];

    protected $table = 'nfe_ctes';

    protected $fillable = [
        'business_id', 'serie', 'status', 'tomador',
        'remetente_contact_id', 'destinatario_contact_id', 'cfop',
        'municipio_inicio', 'municipio_fim', 'produto_predominante', 'valor_carga',
        'chave_nfe_44', 'created_by', 'uf_inicio', 'uf_fim', 'expedidor_contact_id', 'recebedor_contact_id',
        'rntrc', 'peso_kg', 'valor_prestacao', 'cst_icms', 'aliquota_icms',
    ];

    protected $casts = [
        'valor_carga' => 'decimal:2',
        'valor_prestacao' => 'decimal:2',
        'valor_icms' => 'decimal:2',
        'aliquota_icms' => 'decimal:2',
        'peso_kg' => 'decimal:3',
        'emitido_em'  => 'datetime',
    ];
}
