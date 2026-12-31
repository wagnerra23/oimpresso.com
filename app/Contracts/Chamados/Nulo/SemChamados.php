<?php

declare(strict_types=1);

namespace App\Contracts\Chamados\Nulo;

use App\Contracts\Chamados\ChamadoDoAtendimento;
use RuntimeException;

final class SemChamados implements ChamadoDoAtendimento
{
    public function abrir(int $businessId, string $texto, array $dados = []): array
    {
        throw new RuntimeException('O módulo de chamados não está ligado nesta empresa.');
    }

    public function situacao(int $businessId, int $chamadoId): ?array
    {
        return null;
    }

    public function responder(int $businessId, int $chamadoId, string $texto): bool
    {
        return false;
    }

    public function esquecerPessoa(int $businessId, array $chamados): void {}
}
