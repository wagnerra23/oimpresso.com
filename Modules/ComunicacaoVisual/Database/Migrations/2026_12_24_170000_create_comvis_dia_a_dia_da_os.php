<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dia a dia da OS da gráfica (US-COMVIS-035..038): OS parada esperando o cliente, retalho guardado com a medida e
 * peça que o cliente traz, com o estado conferido na entrada. Só acrescenta; as funções nascem desligadas.
 *
 * Multi-tenant Tier 0 (ADR 0093): business_id com FK e índice.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('comvis_os', 'parada_desde')) {
            Schema::table('comvis_os', function (Blueprint $t) {
                $t->date('parada_desde')->nullable()->comment('esperando o cliente desde este dia');
                $t->string('parada_motivo', 20)->nullable()->comment('arte, sinal, material ou outro');
            });
        }
        if (! Schema::hasTable('comvis_retalhos')) {
            Schema::create('comvis_retalhos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('material_id');
                $t->decimal('largura_m', 8, 3);
                $t->decimal('altura_m', 8, 3);
                $t->string('onde', 40)->nullable();
                $t->unsignedBigInteger('os_origem_id')->nullable();
                $t->unsignedBigInteger('os_uso_id')->nullable()->comment('preenchido quando foi usado');
                $t->timestamp('baixado_em')->nullable()->comment('usado ou descartado');
                $t->unsignedInteger('user_id')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'material_id', 'baixado_em'], 'idx_cv_retalhos_biz_mat');
                $t->foreign('business_id', 'fk_cv_retalhos_business')->references('id')->on('business')->onDelete('cascade');
                $t->foreign('material_id', 'fk_cv_retalhos_material')->references('id')->on('comvis_materiais')->onDelete('cascade');
                $t->foreign('os_origem_id', 'fk_cv_retalhos_origem')->references('id')->on('comvis_os')->onDelete('set null');
                $t->foreign('os_uso_id', 'fk_cv_retalhos_uso')->references('id')->on('comvis_os')->onDelete('set null');
            });
        }
        if (! Schema::hasTable('comvis_pecas_do_cliente')) {
            Schema::create('comvis_pecas_do_cliente', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('os_id');
                $t->string('descricao', 150);
                $t->string('placa', 10)->nullable()->comment('veículo para envelopar');
                $t->string('estado', 500)->comment('como chegou: riscos, amassados, ferrugem');
                $t->string('conferido_com', 120)->comment('quem trouxe e concordou com o estado');
                $t->string('dano', 500)->nullable()->comment('dano que aconteceu na gráfica');
                $t->timestamp('dano_em')->nullable();
                $t->timestamp('devolvida_em')->nullable();
                $t->string('devolvida_a', 120)->nullable();
                $t->unsignedInteger('user_id')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'os_id'], 'idx_cv_pecas_cli_biz_os');
                $t->foreign('business_id', 'fk_cv_pecas_cli_business')->references('id')->on('business')->onDelete('cascade');
                $t->foreign('os_id', 'fk_cv_pecas_cli_os')->references('id')->on('comvis_os')->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('comvis_pecas_do_cliente');
        Schema::dropIfExists('comvis_retalhos');
        if (Schema::hasColumn('comvis_os', 'parada_desde')) {
            Schema::table('comvis_os', fn (Blueprint $t) => $t->dropColumn(['parada_desde', 'parada_motivo']));
        }
    }
};
