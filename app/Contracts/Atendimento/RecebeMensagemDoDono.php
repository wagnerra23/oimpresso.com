<?php

declare(strict_types=1);

namespace App\Contracts\Atendimento;

/**
 * O dono da empresa escreveu, do celular dele, para o número de WhatsApp da empresa (o mesmo que
 * manda os avisos do motor). Quem chama já conferiu que o número é o reservado para o dono nesta
 * empresa; nenhuma outra mensagem chega aqui.
 *
 * O texto vai junto (`$texto`, vazio quando não é texto). Quem implementa decide o que fazer com
 * ele: na Forja, o código curto de um cartão aprova ou desfaz aquele cartão (uma vez, por pouco
 * tempo, cobrança e pagamento só pelo link), "resumo" devolve o resumo do dia, uma pergunta vai
 * para a conversa com o motor e o resto devolve um link novo. A resposta volta só para o dono.
 * Sem implementação registrada, o Whatsapp não faz nada.
 *
 * `$mensagemId` identifica a mensagem recebida (id do provedor, senão o id local): a mesma mensagem
 * entregue duas vezes não pode gerar duas respostas. Vazio quando quem chama não tem id.
 *
 * Multi-tenant Tier 0 (ADR 0093): `business_id` e o dono vêm do número reservado na empresa.
 */
interface RecebeMensagemDoDono
{
    public function mensagemDoDono(int $businessId, int $userId, string $texto = '', string $mensagemId = ''): void;
}
