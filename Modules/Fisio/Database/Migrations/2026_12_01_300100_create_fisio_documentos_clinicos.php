<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Documentos da clínica (US-FISIO-085..090): o que a clínica EMITE para o paciente — declaração de
 * comparecimento, receituário fisioterapêutico, atestado, solicitação de exames e encaminhamento.
 * (O que o paciente TRAZ mora em `fisio_patient_documents`, US-FISIO-063.)
 *
 * `fisio_document_templates` guarda o texto que a clínica ajustou por tipo; sem linha, vale o modelo
 * padrão do código (ModelosDeDocumento::PADRAO). `fisio_issued_documents` guarda cada emissão com o
 * texto já pronto e os campos usados (`conteudo`), para a reimpressão sair igual à primeira. O hash
 * SHA-256 do conteúdo vai no PDF e no prontuário.
 *
 * Emissão não muda nem some (Res. COFFITO 414/2012; Lei 13.787/2018): trigger recusa UPDATE e
 * DELETE em `fisio_issued_documents`, igual ao `fisio_records` assinado.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fisio_document_templates')) {
            Schema::create('fisio_document_templates', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->string('kind', 30)->comment('comparecimento | receituario | atestado | solicitacao_exames | encaminhamento');
                $t->text('body');
                $t->unsignedInteger('updated_by')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'kind'], 'fisio_doc_tpl_biz_kind_uq');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('updated_by')->references('id')->on('users');
            });
        }

        if (! Schema::hasTable('fisio_issued_documents')) {
            Schema::create('fisio_issued_documents', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->foreignId('patient_id')->constrained('fisio_patients');
                $t->string('kind', 30);
                $t->json('conteudo')->nullable();
                $t->char('hash', 64)->nullable();
                $t->unsignedInteger('issued_by');
                $t->string('issued_crefito', 40)->nullable();
                $t->string('origem', 15)->default('ficha')->comment('ficha | recepcao');
                $t->timestamp('created_at')->nullable();
                $t->index(['business_id', 'patient_id'], 'fisio_issued_docs_biz_pac_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('issued_by')->references('id')->on('users');
            });
        }

        // Triggers só existem em MySQL; na lane sqlite os contratos do Fisio fazem skip (ADR 0358).
        if (DB::getDriverName() === 'mysql') {
            $msg = "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Documento emitido não muda nem é apagado. Emita um novo.'";
            foreach (['UPDATE', 'DELETE'] as $op) {
                $nome = 'trg_fisio_issued_documents_no_'.strtolower($op);
                DB::unprepared("DROP TRIGGER IF EXISTS {$nome}");
                DB::unprepared("CREATE TRIGGER {$nome} BEFORE {$op} ON fisio_issued_documents FOR EACH ROW BEGIN {$msg}; END");
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            foreach (['update', 'delete'] as $op) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_fisio_issued_documents_no_{$op}");
            }
        }
        Schema::dropIfExists('fisio_issued_documents');
        Schema::dropIfExists('fisio_document_templates');
    }
};
