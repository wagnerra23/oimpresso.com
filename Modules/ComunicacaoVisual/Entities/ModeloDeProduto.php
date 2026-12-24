<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;

/**
 * Modelo de produto composto (US-COMVIS-033): fachada = lona + estrutura + elétrica + mão de obra.
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property int $business_id
 * @property string $nome
 * @property list<array<string, mixed>> $pecas_json
 * @property bool $ativo
 */
class ModeloDeProduto extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)

    protected $table = 'comvis_modelos';

    protected $fillable = ['business_id', 'nome', 'pecas_json', 'ativo'];

    protected $casts = ['business_id' => 'integer', 'pecas_json' => 'array', 'ativo' => 'boolean'];

    protected static function booted(): void
    {
        static::creating(function (ModeloDeProduto $row) {
            if ($row->business_id === null) {
                $row->business_id = session('user.business_id') ?? session('business.id')
                    ?? throw new \LogicException('Comunicação Visual: sem business_id para criar '.$row::class.' (sem sessão). Passe o business_id explícito.');
            }
        });
    }
}
