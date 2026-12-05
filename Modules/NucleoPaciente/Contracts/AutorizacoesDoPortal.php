<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Contracts;

use Modules\NucleoPaciente\Entities\Paciente;

/**
 * Autorizações de outro dono que aparecem na tela de autorizações do app do paciente (ADR 0488 D4 ·
 * US-NP-018 passo d). A associação, por exemplo, tem as dela (WhatsApp, saúde à associação…), guardadas
 * no módulo dela; aqui o núcleo só mostra cada uma separada, com liga e desliga, e pede ao dono que grave.
 *
 * Registro: classes na lista `nucleopaciente.portal_autorizacoes`, cada módulo pelo próprio ServiceProvider.
 * O núcleo não lê a tabela do outro módulo (SCOPE `not_contains`).
 */
interface AutorizacoesDoPortal
{
    /** Chave curta e estável da origem (vai na rota): `associacao`. */
    public function origem(): string;

    /**
     * As autorizações deste paciente nesta origem, ou lista vazia quando não se aplica (não é associada,
     * pacote desligado). `mudavel` falso = só aparece (ex.: a filiação, que só a associação encerra).
     *
     * @return list<array{finalidade: string, titulo: string, detalhe: string, ativo: bool, mudavel: bool, origem_nome: string}>
     */
    public function autorizacoes(Paciente $paciente): array;

    /** Liga ou desliga. false quando a finalidade não existe para este paciente ou não é mudável aqui. */
    public function mudar(Paciente $paciente, string $finalidade, bool $ligar): bool;
}
