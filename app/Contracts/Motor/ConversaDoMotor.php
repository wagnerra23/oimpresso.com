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
 *  - NUNCA DECIDE NEM ENVIA: não aprova, recusa, parqueia nem manda nada, não cria a regra de não
 *    cobrar e não grava a troca. Pedido desses ("não cobrar o João") volta com uma frase pedindo
 *    para o dono fazer isso em "Pergunte ao motor", na tela do motor, com o link. Aprovar é só no
 *    cartão, onde o dono vê a mensagem exata.
 *  - EXCEÇÃO, o degrau de confiança ({@see INTENCOES_DE_AUTONOMIA}, UC-JUNICA-78): "pode cobrar até
 *    500 sem me perguntar" ou "aprovo as cobranças em lote" mudam o quanto o motor faz sozinho, pela
 *    mesma regra da tela do motor (`DegrausDeConfianca::pelaConversa`), e a resposta diz o que passou
 *    a valer e como desfazer. Só o dono, só a empresa dele; o envio continua preso à chave de envio
 *    da empresa e aos limites (ADR 0497/0498).
 *  - MONTA O CARTÃO pedido pelo dono ({@see INTENCOES_QUE_MONTAM_CARTAO}): "cobra o João" e "avisa o
 *    João da produção que..." viram proposta à espera dele, e `cartoes` diz quais são, para a tela
 *    mostrar o cartão na conversa (RUNBOOK-tela-unica, etapa 3).
 *  - EXCEÇÃO, os pedidos ao gerente ({@see INTENCOES_DO_GERENTE}): lembrete ("me lembra sexta de
 *    ligar pro fornecedor"), rotina ("todo dia 5 me mostra quem está devendo"), vigia ("avisa se a
 *    lona baixar de 10 rolos") e tarefa do gerente ("cobra todos os vencidos acima de 30 dias") são
 *    criados pelo chat, porque nenhum deles sai da empresa: lembrete, rotina e vigia só avisam o
 *    próprio dono, e a tarefa de cobrança só MONTA cartões que o dono aprova no motor.
 *  - Também o trabalho longo ({@see INTENCOES_DE_TRABALHO_LONGO}): "levanta os clientes que pararam
 *    de comprar há 90 dias" vira tarefa do gerente que só LÊ dados da empresa e, se o dono pediu,
 *    monta cartões que ele aprova no motor.
 *  - SÓ O DONO: quem não é dono da empresa recebe uma frase de recusa (`atendida` = false).
 *  - Tier 0 (ADR 0093): `businessId` e `userId` vêm do chamador (a conversa autenticada), nunca
 *    do texto da pergunta nem do LLM.
 *
 * O núcleo (app/) depende deste contrato; a Forja o implementa e registra no próprio
 * ServiceProvider. Sem a Forja, vale {@see Nulo\SemConversaDoMotor}: ninguém tem o motor.
 *
 * @phpstan-type AcaoDoMotor array{rotulo: string, url: string}
 * @phpstan-type RespostaDoMotor array{resposta: string, acoes: list<AcaoDoMotor>, atendida: bool, cartoes?: list<int>, registros?: list<array{tipo: string, id: int}>}
 */
interface ConversaDoMotor
{
    /**
     * Intenções da conversa do motor que CRIAM ou MUDAM algo: proposta de cobrança, regra "não
     * cobrar", cartão de mensagem a fornecedor, funcionário ou parceiro (onda B) e o degrau de
     * confiança de um tipo de tarefa ("faz e me avisa", onda B). O MCP de leitura recusa todas; a
     * Jana recusa todas menos {@see INTENCOES_QUE_MONTAM_CARTAO}. Onda C: a memória do
     * dono ("lembra que", "esquece", "já falei com ele") também: a Jana LÊ a memória
     * ("o que você sabe de mim?") mas nunca escreve nela.
     */
    public const INTENCOES_QUE_CRIAM = ['cobrar', 'nao_cobrar', 'degrau', 'recado', 'memoria_lembrar', 'memoria_esquecer', 'ja_falei'];

    /**
     * As que a Jana atende na conversa: só montam um cartão, que espera o sim do dono. Nada sai.
     */
    public const INTENCOES_QUE_MONTAM_CARTAO = ['cobrar', 'recado'];

    /**
     * O degrau de confiança (UC-JUNICA-78), atendido pela Jana na conversa do dono: muda quanto o
     * motor faz sozinho num tipo de tarefa, com o limite de valor quando o dono diz ("até 500"). O
     * MCP de leitura continua recusando, porque está em {@see INTENCOES_QUE_CRIAM}.
     */
    public const INTENCOES_DE_AUTONOMIA = ['degrau'];

    /**
     * Intenções de pedido ao gerente (onda B), atendidas também pelo chat: lembrete, rotina, vigia e
     * tarefa do gerente. Não enviam nada a cliente; o que sair da empresa vira cartão de aprovação.
     */
    public const INTENCOES_DO_GERENTE = ['tarefa', 'lembrete', 'rotina', 'vigia'];

    /**
     * Trabalho longo do gerente (onda C, US-FORJA-017), atendido também pelo chat: um levantamento
     * com os dados da própria empresa que roda em segundo plano. Só lê; o que sugerir (cobrar,
     * reativar...) vira cartão de aprovação no motor.
     */
    public const INTENCOES_DE_TRABALHO_LONGO = ['trabalho_longo'];

    /**
     * O usuário pode perguntar ao motor desta empresa? Hoje: só o dono (papel `Admin#<empresa>`,
     * ativo e com login liberado). Quem chama usa isto para nem oferecer a pergunta a quem não pode.
     */
    public function disponivelPara(int $businessId, int $userId): bool;

    /**
     * A frase é um pedido ou uma pergunta de decisão? Então a resposta tem de ser a de agora, nunca
     * uma guardada: quem chama não pode reaproveitar resposta antiga (UC-JCHAT-18). Só olha o texto;
     * não lê dado nem cria nada.
     */
    public function precisaDeRespostaDeAgora(string $pergunta): bool;

    /**
     * Pergunta ou pedido ao motor. `resposta` é o texto para o dono; `acoes` são links absolutos
     * para telas do motor (o cartão citado, a conferência), nunca uma ação que aprove ou envie;
     * `atendida` = false quando a pergunta não foi respondida pelo motor (não é o dono, pedido que
     * cria regra, pergunta inválida, limite por hora ou motor indisponível) e `resposta` diz por quê.
     * `cartoes` traz os cartões que o pedido montou, ou que já esperavam o dono por esse pedido.
     * `registros` traz os registros de que a resposta fala (cliente, título, OS, venda, produto), para a
     * Jana oferecer "abrir ao lado"; quem abre confere empresa e permissão (UC-JUNICA-29).
     *
     * @return RespostaDoMotor
     */
    public function perguntar(int $businessId, int $userId, string $pergunta): array;
}
