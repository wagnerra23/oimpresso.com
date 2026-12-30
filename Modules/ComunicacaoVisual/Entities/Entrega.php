<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;

/**
 * Uma saída (ou volta por avaria) de peças da OS (US-COMVIS-028).
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property int $business_id
 * @property int $os_id
 * @property string $tipo
 * @property string|null $recebido_por
 * @property int $volumes
 * @property string|null $observacoes
 * @property string|null $chave envio da tela que criou a linha
 */
class Entrega extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)

    protected $table = 'comvis_entregas';

    protected $fillable = ['business_id', 'os_id', 'tipo', 'recebido_por', 'volumes', 'observacoes', 'user_id', 'transportadora', 'rastreio', 'chave'];

    protected $casts = ['business_id' => 'integer', 'os_id' => 'integer', 'volumes' => 'integer'];

    protected static function booted(): void
    {
        static::creating(function (Entrega $row) {
            if ($row->business_id === null) {
                $row->business_id = session('user.business_id') ?? session('business.id')
                    ?? throw new \LogicException('Comunicação Visual: sem business_id para criar '.$row::class.' (sem sessão). Passe o business_id explícito.');
            }
        });
    }

    public function itens(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(EntregaItem::class, 'entrega_id');
    }
}
