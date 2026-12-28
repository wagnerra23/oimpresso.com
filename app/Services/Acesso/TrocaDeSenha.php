<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Regra única da senha nova e do que acontece com os outros acessos quando ela muda. */
final class TrocaDeSenha
{
    /** Vale para senha nova; quem já entra com uma senha menor continua entrando. */
    public const MINIMO = 8;

    public static function aceita(mixed $senha): bool
    {
        return is_string($senha) && Str::length($senha) >= self::MINIMO;
    }

    public static function recusa(): string
    {
        return 'A senha precisa de pelo menos '.self::MINIMO.' caracteres.';
    }

    /** Tamanho que a empresa exige; nunca menos que o do sistema. */
    public function minimo(?User $pessoa): int
    {
        return $pessoa ? max(self::MINIMO, (int) app(RegrasDaEmpresa::class)->de((int) $pessoa->business_id)['senha_minimo']) : self::MINIMO;
    }

    /** Motivo para não aceitar a senha nova desta pessoa: curta para a empresa ou repetida. */
    public function recusaPara(User $pessoa, mixed $senha): ?string
    {
        $minimo = $this->minimo($pessoa);
        if (! is_string($senha) || Str::length($senha) < $minimo) {
            return "A senha precisa de pelo menos {$minimo} caracteres.";
        }
        if ($fraca = SenhaFraca::motivo($senha, $pessoa)) {
            return $fraca;
        }
        $n = (int) app(RegrasDaEmpresa::class)->de((int) $pessoa->business_id)['senha_sem_repetir'];
        if ($n > 0) {
            $antigas = array_slice((array) json_decode((string) DB::table('acesso_contas')->where('user_id', $pessoa->id)->value('senhas_antigas'), true), 0, $n);
            foreach (array_filter([(string) $pessoa->getOriginal('password'), ...$antigas]) as $hash) {
                if (Hash::check($senha, $hash)) {
                    return 'Esta senha já foi usada. Escolha outra.';
                }
            }
        }

        return null;
    }

    /** Guarda o resumo da senha que saiu e a data da troca, para as regras de repetição e validade. */
    private function anotar(User $pessoa): void
    {
        try {
            $antigas = (array) json_decode((string) DB::table('acesso_contas')->where('user_id', $pessoa->id)->value('senhas_antigas'), true);
            array_unshift($antigas, $pessoa->password);
            DB::table('acesso_contas')->updateOrInsert(['user_id' => $pessoa->id], [
                'business_id' => $pessoa->business_id, 'senha_trocada_em' => now(), 'updated_at' => now(),
                'senhas_antigas' => json_encode(array_slice(array_values(array_unique($antigas)), 0, 12)),
            ]);
        } catch (\Illuminate\Database\QueryException) {
            // tabela ainda não migrada: sem regra de repetição nem de validade
        }
    }

    /**
     * Chame depois de gravar a senha nova. Com a regra `encerrar_outros_ao_trocar_senha` ligada, os
     * outros aparelhos do sistema saem no próximo clique (middleware `auth.session`) e os acessos do
     * aplicativo são revogados. Quem trocou a própria senha continua onde está.
     */
    public function depois(User $pessoa): void
    {
        $this->anotar($pessoa);
        $eu = Auth::user();
        if ($eu instanceof User && (int) $eu->id === (int) $pessoa->id && $eu !== $pessoa) {
            // O resumo da senha guardado na sessão sai da pessoa logada em memória.
            $eu->password = $pessoa->password;
            $eu->syncOriginalAttribute('password');
        }

        if (! app(RegrasDaEmpresa::class)->vale('encerrar_outros_ao_trocar_senha', (int) $pessoa->business_id)
            || in_array((int) $pessoa->id, array_map('intval', (array) config('connector.delphi_master_user_ids', [])), true)) {
            return;
        }

        $atual = $eu instanceof User && (int) $eu->id === (int) $pessoa->id ? TokenEmUso::de($eu)['id'] : null;
        AcessoDoAplicativo::encerrarDe((int) $pessoa->id, $atual);
        app(Aparelhos::class)->esquecerLembrados((int) $pessoa->id);
    }
}
