<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Ao criar sem `business_id`, usa a empresa da sessão; sem sessão, falha em vez de gravar sem dono (UC-CVHIG-01).
 * É o mesmo hook que os Models antigos do módulo escrevem em `booted()`. Tier 0 (ADR 0093).
 */
trait PreencheNegocio
{
    protected static function bootPreencheNegocio(): void
    {
        static::creating(function (Model $row) {
            if ($row->getAttribute('business_id') === null) {
                $row->setAttribute('business_id', session('user.business_id') ?? session('business.id')
                    ?? throw new \LogicException('Comunicação Visual: sem business_id para criar '.$row::class.' (sem sessão). Passe o business_id explícito.'));
            }
        });
    }
}
