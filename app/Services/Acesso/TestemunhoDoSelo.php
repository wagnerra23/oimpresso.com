<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Lista dos selos da auditoria fora do banco, uma linha por selo, no mesmo lugar dos trechos arquivados e na cópia de
 * segurança. Só cresce: a conferência compara com ela, e selo que sumiu do banco aparece.
 */
final class TestemunhoDoSelo
{
    /** Acrescenta o que ainda não está na lista. Na primeira vez entram os selos que já existiam. */
    public static function anotar(): void
    {
        $tem = self::ler();
        $novos = DB::table('acesso_selos')->when($tem !== [], fn ($q) => $q->where('id', '>', max(array_keys($tem))))->orderBy('id')->get();
        if ($novos->isEmpty()) {
            return;
        }
        $caminho = self::caminho();
        is_dir(dirname($caminho)) || mkdir(dirname($caminho), 0750, true);
        $linhas = $novos->map(fn ($s) => json_encode(['id' => (int) $s->id, 'de' => (int) $s->de_id, 'ate' => (int) $s->ate_id, 'linhas' => (int) $s->linhas,
            'selo' => SeloDaAuditoria::paraOProximo($s), 'quando' => (string) $s->created_at]))->implode("\n")."\n";
        if (file_put_contents($caminho, $linhas, FILE_APPEND | LOCK_EX) === false) {
            Log::critical('Auditoria: não consegui guardar o selo fora do banco', ['de' => (int) $novos->first()->id]);
        }
    }

    /** @return array<int, array{selo: string, de: int, ate: int, linhas: int, quando: string}> por id do selo */
    public static function ler(): array
    {
        $lista = [];
        foreach (is_file(self::caminho()) ? file(self::caminho(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] : [] as $l) {
            $s = json_decode($l, true);
            if (is_array($s) && isset($s['id'], $s['selo'], $s['de'], $s['ate'])) {
                $lista[(int) $s['id']] = ['selo' => (string) $s['selo'], 'de' => (int) $s['de'], 'ate' => (int) $s['ate'], 'linhas' => (int) ($s['linhas'] ?? 0), 'quando' => (string) ($s['quando'] ?? '')];
            }
        }

        return $lista;
    }

    private static function caminho(): string
    {
        return (string) (config('acesso.testemunho_da_auditoria') ?: storage_path('app/'.ArquivoDaAuditoria::PASTA.'/testemunho.ndjson'));
    }
}
