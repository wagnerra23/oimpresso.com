<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\User;
use Illuminate\Support\Str;

/** Senha que qualquer um tenta primeiro. Vale só para senha nova. */
final class SenhaFraca
{
    private const COMUNS = ['password', 'password1', 'passw0rd', 'senha123', 'senha1234', 'senha12345', 'minhasenha', 'mudar123', 'mudar1234', 'trocar123',
        'admin123', 'admin1234', 'administrador', 'brasil123', 'brasil2026', 'qwertyui', 'qwerty123', 'qwertyuiop', 'asdfghjk', 'asdfghjkl', 'abcd1234',
        'abc12345', 'a1b2c3d4', '1q2w3e4r', '1qaz2wsx', 'teste123', 'teste1234', 'oimpresso', 'oimpresso1', 'oimpresso123', 'flamengo', 'corinthians',
        'palmeiras', 'iloveyou', 'internet', 'computador'];

    public static function motivo(string $senha, ?User $pessoa): ?string
    {
        $s = Str::lower($senha);
        // Sequência ou repetição: 12345678, 87654321, abcdefgh, aaaaaaaa, 12121212.
        $passos = array_map(fn (int $i) => ord($s[$i]) - ord($s[$i - 1]), strlen($s) > 1 ? range(1, strlen($s) - 1) : []);
        if (str_contains('123456789012345678901234567890', $s) || in_array($s, self::COMUNS, true) || (count(array_unique($passos)) === 1 && abs($passos[0]) <= 1)
            || preg_match('/^(.{1,3})\1+$/', $s) === 1) {
            return 'Esta senha é fácil de adivinhar. Escolha outra.';
        }

        foreach ($pessoa ? [$pessoa->username, $pessoa->email, Str::before((string) $pessoa->email, '@')] : [] as $dela) {
            if ($dela !== null && $dela !== '' && $s === Str::lower((string) $dela)) {
                return 'A senha não pode ser igual ao seu usuário ou e-mail.';
            }
        }

        return null;
    }
}
