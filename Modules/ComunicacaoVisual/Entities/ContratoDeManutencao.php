<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;
use Modules\ComunicacaoVisual\Entities\Concerns\PreencheNegocio;

/**
 * Contrato de manutenção: período da visita, prazo de atendimento e preços por serviço (US-COMVIS-070).
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property int $business_id
 * @property int $contato_id
 * @property string $nome
 * @property \Illuminate\Support\Carbon $inicio
 * @property \Illuminate\Support\Carbon|null $fim
 * @property int|null $a_cada_meses
 * @property \Illuminate\Support\Carbon|null $proxima_visita
 * @property int|null $prazo_horas
 * @property array<mixed>|null $precos_json
 * @property bool $ativo
 * @property int|null $user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class ContratoDeManutencao extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)
    use PreencheNegocio;

    protected $table = 'comvis_contratos';

    protected $fillable = ['business_id', 'contato_id', 'nome', 'inicio', 'fim', 'a_cada_meses', 'proxima_visita', 'prazo_horas', 'precos_json', 'ativo', 'user_id'];

    protected $casts = ['business_id' => 'integer', 'contato_id' => 'integer', 'inicio' => 'date', 'fim' => 'date', 'a_cada_meses' => 'integer', 'proxima_visita' => 'date', 'prazo_horas' => 'integer', 'precos_json' => 'array', 'ativo' => 'boolean', 'user_id' => 'integer'];
}
