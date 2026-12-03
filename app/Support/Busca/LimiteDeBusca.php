<?php

declare(strict_types=1);

namespace App\Support\Busca;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Limite de buscas por NÚMERO por pessoa por minuto (PR U2 · U2-02). A busca mostra só o final do
 * número e só compara os 4 últimos do celular, o celular completo ou o CPF/CNPJ completo
 * ({@see FiltroDePessoa}); o limite segura quem tentaria acertar números inteiros por tentativas. Conta
 * só a busca com número que compara — o debounce da busca não gasta a cota a cada tecla, e número de
 * outro tamanho (que não compara) também não conta. E-mail inteiro (que compara por igualdade nas buscas de módulo) conta. Busca só por nome não conta. A busca global e a lista de pacientes dividem o
 * mesmo limite (`config/busca.php` · `por_minuto_com_numero`). É no código, não no middleware, para
 * não depender da ordem das rotas.
 */
final class LimiteDeBusca
{
    public const MENSAGEM = 'Espere um minuto para buscar por número de novo: foram muitas buscas seguidas.';

    public static function chave(Authenticatable $user): string
    {
        return 'busca-pessoas-numero:'.$user->getAuthIdentifier();
    }

    /** Conta a busca com número e devolve 429 quando passa do limite do minuto. */
    public static function exigir(?Authenticatable $user, string $busca): void
    {
        // Seguimento U2 r2: e-mail inteiro também compara (por igualdade) e conta no limite.
        if ($user === null || (! FiltroDePessoa::temNumero($busca) && ! FiltroDePessoa::ehEmail($busca))) {
            return;
        }
        $chave = self::chave($user);
        abort_if(RateLimiter::tooManyAttempts($chave, max(1, (int) config('busca.por_minuto_com_numero', 20))), 429, self::MENSAGEM);
        RateLimiter::hit($chave, 60);
    }
}