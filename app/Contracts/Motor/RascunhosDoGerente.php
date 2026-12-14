<?php

declare(strict_types=1);

namespace App\Contracts\Motor;

/**
 * Contrato do núcleo para a tela DONA ler os rascunhos que o gerente (o motor de decisão da Forja)
 * deixou para ela depois da aprovação do dono (US-FORJA-014, onda D · UC-MOTOR-320 a 329):
 * - `orcamento`: proposta de preço novo do orçamento com margem abaixo da mínima;
 * - `variacao`: proposta de preço novo do produto vendido abaixo do custo;
 * - `vendas_mes`: lista de clientes para o vendedor ligar quando o mês está abaixo do esperado.
 *
 * O que este contrato garante:
 *  - SÓ LEITURA: nunca aplica, muda nem apaga rascunho. É PROPOSTA: quem muda o preço é o usuário,
 *    na própria tela (orçamento, cadastro do produto); o motor nunca grava por cima.
 *  - SÓ A PRÓPRIA EMPRESA: `businessId` vem do chamador (a sessão autenticada), nunca do pedido, e
 *    entra em toda consulta (Tier 0, ADR 0093).
 *  - Só os rascunhos abertos (`status` = aberto), do mais novo para o mais antigo.
 *
 * O núcleo (app/) depende deste contrato; a Forja o implementa e registra no próprio
 * ServiceProvider. Sem a Forja, vale {@see Nulo\SemRascunhosDoGerente}: nenhum rascunho.
 *
 * @phpstan-type RascunhoDoGerente array{
 *     id: int,
 *     tarefa_id: int,
 *     acao: string,
 *     alvo_tipo: string,
 *     alvo_id: int|null,
 *     texto: string,
 *     dados: array<string, mixed>,
 *     criado_em: string
 * }
 */
interface RascunhosDoGerente
{
    /** Alvos aceitos: orçamento da Comunicação Visual, variação do produto e vendas do mês. */
    public const ALVOS = ['orcamento', 'variacao', 'vendas_mes'];

    /**
     * Os rascunhos abertos do gerente para o alvo (`alvoId` null = todos daquele tipo). `texto` é o
     * rascunho exato que o dono aprovou no cartão; `dados` traz os números (por exemplo
     * `subtotal_proposto` do orçamento ou `preco_proposto` da variação). Lista vazia quando não há
     * rascunho, quando o alvo é desconhecido ou quando o motor não está instalado.
     *
     * @param  'orcamento'|'variacao'|'vendas_mes'|string  $alvoTipo
     * @return list<RascunhoDoGerente>
     */
    public function abertos(int $businessId, string $alvoTipo, ?int $alvoId = null): array;
}
