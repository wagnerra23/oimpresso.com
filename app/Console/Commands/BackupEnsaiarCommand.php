<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Listeners\AvisaFalhaDaCopia;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Prova que a última cópia de segurança restaura. Sempre: abre o arquivo, lê o banco inteiro que está
 * dentro e confere tabela por tabela com o sistema. Com `--conexao`, restaura num banco vazio e confere
 * as linhas também. Nunca grava no banco em uso: a conexão padrão é recusada.
 */
final class BackupEnsaiarCommand extends Command
{
    protected $signature = 'backup:ensaiar {--conexao= : Conexão de um banco vazio, para restaurar de verdade} {--arquivo= : Zip local, em vez do último do disco}';

    protected $description = 'Confere se a última cópia de segurança restaura';

    private ?int $copiaDe = null;

    public function handle(): int
    {
        $comeco = microtime(true);
        $pasta = storage_path('app/ensaio-'.bin2hex(random_bytes(6)));
        File::ensureDirectoryExists($pasta, 0700);
        try {
            $problemas = $this->ensaiar($pasta);
        } catch (\Throwable $e) {
            $problemas = [$e->getMessage()];
        } finally {
            File::deleteDirectory($pasta);
        }
        $segundos = (int) ceil(microtime(true) - $comeco);
        $problemas = [...$problemas, ...$this->foraDoCombinado($segundos)];
        rescue(fn () => DB::table('sistema_ensaios')->insert(['copia_de' => $this->copiaDe ? date('Y-m-d H:i:s', $this->copiaDe) : null, 'restaurou' => (string) $this->option('conexao') !== '',
            'ok' => $problemas === [], 'segundos' => $segundos, 'detalhe' => implode(' ', $problemas) ?: null, 'created_at' => now()]));
        if ($problemas === []) {
            $this->info("A cópia restaura. Levou {$segundos} s.");

            return self::SUCCESS;
        }
        foreach ($problemas as $p) {
            $this->error($p);
        }
        AvisaFalhaDaCopia::avisar('A última cópia de segurança não passou na conferência de restauração.');

        return self::FAILURE;
    }

    /** @return array<int, string> */
    private function foraDoCombinado(int $segundos): array
    {
        $perda = (int) config('backup.objetivo.perda_horas');
        $parada = (int) config('backup.objetivo.parada_horas');
        $fora = [];
        if ($this->copiaDe !== null && time() - $this->copiaDe > $perda * 3600 + 7200) {
            $fora[] = "A cópia mais nova tem mais de {$perda} horas, que é o que se aceita perder.";
        }
        if ($segundos > $parada * 3600) {
            $fora[] = "Voltar levou mais que as {$parada} horas combinadas.";
        }

        return $fora;
    }

    /** @return array<int, string> */
    private function ensaiar(string $pasta): array
    {
        $dump = $this->extrair($this->zip($pasta), $pasta);
        [$linhas, $terminou] = $this->ler($dump);
        $problemas = $terminou ? [] : ['O banco dentro da cópia está cortado: falta o final.'];

        $agora = array_map(fn ($t) => (string) $t['name'], DB::getSchemaBuilder()->getTables(DB::getDatabaseName()));
        $faltam = array_values(array_diff($agora, array_keys($linhas)));
        if ($faltam !== []) {
            $problemas[] = 'Tabelas do sistema que não estão na cópia: '.implode(', ', array_slice($faltam, 0, 10)).(count($faltam) > 10 ? ' e mais '.(count($faltam) - 10) : '').'.';
        }
        foreach (['users', 'business', 'transactions', 'contacts', 'products'] as $t) {
            if (($linhas[$t] ?? 0) === 0 && in_array($t, $agora, true) && DB::table($t)->exists()) {
                $problemas[] = "A tabela {$t} está vazia na cópia.";
            }
        }
        $this->line(count($linhas).' tabelas na cópia, '.array_sum($linhas).' blocos de dados.');

        $conexao = (string) $this->option('conexao');

        return $conexao === '' || $problemas !== [] ? $problemas : $this->restaurar($dump, $conexao, array_keys($linhas));
    }

    private function zip(string $pasta): string
    {
        if ($arquivo = (string) $this->option('arquivo')) {
            return $arquivo;
        }
        $disco = Storage::disk((string) config('backup.backup.destination.disks')[0]);
        $zips = array_filter($disco->files((string) config('backup.backup.name')), fn (string $f) => str_ends_with($f, '.zip'));
        if ($zips === []) {
            throw new \RuntimeException('Nenhuma cópia de segurança encontrada.');
        }
        usort($zips, fn ($a, $b) => $disco->lastModified($b) <=> $disco->lastModified($a));
        $this->copiaDe = (int) $disco->lastModified($zips[0]);
        $destino = $pasta.'/copia.zip';
        $origem = $disco->readStream($zips[0]);
        $saida = fopen($destino, 'wb');
        stream_copy_to_stream($origem, $saida);
        fclose($saida);
        $this->line('Cópia: '.basename($zips[0]));

        return $destino;
    }

    private function extrair(string $zip, string $pasta): string
    {
        $z = new ZipArchive;
        if ($z->open($zip) !== true) {
            throw new \RuntimeException('O arquivo da cópia não abre.');
        }
        if ($senha = (string) config('backup.backup.password')) {
            $z->setPassword($senha);
        }
        for ($i = 0; $i < $z->numFiles; $i++) {
            $nome = (string) $z->getNameIndex($i);
            if (! preg_match('~(^|/)db-dumps/[^/]+\.sql$~', $nome)) {
                continue;
            }
            $dentro = $z->getStream($nome);
            if ($dentro === false) {
                break;
            }
            $saida = fopen($pasta.'/banco.sql', 'wb');
            stream_copy_to_stream($dentro, $saida);
            fclose($saida);
            $z->close();

            return $pasta.'/banco.sql';
        }
        throw new \RuntimeException('O banco de dados não está dentro da cópia, ou a senha dela mudou.');
    }

    /** @return array{0: array<string, int>, 1: bool} tabela => blocos de INSERT, e se o dump chegou ao fim */
    private function ler(string $dump): array
    {
        $linhas = [];
        $fim = '';
        $f = fopen($dump, 'rb');
        while (($l = fgets($f)) !== false) {
            if (preg_match('/^CREATE TABLE (?:IF NOT EXISTS )?`([^`]+)`/', $l, $m)) {
                $linhas[$m[1]] ??= 0;
            } elseif (preg_match('/^INSERT INTO `([^`]+)`/', $l, $m)) {
                $linhas[$m[1]] = ($linhas[$m[1]] ?? 0) + 1;
            }
            if (trim($l) !== '') {
                $fim = substr($l, 0, 200);
            }
        }
        fclose($f);

        // A cópia é feita sem comentários, então "Dump completed" não aparece. A última linha é a que devolve os
        // avisos do banco ao que eram: SQL_NOTES no MySQL, NOTE_VERBOSITY no MariaDB novo.
        return [$linhas, preg_match('/SET (?:SQL_NOTES|NOTE_VERBOSITY)=@OLD_|Dump completed/', $fim) === 1];
    }

    /**
     * @param  array<int, string>  $tabelas
     * @return array<int, string>
     */
    private function restaurar(string $dump, string $conexao, array $tabelas): array
    {
        $c = config("database.connections.{$conexao}");
        if ($conexao === config('database.default') || ! is_array($c) || $c['database'] === DB::getDatabaseName()) {
            return ['Informe a conexão de um banco separado: o banco em uso nunca é tocado.'];
        }
        if (DB::connection($conexao)->getSchemaBuilder()->getTables($c['database']) !== []) {
            return ['O banco do ensaio precisa estar vazio.'];
        }
        $credencial = dirname($dump).'/acesso.cnf';
        file_put_contents($credencial, sprintf("[client]\nhost=%s\nport=%s\nuser=%s\npassword=\"%s\"\n", $c['host'], $c['port'] ?? 3306, $c['username'], addcslashes((string) $c['password'], '"\\')));
        chmod($credencial, 0600);
        $p = \Illuminate\Support\Facades\Process::timeout(3600)->input(fopen($dump, 'rb'))->run(['mysql', '--defaults-extra-file='.$credencial, (string) $c['database']]);
        if ($p->failed()) {
            return ['A restauração parou: '.mb_substr(trim($p->errorOutput()), 0, 300)];
        }
        $voltaram = array_map(fn ($t) => (string) $t['name'], DB::connection($conexao)->getSchemaBuilder()->getTables($c['database']));
        $problemas = ($faltam = array_diff($tabelas, $voltaram)) === [] ? [] : ['Não voltaram: '.implode(', ', $faltam).'.'];
        foreach (['users', 'business', 'transactions', 'transaction_payments', 'contacts', 'products'] as $t) {
            if (in_array($t, $voltaram, true) && DB::connection($conexao)->table($t)->count() === 0 && DB::table($t)->exists()) {
                $problemas[] = "A tabela {$t} voltou vazia.";
            }
        }
        $this->line(count($voltaram).' tabelas restauradas.');

        return $problemas;
    }
}
