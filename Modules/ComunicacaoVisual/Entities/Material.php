<?php

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Material — catálogo de materiais para comunicação visual.
 *
 * Cada business mantém seu próprio catálogo de materiais (lona, vinil adesivo,
 * ACM, MDF, plotter de vinil, etc.) com preços de custo e venda por m².
 *
 * Usado pelo cálculo de orçamento (US-COMVIS-001): ao selecionar um material,
 * o preco_venda_m2 é copiado pro item do orçamento (pode ser sobrescrito).
 *
 * Multi-tenant Tier 0 ([ADR 0093](memory/decisions/0093-multi-tenant-isolation-tier-0.md)):
 * global scope obrigatório — filtra por business_id da sessão automaticamente.
 *
 * @property int         $id
 * @property int         $business_id
 * @property string      $nome
 * @property string      $categoria
 * @property string      $unidade           m2|unidade|metro_linear
 * @property int|null    $gramatura_g_m2
 * @property float       $preco_custo_m2
 * @property float       $preco_venda_m2
 * @property float|null  $estoque_minimo_m2
 * @property float|null  $minimo_m2         área mínima cobrada por peça
 * @property float|null  $perda_pct         perda de material em % (0-100)
 * @property float|null  $largura_bobina_m
 * @property float|null  $preco_solda_m     emenda/solda por metro linear
 * @property float|null  $chapa_largura_m   vendido em chapa inteira (US-COMVIS-032)
 * @property float|null  $chapa_altura_m
 * @property float|null  $preco_aplicacao_m2 cliente traz o material: preço só da impressão ou aplicação
 * @property int|null    $garantia_meses
 * @property int|null    $secagem_horas
 * @property int|null    $product_id        produto em m² que a Venda V3 lança por este material
 * @property bool        $ativo
 * @property string|null $observacoes
 *
 * @see memory/requisitos/ComunicacaoVisual/SPEC.md US-COMVIS-001
 */
class Material extends Model
{
    use EscopoPorNegocioDaSessao; // Tier 0 ADR 0093 — mesmo filtro da closure antiga, reconhecido pelo MultiTenantScopeArchitectureTest
    use SoftDeletes;
    use LogsActivity;

    /**
     * Audit trail Spatie ActivityLog (Wave 26 D7 LGPD compliance).
     * Loga apenas mudanças preço/ativo/estoque — catálogo sem PII.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['nome', 'categoria', 'preco_venda_m2', 'preco_custo_m2', 'estoque_minimo_m2', 'minimo_m2', 'perda_pct', 'largura_bobina_m', 'preco_solda_m', 'chapa_largura_m', 'chapa_altura_m', 'preco_aplicacao_m2', 'garantia_meses', 'product_id', 'ativo'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('comvis.material');
    }

    protected $table = 'comvis_materiais';

    protected $fillable = [
        'business_id',
        'nome',
        'categoria',
        'unidade',
        'gramatura_g_m2',
        'preco_custo_m2',
        'preco_venda_m2',
        'estoque_minimo_m2',
        'minimo_m2',
        'perda_pct',
        'largura_bobina_m',
        'preco_solda_m',
        'chapa_largura_m',
        'chapa_altura_m',
        'preco_aplicacao_m2',
        'garantia_meses',
        'secagem_horas',
        'product_id',
        'ativo',
        'observacoes',
    ];

    protected $casts = [
        'business_id'       => 'integer',
        'gramatura_g_m2'    => 'integer',
        'preco_custo_m2'    => 'decimal:2',
        'preco_venda_m2'    => 'decimal:2',
        'estoque_minimo_m2' => 'decimal:2',
        'minimo_m2'         => 'decimal:3',
        'perda_pct'         => 'decimal:2',
        'largura_bobina_m'  => 'decimal:3',
        'preco_solda_m'     => 'decimal:2',
        'chapa_largura_m'   => 'decimal:3',
        'chapa_altura_m'    => 'decimal:3',
        'preco_aplicacao_m2' => 'decimal:2',
        'garantia_meses'    => 'integer',
        'secagem_horas'     => 'integer',
        'product_id'        => 'integer',
        'ativo'             => 'boolean',
    ];

    // ------------------------------------------------------------------
    // Global scope multi-tenant Tier 0 (ADR 0093)
    // ------------------------------------------------------------------

    protected static function booted(): void
    {
        // Escopo por empresa: trait EscopoPorNegocioDaSessao (mesmo filtro, movido para trait).
        static::creating(function (Material $row) {
            if ($row->business_id === null) {
                $row->business_id = session('user.business_id') ?? session('business.id')
                    ?? throw new \LogicException('Comunicação Visual: sem business_id para criar '.$row::class.' (sem sessão). Passe o business_id explícito.');
            }
        });
    }

    // ------------------------------------------------------------------
    // Relations
    // ------------------------------------------------------------------

    /**
     * Itens de orçamento que usam este material.
     */
    public function orcamentoItens(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(OrcamentoItem::class, 'material_id');
    }

    // ------------------------------------------------------------------
    // Scopes
    // ------------------------------------------------------------------

    /**
     * Apenas materiais ativos.
     */
    public function scopeAtivos(Builder $query): Builder
    {
        return $query->where('comvis_materiais.ativo', true);
    }

    /**
     * Filtrar por categoria.
     */
    public function scopeCategoria(Builder $query, string $categoria): Builder
    {
        return $query->where('comvis_materiais.categoria', $categoria);
    }
}
