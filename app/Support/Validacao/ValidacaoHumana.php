<?php

declare(strict_types=1);

namespace App\Support\Validacao;

use Illuminate\Http\Request;

/**
 * Mensagens de validação em linguagem de gente (PR U2 · U2-06 · princípio 6 do padrão
 * "Navegação e usabilidade para todos"): o erro diz o que fazer e NUNCA mostra o nome técnico do
 * campo (`uf_conselho`, `supervisor_user_id`…). Não depende do idioma da sessão — o portal do
 * associado e o cadastro público rodam sem usuário — e não mexe no `lang/` do core (as outras telas
 * seguem como estão).
 *
 * Uso: `ValidacaoHumana::validar($request, $regras, ['uf_conselho' => 'a UF do conselho'])`. Toda
 * chave das regras precisa de rótulo: sem rótulo, o teste U2-06 acusa (o rótulo não pode cair no
 * nome do campo).
 */
final class ValidacaoHumana
{
    /**
     * Mensagens por regra. O rótulo vem com artigo ("a UF do conselho") e entra no meio da frase,
     * sempre depois do verbo: a mensagem começa pelo que fazer ("Preencha", "Confira", "Escolha").
     *
     * @return array<string, string>
     */
    public static function mensagens(): array
    {
        return [
            'required' => 'Preencha :attribute.',
            'required_if' => 'Preencha :attribute.',
            'required_unless' => 'Preencha :attribute.',
            'required_with' => 'Preencha :attribute.',
            'required_without' => 'Preencha :attribute.',
            'filled' => 'Preencha :attribute.',
            'accepted' => 'Marque :attribute para continuar.',
            'email' => 'Confira :attribute: escreva um e-mail como nome@exemplo.com.',
            'max' => 'Encurte :attribute: use até :max caracteres.',
            'min' => 'Complete :attribute: use pelo menos :min caracteres.',
            'size' => 'Confira :attribute: use :size letras.',
            'between' => 'Confira :attribute: use entre :min e :max.',
            'in' => 'Escolha :attribute na lista.',
            'integer' => 'Confira :attribute: use só números.',
            'numeric' => 'Confira :attribute: use só números.',
            'date' => 'Confira :attribute: use uma data como 25/12/2026.',
            'date_format' => 'Confira :attribute.',
            'before_or_equal' => 'Confira :attribute: escolha uma data até hoje.',
            'after_or_equal' => 'Confira :attribute: escolha uma data a partir de hoje.',
            'unique' => 'Já tem cadastro com :attribute informado. Use outro.',
            'regex' => 'Confira :attribute: use só letras, números, ponto, hífen ou sublinhado.',
            'alpha' => 'Confira :attribute: use só letras.',
            'array' => 'Confira :attribute.',
            'string' => 'Confira :attribute.',
            'boolean' => 'Confira :attribute.',
            'exists' => 'Escolha :attribute na lista.',
        ];
    }

    /**
     * @param  array<string, mixed>  $regras
     * @param  array<string, string>  $rotulos  campo → rótulo humano (ex.: 'a UF do conselho')
     * @param  array<string, string>  $extras  mensagens próprias (`campo.regra`) que valem sobre as genéricas
     * @return array<string, mixed>
     */
    public static function validar(Request $request, array $regras, array $rotulos, array $extras = []): array
    {
        return $request->validate($regras, $extras + self::mensagens(), $rotulos);
    }
}
