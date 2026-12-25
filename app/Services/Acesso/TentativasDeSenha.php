<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Senhas erradas por conta, somando a tela e o aplicativo. A conta é a do banco, seja qual for a
 * grafia digitada. De um endereço em que a pessoa já entrou o limite é maior, para ninguém de fora
 * conseguir deixá-la esperando.
 */
final class TentativasDeSenha
{
    private const POR_CONTA = 30;

    private const DE_LUGAR_CONHECIDO = 100;

    private const ESPERA = 900;

    /** Segundos que faltam, ou 0 quando pode tentar. */
    public static function espera(string $digitado, Request $request): int
    {
        $chave = self::chave($digitado);
        $limite = self::conhecido($digitado, $request) ? self::DE_LUGAR_CONHECIDO : self::POR_CONTA;

        return RateLimiter::tooManyAttempts($chave, $limite) ? max(1, RateLimiter::availableIn($chave)) : 0;
    }

    public static function errou(string $digitado): void
    {
        RateLimiter::hit(self::chave($digitado), self::ESPERA);
    }

    public static function acertou(string $digitado): void
    {
        RateLimiter::clear(self::chave($digitado));
    }

    /** O usuário como o banco o encontra; sem cadastro, o texto sem maiúsculas, acentos e marcas invisíveis. */
    public static function conta(string $digitado): string
    {
        $id = self::id($digitado);

        return $id !== null ? 'id:'.$id : 'texto:'.Str::lower(Str::ascii((string) preg_replace('/[\p{C}\p{Z}\p{M}]+/u', '', $digitado)));
    }

    private static function chave(string $digitado): string
    {
        return 'login.conta.'.hash('sha256', self::conta($digitado));
    }

    private static function id(string $digitado): ?int
    {
        if ($digitado === '' || ! mb_check_encoding($digitado, 'UTF-8')) {
            return null;
        }
        $id = User::query()->where('username', $digitado)->value('id');

        return $id === null ? null : (int) $id;
    }

    private static function conhecido(string $digitado, Request $request): bool
    {
        $id = self::id($digitado);
        $ip = EnderecoDeRede::de($request);

        return $id !== null && Cache::remember("login.lugar.{$id}.".hash('sha256', $ip), 60, function () use ($id, $ip): bool {
            try {
                return DB::table('acesso_entradas')->where('user_id', $id)->where('ip', $ip)->where('resultado', 'entrou')
                    ->where('created_at', '>=', now()->subDays(60))->exists();
            } catch (\Illuminate\Database\QueryException) {
                return false; // tabela ainda não migrada
            }
        });
    }
}
