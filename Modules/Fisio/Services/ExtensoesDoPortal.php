<?php

declare(strict_types=1);

namespace Modules\Fisio\Services;

use Modules\Fisio\Contracts\CartaoDoPortal;
use Modules\Fisio\Entities\Patient;
use Throwable;

/**
 * Cartões dos outros módulos da linha de cuidado no portal do paciente (ADR 0461 D5 · US-TO-004).
 * Lê a lista `fisio.portal_extensoes` (classes que implementam {@see CartaoDoPortal}, registradas
 * pelo ServiceProvider de cada módulo). Um cartão que falha some, sem derrubar o portal.
 */
class ExtensoesDoPortal
{
    /** @return list<array{chave: string, titulo: string, descricao: string, href: string, alerta: bool}> */
    public function cartoes(Patient $paciente, string $token): array
    {
        $cartoes = [];
        foreach (array_unique((array) config('fisio.portal_extensoes', [])) as $classe) {
            if (! is_string($classe) || ! class_exists($classe)) {
                continue;
            }
            try {
                $obj = app($classe);
                $cartao = $obj instanceof CartaoDoPortal ? $obj->cartao($paciente, $token) : null;
            } catch (Throwable $e) {
                report($e);
                $cartao = null;
            }
            if ($cartao !== null) {
                $cartoes[] = $cartao;
            }
        }

        return $cartoes;
    }
}