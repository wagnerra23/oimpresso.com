<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;

/**
 * Peça ou veículo que o cliente deixa na gráfica, com o estado conferido na entrada (US-COMVIS-037).
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property int $business_id
 * @property int $os_id
 * @property string $descricao
 * @property string|null $placa
 * @property string $estado
 * @property string $conferido_com
 * @property string|null $dano
 * @property \Illuminate\Support\Carbon|null $dano_em
 * @property \Illuminate\Support\Carbon|null $devolvida_em
 * @property string|null $devolvida_a
 */
class PecaDoCliente extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)

    protected $table = 'comvis_pecas_do_cliente';

    protected $fillable = ['business_id', 'os_id', 'descricao', 'placa', 'estado', 'conferido_com', 'dano', 'dano_em', 'devolvida_em', 'devolvida_a', 'user_id'];

    protected $casts = ['business_id' => 'integer', 'os_id' => 'integer', 'dano_em' => 'datetime', 'devolvida_em' => 'datetime'];

    protected static function booted(): void
    {
        static::creating(function (PecaDoCliente $row) {
            if ($row->business_id === null) {
                $row->business_id = session('user.business_id') ?? session('business.id')
                    ?? throw new \LogicException('Comunicação Visual: sem business_id para criar '.$row::class.' (sem sessão). Passe o business_id explícito.');
            }
        });
    }
}
