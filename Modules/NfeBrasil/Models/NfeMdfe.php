<?php

namespace Modules\NfeBrasil\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * MDF-e de carga própria (US-FISCAL-029 · ADR 0444): manifesto rodoviário montado a partir das
 * NF-e autorizadas de uma entrega. Nasce em rascunho; quem numera e transmite é o `MdfeEmissao`, com a função
 * `mdfe` ligada na empresa.
 *
 * Status: rascunho → autorizado → encerrado | cancelado; rejeitado volta a rascunho na emissão.
 *
 * @property int $id
 * @property int $business_id
 * @property string $serie
 * @property int|null $numero
 * @property string $status
 * @property string $uf_carregamento
 * @property string $municipio_carregamento
 * @property array<int, string>|null $ufs_percurso
 * @property string $uf_descarregamento
 * @property string $placa
 * @property int|null $tara_kg
 * @property string $condutor_nome
 * @property string|null $condutor_cpf
 * @property string $peso_bruto_kg
 * @property string|null $municipio_descarregamento
 * @property string|null $tipo_rodado
 * @property string|null $tipo_carroceria
 * @property string|null $valor_carga
 * @property int|null $ambiente
 * @property string|null $xml_path
 * @property string|null $cstat
 * @property string|null $motivo
 * @property string|null $chave_44
 * @property string|null $protocolo
 * @property \Illuminate\Support\Carbon|null $emitido_em
 * @property \Illuminate\Support\Carbon|null $encerrado_em
 * @property int|null $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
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
        'tipo_rodado', 'tipo_carroceria',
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
