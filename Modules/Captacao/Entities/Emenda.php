<?php

namespace Modules\Captacao\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Emenda parlamentar acompanhada até o pagamento (captacao_emendas · US-CAPT-006). A beneficiária
 * é texto (município ou entidade, nome e CNPJ), como o proponente do projeto (ADR 0452 D3). A
 * situação anda pela lista fechada abaixo e guarda a data da última mudança.
 *
 * @property int $id
 * @property int $business_id
 * @property string $numero
 * @property int $ano
 * @property string $deputado_nome
 * @property string|null $deputado_partido
 * @property \Illuminate\Support\Carbon|null $indicada_em
 * @property string|null $objeto
 * @property string $beneficiaria_tipo
 * @property string $beneficiaria_nome
 * @property string|null $beneficiaria_cnpj
 * @property string $valor_indicado
 * @property string|null $valor_pago
 * @property string $situacao
 * @property \Illuminate\Support\Carbon|null $situacao_desde
 * @property string|null $sigef_numero
 * @property \Illuminate\Support\Carbon|null $sigef_cadastrada_em
 * @property \Illuminate\Support\Carbon|null $prestacao_contas_ate
 * @property int|null $projeto_id
 * @property int|null $fonte_id
 * @property int|null $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, EmendaPendencia> $pendencias
 * @property-read Projeto|null $projeto
 */
class Emenda extends Model
{
    use HasBusinessScope;

    /** Do lançamento à prestação de contas; `cancelada` encerra fora do caminho. */
    public const SITUACOES = ['indicada', 'cadastrada_sigef', 'em_analise', 'com_pendencia', 'aprovada', 'empenhada', 'paga', 'prestada_contas', 'cancelada'];

    public const BENEFICIARIAS = ['municipio', 'entidade'];

    protected $table = 'captacao_emendas';

    protected $fillable = [
        'business_id', 'numero', 'ano', 'deputado_nome', 'deputado_partido', 'indicada_em', 'objeto',
        'beneficiaria_tipo', 'beneficiaria_nome', 'beneficiaria_cnpj', 'valor_indicado', 'valor_pago',
        'situacao', 'situacao_desde', 'sigef_numero', 'sigef_cadastrada_em', 'prestacao_contas_ate',
        'projeto_id', 'fonte_id', 'created_by',
    ];

    protected $casts = [
        'ano' => 'integer',
        'indicada_em' => 'date',
        'situacao_desde' => 'date',
        'sigef_cadastrada_em' => 'date',
        'prestacao_contas_ate' => 'date',
        'valor_indicado' => 'decimal:4',
        'valor_pago' => 'decimal:4',
    ];

    public function pendencias(): HasMany
    {
        return $this->hasMany(EmendaPendencia::class, 'emenda_id');
    }

    public function projeto(): BelongsTo
    {
        return $this->belongsTo(Projeto::class, 'projeto_id');
    }

    public function fonte(): BelongsTo
    {
        return $this->belongsTo(Fonte::class, 'fonte_id');
    }
}