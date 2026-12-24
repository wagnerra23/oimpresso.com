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
 * @property int|null $km
 * @property string|null $vistoria_por
 * @property \Illuminate\Support\Carbon|null $vistoria_em
 * @property \Illuminate\Support\Carbon|null $devolver_em
 * @property string|null $vaga
 * @property \Illuminate\Support\Carbon|null $vaga_de
 * @property \Illuminate\Support\Carbon|null $vaga_ate
 * @property array<string, mixed>|null $devolucao_json
 */
class PecaDoCliente extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)

    protected $table = 'comvis_pecas_do_cliente';

    protected $fillable = ['business_id', 'os_id', 'descricao', 'placa', 'estado', 'conferido_com', 'dano', 'dano_em', 'devolvida_em', 'devolvida_a', 'user_id', 'km', 'vistoria_por', 'vistoria_em', 'devolver_em', 'vaga', 'vaga_de', 'vaga_ate', 'devolucao_json'];

    protected $casts = ['business_id' => 'integer', 'os_id' => 'integer', 'dano_em' => 'datetime', 'devolvida_em' => 'datetime',
        'km' => 'integer', 'vistoria_em' => 'datetime', 'devolver_em' => 'datetime', 'vaga_de' => 'datetime', 'vaga_ate' => 'datetime', 'devolucao_json' => 'array'];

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
