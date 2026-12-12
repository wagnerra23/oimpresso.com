<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use Modules\Forja\Entities\Motor\Politica;

/**
 * As duas chaves do envio ao cliente final (ADR 0497 item 7). As duas desligadas por padrão:
 * 1. `config('projectmgmt.motor.envio_cliente')` — a chave geral do sistema;
 * 2. `forja_motor_politicas.envio_cliente` — a chave da empresa, que o dono liga.
 * Só com as duas ligadas uma mensagem pode sair. Empresa sem política = desligada.
 */
final class ChaveDeEnvio
{
    /** @return array{ligado: bool, motivo: ?string} */
    public function estado(int $businessId): array
    {
        if ($businessId <= 0) {
            return ['ligado' => false, 'motivo' => 'empresa_invalida'];
        }
        if (config('projectmgmt.motor.envio_cliente', false) !== true) {
            return ['ligado' => false, 'motivo' => 'envio_cliente desligado no sistema (projectmgmt.motor.envio_cliente)'];
        }
        $politica = Politica::query()->where('business_id', $businessId)->first();
        if ($politica === null || ! (bool) $politica->getAttribute('envio_cliente')) {
            return ['ligado' => false, 'motivo' => 'envio_cliente desligado na política da empresa'];
        }

        return ['ligado' => true, 'motivo' => null];
    }

    public function ligado(int $businessId): bool
    {
        return $this->estado($businessId)['ligado'];
    }
}
