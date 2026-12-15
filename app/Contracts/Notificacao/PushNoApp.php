<?php

declare(strict_types=1);

namespace App\Contracts\Notificacao;

/**
 * Notificação push no celular, pelo app das lojas, a um USUÁRIO da empresa (visto de fora de quem guarda os
 * aparelhos). Hoje quem implementa é o módulo Ponto, dono da tabela de aparelhos e do cliente FCM (ADR 0423);
 * sem ele vale o padrão `Nulo\SemPushNoApp`, que não tem aparelho e não manda nada.
 *
 * Primeiro consumidor além do lembrete de ponto: a Jana avisando o dono quando nasce uma decisão e o resumo
 * da manhã (pedido [W] 2026-12-15, "Sim, notificação").
 *
 * Multi-tenant Tier 0 (ADR 0093): `business_id` e `user_id` são argumentos explícitos e vêm do usuário
 * autenticado ou do chamador do agendador (sem sessão); quem implementa filtra pelos dois.
 */
interface PushNoApp
{
    /** Guarda (ou reativa) o aparelho do usuário. O token é do aparelho: um aparelho tem um dono por vez. */
    public function registrar(int $businessId, int $userId, string $token, string $plataforma): void;

    /** Opt-out: desativa só o aparelho deste usuário nesta empresa. Devolve quantos mudaram. */
    public function desativar(int $businessId, int $userId, string $token): int;

    /** O usuário tem ao menos um aparelho ativo nesta empresa. */
    public function temAparelho(int $businessId, int $userId): bool;

    /**
     * Manda a notificação aos aparelhos ativos do usuário. `$dados` vai em `data` (só strings): o app usa
     * `url` para saber que tela abrir ao toque. Texto sem dado sensível: aparece na tela bloqueada.
     *
     * @param  array<string, string>  $dados
     * @return array{enviados: int, motivo: ?string}  `motivo` quando nada saiu (`sem_aparelho`, `sem_fcm`, `erro`).
     */
    public function enviar(int $businessId, int $userId, string $titulo, string $corpo, array $dados = []): array;
}
