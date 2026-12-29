<?php

declare(strict_types=1);

namespace Modules\Restaurante\Services\Jana;

use App\Contracts\Jana\ModuloConectado;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Modules\Restaurante\Services\RestauranteAcesso;

/**
 * O Restaurante conectado à Jana (ADR 0501). O módulo ainda não tem ajustes próprios: as chaves
 * de cozinha, mesas e reservas são de "Recursos do negócio" (núcleo). Lista vazia, como o
 * RUNBOOK-conectar-modulo prevê para módulo sem configuração.
 */
final class RestauranteNaJana implements ModuloConectado
{
    public function __construct(private readonly RestauranteAcesso $acesso) {}

    public function modulo(): string
    {
        return 'Restaurante';
    }

    public function nome(): string
    {
        return 'Restaurante';
    }

    public function podeConfigurar(Authorizable $usuario, int $businessId): bool
    {
        return $this->acesso->pacoteAtivo($businessId)
            && ($usuario->can(RestauranteAcesso::PERMISSAO) || $usuario->can('superadmin'));
    }

    public function ajustes(int $businessId): array
    {
        return [];
    }

    public function salvar(int $businessId, string $chave, bool|int|string $valor): void
    {
        throw new \InvalidArgumentException("O Restaurante não tem o ajuste {$chave}.");
    }

    public function telaCompleta(): ?string
    {
        return null;
    }
}
