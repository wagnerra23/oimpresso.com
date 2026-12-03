<?php

declare(strict_types=1);

namespace App\Console\Commands\Smoke;

use App\Business;
use App\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Usuário do smoke pós-merge (Screen Smoke After Merge · PR C1).
 *
 * O smoke loga em produção com SMOKE_PROD_USER/SMOKE_PROD_PASS e só pode usar a empresa de TESTE
 * (config('app.test_business_id')) — nunca empresa real (protected_business_ids). Nenhuma execução
 * verde nas 500 últimas: o login falha com o segredo cadastrado; este comando diz POR QUÊ (sem senha na saída) e, com
 * `--criar`, cria ou redefine o usuário e mostra a senha nova UMA vez, para o [W] gravar no segredo.
 *
 *   php artisan smoke:usuario-teste --usuario=smoke.ci            # diagnóstico, só leitura
 *   php artisan smoke:usuario-teste --usuario=smoke.ci --criar    # cria/redefine (empresa de teste)
 */
class UsuarioTesteCommand extends Command
{
    protected $signature = 'smoke:usuario-teste {--usuario=smoke.ci} {--criar : cria ou redefine o usuário e gera senha nova}';

    protected $description = 'Diagnostica (ou cria) o usuário do smoke pós-merge na empresa de teste.';

    public function handle(): int
    {
        $biz = (int) config('app.test_business_id');
        $usuario = (string) $this->option('usuario');
        if ($biz <= 0 || in_array($biz, (array) config('app.protected_business_ids', []), true)) {
            $this->error("Empresa de teste inválida ({$biz}): confira TEST_BUSINESS_ID; empresa real nunca.");

            return self::FAILURE;
        }
        $empresa = Business::find($biz);
        if ($empresa === null) {
            $this->error("Empresa de teste {$biz} não existe. Rode: php artisan db:seed --class='Database\\Seeders\\TestBusinessSeeder' --force");

            return self::FAILURE;
        }

        $user = User::where('username', $usuario)->first();
        if ($this->option('criar')) {
            if ($user !== null && (int) $user->business_id !== $biz) {
                $this->error("O usuário {$usuario} existe em OUTRA empresa ({$user->business_id}). Escolha outro --usuario.");

                return self::FAILURE;
            }
            $senha = Str::password(24, symbols: false);
            $user ??= new User;
            $user->forceFill([
                'surname' => '', 'first_name' => 'Smoke', 'last_name' => 'CI', 'username' => $usuario,
                'email' => $usuario.'@smoke.invalid', 'business_id' => $biz, 'status' => 'active',
                'allow_login' => 1, 'language' => 'pt', 'password' => Hash::make($senha),
            ])->save();
            if (! $user->hasRole('Admin#'.$biz)) {
                $user->assignRole('Admin#'.$biz);
            }
            $this->info("Usuário {$usuario} pronto na empresa de teste {$biz}.");
            $this->line('Senha (mostrada só agora): '.$senha);
            $this->line('Grave no GitHub: gh secret set SMOKE_PROD_USER --body '.$usuario.' ; gh secret set SMOKE_PROD_PASS');
        }

        return $this->diagnosticar($empresa, $user?->fresh(), $usuario);
    }

    private function diagnosticar(Business $empresa, ?User $user, string $usuario): int
    {
        $checks = [
            'empresa de teste ativa' => (bool) $empresa->is_active,
            "usuário {$usuario} existe" => $user !== null,
            'usuário é da empresa de teste' => $user !== null && (int) $user->business_id === (int) $empresa->id,
            'status active' => $user !== null && $user->status === 'active',
            'allow_login' => $user !== null && (bool) $user->allow_login,
            'não é superadmin' => $user !== null && ! in_array($user->username, array_map('trim', explode(',', (string) config('constants.administrator_usernames'))), true),
        ];
        foreach ($checks as $o => $ok) {
            $this->line(($ok ? '[ok]   ' : '[FALHA] ').$o);
        }

        return in_array(false, $checks, true) ? self::FAILURE : self::SUCCESS;
    }
}
