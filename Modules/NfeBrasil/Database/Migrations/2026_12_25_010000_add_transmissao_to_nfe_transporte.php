<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transmissão do MDF-e e do CT-e e busca do CT-e do frete (US-FISCAL-029, ADR 0444). Só acrescenta: colunas
 * novas e vazias nos rascunhos, a tabela de eventos e a dos CT-e recebidos. Nenhum dado gravado muda.
 */
return new class extends Migration
{
    private const MDFE = ['ambiente', 'xml_path', 'municipio_descarregamento', 'tipo_rodado', 'tipo_carroceria', 'valor_carga'];

    private const CTE = ['ambiente', 'xml_path', 'uf_inicio', 'uf_fim', 'expedidor_contact_id', 'recebedor_contact_id', 'rntrc', 'peso_kg',
        'valor_prestacao', 'cst_icms', 'aliquota_icms', 'valor_icms'];

    public function up(): void
    {
        if (Schema::hasTable('nfe_mdfes') && ! Schema::hasColumn('nfe_mdfes', 'ambiente')) {
            Schema::table('nfe_mdfes', function (Blueprint $t) {
                $t->unsignedTinyInteger('ambiente')->nullable()->comment('1 = produção, 2 = homologação');
                $t->string('xml_path', 191)->nullable();
                $t->string('municipio_descarregamento', 100)->nullable();
                $t->char('tipo_rodado', 2)->nullable();
                $t->char('tipo_carroceria', 2)->nullable();
                $t->decimal('valor_carga', 15, 2)->nullable();
            });
        }
        if (Schema::hasTable('nfe_ctes') && ! Schema::hasColumn('nfe_ctes', 'ambiente')) {
            Schema::table('nfe_ctes', function (Blueprint $t) {
                $t->unsignedTinyInteger('ambiente')->nullable()->comment('1 = produção, 2 = homologação');
                $t->string('xml_path', 191)->nullable();
                $t->char('uf_inicio', 2)->nullable();
                $t->char('uf_fim', 2)->nullable();
                $t->unsignedInteger('expedidor_contact_id')->nullable();
                $t->unsignedInteger('recebedor_contact_id')->nullable();
                $t->string('rntrc', 8)->nullable();
                $t->decimal('peso_kg', 12, 3)->nullable();
                $t->decimal('valor_prestacao', 15, 2)->nullable();
                $t->char('cst_icms', 2)->nullable();
                $t->decimal('aliquota_icms', 5, 2)->nullable();
                $t->decimal('valor_icms', 15, 2)->nullable();
            });
        }
        if (! Schema::hasTable('nfe_transporte_eventos')) {
            Schema::create('nfe_transporte_eventos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->foreign('business_id')->references('id')->on('business');
                $t->enum('documento', ['mdfe', 'cte']);
                $t->unsignedBigInteger('documento_id');
                $t->char('tipo', 6)->comment('110111 cancelamento, 110112 encerramento, 110114 condutor');
                $t->unsignedTinyInteger('sequencia')->default(1);
                $t->boolean('aceito')->default(false);
                $t->string('cstat', 5)->nullable();
                $t->text('motivo')->nullable();
                $t->string('protocolo', 20)->nullable();
                $t->string('xml_path', 191)->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['documento', 'documento_id'], 'nfe_transp_ev_doc_idx');
            });
        }
        if (! Schema::hasTable('nfe_cte_recebidos')) {
            Schema::create('nfe_cte_recebidos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->foreign('business_id')->references('id')->on('business');
                $t->string('chave_44', 44);
                $t->unsignedBigInteger('nsu')->nullable();
                $t->string('cnpj_emitente', 14);
                $t->string('nome_emitente', 191)->nullable();
                $t->unsignedInteger('numero')->nullable();
                $t->char('cfop', 4)->nullable();
                $t->boolean('pago_por_nos')->default(false)->comment('A empresa é a tomadora: o frete é custo dela');
                $t->decimal('valor_prestacao', 15, 2)->default(0);
                $t->decimal('valor_icms', 15, 2)->default(0);
                $t->string('percurso', 191)->nullable();
                $t->json('chaves_nfe')->nullable();
                $t->dateTime('emitido_em')->nullable();
                $t->dateTime('cancelado_em')->nullable();
                $t->string('xml_path', 191)->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'chave_44'], 'nfe_cte_receb_biz_chave_unique');
            });
        }
        if (! Schema::hasTable('nfe_cte_nsu_state')) {
            Schema::create('nfe_cte_nsu_state', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->unique();
                $t->foreign('business_id')->references('id')->on('business');
                $t->unsignedBigInteger('last_nsu')->default(0);
                $t->dateTime('proxima_consulta_em')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nfe_cte_nsu_state');
        Schema::dropIfExists('nfe_cte_recebidos');
        Schema::dropIfExists('nfe_transporte_eventos');
        foreach (['nfe_mdfes' => self::MDFE, 'nfe_ctes' => self::CTE] as $tabela => $colunas) {
            if (Schema::hasColumn($tabela, 'ambiente')) {
                Schema::table($tabela, fn (Blueprint $t) => $t->dropColumn($colunas));
            }
        }
    }
};
