<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\Jobs\Acesso\GerarCopiaDosDados;
use App\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Cópia completa dos dados da empresa, pedida pelo administrador. O arquivo some quando vence. */
final class CopiaDosDados
{
    /** Desligada até o administrador da empresa ligar em Segurança, ou a plataforma para todas (US-BKP-001). */
    public static function ligada(int $businessId): bool
    {
        return (bool) config('backup.exportacao_empresa.enabled') || app(RegrasDaEmpresa::class)->vale('copia_dos_dados', $businessId);
    }

    public static function disco(): FilesystemAdapter
    {
        /** @var FilesystemAdapter */
        return Storage::disk((string) config('backup.exportacao_empresa.disco'));
    }

    /** Trava: uma por vez, e no máximo três por dia. Null quando o pedido entrou na fila. */
    public function pedir(int $businessId, User $quem): ?string
    {
        $recentes = DB::table('acesso_exportacoes')->where('business_id', $businessId)->where('created_at', '>=', now()->subDay())->get(['situacao', 'created_at']);
        if ($recentes->contains(fn ($e) => $e->situacao === 'fazendo' && $e->created_at >= now()->subHours(2)->toDateTimeString())) {
            return 'Já existe uma cópia sendo feita. Aguarde ela terminar.';
        }
        if ($recentes->count() >= 3) {
            return 'São no máximo três cópias por dia.';
        }
        $id = (string) Str::uuid();
        DB::table('acesso_exportacoes')->insert(['id' => $id, 'business_id' => $businessId, 'user_id' => $quem->id, 'situacao' => 'fazendo', 'created_at' => now(), 'updated_at' => now()]);
        GerarCopiaDosDados::dispatch($businessId, $id);

        return null;
    }

    /** @return array<int, array{id: string, situacao: string, quando: string, quem: string, tamanho: ?int, vence_em: ?string}> */
    public function de(int $businessId): array
    {
        return DB::table('acesso_exportacoes as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')->where('e.business_id', $businessId)
            ->orderByDesc('e.created_at')->limit(10)->get(['e.*', 'u.first_name', 'u.last_name'])
            ->map(fn ($e) => [
                'id' => (string) $e->id,
                'situacao' => $e->situacao === 'pronta' && $e->vence_em < now()->toDateTimeString() ? 'vencida' : (string) $e->situacao,
                'quando' => (string) $e->created_at, 'quem' => trim($e->first_name.' '.$e->last_name),
                'tamanho' => $e->tamanho === null ? null : (int) $e->tamanho, 'vence_em' => $e->vence_em,
            ])->all();
    }

    /** Caminho do arquivo que ainda pode ser baixado por esta empresa; null quando venceu ou não é dela. */
    public function arquivo(int $businessId, string $id): ?string
    {
        $ok = DB::table('acesso_exportacoes')->where('id', $id)->where('business_id', $businessId)
            ->where('situacao', 'pronta')->where('vence_em', '>', now())->exists();
        $caminho = self::caminho($businessId, $id);

        return $ok && self::disco()->exists($caminho) ? $caminho : null;
    }

    public static function caminho(int $businessId, string $id): string
    {
        return "{$businessId}/{$id}.zip";
    }

    /** Apaga os arquivos vencidos de todas as empresas. */
    public function limpar(bool $simular = false): int
    {
        // SUPERADMIN: rotina da plataforma; o prazo é o mesmo para todas as empresas.
        $vencidas = DB::table('acesso_exportacoes')->where('situacao', 'pronta')->where('vence_em', '<', now())->get(['id', 'business_id']);
        foreach ($simular ? [] : $vencidas as $e) {
            self::disco()->delete(self::caminho((int) $e->business_id, (string) $e->id));
            DB::table('acesso_exportacoes')->where('id', $e->id)->update(['situacao' => 'vencida', 'updated_at' => now()]);
        }

        return $vencidas->count();
    }
}
