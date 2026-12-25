<?php

namespace Modules\Captacao\Entities;

use App\Concerns\HasBusinessScope;
use App\Contact;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Projeto de captação (captacao_projetos). O proponente é texto no próprio projeto — nome e
 * CNPJ, vazio quando o grupo ainda não tem CNPJ — e não FK para outro módulo (ADR 0452 D3).
 * O líder é um contato do núcleo, que não precisa ser usuário do sistema. Situação em lista
 * fechada (D5); tipo e área em lista com "outro".
 *
 * @property int $id
 * @property int $business_id
 * @property string $titulo
 * @property string|null $objetivo
 * @property string $proponente_nome
 * @property string|null $proponente_cnpj
 * @property int|null $lider_contact_id
 * @property int|null $fonte_id
 * @property string $tipo
 * @property string|null $instrumento
 * @property string|null $numero_termo
 * @property \Illuminate\Support\Carbon|null $prazo_inscricao
 * @property string|null $area
 * @property string $situacao
 * @property \Illuminate\Support\Carbon|null $situacao_desde
 * @property string|null $valor_solicitado
 * @property string|null $valor_aprovado
 * @property \Illuminate\Support\Carbon|null $execucao_inicio
 * @property \Illuminate\Support\Carbon|null $execucao_fim
 * @property \Illuminate\Support\Carbon|null $prestacao_contas_ate
 * @property \Illuminate\Support\Carbon|null $prestacao_entregue_em
 * @property int|null $conta_id
 * @property string|null $assinado_em
 * @property string|null $prestacao_analise_ate
 * @property string|null $prestacao_resultado
 * @property string|null $prestacao_analisada_em
 * @property string|null $equipe_publica
 * @property int|null $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Contact|null $lider
 * @property-read Fonte|null $fonte
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Aporte> $aportes
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Emenda> $emendas
 */
class Projeto extends Model
{
    use HasBusinessScope;

    public const SITUACOES = ['ideia', 'elaboracao', 'inscrito', 'aprovado', 'reprovado', 'captando', 'execucao', 'prestacao_contas', 'encerrado'];

    public const TIPOS = ['edital_municipal', 'edital_estadual', 'lei_incentivo', 'emenda_parlamentar', 'convenio_sus', 'captacao_privada', 'voluntariado', 'formalizacao_juridica', 'chamamento_mrosc', 'outro'];

    /** Instrumentos do MROSC (Lei 13.019/2014, arts. 16, 17 e 29) — só para o tipo chamamento_mrosc (ADR 0470). */
    public const INSTRUMENTOS = ['termo_fomento', 'termo_colaboracao', 'acordo_cooperacao'];

    public const AREAS = ['saude', 'assistencia_social', 'direitos', 'cultura', 'educacao', 'esporte', 'outro'];

    protected $table = 'captacao_projetos';

    protected $fillable = [
        'business_id', 'titulo', 'objetivo', 'proponente_nome', 'proponente_cnpj', 'lider_contact_id', 'fonte_id', 'tipo', 'instrumento', 'numero_termo', 'area', 'situacao', 'situacao_desde', 'prazo_inscricao',
        'valor_solicitado', 'valor_aprovado', 'execucao_inicio', 'execucao_fim', 'prestacao_contas_ate', 'prestacao_entregue_em', 'created_by',
    ];

    protected $casts = [
        'situacao_desde' => 'date',
        'prazo_inscricao' => 'date',
        'execucao_inicio' => 'date',
        'execucao_fim' => 'date',
        'prestacao_contas_ate' => 'date',
        'prestacao_entregue_em' => 'date',
        'valor_solicitado' => 'decimal:4',
        'valor_aprovado' => 'decimal:4',
    ];

    /** Líder do projeto. O contact vem do mesmo business: a onda 2 valida isso ao gravar. */
    public function lider(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'lider_contact_id');
    }

    /** Fonte a que o projeto concorre (edital, lei de incentivo, emenda...) — US-CAPT-008. */
    public function fonte(): BelongsTo
    {
        return $this->belongsTo(Fonte::class, 'fonte_id');
    }

    /** Emendas parlamentares que financiam o projeto (US-CAPT-006). */
    public function emendas(): HasMany
    {
        return $this->hasMany(Emenda::class, 'projeto_id');
    }

    public function aportes(): HasMany
    {
        return $this->hasMany(Aporte::class, 'projeto_id');
    }

    public function comprovantes(): HasMany
    {
        return $this->hasMany(Comprovante::class, 'projeto_id');
    }

    /** Cronograma do projeto (ADR 0470): etapas em ordem. */
    public function etapas(): HasMany
    {
        return $this->hasMany(Etapa::class, 'projeto_id')->orderBy('ordem')->orderBy('id');
    }

    /** Documentos que o edital exige (ADR 0470). */
    public function exigencias(): HasMany
    {
        return $this->hasMany(Exigencia::class, 'projeto_id');
    }

    /** Plano de trabalho do projeto (US-CAPT-004). */
    public function planoItens(): HasMany
    {
        return $this->hasMany(PlanoItem::class, 'projeto_id');
    }
}
