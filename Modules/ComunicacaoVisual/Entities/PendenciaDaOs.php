<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;

/**
 * O que falta antes de instalar (US-COMVIS-029): local, documento, segurança ou carga.
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 */
class PendenciaDaOs extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)

    public const TIPOS = ['local', 'documento', 'seguranca', 'carga'];

    protected $table = 'comvis_os_pendencias';

    protected $fillable = ['business_id', 'os_id', 'tipo', 'descricao', 'validade', 'resolvida_em', 'resolvida_por', 'user_id'];

    protected $casts = ['business_id' => 'integer', 'os_id' => 'integer', 'validade' => 'date', 'resolvida_em' => 'datetime'];

    protected static function booted(): void
    {
        static::creating(function (PendenciaDaOs $row) {
            if ($row->business_id === null) {
                $row->business_id = session('user.business_id') ?? session('business.id')
                    ?? throw new \LogicException('Comunicação Visual: sem business_id para criar '.$row::class.' (sem sessão). Passe o business_id explícito.');
            }
        });
    }
}
