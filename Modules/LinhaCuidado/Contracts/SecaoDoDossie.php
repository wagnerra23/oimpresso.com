<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Seção que outro módulo põe no Dossiê do paciente (ADR 0485 D2 · ADR 0471).
 *
 * O dossiê é do LinhaCuidado; quem tem um dado do paciente (hoje, os pedidos e prazos do Direitos)
 * implementa este contrato e se registra em `linhacuidado.dossie_secoes` pelo próprio
 * ServiceProvider. O LinhaCuidado nunca importa o módulo da seção: sem a implementação registrada,
 * a seção simplesmente não existe.
 *
 * A implementação aplica a própria regra de acesso (pacote + permissão) e o escopo de empresa
 * (ADR 0093). Nada de outra empresa pode voltar daqui.
 */
interface SecaoDoDossie
{
    /** Chave da seção no dossiê (ex.: `direitos`). */
    public function chave(): string;

    /** A seção está liberada para este usuário nesta empresa (pacote e permissão do dono)? */
    public function liberada(Authenticatable $user, int $businessId): bool;

    /**
     * Itens da seção para o paciente, no alcance do usuário. Só é chamado com a seção liberada.
     *
     * `planos`: ids dos planos do paciente no alcance do usuário (vazio = nenhum).
     * `itens`: cada item traz `id`, `tipo`, `orgao`, `situacao`, `situacao_rotulo`, `pericia_em`,
     * `prazo_recurso_ate`, `plano_id` e `url`.
     *
     * @return array{planos: list<int>, itens: list<array<string, mixed>>}
     */
    public function doPaciente(int $pacienteId, Authenticatable $user, int $businessId): array;
}
