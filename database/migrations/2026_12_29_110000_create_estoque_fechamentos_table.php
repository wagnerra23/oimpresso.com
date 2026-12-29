<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Histórico do mês fechado e reaberto pela própria empresa (US-ESTOQUE-080). Cada linha diz até quando ficou fechado
 * (`ate`, nulo = nada); vale a última. O banco recusa mudar ou apagar linha: reabrir é uma linha nova, com motivo.
 *
 * Tier 0 (ADR 0093): `business_id` indexado e com FK. O cascade só age se a empresa inteira for excluída (FK não dispara gatilho).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('estoque_fechamentos')) {
            Schema::create('estoque_fechamentos', function (Blueprint $t): void {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->string('acao', 10);
                $t->char('mes', 7);
                $t->date('ate')->nullable();
                $t->string('motivo', 191)->nullable();
                $t->json('pendencias')->nullable();
                $t->unsignedInteger('created_by');
                $t->timestamp('created_at')->useCurrent();

                $t->index(['business_id', 'id'], 'est_fech_biz_idx');
                $t->foreign('business_id', 'est_fech_biz_fk')->references('id')->on('business')->onDelete('cascade');
            });
        }
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        foreach (['UPDATE', 'DELETE'] as $o) {
            $nome = 'trg_estoque_fechamentos_no_'.strtolower($o);
            DB::unprepared("DROP TRIGGER IF EXISTS {$nome}");
            DB::unprepared("CREATE TRIGGER {$nome} BEFORE {$o} ON estoque_fechamentos FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'estoque_fechamentos so cresce: grave uma linha nova.'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('estoque_fechamentos'); // os gatilhos saem com a tabela
    }
};
