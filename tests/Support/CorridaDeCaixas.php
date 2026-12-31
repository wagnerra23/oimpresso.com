<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use PDO;
use Symfony\Component\Process\Process;

/**
 * Dois ou mais caixas ao mesmo tempo, em processos PHP e conexões MySQL de verdade (padrão do UltimaPecaDoisCaixasTest).
 *
 * O teste não pode usar DatabaseTransactions: os outros processos só enxergam o que foi confirmado. Por isso esta classe
 * anota o último id de cada tabela ao nascer e, em `limpar()`, apaga o que veio depois e devolve a linha da empresa.
 *
 * Como a corrida é forçada: uma conexão segura as linhas de `$presas`; os processos andam até a fila, cada um já com a
 * leitura antiga do banco que o código fizer; só então as linhas são soltas.
 */
final class CorridaDeCaixas
{
    /** @var array<string, int> */
    private array $ultimos = [];

    /** @var list<object> */
    private array $empresas;

    /** @var list<string> corpo cru de cada resposta, para a mensagem de falha */
    public array $respostas = [];

    /** @var array<string, mixed> configuração que os processos usam, como o cache que eles dividem */
    public array $config = [];

    public function __construct()
    {
        $tabelas = DB::select("SELECT c.TABLE_NAME AS t FROM information_schema.COLUMNS c JOIN information_schema.TABLES b ON b.TABLE_SCHEMA = c.TABLE_SCHEMA AND b.TABLE_NAME = c.TABLE_NAME
            WHERE c.TABLE_SCHEMA = DATABASE() AND b.TABLE_TYPE = 'BASE TABLE' AND c.COLUMN_NAME = 'id' AND c.EXTRA LIKE '%auto_increment%'");
        foreach ($tabelas as $t) {
            $this->ultimos[$t->t] = (int) DB::table($t->t)->max('id');
        }
        $this->empresas = DB::table('business')->whereIn('id', [98, 99])->get()->all();
    }

    /**
     * Solta os pedidos juntos.
     *
     * @param  list<array{0: string, 1: array<string, mixed>, 2?: array<string, string>, 3?: array<string, string>, 4?: string}>  $pedidos  endereço, corpo, cabeçalhos (HTTP_…), cookies e método (POST)
     * @param  string|null  $presas  SELECT das linhas que seguram a fila, sem o FOR UPDATE; nulo = só solta ao mesmo tempo
     * @param  bool  $emOrdem  cada pedido só começa quando o anterior já está na fila: a ordem de chegada é a da lista
     * @return list<array<string, mixed>> `http`, `status` e `corpo` de cada um, na ordem
     */
    public function juntos(int $userId, array $pedidos, ?string $presas, bool $emOrdem = false): array
    {
        $c = config('database.connections.'.config('database.default'));
        $trava = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['database']}", $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $trava->beginTransaction();
        if ($presas !== null) {
            $trava->query($presas.' FOR UPDATE')->fetchAll();
        }
        $naFila = fn (): int => (int) $trava->query("SELECT COUNT(*) FROM information_schema.innodb_trx t JOIN information_schema.processlist p ON p.id = t.trx_mysql_thread_id
            WHERE t.trx_state = 'LOCK WAIT' AND p.db = DATABASE()")->fetchColumn()
            + (int) $trava->query("SELECT COUNT(*) FROM information_schema.processlist WHERE state = 'User lock' AND db = DATABASE()")->fetchColumn(); // fila por nome (GET_LOCK)
        $processos = [];
        foreach ($pedidos as $p) {
            $um = new Process([PHP_BINARY, base_path('tests/Support/pedido_em_outro_processo.php'),
                json_encode(['user' => $userId, 'config' => $this->config, 'uri' => $p[0], 'body' => $p[1], 'server' => ($p[2] ?? []) + ['HTTP_ACCEPT' => 'application/json'], 'cookies' => $p[3] ?? [], 'metodo' => $p[4] ?? 'POST'], JSON_THROW_ON_ERROR)],
                base_path(), null, null, 120);
            $um->start();
            $processos[] = $um;
            for ($t = 0; $emOrdem && $presas !== null && $t < 300 && $um->isRunning() && $naFila() < count($processos); $t++) {
                usleep(100_000);
            }
        }
        for ($t = 0; $presas !== null && $t < 300 && $naFila() < count(array_filter($processos, fn (Process $p) => $p->isRunning())); $t++) {
            usleep(100_000);
        }
        if ($presas !== null) {
            expect($naFila())->toBeGreaterThan(0, 'nenhum pedido chegou à fila: '.$processos[0]->getOutput().$processos[0]->getErrorOutput());
        }
        $trava->rollBack();

        return array_map(function (Process $p): array {
            $p->wait();
            preg_match('/^@@(.+)$/m', $p->getOutput(), $m);
            $this->respostas[] = $m[1] ?? $p->getOutput().$p->getErrorOutput();

            return json_decode($m[1] ?? '{}', true) ?: ['http' => 0];
        }, $processos);
    }

    /** Apaga o que nasceu depois do início. Só linhas novas, em qualquer tabela com `id`. */
    public function limpar(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach (['model_has_roles', 'model_has_permissions'] as $pivo) {
                DB::table($pivo)->where('model_type', 'App\\User')->where('model_id', '>', $this->ultimos['users'])->delete();
            }
            DB::table('role_has_permissions')->where('role_id', '>', $this->ultimos['roles'])->delete();
            foreach ($this->ultimos as $tabela => $ultimo) {
                DB::table($tabela)->where('id', '>', $ultimo)->delete();
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        }
        foreach ($this->empresas as $e) {
            DB::table('business')->where('id', $e->id)->update((array) $e);
        }
    }
}
