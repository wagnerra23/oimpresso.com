<?php

namespace Modules\Associacoes\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Associação-membro da rede (assoc_associacoes). A ficha fica na empresa da federação e aponta
 * para a empresa da própria associação em `empresa_id` (coluna do #11766 · ADR 0463 D1; único
 * pela ADR 0464 D2, emenda a 0451 D1).
 * Na empresa da associação existe também uma ficha dela mesma (criada na adesão), dona das
 * associadas de lá. Escopo por empresa (ADR 0093).
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $empresa_id
 * @property string $nome
 * @property string|null $sigla
 * @property string $cidade
 * @property string|null $regiao
 * @property string|null $cnpj
 * @property \Illuminate\Support\Carbon|null $fundada_em
 * @property int|null $representante_contact_id
 * @property string|null $uf
 * @property string|null $plano
 * @property string $situacao
 * @property \Illuminate\Support\Carbon|null $diretoria_atualizada_em
 * @property \Illuminate\Support\Carbon|null $diretoria_mudou_em
 * @property string|null $adesao_codigo_hash
 * @property \Illuminate\Support\Carbon|null $adesao_expira_em
 * @property \Illuminate\Support\Carbon|null $vinculada_em
 * @property string|null $mensalidade_valor
 * @property int|null $mensalidade_dia
 * @property int|null $mensalidade_conta_id
 * @property bool $mensalidade_auto
 * @property array<int, array{cargo?: string, nome?: string, user_id?: int}>|null $diretoria
 * @property string|null $mandato_ate
 * @property string|null $transparencia_codigo
 */
class Associacao extends Model
{
    use HasBusinessScope;

    public const SITUACOES = ['em_adesao', 'ativa', 'desligada'];

    protected $table = 'assoc_associacoes';

    protected $fillable = [
        'business_id', 'nome', 'sigla', 'cidade', 'regiao', 'cnpj', 'fundada_em', 'representante_contact_id',
        'situacao', 'diretoria_atualizada_em', 'diretoria_mudou_em',
        'empresa_id', 'adesao_codigo_hash', 'adesao_expira_em', 'vinculada_em',
        // ADR 0470: mensalidade combinada para as associadas (a cobrança mora na Cobrança Recorrente).
        'mensalidade_valor', 'mensalidade_dia',
        // US-ASSOC-032: conta do Financeiro que recebe e "Gerar para novas associadas".
        'mensalidade_conta_id', 'mensalidade_auto',
    ];

    /** O hash do código de adesão nunca sai em JSON/Inertia. */
    protected $hidden = ['adesao_codigo_hash'];

    protected $casts = [
        'diretoria_atualizada_em' => 'date',
        'fundada_em' => 'date',
        'diretoria_mudou_em' => 'date',
        'adesao_expira_em' => 'datetime',
        'vinculada_em' => 'datetime',
        'empresa_id' => 'integer',
        'mensalidade_valor' => 'decimal:4',
        'mensalidade_dia' => 'integer',
        'mensalidade_conta_id' => 'integer',
        'mensalidade_auto' => 'boolean',
        // ADR 0470: diretoria vigente [{cargo, nome, user_id?}], confirmada pela ata (forceFill, não é fillable).
        'diretoria' => 'array',
    ];

    public function documentos(): HasMany
    {
        return $this->hasMany(DocumentoAssociacao::class, 'associacao_id');
    }

    /** Assembleias da associação (ADR 0470). */
    public function assembleias(): HasMany
    {
        return $this->hasMany(Assembleia::class, 'associacao_id');
    }

    public function associadas(): HasMany
    {
        return $this->hasMany(Associada::class, 'associacao_id');
    }
}
