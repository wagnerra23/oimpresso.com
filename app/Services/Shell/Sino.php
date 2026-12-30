<?php

declare(strict_types=1);

namespace App\Services\Shell;

use App\User;
use App\Utils\Util;

/**
 * Sino do layout (UC-SHELL-27 a UC-SHELL-29): as notificações do Laravel da própria pessoa.
 *
 * A tabela `notifications` não tem empresa; o dono é o usuário (`notifiable_id`). Tudo aqui parte do
 * usuário recebido, nunca de um id vindo do pedido. Texto e link vêm do mesmo tradutor do sino antigo
 * (`Util::parseNotifications`), para os dois mostrarem o mesmo aviso.
 */
final class Sino
{
    public function __construct(private readonly Util $util) {}

    public function naoLidas(User $pessoa): int
    {
        return $pessoa->unreadNotifications()->count();
    }

    /** @return list<array{id: string, texto: string, url: string, lida: bool, quando: string}> */
    public function itens(User $pessoa, int $limite = 20): array
    {
        $itens = [];
        foreach ($pessoa->notifications()->orderByDesc('created_at')->limit($limite)->get() as $notificacao) {
            $traduzida = $this->util->parseNotifications([$notificacao])[0] ?? null;
            $texto = trim(html_entity_decode(strip_tags((string) ($traduzida['msg'] ?? '')), ENT_QUOTES | ENT_HTML5));
            if ($texto === '') {
                continue; // tipo que nenhum módulo sabe traduzir: fica fora da lista
            }
            $itens[] = [
                'id' => (string) $notificacao->id,
                'texto' => $texto,
                'url' => (string) ($traduzida['link'] ?? ''),
                'lida' => $notificacao->read_at !== null,
                'quando' => (string) ($traduzida['created_at'] ?? ''),
            ];
        }

        return $itens;
    }

    /** Marca como lidas as notificações da pessoa; devolve quantas mudaram. */
    public function lerTudo(User $pessoa): int
    {
        return $pessoa->unreadNotifications()->update(['read_at' => now()]);
    }
}
