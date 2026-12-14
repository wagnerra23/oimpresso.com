<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Modules\Forja\Services\Motor\Fontes\FonteDeTarefas;

/**
 * Catálogo das fontes do motor, na ordem de `projectmgmt.motor.fontes`.
 * Uma classe que não existe ou não cumpre o contrato é ignorada (registro, não exceção).
 */
class RegistroDeFontes
{
    /** @return list<FonteDeTarefas> */
    public function todas(): array
    {
        $saida = [];
        $vistas = [];
        foreach ((array) config('projectmgmt.motor.fontes', []) as $classe) {
            if (! is_string($classe) || ! class_exists($classe)) {
                continue;
            }
            $fonte = app($classe);
            if (! $fonte instanceof FonteDeTarefas || isset($vistas[$fonte->acaoTipo()])) {
                continue;
            }
            $vistas[$fonte->acaoTipo()] = true;
            $saida[] = $fonte;
        }

        return $saida;
    }

    public function porAcao(string $acaoTipo): ?FonteDeTarefas
    {
        foreach ($this->todas() as $f) {
            if ($f->acaoTipo() === $acaoTipo) {
                return $f;
            }
        }

        return null;
    }
}
