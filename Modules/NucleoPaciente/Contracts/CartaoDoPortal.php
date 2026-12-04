<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Contracts;

use Modules\NucleoPaciente\Entities\Paciente;

/**
 * Cartão que um módulo de profissão põe no app do paciente (ADR 0485 D4 · ADR 0461 D5).
 *
 * O app do paciente é do NucleoPaciente, que é o dono do paciente. Cada módulo que precisa de uma tela
 * do paciente (o diário de pacing da terapia ocupacional, por exemplo) registra uma implementação na lista
 * `nucleopaciente.portal_extensoes` pelo próprio ServiceProvider. O núcleo só mostra o cartão e não sabe
 * nada do dado do outro módulo. A tela do outro módulo usa os mesmos portões do app (link, PIN e os
 * consentimentos), lidos por `Modules\NucleoPaciente\Services\Portal\*`.
 */
interface CartaoDoPortal
{
    /**
     * Cartão para este paciente, ou null quando não se aplica (pacote desligado, paciente fora do cuidado).
     *
     * @return array{chave: string, titulo: string, descricao: string, href: string, alerta: bool}|null
     */
    public function cartao(Paciente $paciente, string $token): ?array;
}
