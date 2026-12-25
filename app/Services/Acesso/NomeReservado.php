<?php

declare(strict_types=1);

namespace App\Services\Acesso;

/** Nomes de usuário da equipe da plataforma (`constants.administrator_usernames`): nenhuma empresa cria. */
final class NomeReservado
{
    public static function e(mixed $usuario): bool
    {
        $nome = mb_strtolower(trim((string) $usuario));

        return $nome !== '' && in_array($nome, array_filter(array_map(
            fn (string $n) => mb_strtolower(trim($n)),
            explode(',', (string) config('constants.administrator_usernames')),
        )), true);
    }

    public static function recusa(): string
    {
        return 'Este usuário de acesso já está em uso. Escolha outro.';
    }
}
