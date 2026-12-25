<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Auditoria mais antiga que o prazo sai do banco e fica em arquivo compactado, fora da pasta pública,
 * um por trecho selado. Só sai trecho cujo selo confere e cujo arquivo foi relido com o mesmo tanto de linhas.
 */
final class ArquivoDaAuditoria
{
    public const PASTA = 'auditoria';

    /** @return array{trechos: int, linhas: int}|null null quando não há prazo */
    public function arquivar(bool $simular = false): ?array
    {
        $meses = (int) config('acesso.guardar_auditoria_meses');
        if ($meses < 1) {
            return null;
        }
        $limite = now()->subMonths(max(12, $meses))->toDateTimeString();
        $comProblema = array_column(app(SeloDaAuditoria::class)->conferir()['problemas'], 'de');
        $total = ['trechos' => 0, 'linhas' => 0];
        foreach (DB::table('acesso_selos')->whereNull('arquivado_em')->where('created_at', '<', $limite)->orderBy('id')->get() as $s) {
            if (in_array((int) $s->de_id, $comProblema, true)) {
                break; // trecho mexido não vai para o arquivo como se fosse bom, e a ordem não se pula
            }
            $total['trechos']++;
            $total['linhas'] += (int) $s->linhas;
            if (! $simular) {
                $this->umTrecho($s);
            }
        }

        return $total;
    }

    private function umTrecho(object $s): void
    {
        $disco = Storage::build(['driver' => 'local', 'root' => storage_path('app/'.self::PASTA)]);
        $disco->makeDirectory('');
        $nome = sprintf('auditoria-%s-%d-%d.ndjson.gz', substr((string) $s->created_at, 0, 10), $s->de_id, $s->ate_id);
        $gz = gzopen($disco->path($nome), 'wb9') ?: throw new \RuntimeException('Não consegui gravar o arquivo da auditoria.');
        foreach (DB::table('activity_log')->whereBetween('id', [$s->de_id, $s->ate_id])->orderBy('id')->lazyById(2000) as $l) {
            gzwrite($gz, json_encode($l, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n");
        }
        gzclose($gz);

        $lidas = 0;
        $gz = gzopen($disco->path($nome), 'rb') ?: throw new \RuntimeException('Não consegui reler o arquivo da auditoria.');
        while (gzgets($gz) !== false) {
            $lidas++;
        }
        gzclose($gz);
        if ($lidas !== (int) $s->linhas) {
            $disco->delete($nome);
            throw new \RuntimeException("O arquivo da auditoria ficou com {$lidas} linhas e o trecho tem {$s->linhas}: nada saiu do banco.");
        }

        DB::transaction(function () use ($s): void {
            DB::statement('SET @auditoria_arquivo = 1');
            try {
                DB::table('activity_log')->whereBetween('id', [$s->de_id, $s->ate_id])->delete();
                DB::table('acesso_selos')->where('id', $s->id)->update(['arquivado_em' => now()]);
            } finally {
                DB::statement('SET @auditoria_arquivo = 0');
            }
        });
    }
}
