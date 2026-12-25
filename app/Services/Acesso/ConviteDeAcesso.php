<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\User;
use Illuminate\Support\Facades\URL;

/**
 * Link para a pessoa criar a própria senha. Vence em sete dias e vale uma vez só: leva o resumo da
 * senha atual, que muda quando ela é trocada. O sistema não manda mensagem; quem administra envia.
 */
final class ConviteDeAcesso
{
    public const DIAS = 7;

    public function link(User $pessoa): string
    {
        return URL::temporarySignedRoute('acesso.convite', now()->addDays(self::DIAS), ['user' => $pessoa->id, 'v' => $this->marca($pessoa)]);
    }

    public function vale(User $pessoa, mixed $marca): bool
    {
        return is_string($marca) && hash_equals($this->marca($pessoa), $marca)
            && $pessoa->status === 'active' && (bool) $pessoa->allow_login;
    }

    private function marca(User $pessoa): string
    {
        return substr(hash_hmac('sha256', $pessoa->id.'|'.$pessoa->password, (string) config('app.key')), 0, 32);
    }
}
