<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * Para o teste que abre outros processos e por isso precisa gravar de verdade (sem DatabaseTransactions).
 * Anota o último id de cada tabela ao nascer e, no fim, apaga só o que veio depois.
 */
final class DadosGravados
{
    /** @var array<string,int> */
    private array $ultimos = [];

    public function __construct()
    {
        $tabelas = DB::select("SELECT c.TABLE_NAME AS t FROM information_schema.COLUMNS c JOIN information_schema.TABLES b
            ON b.TABLE_SCHEMA = c.TABLE_SCHEMA AND b.TABLE_NAME = c.TABLE_NAME AND b.TABLE_TYPE = 'BASE TABLE'
            WHERE c.TABLE_SCHEMA = DATABASE() AND c.COLUMN_NAME = 'id' AND c.EXTRA LIKE '%auto_increment%'");
        foreach ($tabelas as $l) {
            $this->ultimos[$l->t] = (int) DB::table($l->t)->max('id');
        }
    }

    public function apagar(): void
    {
        $usuario = $this->ultimos['users'];
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            DB::table('model_has_roles')->where('model_id', '>', $usuario)->delete();
            DB::table('role_has_permissions')->where('role_id', '>', $this->ultimos['roles'])->delete();
            foreach ($this->ultimos as $tabela => $ultimo) {
                DB::table($tabela)->where('id', '>', $ultimo)->delete();
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
