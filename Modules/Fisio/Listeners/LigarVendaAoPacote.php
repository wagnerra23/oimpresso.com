<?php

declare(strict_types=1);

namespace Modules\Fisio\Listeners;

use App\Events\SellCreatedOrModified;
use Modules\Fisio\Services\Pacotes\VendaDoPacote;

/**
 * Venda do núcleo criada ou alterada → se veio do "Renovar pacote" e está finalizada, liga ao
 * pacote e soma as sessões (US-FISIO-022). Nunca propaga erro: falha aqui não pode travar a
 * venda. Vai para `report()`.
 */
final class LigarVendaAoPacote
{
    public function __construct(private readonly VendaDoPacote $vendaDoPacote) {}

    public function handle(SellCreatedOrModified $event): void
    {
        try {
            $this->vendaDoPacote->aoFinalizar($event->transaction);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}