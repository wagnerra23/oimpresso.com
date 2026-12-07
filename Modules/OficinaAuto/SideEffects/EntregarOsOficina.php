<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\SideEffects;

use App\Domain\Fsm\Contracts\SideEffectInterface;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Modules\OficinaAuto\Entities\ServiceOrder;

/**
 * Entrega a OS da Oficina pelo fluxo (`oficina_mecanica_os.entregar`, pronto_retirada → entregue).
 *
 * Primeiro garante a conclusão (`ConcluirOsOficina`): uma OS que chegou a "Pronto p/ retirar" antes
 * de a conclusão passar pelo fluxo (deploy de 2026-12-07) ainda não gerou venda, e é na entrega que
 * ela é faturada — uma vez só. Depois grava `status = entregue` e `delivered_at`, se vazio. A data da
 * venda é a de conclusão: o Observer roda antes de `delivered_at` ser preenchido aqui.
 */
final class EntregarOsOficina implements SideEffectInterface
{
    public function __construct(private readonly ConcluirOsOficina $concluir)
    {
    }

    public function execute(Model $subject, array $payload = []): void
    {
        if (! $subject instanceof ServiceOrder) {
            throw new InvalidArgumentException(
                'EntregarOsOficina: subject deve ser Modules\\OficinaAuto\\Entities\\ServiceOrder (recebido '
                . $subject::class . ')'
            );
        }

        $this->concluir->execute($subject, $payload);

        $subject->status = 'entregue';
        if ($subject->delivered_at === null) {
            $subject->delivered_at = now();
        }
        $subject->save();
    }
}
