<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * US-JURIDICO-011 · o associado autoriza e revoga o advogado pelo app do paciente, sem intermediário.
 *
 *  - `registrada_por` passa a aceitar null: quando o próprio associado concede no app não há usuário do sistema por trás
 *    (o meio gravado é `app`). A equipe continua gravando o seu id.
 *  - `revogada_pelo_associado`: a revogação foi feita pelo titular no app (true) ou registrada pela equipe (false).
 *
 * O trigger `trg_jr_autorizacoes_no_UPDATE` (lote J1) não olha estas colunas: a revogação continua sendo a única
 * mudança aceita. Idempotente: só altera o que ainda não está como deve.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('jr_autorizacoes')) {
            return;
        }

        // MySQL: MODIFY só da nulidade, a FK para users continua. No SQLite o Juridico não roda (triggers e schema do
        // UltimatePOS, ADR 0358) e os testes do módulo pulam ali.
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true) && ! $this->aceitaNulo('jr_autorizacoes', 'registrada_por')) {
            Schema::table('jr_autorizacoes', function (Blueprint $t) {
                $t->unsignedInteger('registrada_por')->nullable()->change();
            });
        }

        if (! Schema::hasColumn('jr_autorizacoes', 'revogada_pelo_associado')) {
            Schema::table('jr_autorizacoes', function (Blueprint $t) {
                $t->boolean('revogada_pelo_associado')->default(false)->after('motivo_revogacao')
                    ->comment('revogada pelo próprio associado no app (US-JURIDICO-011)');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('jr_autorizacoes', 'revogada_pelo_associado')) {
            Schema::table('jr_autorizacoes', fn (Blueprint $t) => $t->dropColumn('revogada_pelo_associado'));
        }
        // `registrada_por` fica nullable: voltar para NOT NULL quebraria as autorizações dadas pelo app.
    }

    private function aceitaNulo(string $tabela, string $coluna): bool
    {
        foreach (Schema::getColumns($tabela) as $c) {
            if (($c['name'] ?? null) === $coluna) {
                return (bool) ($c['nullable'] ?? false);
            }
        }

        return false;
    }
};
