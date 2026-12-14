<?php

declare(strict_types=1);

namespace App\Contracts\Atendimento;

/**
 * Situação do canal de WhatsApp para avisar um USUÁRIO INTERNO (o dono da empresa), vista de fora
 * do Modules/Whatsapp. Par do {@see AvisaUsuarioWhatsapp}: a tela do motor pergunta aqui se o aviso
 * pode sair, sem mandar nada, para mostrar ao dono o que falta (ex.: "o celular do dono precisa ser
 * diferente do número do canal").
 *
 * `reservar()` também separa o número do dono dos números de cliente na empresa: a conversa dele
 * some da caixa de entrada do atendimento e o robô de menu não responde a ele como se fosse cliente.
 * Quem implementa é o módulo que manda a mensagem; o padrão (`Nulo\SemCanalDoUsuario`) diz que não
 * há canal.
 *
 * Multi-tenant Tier 0 (ADR 0093): `business_id` é argumento explícito; o usuário tem de ser o dono
 * cadastrado na empresa (`business.owner_id`).
 *
 * `motivo` quando não está pronto: `so_log` (nenhum módulo manda), `nao_e_o_dono`, `sem_celular`,
 * `sem_canal`, `mesmo_numero_do_canal`, `celular_invalido` (só em `confirmarCelular`).
 *
 * O dono nunca preenche formulário para o aviso sair: `celularSugerido()` acha o celular que o sistema
 * já conhece dele e a tela só pede um Confirmar, que chama `confirmarCelular()`.
 */
interface CanalDoUsuarioWhatsapp
{
    /**
     * Só lê: o aviso ao usuário sairia agora?
     *
     * @return array{pronto: bool, motivo: ?string}
     */
    public function situacao(int $businessId, int $userId): array;

    /**
     * Igual a {@see situacao()}, e com o canal pronto marca o celular do usuário como número interno
     * da empresa (fora da caixa de entrada e do robô). Idempotente.
     *
     * @return array{pronto: bool, motivo: ?string}
     */
    public function reservar(int $businessId, int $userId): array;

    /**
     * Só lê: o celular que o sistema já conhece do usuário e que serviria para o aviso, para a tela
     * mostrar pronto e o dono só confirmar. Null quando não é o dono ou nada serve.
     */
    public function celularSugerido(int $businessId, int $userId): ?string;

    /**
     * O dono confirmou o celular na tela: guarda no cadastro dele quando ainda não há celular que
     * sirva (nunca troca um que já funciona) e reserva como em {@see reservar()}.
     *
     * @return array{pronto: bool, motivo: ?string}
     */
    public function confirmarCelular(int $businessId, int $userId, string $celular): array;
}
