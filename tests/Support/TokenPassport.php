<?php

declare(strict_types=1);

namespace Tests\Support;

use App\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Chamada HTTP com token Passport DE VERDADE, passando pelo `auth:api`.
 *
 * `Passport::actingAs()` troca o usuário do guard e não valida token nenhum: serve para a regra
 * do controller, não prova que um token emitido é aceito. Use este helper quando a prova for o
 * caminho do token (contrato do desktop, isolamento por empresa do token).
 *
 *     $token = TokenPassport::emitir($this->usuarioComPermissoes([], $empresa));
 *     TokenPassport::json($this, $token, 'GET', '/connector/api/user/loggedin')->assertOk();
 *
 * O client nasce COM DONO de propósito. O TokenGuard do Passport 13 recusa (401) o token válido
 * quando o id do usuário é igual ao do client e o client tem segredo e não tem dono, porque o lê
 * como token de client_credentials. Em banco recém-semeado os dois ids são pequenos e coincidem.
 *
 * Grava client e token: o teste tem de rodar em transação (DatabaseTransactions).
 */
final class TokenPassport
{
    public static function emitir(User $usuario): string
    {
        self::chaves();
        self::criarClient((int) $usuario->id);

        return $usuario->createToken('teste')->accessToken;
    }

    /** O guard `api` lê a chave pública já no `Passport::actingAs()`; checkout novo não traz as chaves. */
    public static function chaves(): void
    {
        if (! file_exists(storage_path('oauth-private.key')) || ! file_exists(storage_path('oauth-public.key'))) {
            Artisan::call('passport:keys', ['--force' => true]);
        }
    }

    /** O Passport usa o client pessoal mais recente; a data à frente garante que seja este. */
    public static function criarClient(?int $dono, array $extra = []): int
    {
        return (int) DB::table('oauth_clients')->insertGetId($extra + [
            'user_id' => $dono, 'name' => 'Teste token pessoal', 'secret' => bcrypt('segredo-de-teste'),
            'provider' => 'users', 'redirect' => '', 'personal_access_client' => 1, 'password_client' => 0,
            'revoked' => 0, 'created_at' => now()->addMinute(), 'updated_at' => now(),
        ]);
    }

    public static function json(TestCase $teste, string $token, string $metodo, string $uri, array $dados = []): TestResponse
    {
        self::esquecerUsuario();

        return $teste->json($metodo, $uri, $dados, ['Authorization' => 'Bearer '.$token]);
    }

    /** Corpo cru (o desktop manda text/plain). Os cabeçalhos vão no $server: call() ignora withHeaders(). */
    public static function texto(TestCase $teste, string $token, string $uri, string $corpo): TestResponse
    {
        self::esquecerUsuario();

        return $teste->call('POST', $uri, [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token, 'CONTENT_TYPE' => 'text/plain',
        ], $corpo);
    }

    /** O guard guarda o usuário da 1ª chamada; sem isto o 2º token do teste responderia pelo 1º. */
    private static function esquecerUsuario(): void
    {
        app('auth')->forgetGuards();
    }
}
