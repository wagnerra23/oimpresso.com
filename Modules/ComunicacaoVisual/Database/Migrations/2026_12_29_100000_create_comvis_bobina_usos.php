<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Metro real da bobina (US-COMVIS-086): `comvis_bobina_usos` é uma impressão na bobina, com o previsto, o que a máquina usou,
 * o que se perdeu e a sobra do rolo; `comvis_bobina_usos_os` é a parte de cada OS. Só acrescenta; a função nasce desligada em
 * `comvis_recursos`. A saída do estoque é a de sempre, em `comvis_consumos`, com a origem `bobina:{id}`.
 *
 * Multi-tenant Tier 0 (ADR 0093): business_id com FK e índice nas duas.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('comvis_bobina_usos')) {
            Schema::create('comvis_bobina_usos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('material_id');
                $t->unsignedBigInteger('arranjo_id')->nullable()->comment('pcp_arranjos, quando juntou peças de várias OS');
                $t->decimal('largura_m', 8, 3)->comment('largura do rolo no dia');
                $t->decimal('metros_previstos', 10, 3);
                $t->decimal('metros_usados', 10, 3)->comment('tudo o que saiu do rolo, com o perdido');
                $t->decimal('metros_perdidos', 10, 3)->default(0)->comment('parte dos usados que não virou peça');
                $t->string('refugo_motivo', 60)->nullable();
                $t->string('lote', 60)->nullable();
                $t->decimal('sobra_m', 10, 3)->nullable()->comment('o que ficou no rolo, medido');
                $t->decimal('sobra_esperada_m', 10, 3)->nullable()->comment('sobra anterior do mesmo lote menos os metros usados');
                $t->unsignedBigInteger('retalho_id')->nullable();
                $t->uuid('chave')->comment('o mesmo envio não registra duas vezes');
                $t->unsignedInteger('user_id')->nullable();
                $t->timestamp('desfeito_em')->nullable();
                $t->unsignedInteger('desfeito_por')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'chave'], 'uq_cv_bobina_usos_chave');
                $t->index(['business_id', 'material_id', 'lote'], 'idx_cv_bobina_usos_biz_mat');
                $t->foreign('business_id', 'fk_cv_bobina_usos_business')->references('id')->on('business')->onDelete('cascade');
                $t->foreign('material_id', 'fk_cv_bobina_usos_material')->references('id')->on('comvis_materiais')->onDelete('cascade');
                $t->foreign('retalho_id', 'fk_cv_bobina_usos_retalho')->references('id')->on('comvis_retalhos')->onDelete('set null');
            });
        }
        if (! Schema::hasTable('comvis_bobina_usos_os')) {
            Schema::create('comvis_bobina_usos_os', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('uso_id');
                $t->unsignedBigInteger('os_id');
                $t->decimal('metros_previstos', 10, 3);
                $t->decimal('metros', 10, 3)->comment('parte da OS nos metros usados');
                $t->decimal('m2', 10, 3)->comment('parte da OS no que saiu do estoque, com o perdido');
                $t->decimal('m2_perdido', 10, 3)->default(0);
                $t->decimal('m2_feito', 10, 3)->comment('área de peça que ficou pronta');
                $t->timestamps();
                $t->unique(['uso_id', 'os_id'], 'uq_cv_bobina_usos_os');
                $t->index(['business_id', 'os_id'], 'idx_cv_bobina_usos_os_biz');
                $t->foreign('business_id', 'fk_cv_bobina_usos_os_business')->references('id')->on('business')->onDelete('cascade');
                $t->foreign('uso_id', 'fk_cv_bobina_usos_os_uso')->references('id')->on('comvis_bobina_usos')->onDelete('cascade');
                $t->foreign('os_id', 'fk_cv_bobina_usos_os_os')->references('id')->on('comvis_os')->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('comvis_bobina_usos_os');
        Schema::dropIfExists('comvis_bobina_usos');
    }
};
