<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Jobs\RunBackupJob;
use App\Notifications\AvisoDaLojaNotification;
use App\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\UnhealthyBackupWasFound;

/**
 * Cópia de segurança que falhou ou está velha avisa a equipe da plataforma no sino, no mesmo dia, sem
 * depender do e-mail. A tela Cópias de segurança mostra a mesma falha.
 */
final class AvisaFalhaDaCopia
{
    public function handle(BackupHasFailed|UnhealthyBackupWasFound $evento): void
    {
        if ($evento instanceof BackupHasFailed) {
            Cache::put(RunBackupJob::CHAVE_FALHA, now()->toIso8601String(), now()->addDays(7));
        }
        self::avisar($evento instanceof BackupHasFailed ? 'A cópia de segurança de hoje falhou.' : 'A cópia de segurança está velha ou fora do tamanho esperado.');
    }

    /** Uma vez por dia para cada mensagem. */
    public static function avisar(string $mensagem): int
    {
        if (! Cache::add('backup.aviso.'.now()->toDateString().'.'.md5($mensagem), 1, now()->endOfDay())) {
            return 0;
        }
        $nomes = array_filter(array_map('trim', explode(',', strtolower((string) config('constants.administrator_usernames')))));
        // SUPERADMIN: a equipe da plataforma é uma só para todas as empresas.
        $equipe = User::query()->whereIn('username', $nomes)->where('status', 'active')->where('allow_login', 1)->get();
        $equipe->each(fn (User $u) => $u->notify(new AvisoDaLojaNotification($mensagem, '/backup', now()->toDateString())));
        if ($equipe->isEmpty()) {
            Log::error('[backup] ninguém da plataforma para avisar', ['mensagem' => $mensagem]);
        }

        return $equipe->count();
    }
}
