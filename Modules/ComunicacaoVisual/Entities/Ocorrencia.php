<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;
use Modules\ComunicacaoVisual\Entities\Concerns\PreencheNegocio;

/**
 * O que aconteceu na instalação: dano, material gasto, diário de obra ou análise de risco (US-COMVIS-064).
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property int $os_id
 * @property int|null $instalacao_id
 * @property string $tipo
 * @property string $descricao
 * @property string|null $responsavel
 * @property string $custo
 * @property string|null $acerto
 * @property \Illuminate\Support\Carbon|null $resolvida_em
 * @property array<string, mixed>|null $dados_json
 */
class Ocorrencia extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)
    use PreencheNegocio;

    protected $table = 'comvis_ocorrencias';

    protected $fillable = ['business_id', 'os_id', 'instalacao_id', 'tipo', 'descricao', 'responsavel', 'custo', 'acerto', 'resolvida_em', 'dados_json', 'user_id'];

    protected $casts = ['business_id' => 'integer', 'os_id' => 'integer', 'instalacao_id' => 'integer', 'custo' => 'decimal:2', 'resolvida_em' => 'datetime', 'dados_json' => 'array'];
}
