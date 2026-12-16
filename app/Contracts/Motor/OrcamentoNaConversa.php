<?php

declare(strict_types=1);

namespace App\Contracts\Motor;

/**
 * Orçamento pela conversa (RUNBOOK-tela-unica, etapa 7): o dono fala no chat da Jana
 * ("orçamento pro João Silva: 2 banners de lona 3x1,5m com ilhós") e o sistema monta o orçamento de
 * gráfica com o cálculo JÁ existente da Comunicação Visual. A Jana só repassa o que o dono disse.
 *
 * O que este contrato garante:
 *  - O VALOR sai do OrcamentoCalculator da Comunicação Visual, com o preço do cadastro da empresa;
 *    nunca da IA (regra mestre de valor). A IA só passa nomes, medidas e quantidades.
 *  - NADA É GRAVADO aqui: o pedido vira um CARTÃO do motor (`cartoes`), com o resumo (cliente,
 *    itens, medidas, m² e valor). O orçamento só é gravado depois do "Sim" do dono no cartão, e é
 *    gravado exatamente o que o cartão mostrou (o hash do que ele viu confere de novo).
 *  - NADA SAI DA EMPRESA: não manda mensagem, link nem e-mail ao cliente. O orçamento nasce em
 *    rascunho, sem aceite.
 *  - Com a calculadora ao lado da conversa ligada (UC-JUNICA-39), no lugar do cartão vem `abrir`: o rascunho
 *    que abre a calculadora preenchida. O valor é o da calculadora e o orçamento só é gravado no Salvar dela.
 *  - Ambiguidade (cliente com homônimos, material que não existe, medida faltando) volta como
 *    pergunta, sem cartão.
 *  - SÓ O DONO (papel `Admin#<empresa>`), só com a chave {@see CHAVE} ligada para a empresa e só com o
 *    pacote da Comunicação Visual ativo.
 *  - Tier 0 (ADR 0093): `businessId` e `userId` vêm da conversa autenticada, nunca do texto nem do LLM.
 *
 * O núcleo (app/) depende deste contrato; a Forja o implementa (o cartão é do motor) e registra no
 * próprio ServiceProvider. Sem a Forja vale {@see Nulo\SemOrcamentoNaConversa}.
 *
 * @phpstan-type ItemFalado array{material?: string, largura_m?: mixed, altura_m?: mixed, area_m2?: mixed, quantidade?: mixed, acabamentos?: list<string>, descricao?: string}
 * @phpstan-type PedidoDeOrcamento array{cliente?: string, itens?: list<ItemFalado>}
 * @phpstan-type RespostaDoOrcamento array{resposta: string, atendida: bool, cartoes: list<int>, abrir?: array{tipo: string, id: int}}
 */
interface OrcamentoNaConversa
{
    /**
     * Chave por empresa no GrowthBook (FeatureFlagService), desligada por padrão. Sem ela a Jana nem
     * oferece a ferramenta e o pedido não monta cartão. Fora dos `fallbackDefaults` de propósito.
     */
    public const CHAVE = 'useJanaOrcamentoPelaConversa';

    /** O usuário pode pedir orçamento pela conversa nesta empresa? (dono + chave ligada) */
    public function disponivelPara(int $businessId, int $userId): bool;

    /**
     * Monta o cartão do orçamento pedido na conversa, ou responde por que não montou.
     *
     * @param  PedidoDeOrcamento  $pedido
     * @return RespostaDoOrcamento
     */
    public function montar(int $businessId, int $userId, array $pedido): array;
}
