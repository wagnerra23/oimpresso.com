<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contagem de estoque na tela (UC-VLOJ-116 a 129).
 *
 * `estoque_contagens` ganha o setor contado: categoria, marca, coleção ou a lista de peças da sugestão do dia
 * (`variacoes_alvo`). Tudo nulo = a loja inteira, como antes.
 *
 * `estoque_contagem_leituras` guarda cada leitura: quem contou, quanto e quando. O item só guarda o último que mexeu, e
 * "quem contou não aprova" precisa de todos. `chave_envio` evita somar duas vezes a leitura reenviada por falha de rede.
 *
 * Tier 0 (ADR 0093): `business_id` na tabela nova.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('estoque_contagens') && ! Schema::hasColumn('estoque_contagens', 'variacoes_alvo')) {
            Schema::table('estoque_contagens', function (Blueprint $t) {
                $t->unsignedInteger('category_id')->nullable()->after('descricao');
                $t->unsignedInteger('brand_id')->nullable()->after('category_id');
                $t->string('colecao', 191)->nullable()->after('brand_id');
                $t->json('variacoes_alvo')->nullable()->after('colecao');
            });
        }
        if (! Schema::hasTable('estoque_contagem_leituras')) {
            Schema::create('estoque_contagem_leituras', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('contagem_id');
                $t->unsignedInteger('variation_id');
                $t->unsignedInteger('user_id');
                $t->string('modo', 15);
                $t->decimal('quantidade', 22, 4)->default(0);
                $t->string('chave_envio', 64)->nullable();
                $t->timestamp('created_at')->nullable();

                $t->unique(['contagem_id', 'chave_envio'], 'est_cont_leit_chave_uq');
                $t->index(['contagem_id', 'user_id'], 'est_cont_leit_user_idx');
                $t->index('business_id', 'est_cont_leit_biz_idx');
                $t->foreign('contagem_id', 'est_cont_leit_cont_fk')->references('id')->on('estoque_contagens')->onDelete('cascade');
                $t->foreign('business_id', 'est_cont_leit_biz_fk')->references('id')->on('business')->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('estoque_contagem_leituras');
        if (Schema::hasColumn('estoque_contagens', 'variacoes_alvo')) {
            Schema::table('estoque_contagens', function (Blueprint $t) {
                $t->dropColumn(['category_id', 'brand_id', 'colecao', 'variacoes_alvo']);
            });
        }
    }
};
