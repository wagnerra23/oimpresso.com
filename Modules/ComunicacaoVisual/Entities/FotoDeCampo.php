<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;
use Modules\ComunicacaoVisual\Entities\Concerns\PreencheNegocio;

/**
 * Foto tirada na rua (visita, dano, ponto instalado, loja, veículo), com cotas em cima (US-COMVIS-062). O arquivo é anexo DESTA linha no módulo Arquivos.
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property string $dono
 * @property int $dono_id
 * @property string|null $momento
 * @property string|null $legenda
 * @property list<array<string, mixed>>|null $marcacoes_json
 */
class FotoDeCampo extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)
    use PreencheNegocio;

    protected $table = 'comvis_fotos';

    protected $fillable = ['business_id', 'dono', 'dono_id', 'momento', 'legenda', 'marcacoes_json', 'user_id'];

    protected $casts = ['business_id' => 'integer', 'dono_id' => 'integer', 'marcacoes_json' => 'array'];
}
