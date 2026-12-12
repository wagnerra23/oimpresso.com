<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use Modules\Forja\Entities\Motor\Politica;

/**
 * As travas do envio ao cliente final (ADR 0497 item 7, aceita em 2026-12-12).
 *
 * Duas chaves, as duas precisam estar ligadas:
 * 1. `config('projectmgmt.motor.envio_cliente')`: a chave geral do sistema (ligada desde a 0497);
 * 2. `forja_motor_politicas.envio_cliente`: a chave da EMPRESA, que o dono liga na tela.
 *    Desligada por padrão. Empresa sem política = desligada.
 *
 * E uma lista: `config('projectmgmt.motor.envio_cliente_acoes')`. Ação fora da lista nunca
 * envia, mesmo com as duas chaves ligadas e o texto aprovado.
 */
final class ChaveDeEnvio
{
    /** @return array{ligado: bool, motivo: ?string} */
    public function estado(int $businessId): array
    {
        if ($businessId <= 0) {
            return ['ligado' => false, 'motivo' => 'empresa_invalida'];
        }
        if (! $this->sistemaLigado()) {
            return ['ligado' => false, 'motivo' => 'O envio ao cliente está desligado no sistema.'];
        }
        if (! $this->empresaLigada($businessId)) {
            return ['ligado' => false, 'motivo' => 'O envio ao cliente está desligado na política da empresa: o dono liga na tela Decisões do dia.'];
        }

        return ['ligado' => true, 'motivo' => null];
    }

    public function ligado(int $businessId): bool
    {
        return $this->estado($businessId)['ligado'];
    }

    public function sistemaLigado(): bool
    {
        if (config('projectmgmt.motor.envio_cliente', false) !== true) {
            return false;
        }

        return true;
    }

    public function empresaLigada(int $businessId): bool
    {
        if ($businessId <= 0) {
            return false;
        }
        $politica = Politica::query()->where('business_id', $businessId)->first();

        return $politica !== null && (bool) $politica->getAttribute('envio_cliente');
    }

    /** A ação está na lista das que podem mandar mensagem ao cliente. */
    public function acaoNaLista(string $acaoTipo): bool
    {
        return in_array($acaoTipo, self::acoesDaLista(), true);
    }

    /** @return list<string> as ações de `config('projectmgmt.motor.envio_cliente_acoes')` */
    public static function acoesDaLista(): array
    {
        return array_values(array_filter(
            (array) config('projectmgmt.motor.envio_cliente_acoes', []),
            static fn ($a): bool => is_string($a) && $a !== '',
        ));
    }
}
