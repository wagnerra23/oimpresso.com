<?php

declare(strict_types=1);

namespace Modules\Fisio\Contracts;

use Modules\Fisio\Entities\Patient;

/**
 * Cartão que OUTRO módulo da linha de cuidado põe no portal do paciente (ADR 0461 D5 · US-TO-004).
 *
 * O portal (`/fisio/p/{token}`) é o app do paciente da linha de cuidado. Um módulo de profissão que
 * precisa de uma tela do paciente (o diário de pacing da terapia ocupacional, por exemplo) registra
 * uma implementação na lista `fisio.portal_extensoes` pelo próprio ServiceProvider; o Fisio só mostra
 * o cartão e não sabe nada do dado do outro módulo. A tela do outro módulo usa os mesmos portões do
 * portal (token, PIN e consentimento de teleatendimento), lidos pelos serviços do Fisio.
 */
interface CartaoDoPortal
{
    /**
     * Cartão para este paciente, ou null quando não se aplica (pacote desligado, paciente fora do cuidado).
     *
     * @return array{chave: string, titulo: string, descricao: string, href: string, alerta: bool}|null
     */
    public function cartao(Patient $paciente, string $token): ?array;
}