<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vários modelos por tipo de documento (US-FISIO-088): além do principal da clínica (`nome` nulo),
 * modelos com nome ("Atestado de retorno ao trabalho") e, se `user_id` preenchido, só daquele
 * profissional. O principal continua único por empresa e tipo — garantido no código
 * (ModelosDeDocumento::salvar), porque o MySQL não trata NULL como igual num índice único.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fisio_document_templates')) {
            return;
        }
        Schema::table('fisio_document_templates', function (Blueprint $t) {
            if (! Schema::hasColumn('fisio_document_templates', 'nome')) {
                $t->string('nome', 80)->nullable()->after('kind')->comment('null = modelo principal da clínica');
            }
            if (! Schema::hasColumn('fisio_document_templates', 'user_id')) {
                $t->unsignedInteger('user_id')->nullable()->after('nome')->comment('preenchido = modelo só deste profissional');
                $t->foreign('user_id', 'fisio_doc_tpl_user_fk')->references('id')->on('users');
            }
        });
        if (Schema::hasIndex('fisio_document_templates', 'fisio_doc_tpl_biz_kind_uq')) {
            Schema::table('fisio_document_templates', function (Blueprint $t) {
                $t->index(['business_id', 'kind'], 'fisio_doc_tpl_biz_kind_idx');
                $t->dropUnique('fisio_doc_tpl_biz_kind_uq');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('fisio_document_templates')) {
            return;
        }
        if (Schema::hasColumn('fisio_document_templates', 'nome')) {
            \Illuminate\Support\Facades\DB::table('fisio_document_templates')->whereNotNull('nome')->delete();
        }
        Schema::table('fisio_document_templates', function (Blueprint $t) {
            if (Schema::hasColumn('fisio_document_templates', 'user_id')) {
                $t->dropForeign('fisio_doc_tpl_user_fk');
                $t->dropColumn('user_id');
            }
            if (Schema::hasColumn('fisio_document_templates', 'nome')) {
                $t->dropColumn('nome');
            }
        });
        if (! Schema::hasIndex('fisio_document_templates', 'fisio_doc_tpl_biz_kind_uq')) {
            Schema::table('fisio_document_templates', function (Blueprint $t) {
                $t->unique(['business_id', 'kind'], 'fisio_doc_tpl_biz_kind_uq');
                $t->dropIndex('fisio_doc_tpl_biz_kind_idx');
            });
        }
    }
};
