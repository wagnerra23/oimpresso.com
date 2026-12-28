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
        $meses = (int) app(RegrasDaPlataforma::class)->valor('guardar_auditoria_meses');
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

    /** @return \Generator<int, \stdClass> as linhas guardadas do trecho; nada quando o arquivo sumiu */
    public static function linhas(object $s): \Generator
    {
        $caminho = storage_path('app/'.self::PASTA.'/'.self::nome($s));
        $gz = is_file($caminho) ? gzopen($caminho, 'rb') : false;
        while ($gz !== false && ($l = gzgets($gz)) !== false) {
            $linha = json_decode($l);
            if ($linha instanceof \stdClass) {
                yield $linha;
            }
        }
        $gz !== false && gzclose($gz);
    }

    private static function nome(object $s): string
    {
        return sprintf('auditoria-%s-%d-%d.ndjson.gz', substr((string) $s->created_at, 0, 10), $s->de_id, $s->ate_id);
    }

    private function umTrecho(object $s): void
    {
        $disco = Storage::build(['driver' => 'local', 'root' => storage_path('app/'.self::PASTA)]);
        $disco->makeDirectory('');
        $nome = self::nome($s);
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
            // A trava do banco só deixa sair linha de trecho marcado como arquivado, e a conferência refaz a conta
            // desse trecho pelo arquivo: marcar sem arquivar aparece.
            DB::table('acesso_selos')->where('id', $s->id)->update(['arquivado_em' => now()]);
            DB::table('activity_log')->whereBetween('id', [$s->de_id, $s->ate_id])->delete();
        });
    }
}
