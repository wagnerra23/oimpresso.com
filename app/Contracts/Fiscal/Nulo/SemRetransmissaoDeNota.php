<?php

declare(strict_types=1);

namespace App\Contracts\Fiscal\Nulo;

use App\Contracts\Fiscal\RetransmissaoDeNota;

/** Padrão quando o NfeBrasil não está carregado: nada se retransmite. */
final class SemRetransmissaoDeNota implements RetransmissaoDeNota
{
    public function retransmitir(int $businessId, int $emissaoId): array
    {
        return ['retransmitida' => false, 'status' => null, 'numero' => null, 'cstat' => null, 'motivo' => 'O módulo de nota fiscal não está ligado nesta instalação.'];
    }
}
