<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;

/**
 * Serviço ou equipamento de terceiro numa OS (US-COMVIS-027): fornecedor, custo, prazo e devolução com defeito.
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property int $business_id
 * @property int $os_id
 * @property int|null $fornecedor_id
 * @property string $tipo
 * @property string $descricao
 * @property string $custo
 * @property string $situacao
 * @property string|null $motivo
 * @property int|null $refaz_id
 */
class Terceiro extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)

    public const TIPOS = ['servico', 'equipamento'];

    protected $table = 'comvis_terceiros';

    protected $fillable = ['business_id', 'os_id', 'fornecedor_id', 'tipo', 'descricao', 'custo', 'enviado_em', 'prometido_para', 'devolvido_em', 'situacao', 'motivo', 'refaz_id', 'user_id'];

    protected $casts = ['business_id' => 'integer', 'os_id' => 'integer', 'fornecedor_id' => 'integer', 'custo' => 'decimal:2', 'enviado_em' => 'date', 'prometido_para' => 'date', 'devolvido_em' => 'date', 'refaz_id' => 'integer'];

    protected static function booted(): void
    {
        static::creating(function (Terceiro $row) {
            if ($row->business_id === null) {
                $row->business_id = session('user.business_id') ?? session('business.id')
                    ?? throw new \LogicException('Comunicação Visual: sem business_id para criar '.$row::class.' (sem sessão). Passe o business_id explícito.');
            }
        });
    }
}
