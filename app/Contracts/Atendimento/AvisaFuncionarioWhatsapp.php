<?php

declare(strict_types=1);

namespace App\Contracts\Atendimento;

/**
 * Mensagem por WhatsApp a um FUNCIONÁRIO da empresa (um usuário do negócio), no celular do cadastro
 * dele, visto de fora do Modules/Whatsapp. Não é para cliente final (para cliente há
 * `AvisaClienteWhatsapp` e as travas do motor) nem para o dono (`AvisaUsuarioWhatsapp`, que manda
 * só a `business.owner_id`).
 *
 * Primeiro consumidor: o rascunho para qualquer pessoa do motor da Forja (US-FORJA-014, onda B):
 * "avisa o João da produção que a OS 123 atrasou" vira um cartão; o dono vê o texto exato, edita se
 * quiser e aprova; só depois o motor chama este contrato, com o texto aprovado.
 *
 * O padrão é `Nulo\SoRegistraAvisoAoFuncionario` (só escreve no log, `motivo = so_log`), ligado com
 * `bindIf` no AppServiceProvider. O Modules/Whatsapp liga o canal de verdade no próprio provider.
 *
 * Multi-tenant Tier 0 (ADR 0093): `business_id` é argumento explícito; o usuário tem de ser da
 * mesma empresa e o número vem do cadastro dele (quem implementa confere os dois).
 */
interface AvisaFuncionarioWhatsapp
{
    /**
     * Enfileira a mensagem. Não manda na hora: `enviado` = aceito para envio.
     *
     * @return array{enviado: bool, motivo: ?string, mensagem_id?: int}  `motivo` quando não saiu (ex.: `so_log`,
     *   `sem_canal`, `usuario_de_outra_empresa`, `sem_celular`).
     *   `mensagem_id` = a mensagem na fila; o desfecho chega em {@see \App\Events\MensagemDoSistemaResolvida}.
     */
    public function avisarFuncionario(int $businessId, int $userId, string $texto): array;
}
