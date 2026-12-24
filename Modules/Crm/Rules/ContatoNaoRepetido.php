<?php

declare(strict_types=1);

namespace Modules\Crm\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Request;
use Modules\Crm\Services\ContatoRepetido;

/**
 * Recusa o contato novo cujo telefone, e-mail ou CPF/CNPJ já está em outro contato da mesma empresa.
 * O nome do contato que já existe só aparece para quem pode ver todos.
 */
final class ContatoNaoRepetido implements ValidationRule
{
    /** Roda também com o telefone vazio: o e-mail pode ser o repetido. */
    public bool $implicit = true;

    public function __construct(private readonly Request $request) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $campo = fn (string $c): ?string => is_string($this->request->input($c)) ? $this->request->input($c) : null;
        $achado = app(ContatoRepetido::class)->achar(
            (int) $this->request->session()->get('user.business_id'),
            is_string($value) ? $value : null,
            $campo('email'),
            $campo('tax_number'),
        );
        if ($achado === null) {
            return;
        }
        $user = $this->request->user();
        $ve = $user?->can('superadmin') || $user?->can('crm.access_all_leads');
        $nome = trim((string) ($achado->supplier_business_name ?: $achado->name));
        $fail($ve && $nome !== ''
            ? "Este contato já existe: {$nome}. Abra o cadastro dele em vez de criar outro."
            : 'Já existe um contato com este telefone, e-mail ou documento na empresa.');
    }
}
