<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;
use Modules\ComunicacaoVisual\Entities\Concerns\PreencheNegocio;

/**
 * Visita técnica: medir e fotografar o local antes de orçar ou de fabricar (US-COMVIS-062).
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $contato_id
 * @property int|null $orcamento_id
 * @property string $tipo
 * @property int $tecnico_id
 * @property \Illuminate\Support\Carbon $inicio
 * @property \Illuminate\Support\Carbon $fim
 * @property string|null $endereco
 * @property string|null $contato_local
 * @property string|null $telefone_local
 * @property string $status
 * @property array<string, mixed>|null $respostas_json
 * @property string|null $relatorio
 * @property string $taxa
 * @property \Illuminate\Support\Carbon|null $taxa_paga_em
 * @property \Illuminate\Support\Carbon|null $taxa_abatida_em
 * @property string|null $taxa_abatida
 * @property \Illuminate\Support\Carbon|null $feita_em
 * @property list<array<string, mixed>>|null $historico_json
 */
class Visita extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)
    use PreencheNegocio;

    /** Estados que ocupam o técnico. */
    public const OCUPAM = ['agendada'];

    protected $table = 'comvis_visitas';

    protected $fillable = ['business_id', 'contato_id', 'orcamento_id', 'tipo', 'tecnico_id', 'inicio', 'fim', 'endereco', 'contato_local', 'telefone_local', 'status', 'respostas_json', 'relatorio', 'taxa', 'taxa_paga_em', 'taxa_abatida_em', 'taxa_abatida', 'feita_em', 'historico_json', 'user_id'];

    protected $casts = ['business_id' => 'integer', 'contato_id' => 'integer', 'orcamento_id' => 'integer', 'tecnico_id' => 'integer', 'inicio' => 'datetime', 'fim' => 'datetime',
        'respostas_json' => 'array', 'historico_json' => 'array', 'taxa' => 'decimal:2', 'taxa_paga_em' => 'datetime', 'taxa_abatida_em' => 'datetime', 'taxa_abatida' => 'decimal:2', 'feita_em' => 'datetime'];
}
