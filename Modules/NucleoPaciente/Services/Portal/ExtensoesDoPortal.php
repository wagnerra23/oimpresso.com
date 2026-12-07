<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Services\Portal;

use Modules\NucleoPaciente\Contracts\CartaoDoPortal;
use Modules\NucleoPaciente\Entities\Paciente;
use Throwable;

/**
 * Cartões dos outros módulos da linha de cuidado no portal do paciente (ADR 0461 D5 · US-TO-004).
 * Lê a lista `nucleopaciente.portal_extensoes` (classes que implementam {@see CartaoDoPortal}, registradas
 * pelo ServiceProvider de cada módulo). Um cartão que falha some, sem derrubar o portal.
 */
class ExtensoesDoPortal
{
    /** @return list<array{chave: string, titulo: string, descricao: string, href: string|null, alerta: bool, origem?: string, itens?: list<array{rotulo: string, valor: string|null, tom: string|null, href?: string|null}>, pendencias?: list<array{texto: string, href: string|null}>, barra?: list<array{chave: string, rotulo: string, href: string|null}>, conta?: bool}> */
    public function cartoes(Paciente $paciente, string $token): array
    {
        $cartoes = [];
        foreach (array_unique((array) config('nucleopaciente.portal_extensoes', [])) as $classe) {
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