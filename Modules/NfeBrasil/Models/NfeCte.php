<?php

namespace Modules\NfeBrasil\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * CT-e emitido, modelo 57 rodoviário (US-FISCAL-029 · ADR 0444), para a empresa que presta o
 * transporte. O CT-e tomado (frete que a empresa paga) não mora aqui: chega por XML na DF-e.
 * Fatia 1 só grava o rascunho; nada é transmitido.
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
        'chave_nfe_44', 'created_by',
    ];

    protected $casts = [
        'valor_carga' => 'decimal:2',
        'emitido_em'  => 'datetime',
    ];
}
