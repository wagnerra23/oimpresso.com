<?php

declare(strict_types=1);

namespace App\Contracts\Motor;

/**
 * Contrato do núcleo para a Jana perguntar ao motor de decisão da Forja (UC-MOTOR-179).
 *
 * O dono conversa com a Jana; quando a pergunta é sobre o motor (cartões para decidir, cobranças,
 * o resumo, "o que precisa de mim"), a Jana repassa a pergunta para cá e devolve a resposta do
 * motor. A resposta é a da REGRA do motor (`ConversaComDono::responder`), com os números da própria
 * empresa e conferidos: ela é a fonte da verdade, a Jana só repassa e mostra os links dos cartões.
 *
 * O que este contrato garante:
 *  - SÓ LEITURA: nunca cria proposta de cobrança nem regra do dono, nunca muda o degrau de
 *    confiança de um tipo de tarefa, nunca aprova, recusa, parqueia
 *    ou envia nada, e não grava a troca. Pedido que criaria algo ("cobra o João", "não cobrar o
 *    João") volta com uma frase pedindo para o dono fazer isso em "Pergunte ao motor", na tela do
 *    motor, com o link. Aprovar é só no cartão do motor, onde o dono vê a mensagem exata.
 *  - SÓ O DONO: quem não é dono da empresa recebe uma frase de recusa (`atendida` = false).
 *  - Tier 0 (ADR 0093): `businessId` e `userId` vêm do chamador (a conversa autenticada), nunca
 *    do texto da pergunta nem do LLM.
 *
 * O núcleo (app/) depende deste contrato; a Forja o implementa e registra no próprio
 * ServiceProvider. Sem a Forja, vale {@see Nulo\SemConversaDoMotor}: ninguém tem o motor.
 *
 * @phpstan-type AcaoDoMotor array{rotulo: string, url: string}
 * @phpstan-type RespostaDoMotor array{resposta: string, acoes: list<AcaoDoMotor>, atendida: bool}
 */
interface ConversaDoMotor
{
    /**
     * Intenções da conversa do motor que CRIAM ou MUDAM algo: proposta de cobrança, regra "não
     * cobrar" e o degrau de confiança de um tipo de tarefa ("faz e me avisa", onda B). Fora da Jana.
     */
    public const INTENCOES_QUE_CRIAM = ['cobrar', 'nao_cobrar', 'degrau'];

    /**
     * O usuário pode perguntar ao motor desta empresa? Hoje: só o dono (papel `Admin#<empresa>`,
     * ativo e com login liberado). Quem chama usa isto para nem oferecer a pergunta a quem não pode.
     */
    public function disponivelPara(int $businessId, int $userId): bool;

    /**
     * Pergunta ao motor, só leitura. `resposta` é o texto para o dono; `acoes` são links absolutos
     * para telas do motor (o cartão citado, a conferência), nunca uma ação que aprove ou envie;
     * `atendida` = false quando a pergunta não foi respondida pelo motor (não é o dono, pedido que
     * cria algo, pergunta inválida, limite por hora ou motor indisponível) e `resposta` diz por quê.
     *
     * @return RespostaDoMotor
     */
    public function perguntar(int $businessId, int $userId, string $pergunta): array;
}
