<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Documentos psicológicos da Res. CFP 06/2019 (US-PSI-005 · ADR 0461 D4): declaração, atestado
 * psicológico, relatório e relatório multiprofissional. Conteúdo cifrado com a chave da empresa;
 * o CRP é carimbado na emissão. Só inclusão: documento errado se corrige emitindo outro.
 * A assinatura ICP-Brasil vive no serviço único do LinhaCuidado (`psicologia-documento`).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('psi_documentos')) {
            Schema::create('psi_documentos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->unsignedBigInteger('autor_id')->comment('psi_psicologos.id');
                $t->string('tipo', 30)->comment('config psicologia.tipos_documento (Res. CFP 06/2019)');
                $t->string('crp', 20)->comment('carimbado na emissão');
                $t->char('uf', 2);
                $t->date('emitido_em');
                $t->longText('conteudo')->comment('finalidade e texto, cifrados com a chave da empresa');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'paciente_id', 'autor_id'], 'psi_documentos_biz_pac_autor_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('autor_id')->references('id')->on('psi_psicologos');
            });
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_psi_documentos_no_UPDATE');
            DB::unprepared("CREATE TRIGGER trg_psi_documentos_no_UPDATE BEFORE UPDATE ON psi_documentos FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'psi_documentos so aceita inclusao (ADR 0461 D4).'");
            DB::unprepared('DROP TRIGGER IF EXISTS trg_psi_documentos_no_DELETE');
            DB::unprepared("CREATE TRIGGER trg_psi_documentos_no_DELETE BEFORE DELETE ON psi_documentos FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'psi_documentos nao se apaga (Res. CFP 06/2019).'");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_psi_documentos_no_UPDATE');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_psi_documentos_no_DELETE');
        }
        Schema::dropIfExists('psi_documentos');
    }
};
