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
     * Opcionais (ADR 0488 D2, protótipo aprovado em 2026-12-04): `origem` diz de quem vem o cartão (a clínica,
     * a associação) e aparece em cima; `itens` são linhas curtas dentro do cartão (rótulo, valor e tom `pos`
     * ou `neg`, e `href` opcional da linha). `href` null deixa o cartão sem link.
     *
     * Opcionais do Hoje (US-ASSOC-039/047): `pendencias` são avisos curtos que o app mostra ABAIXO do diário,
     * nunca no lugar dele (mensalidade em aberto, documento faltando); `barra` são os destinos da barra
     * inferior que este dono oferece (href null = "em breve"); `conta` verdadeiro põe o cartão na "Minha conta".
     *
     * @return array{chave: string, titulo: string, descricao: string, href: string|null, alerta: bool, origem?: string, itens?: list<array{rotulo: string, valor: string|null, tom: string|null, href?: string|null}>, pendencias?: list<array{texto: string, href: string|null}>, barra?: list<array{chave: string, rotulo: string, href: string|null}>, conta?: bool}|null
     */
    public function cartao(Paciente $paciente, string $token): ?array;
}
