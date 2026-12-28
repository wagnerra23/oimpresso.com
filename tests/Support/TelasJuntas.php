<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Processos de verdade, cada um com a sua conexão, para o teste de duas telas gravando no mesmo instante. */
final class TelasJuntas
{
    /** Abre $caixas processos, espera todos ficarem prontos e fecha as vendas juntas. @return list<string> erro de cada um, vazio se deu certo */
    public static function abrir(int $caixas, Closure $fechar): array
    {
        $pasta = sys_get_temp_dir().'/caixas'.uniqid();
        mkdir($pasta);
        DB::disconnect();
        $filhos = [];
        foreach (range(1, $caixas) as $n) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                $erro = '';
                try {
                    DB::purge();
                    DB::select('SELECT 1');
                    touch("{$pasta}/pronto{$n}");
                    for ($i = 0; count(glob("{$pasta}/pronto*")) < $caixas && $i < 5000; $i++) {
                        usleep(1000);
                    }
                    $fechar($n);
                } catch (Throwable $e) {
                    $erro = $e::class.': '.$e->getMessage();
                }
                file_put_contents("{$pasta}/erro{$n}", $erro);
                posix_kill(getmypid(), SIGKILL); // sai sem rodar o encerramento do PHPUnit, que é do processo pai
            }
            $filhos[] = $pid;
        }
        foreach ($filhos as $pid) {
            pcntl_waitpid($pid, $situacao);
        }
        DB::reconnect();
        $erros = array_map(fn (int $n) => (string) file_get_contents("{$pasta}/erro{$n}"), range(1, $caixas));
        array_map('unlink', glob("{$pasta}/*"));
        rmdir($pasta);

        return array_values(array_filter($erros));
    }
}
