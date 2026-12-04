<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Services\Dossie;

use Modules\LinhaCuidado\Contracts\SecaoDoDossie;
use Throwable;

/**
 * Seções que outros módulos põem no Dossiê do paciente (ADR 0485 D2). Lê a lista
 * `linhacuidado.dossie_secoes` (classes que implementam {@see SecaoDoDossie}, registradas pelo
 * ServiceProvider de cada módulo, mesmo idioma de `nucleopaciente.portal_extensoes`).
 */
class SecoesDoDossie
{
    public function secao(string $chave): ?SecaoDoDossie
    {
        foreach (array_unique((array) config('linhacuidado.dossie_secoes', [])) as $classe) {
            if (! is_string($classe) || ! class_exists($classe)) {
                continue;
            }
            try {
                $obj = app($classe);
            } catch (Throwable $e) {
                report($e);

                continue;
            }
            if ($obj instanceof SecaoDoDossie && $obj->chave() === $chave) {
                return $obj;
            }
        }

        return null;
    }
}
