<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;
use Modules\ComunicacaoVisual\Entities\Concerns\PreencheNegocio;

/**
 * Chamado de manutenção: prazo, garantia e o que foi feito (US-COMVIS-069).
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $contato_id
 * @property int|null $os_id
 * @property int|null $ponto_id
 * @property int|null $contrato_id
 * @property string $origem
 * @property string $descricao
 * @property string|null $servico
 * @property string|null $parte
 * @property bool $em_garantia
 * @property string|null $quem
 * @property string|null $telefone
 * @property \Illuminate\Support\Carbon|null $prazo_em
 * @property string $situacao
 * @property int|null $instalacao_id
 * @property int|null $visita_id
 * @property int|null $orcamento_id
 * @property string|null $solucao
 * @property \Illuminate\Support\Carbon|null $resolvido_em
 * @property int|null $medicao_id
 * @property int|null $user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class Chamado extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)
    use PreencheNegocio;

    protected $table = 'comvis_chamados';

    protected $fillable = ['business_id', 'contato_id', 'os_id', 'ponto_id', 'contrato_id', 'origem', 'descricao', 'servico', 'parte', 'em_garantia', 'quem', 'telefone', 'prazo_em', 'situacao', 'instalacao_id', 'visita_id', 'orcamento_id', 'solucao', 'resolvido_em', 'medicao_id', 'user_id'];

    protected $casts = ['business_id' => 'integer', 'contato_id' => 'integer', 'os_id' => 'integer', 'ponto_id' => 'integer', 'contrato_id' => 'integer', 'em_garantia' => 'boolean', 'prazo_em' => 'datetime', 'instalacao_id' => 'integer', 'visita_id' => 'integer', 'orcamento_id' => 'integer', 'resolvido_em' => 'datetime', 'medicao_id' => 'integer', 'user_id' => 'integer'];
}
