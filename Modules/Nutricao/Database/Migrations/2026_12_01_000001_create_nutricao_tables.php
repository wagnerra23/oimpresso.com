<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Camada de dados do Nutricao (ADR 0461 D4 · US-NUT-001/002).
 *
 *  - nut_registros      → prontuário nutricional da Res. CFN 594/2017: anamnese, diagnóstico
 *                          nutricional, conduta e evolução. Só inclusão: corrigir é um registro novo
 *                          que aponta o anterior (`retifica_id`); o banco recusa UPDATE e DELETE.
 *  - nut_antropometrias → peso, altura e cintura por data (o IMC é calculado). Só inclusão.
 *
 * Toda tabela tem business_id com FK (ADR 0093). O plano é o `lc_planos.id` do LinhaCuidado e o
 * paciente é o mesmo id do NucleoPaciente: lidos só pelos Models do módulo dono, sem FK para tabela
 * de outro módulo (ADR 0461 D5). Quem escreveu fica gravado com o CRN da hora do registro.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nut_registros')) {
            Schema::create('nut_registros', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                // Plano e paciente do LinhaCuidado; sem FK: lidos pelo Model do dono (ADR 0461 D5).
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->string('tipo', 12)->comment('anamnese|diagnostico|conduta|evolucao (Res. CFN 594/2017)');
                $t->text('texto');
                $t->unsignedBigInteger('retifica_id')->nullable()->comment('registro corrigido por este; o original fica');
                $t->unsignedInteger('autor_id');
                $t->string('crn_registro', 20)->comment('CRN do autor na hora do registro');
                $t->char('crn_uf', 2);
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'plano_id', 'created_at'], 'nut_registros_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('autor_id')->references('id')->on('users');
                $t->foreign('retifica_id')->references('id')->on('nut_registros');
            });
        }

        if (! Schema::hasTable('nut_antropometrias')) {
            Schema::create('nut_antropometrias', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->date('medido_em');
                $t->decimal('peso_kg', 5, 2);
                $t->decimal('altura_cm', 5, 1);
                $t->decimal('cintura_cm', 5, 1)->nullable();
                $t->string('observacao', 500)->nullable();
                $t->unsignedInteger('autor_id');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'plano_id', 'medido_em'], 'nut_antropometrias_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('autor_id')->references('id')->on('users');
            });
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (['nut_registros', 'nut_antropometrias'] as $tabela) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_UPDATE");
                DB::unprepared("CREATE TRIGGER trg_{$tabela}_no_UPDATE BEFORE UPDATE ON {$tabela} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela} so aceita inclusao (Res. CFN 594/2017).'");
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_DELETE");
                DB::unprepared("CREATE TRIGGER trg_{$tabela}_no_DELETE BEFORE DELETE ON {$tabela} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela} nao se apaga (Res. CFN 594/2017).'");
            }
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (['nut_registros', 'nut_antropometrias'] as $tabela) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_UPDATE");
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_DELETE");
            }
        }
        Schema::dropIfExists('nut_antropometrias');
        Schema::dropIfExists('nut_registros');
    }
};