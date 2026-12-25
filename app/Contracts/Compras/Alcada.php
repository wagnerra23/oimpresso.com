<?php

declare(strict_types=1);

namespace App\Contracts\Compras;

use App\User;

/**
 * Alçada do pedido de compra (US-COM-032), vista pelo núcleo.
 *
 * O núcleo não importa de módulo (tests/Feature/Architecture/DependencyDirectionTest). Quem implementa é
 * `Modules\Compras\Services\AlcadaDoPedido`, ligado pelo ComprasServiceProvider. Sem o módulo a interface não está
 * ligada e a lista de pedidos para aprovar não aparece.
 */
interface Alcada
{
    /** @return array{ativo: bool, comprador_ate: string, gerente_ate: string} */
    public function config(int $businessId): array;

    public function definir(int $businessId, bool $ativo, string $compradorAte, string $gerenteAte): void;

    /** Esta pessoa, ou quem ela substitui hoje, decide pedidos deste nível? */
    public function podeDecidir(User $u, string $nivel): bool;

    /** Aprova ou recusa; recusa com mensagem quando a pessoa não tem o nível ou o pedido já foi decidido. */
    public function decidir(int $businessId, int $pedidoId, User $quem, bool $aprovar, ?string $motivo = null): void;
}
