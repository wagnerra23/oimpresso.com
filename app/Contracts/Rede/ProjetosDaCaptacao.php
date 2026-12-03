<?php

declare(strict_types=1);

namespace App\Contracts\Rede;

use Illuminate\Support\Collection;

/**
 * Projetos e emendas da Captação, vistos pela associação (D5 · ADR 0485).
 *
 * Quem guarda projeto e emenda é o Modules/Captacao (`captacao_projetos`, `captacao_emendas`). A
 * associação mostra os dela no painel, na ficha, nos relatórios e nas atividades, e pergunta por
 * este contrato em vez de ler a tabela da Captação. Assim a dependência entre os dois módulos fica
 * num sentido só: a Captação conhece a associação (Models do Associacoes), a associação só conhece
 * este contrato. O núcleo liga {@see Nulo\SemProjetosDaCaptacao} como padrão (`bindIf` no
 * AppServiceProvider) e a Captação troca pela real.
 *
 * Multi-tenant Tier 0 (ADR 0093): `businessId` é argumento explícito em todo método, e a
 * implementação só devolve linhas daquela empresa.
 *
 * As linhas saem cruas (objetos com as colunas pedidas), como a leitura direta devolvia: quem chama
 * continua fazendo os mesmos casts e filtros de antes.
 */
interface ProjetosDaCaptacao
{
    /**
     * Todos os projetos da empresa, com `id`, `titulo`, `proponente_nome`, `proponente_cnpj`,
     * `situacao`, `valor_solicitado` e `valor_aprovado`. Vazio sem a Captação.
     *
     * @return Collection<int, \stdClass>
     */
    public function projetos(int $businessId): Collection;

    /**
     * Todas as emendas da empresa, com `id`, `numero`, `ano`, `deputado_nome`, `beneficiaria_nome`,
     * `beneficiaria_cnpj`, `situacao` e `valor_indicado`. Vazio sem a Captação.
     *
     * @return Collection<int, \stdClass>
     */
    public function emendas(int $businessId): Collection;

    /**
     * Os projetos ainda em andamento (fora `encerrado` e `reprovado`), do mais recente para o mais
     * antigo pela última alteração, com `id`, `titulo` e `situacao`. Vazio sem a Captação.
     *
     * @return Collection<int, \stdClass>
     */
    public function emAndamento(int $businessId, int $limite): Collection;

    /** Quantos projetos a empresa tem; `null` quando a Captação não está instalada. */
    public function contar(int $businessId): ?int;

    /**
     * id => título dos projetos da empresa, em ordem de título, no máximo 200. Vazio sem a Captação.
     *
     * @return array<int, string>
     */
    public function titulos(int $businessId): array;
}
