<?php

namespace Modules\NfeBrasil\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * MDF-e de carga própria (US-FISCAL-029 · ADR 0444): manifesto rodoviário montado a partir das
 * NF-e autorizadas de uma entrega. Fatia 1 só grava o rascunho; nada é transmitido.
 *
 * Status: rascunho → autorizado → encerrado | cancelado; rejeitado volta a rascunho na emissão.
 */
class NfeMdfe extends Model
{
    use HasBusinessScope;

    public const STATUS_RASCUNHO = 'rascunho';

    /** Situações em que as notas já estão "presas" a um MDF-e e não entram em outro. */
    public const STATUS_ABERTOS = ['rascunho', 'autorizado'];

    protected $table = 'nfe_mdfes';

    protected $fillable = [
        'business_id', 'serie', 'status',
        'uf_carregamento', 'municipio_carregamento', 'ufs_percurso', 'uf_descarregamento',
        'placa', 'tara_kg', 'condutor_nome', 'condutor_cpf', 'peso_bruto_kg', 'created_by',
    ];

    protected $casts = [
        'ufs_percurso'  => 'array',
        'tara_kg'       => 'integer',
        'peso_bruto_kg' => 'decimal:3',
        'emitido_em'    => 'datetime',
        'encerrado_em'  => 'datetime',
    ];

    /** CPF do condutor é dado pessoal: não sai em JSON de tela. */
    protected $hidden = ['condutor_cpf'];

    public function notas(): BelongsToMany
    {
        return $this->belongsToMany(NfeEmissao::class, 'nfe_mdfe_notas', 'mdfe_id', 'nfe_emissao_id')
            ->withPivot('business_id')
            ->withTimestamps();
    }
}
