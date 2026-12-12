<?php

declare(strict_types=1);

namespace App\Contracts\Atendimento;

/**
 * Aviso por WhatsApp a um USUÁRIO INTERNO da empresa (o dono, por exemplo), no celular do cadastro
 * dele, visto de fora do Modules/Whatsapp. Não é para cliente final: para cliente há
 * `AvisaClienteWhatsapp` e as travas do motor.
 *
 * Primeiro consumidor: o aviso diário do motor da Forja ao dono ("você tem N cobranças para
 * aprovar hoje", com o link do celular). Hoje NENHUM módulo implementa este contrato: o padrão é
 * `Nulo\SoRegistraAvisoAoUsuario`, que só escreve no log. Quem ligar o canal de verdade implementa
 * aqui e faz o `bind` no próprio provider (o padrão entra com `bindIf`).
 *
 * `$texto` é o que vai para o celular. `$gravado` é o que pode ficar guardado na conversa, sem
 * nada sigiloso: o link do aviso do motor dá acesso às aprovações por 12 h, então não pode ficar
 * na caixa de entrada da empresa, onde o atendimento lê.
 *
 * Multi-tenant Tier 0 (ADR 0093): `business_id` é argumento explícito; o usuário tem de ser da
 * mesma empresa e o número vem do cadastro dele (quem implementa confere os dois).
 */
interface AvisaUsuarioWhatsapp
{
    /**
     * Enfileira o aviso. Não manda na hora: `enviado` = aceito para envio.
     *
     * @return array{enviado: bool, motivo: ?string}  `motivo` quando não saiu (ex.: `so_log`,
     *   `sem_canal`, `usuario_de_outra_empresa`, `sem_celular`).
     */
    public function avisarUsuario(int $businessId, int $userId, string $texto, string $gravado): array;
}
