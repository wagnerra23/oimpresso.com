<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Segundo fator por aplicativo autenticador (TOTP, RFC 6238: SHA-1, 6 dígitos, 30 segundos) e
 * códigos de reserva de uso único. O segredo fica cifrado e cada código do aplicativo vale uma vez.
 */
final class SegundoFator
{
    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const JANELA = 1; // passos de 30 s aceitos antes e depois, para relógio atrasado

    public const RESERVA = 10;

    public function __construct(private readonly RegrasDaEmpresa $regras) {}

    public function ligado(User $u): bool
    {
        return $this->conta($u)?->fator_ligado_em !== null;
    }

    public function ligadoEm(User $u): ?string
    {
        return $this->conta($u)?->fator_ligado_em;
    }

    /** A empresa exige desta pessoa, mesmo que ela ainda não tenha configurado? */
    public function exigido(User $u): bool
    {
        $r = $this->regras->de((int) $u->business_id);

        return match ($r['segundo_fator']) {
            'todos' => true,
            'funcoes' => $u->roles->pluck('id')->intersect(array_map('intval', $r['segundo_fator_funcoes']))->isNotEmpty(),
            default => false,
        };
    }

    /** Segredo novo, ainda não ligado: só vale depois de confirmar um código. */
    public function preparar(User $u): string
    {
        $segredo = '';
        foreach (str_split(random_bytes(20)) as $b) {
            $segredo .= self::BASE32[ord($b) & 31];
        }
        $this->gravar($u, ['fator_segredo' => Crypt::encryptString($segredo), 'fator_ligado_em' => null, 'fator_ultimo_passo' => null]);

        return $segredo;
    }

    /** Endereço que o aplicativo lê no QR. */
    public function endereco(User $u, string $segredo): string
    {
        $emissor = rawurlencode((string) config('app.name', 'oimpresso'));

        return 'otpauth://totp/'.$emissor.':'.rawurlencode((string) $u->username)."?secret={$segredo}&issuer={$emissor}&algorithm=SHA1&digits=6&period=30";
    }

    /**
     * Confirma o primeiro código, liga e devolve os códigos de reserva (mostrados uma vez).
     *
     * @return array<int, string>|null
     */
    public function ligar(User $u, string $codigo): ?array
    {
        if ($this->ligado($u) || ! $this->conferirAplicativo($u, $codigo)) {
            return null;
        }
        $this->gravar($u, ['fator_ligado_em' => now()]);

        return $this->novosCodigos($u);
    }

    public function desligar(User $u): void
    {
        $this->gravar($u, ['fator_segredo' => null, 'fator_ligado_em' => null, 'fator_ultimo_passo' => null, 'codigos_reserva' => null]);
    }

    /** @return array<int, string> */
    public function novosCodigos(User $u): array
    {
        $codigos = array_map(fn () => Str::lower(Str::password(5, symbols: false).'-'.Str::password(5, symbols: false)), range(1, self::RESERVA));
        $this->gravar($u, ['codigos_reserva' => json_encode(array_map(fn ($c) => Hash::make($c), $codigos))]);

        return $codigos;
    }

    public function codigosRestantes(User $u): int
    {
        return count((array) json_decode((string) ($this->conta($u)->codigos_reserva ?? '[]'), true));
    }

    public const TENTATIVAS = 5;

    /** Segundos de espera depois de muitos códigos errados, na tela ou no aplicativo; null quando pode tentar. */
    public function espera(User $u): ?int
    {
        $chave = 'acesso.passo.'.$u->id;

        return RateLimiter::tooManyAttempts($chave, self::TENTATIVAS) ? RateLimiter::availableIn($chave) : null;
    }

    /** Conta a tentativa antes de conferir, para pedidos ao mesmo tempo não passarem do limite. */
    public function conferirComLimite(User $u, \Closure $conferir): mixed
    {
        $chave = 'acesso.passo.'.$u->id;
        if (RateLimiter::hit($chave, 300) > self::TENTATIVAS) {
            return false;
        }
        $certo = $conferir();
        if ($certo) {
            RateLimiter::clear($chave);
        }

        return $certo;
    }

    /** Código do aplicativo ou de reserva. */
    public function confere(User $u, string $codigo): bool
    {
        $codigo = Str::lower(trim($codigo));

        return preg_match('/^\d{3}\s?\d{3}$/', $codigo) === 1
            ? $this->conferirAplicativo($u, $codigo)
            : $this->gastarReserva($u, $codigo);
    }

    private function conferirAplicativo(User $u, string $codigo): bool
    {
        $codigo = preg_replace('/\D/', '', $codigo);

        return DB::transaction(function () use ($u, $codigo): bool {
            $conta = DB::table('acesso_contas')->where('user_id', $u->id)->lockForUpdate()->first();
            if (! $conta?->fator_segredo) {
                return false;
            }
            $segredo = Crypt::decryptString($conta->fator_segredo);
            $agora = intdiv(now()->getTimestamp(), 30);
            for ($passo = $agora - self::JANELA; $passo <= $agora + self::JANELA; $passo++) {
                if ($passo > (int) $conta->fator_ultimo_passo && hash_equals($this->codigo($segredo, $passo), $codigo)) {
                    DB::table('acesso_contas')->where('user_id', $u->id)->update(['fator_ultimo_passo' => $passo]);

                    return true;
                }
            }

            return false;
        });
    }

    private function gastarReserva(User $u, string $codigo): bool
    {
        return DB::transaction(function () use ($u, $codigo): bool {
            $conta = DB::table('acesso_contas')->where('user_id', $u->id)->lockForUpdate()->first();
            $restam = (array) json_decode((string) ($conta->codigos_reserva ?? '[]'), true);
            foreach ($restam as $i => $hash) {
                if (Hash::check($codigo, $hash)) {
                    unset($restam[$i]);
                    DB::table('acesso_contas')->where('user_id', $u->id)->update(['codigos_reserva' => json_encode(array_values($restam))]);

                    return true;
                }
            }

            return false;
        });
    }

    public function codigo(string $segredo, int $passo): string
    {
        $bits = '';
        foreach (str_split($segredo) as $c) {
            $bits .= str_pad(decbin((int) strpos(self::BASE32, $c)), 5, '0', STR_PAD_LEFT);
        }
        $chave = implode('', array_map(fn ($b) => chr((int) bindec($b)), str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8)));
        $h = hash_hmac('sha1', pack('J', $passo), $chave, true);
        $i = ord($h[19]) & 15;
        $n = ((ord($h[$i]) & 127) << 24) | (ord($h[$i + 1]) << 16) | (ord($h[$i + 2]) << 8) | ord($h[$i + 3]);

        return str_pad((string) ($n % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    private function conta(User $u): ?object
    {
        try {
            return DB::table('acesso_contas')->where('user_id', $u->id)->first();
        } catch (\Illuminate\Database\QueryException) {
            return null; // tabela ainda não migrada
        }
    }

    /** @param  array<string, mixed>  $campos */
    private function gravar(User $u, array $campos): void
    {
        DB::table('acesso_contas')->updateOrInsert(
            ['user_id' => $u->id],
            $campos + ['business_id' => $u->business_id, 'updated_at' => now()],
        );
    }
}
