<?php

declare(strict_types=1);

namespace App\Contracts\Producao;

/**
 * Contrato do núcleo para a gaveta da venda mostrar a produção da venda (US-SELL-083 · UC-SH-01..04):
 * as OS do PCP (`pcp_ordens`) que nasceram dela, a etapa de cada uma, a prova da arte, o material
 * já baixado e se "Entregue" está travado por OS por terminar.
 *
 * O que este contrato garante:
 *  - SÓ LEITURA: nada é gravado aqui. Gerar o link da prova continua no endpoint da Produção
 *    (`POST /producao/ordens/{id}/aprovacao-arte`), que a tela chama direto; o envio por WhatsApp
 *    segue a flag da Produção, desligada por padrão. Nunca sai nada ao cliente sozinho.
 *  - SÓ A PRÓPRIA EMPRESA: `businessId` vem do chamador (a sessão), nunca do pedido, e entra em
 *    toda consulta (Tier 0, ADR 0093). Venda de outra empresa não tem OS aqui.
 *
 * O núcleo (app/) depende deste contrato; a Produção o implementa e registra no próprio
 * ServiceProvider. Sem a Produção, vale {@see Nulo\SemProducaoDaVenda}: `disponivel` falso e
 * nenhuma OS, e a gaveta simplesmente não mostra o painel.
 *
 * @phpstan-type ArteDaOs array{
 *     estado: string,
 *     versao: ?int,
 *     expira_em: ?string,
 *     comentario: ?string,
 *     acao: ?string,
 *     programacao_id: ?int
 * }
 * @phpstan-type MaterialDaOs array{variation_id: int, nome: string, unidade: ?string, quantidade: string}
 * @phpstan-type OsDaVenda array{
 *     id: int,
 *     numero: string,
 *     produto: ?string,
 *     quantidade: string,
 *     situacao: ?string,
 *     situacao_nome: ?string,
 *     etapa_atual: ?string,
 *     etapas_total: int,
 *     etapas_feitas: int,
 *     prazo: ?string,
 *     arte: ArteDaOs,
 *     material: list<MaterialDaOs>
 * }
 * @phpstan-type PainelDaVenda array{
 *     disponivel: bool,
 *     ordens: list<OsDaVenda>,
 *     entregue: array{bloqueado: bool, total: int, prontas: int, motivo: ?string}
 * }
 */
interface ProducaoDaVenda
{
    /**
     * Estados da prova da arte de uma OS: sem pedido ainda, esperando o cliente, link vencido sem
     * resposta, cliente pediu ajuste, aprovada.
     */
    public const ESTADOS_DA_ARTE = ['sem_prova', 'aguardando', 'vencida', 'ajuste', 'aprovada'];

    /**
     * O que o botão "Gerar link da prova" faz em cada estado, sempre pelo endpoint da Produção:
     *  - `solicitar`: primeiro link (`POST /producao/ordens/{id}/aprovacao-arte`, com a etapa
     *    de aprovação pendente em `programacao_id` e o link do arquivo);
     *  - `reenviar`: link novo do mesmo arquivo (`.../aprovacao-arte/reenviar`; o anterior vence);
     *  - `nova_prova`: o cliente pediu ajuste, vai o arquivo novo (`.../aprovacao-arte/reenviar`).
     * Null: arte aprovada, OS encerrada ou roteiro sem etapa de aprovação pendente.
     */
    public const ACOES_DA_PROVA = ['solicitar', 'reenviar', 'nova_prova'];

    /**
     * Ids das OS da venda, na ordem em que nasceram. Lista vazia sem OS ou sem a Produção.
     *
     * @return list<int>
     */
    public function ordens(int $businessId, int $transactionId): array;

    /**
     * Quantas OS vivas a venda tem e quantas estão concluídas (a regra do `OsDaVenda::placar`:
     * cancelada não conta). Leve, sem montar o painel: é o que o "Pronto para faturar" precisa.
     *
     * @return array{total: int, prontas: int}
     */
    public function placar(int $businessId, int $transactionId): array;

    /**
     * O painel da produção da venda. `entregue.bloqueado` é a mesma guarda que barra a venda de
     * passar para Entregue (`OsDaVenda::guardar`): só vale no processo de venda de modelo, com OS
     * por terminar; `total`/`prontas` contam as OS vivas (cancelada não conta).
     *
     * @return PainelDaVenda
     */
    public function painel(int $businessId, int $transactionId): array;
}
