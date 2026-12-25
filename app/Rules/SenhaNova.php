<?php

declare(strict_types=1);

namespace App\Rules;

use App\Services\Acesso\TrocaDeSenha;
use App\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A mesma regra de senha nova em todo cadastro: tamanho da empresa, fácil de adivinhar, igual ao usuário. */
final class SenhaNova implements ValidationRule
{
    public function __construct(private readonly mixed $usuario = null, private readonly mixed $email = null, private readonly int $negocio = 0) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $pessoa = (new User)->forceFill([
            'business_id' => $this->negocio,
            'username' => is_string($this->usuario) ? $this->usuario : null,
            'email' => is_string($this->email) ? $this->email : null,
        ]);
        if ($motivo = app(TrocaDeSenha::class)->recusaPara($pessoa, $value)) {
            $fail($motivo);
        }
    }
}
