<?php

declare(strict_types=1);

namespace App\Contracts\Motor;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Contrato do núcleo para outra tela mostrar os cartões do gerente (o motor de decisão da Forja)
 * sobre UM trabalho: a venda ou orçamento, a OS do PCP que nasceu dela, o orçamento ou a OS da gráfica
 * (US-SELL-083 · UC-MOTOR-280..283 · UC-MOTOR-300..310). Origem: frente E do núcleo da gráfica; na Venda V3 o trabalho é a venda.
 *
 * O vendedor abre o orçamento na gaveta da venda e já vê "o gerente propõe lembrar o cliente"; o
 * dono abre a venda e vê "o gerente propõe avisar o atraso da OS".
 *
 * Decidir ali mesmo (onda D, UC-MOTOR-300..310): a tela do trabalho lista os cartões por este contrato
 * e, com os ids, pede ao motor o cartão completo com a mensagem exata e o hash
 * (`GET /forja/motor/cartoes-do-trabalho?ids[]=`, só o dono). A decisão vai pelo mesmo
 * `POST /forja/motor/{id}/decidir` da tela do motor, com o mesmo recibo. Este contrato continua só
 * listando: quem decide é o motor.
 *
 * O que este contrato garante:
 *  - SÓ LEITURA: nunca aprova, recusa, parqueia, cria nem muda cartão.
 *  - SÓ QUEM VÊ O MOTOR: a mesma regra da tela do motor (dono da empresa, `Admin#<empresa>`, ou
 *    superadmin). Para os outros, lista vazia: a tela do trabalho simplesmente não mostra nada.
 *  - SÓ A PRÓPRIA EMPRESA: `businessId` vem do chamador (a sessão autenticada), nunca do pedido,
 *    e entra em toda consulta (Tier 0, ADR 0093).
 *  - Grupo de controle nunca aparece (estragaria a medição do motor, ADR 0496).
 *
 * O núcleo (app/) depende deste contrato; a Forja o implementa e registra no próprio
 * ServiceProvider. Sem a Forja, vale {@see Nulo\SemCartoesDoTrabalho}: nenhum cartão.
 *
 * @phpstan-type CartaoDoTrabalho array{
 *     id: int,
 *     origem: string,
 *     ref_id: int,
 *     titulo: string,
 *     motivo: ?string,
 *     proposta: string,
 *     estado: string,
 *     estado_rotulo: string,
 *     url: string
 * }
 */
interface CartoesDoTrabalho
{
    /**
     * Origens aceitas: a venda ou orçamento (`transactions`; o motor grava `orcamento_venda:<id>`),
     * a OS do PCP (`pcp_ordens`; o motor grava `op:<id>`), o orçamento da gráfica
     * (`comvis_orcamentos`; o motor grava `orcamento:<id>`) e a OS da gráfica (`comvis_os`; o motor
     * grava `os:<id>`). Cada tabela tem a sua sequência de ids: a origem é que diz de qual se fala.
     *
     * Compras e estoque (onda E parte 3): o pedido de compra (`transactions` tipo `purchase_order`; o
     * motor grava `pedido_compra:<id>`, cartão "cobrar o fornecedor do atraso") e o estoque mínimo da
     * empresa (o motor grava a chave `empresa` com a ação `repor_estoque`). O estoque é um trabalho só
     * por empresa: na origem `estoque_minimo` o `id` é o próprio `businessId` (outro número, lista vazia).
     */
    public const ORIGENS = ['venda', 'op', 'orcamento_grafica', 'os_grafica', 'pedido_compra', 'estoque_minimo'];

    /** Estados de um cartão aberto: esperando a decisão do dono, ou aprovado e ainda por executar. */
    public const ESTADOS = ['proposta', 'aprovada'];

    /**
     * Os cartões abertos do gerente sobre o trabalho, do mais importante para o menos (propostas
     * primeiro). `titulo` é o do cartão no motor; `motivo` é a razão curta ("Atrasada há 3 dias");
     * `proposta` é o que o gerente propõe ("Avisar o cliente do atraso"); `url` é o caminho do
     * cartão na tela do motor, onde se aprova; `origem`/`ref_id` repetem o trabalho pedido. Lista
     * vazia quando não há cartão, quando o usuário não vê o motor, quando a origem é desconhecida
     * ou quando o motor não está instalado.
     *
     * @param  'venda'|'op'|'orcamento_grafica'|'os_grafica'|'pedido_compra'|'estoque_minimo'|string  $origem
     * @return list<CartaoDoTrabalho>
     */
    public function cartoes(int $businessId, Authenticatable $user, string $origem, int $id): array;
}
