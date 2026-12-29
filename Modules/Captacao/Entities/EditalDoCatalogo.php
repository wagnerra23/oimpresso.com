<?php

namespace Modules\Captacao\Entities;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Edital do catálogo comum (captacao_editais_catalogo · ADR 0504 D1).
 *
 * SEM business_id, por decisão da ADR 0504: é edital público, igual para toda empresa. A empresa só
 * enxerga o que está `publicado` (escopo `publicados`) e copia para as próprias fontes; nada que a
 * empresa faz volta para cá (D2). Contrato em governance/multi-tenant-global-model-contract.json.
 *
 * @property int $id
 * @property int|null $pagina_id
 * @property string $origem
 * @property string $origem_id
 * @property string $situacao
 * @property string $titulo
 * @property string|null $orgao
 * @property string $tipo
 * @property string|null $numero_edital
 * @property \Illuminate\Support\Carbon|null $inscricao_de
 * @property \Illuminate\Support\Carbon|null $inscricao_ate
 * @property string|null $link
 * @property array<int, string>|null $areas
 * @property string|null $abrangencia
 * @property string|null $valor_maximo
 * @property string|null $resumo
 */
class EditalDoCatalogo extends Model
{
    public const PENDENTE = 'pendente';

    public const PUBLICADO = 'publicado';

    public const RECUSADO = 'recusado';

    public const ROBO = 'robo';

    public const MANUAL = 'manual';

    protected $table = 'captacao_editais_catalogo';

    protected $fillable = [
        'pagina_id', 'origem', 'origem_id', 'situacao', 'titulo', 'orgao', 'tipo', 'numero_edital',
        'inscricao_de', 'inscricao_ate', 'link', 'areas', 'abrangencia', 'valor_maximo', 'resumo',
        'revisado_por', 'revisado_em',
    ];

    protected $casts = [
        'inscricao_de' => 'date', 'inscricao_ate' => 'date', 'areas' => 'array',
        'valor_maximo' => 'decimal:2', 'revisado_em' => 'datetime',
    ];

    /** O que a empresa pode ver: só o publicado. */
    public function scopePublicados(Builder $q): Builder
    {
        return $q->where('situacao', self::PUBLICADO);
    }

    public function pagina(): BelongsTo
    {
        return $this->belongsTo(PaginaDeEditais::class, 'pagina_id');
    }
}
