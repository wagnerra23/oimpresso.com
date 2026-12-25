<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O uso por credencial (Conector › Credenciais) soma um mês de chamadas de cada uma. Só índice, e sem ele a
 * tela só abre mais devagar: por isso nunca segura a tabela nem para uma publicação.
 */
return new class extends Migration
{
    private const NOME = 'licenca_log_client_id_created_at_index';

    /** Acima disto o índice demora demais para a janela de uma publicação. */
    private const LINHAS = 2000000;

    private const ESPERA_SEGUNDOS = 3;

    /** Tabela grande demais: fica pendente, sem ser marcada como feita. */
    public function shouldRun(): bool
    {
        return DB::getDriverName() !== 'mysql' || $this->linhas() <= self::LINHAS;
    }

    public function up(): void
    {
        if (! Schema::hasColumn('licenca_log', 'client_id') || Schema::hasIndex('licenca_log', self::NOME)) {
            return;
        }
        if (DB::getDriverName() !== 'mysql') {
            Schema::table('licenca_log', fn (Blueprint $t) => $t->index(['client_id', 'created_at'], self::NOME));

            return;
        }

        $antes = (int) DB::selectOne('SELECT @@SESSION.lock_wait_timeout AS s')->s;
        DB::statement('SET SESSION lock_wait_timeout = '.self::ESPERA_SEGUNDOS);
        try {
            // LOCK=NONE: a gravação continua durante a criação; se o banco não puder fazer assim, recusa.
            DB::statement('ALTER TABLE licenca_log ADD INDEX '.self::NOME.' (client_id, created_at), ALGORITHM=INPLACE, LOCK=NONE');
        } catch (QueryException $e) {
            // 1205: alguém usava a tabela. 1845 e 1846: não dá para criar sem segurar a tabela.
            if (! in_array((int) ($e->errorInfo[1] ?? 0), [1205, 1845, 1846], true)) {
                throw $e;
            }
            report($e);
        } finally {
            DB::statement('SET SESSION lock_wait_timeout = '.$antes);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('licenca_log') && Schema::hasIndex('licenca_log', self::NOME)) {
            Schema::table('licenca_log', fn (Blueprint $t) => $t->dropIndex(self::NOME));
        }
    }

    private function linhas(): int
    {
        return (int) (DB::selectOne(
            'SELECT TABLE_ROWS AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            ['licenca_log'],
        )->n ?? 0);
    }
};
