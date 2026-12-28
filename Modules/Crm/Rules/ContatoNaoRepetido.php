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
        $repetido = self::aviso($this->request);
        if ($repetido !== null) {
            $fail($repetido);
        }
    }

    /** O que dizer a quem está criando; nulo quando ninguém tem esse contato. Lido antes de gravar. */
    public static function aviso(Request $request): ?string
    {
        $campo = fn (string $c): ?string => is_string($request->input($c)) ? $request->input($c) : null;
        $biz = (int) $request->session()->get('user.business_id');
        $repetidos = app(ContatoRepetido::class);
        $achado = $repetidos->achar($biz, $campo('mobile'), $campo('email'), $campo('cpf_cnpj') ?: $campo('tax_number'))
            ?? $repetidos->achar($biz, $campo('landline'), null)
            ?? $repetidos->achar($biz, $campo('alternate_number'), null);
        if ($achado === null) {
            return null;
        }
        $user = $request->user();
        $ve = $user?->can('superadmin') || $user?->can('crm.access_all_leads');
        $nome = trim((string) ($achado->supplier_business_name ?: $achado->name));
        return $ve && $nome !== ''
            ? "Este contato já existe: {$nome}. Abra o cadastro dele em vez de criar outro."
            : 'Já existe um contato com este telefone, e-mail ou documento na empresa.';
    }
}
