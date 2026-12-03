<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Prontuário que o profissional trouxe de outro sistema (E1-09 · ADR 0478): FHIR (Bundle JSON) ou
 * PDF. O arquivo fica EXATAMENTE como chegou (sha256 confere no download), com a autoria e a
 * assinatura que ele traz listadas à parte. Só inclusão: não muda e não se apaga (trigger).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('np_importacoes')) {
            Schema::create('np_importacoes', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                // Paciente local (mesmo sentido de np_auditoria.paciente_id); sem FK (D1).
                $t->unsignedBigInteger('paciente_id');
                $t->string('formato', 10)->comment('fhir | pdf');
                $t->string('nome_arquivo', 191);
                $t->char('sha256', 64);
                $t->longText('conteudo')->nullable()->comment('Bundle FHIR como chegou (formato fhir)');
                $t->string('caminho', 255)->nullable()->comment('arquivo PDF como chegou, no disco privado (formato pdf)');
                $t->json('resumo')->comment('tipos e quantos recursos; autores e assinaturas encontrados');
                $t->unsignedInteger('importado_por');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'paciente_id', 'created_at'], 'np_import_biz_pac_idx');
                $t->foreign('business_id')->references('id')->on('business');
            });
        }
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (['UPDATE', 'DELETE'] as $op) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_np_importacoes_no_{$op}");
                DB::unprepared("CREATE TRIGGER trg_np_importacoes_no_{$op} BEFORE {$op} ON np_importacoes FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'np_importacoes so aceita inclusao (ADR 0478).'");
            }
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (['UPDATE', 'DELETE'] as $op) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_np_importacoes_no_{$op}");
            }
        }
        Schema::dropIfExists('np_importacoes');
    }
};
