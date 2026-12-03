<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Assembleias da associação (ADR 0470): convocação, presença das associadas e ata.
 *
 *  - Toda tabela tem `business_id` NOT NULL, indexado e com FK (ADR 0093).
 *  - A presença é de uma associada (um `contact`) numa assembleia, uma vez só (UNIQUE).
 *  - A ata gerada vira um documento da associação (`assoc_documentos`, tipo `ata_assembleia`);
 *    a assembleia só aponta para ele.
 *  Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('assoc_assembleias')) {
            Schema::create('assoc_assembleias', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('associacao_id');
                $t->string('tipo', 20)->comment('ordinaria|extraordinaria');
                $t->dateTime('data');
                $t->string('local', 191);
                $t->text('pauta');
                $t->date('edital_publicado_em')->nullable();
                $t->string('situacao', 20)->default('convocada')->comment('convocada|realizada|cancelada');
                $t->unsignedBigInteger('ata_documento_id')->nullable()->comment('ata em assoc_documentos');
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'associacao_id', 'data'], 'assoc_asmb_biz_assoc_data_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('associacao_id')->references('id')->on('assoc_associacoes');
                $t->foreign('ata_documento_id')->references('id')->on('assoc_documentos');
            });
        }

        if (! Schema::hasTable('assoc_assembleia_presencas')) {
            Schema::create('assoc_assembleia_presencas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('assembleia_id');
                $t->unsignedInteger('contact_id')->comment('a associada presente (contact do núcleo)');
                $t->timestamps();
                $t->unique(['business_id', 'assembleia_id', 'contact_id'], 'assoc_asmb_pres_unique');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('assembleia_id')->references('id')->on('assoc_assembleias');
                $t->foreign('contact_id')->references('id')->on('contacts');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assoc_assembleia_presencas');
        Schema::dropIfExists('assoc_assembleias');
    }
};