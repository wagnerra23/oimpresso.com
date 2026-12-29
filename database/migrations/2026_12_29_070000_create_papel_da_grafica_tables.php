<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Papel comprado em kg, acerto e tiragem da ordem, e insumo equivalente (US-ESTOQUE-040 a 042). Tudo atrás de regra por
 * empresa em RegrasDeSuprimentos. Aditiva e idempotente.
 *
 * `produtos_similares` é o cadastro único de "um serve no lugar do outro", o mesmo do balcão de peças: as duas migrations
 * criam a mesma tabela, com as mesmas colunas e nomes, e só a primeira a rodar cria.
 */
return new class extends Migration
{
    private const DO_BALCAO = '2026_12_29_050000_create_balcao_de_pecas_tables';

    public function up(): void
    {
        $this->criar('produtos_similares', function (Blueprint $t) {
            $t->unsignedInteger('variation_a');
            $t->unsignedInteger('variation_b');
            $t->unique(['business_id', 'variation_a', 'variation_b'], 'prod_similar_par_uq');
            $t->index(['business_id', 'variation_b'], 'prod_similar_b_idx');
            $t->foreign('variation_a', 'prod_similar_a_fk')->references('id')->on('variations')->cascadeOnDelete();
            $t->foreign('variation_b', 'prod_similar_b_fk')->references('id')->on('variations')->cascadeOnDelete();
        });

        $this->criar('estoque_papeis', function (Blueprint $t) {
            $t->unsignedInteger('variation_id');
            $t->decimal('gramatura', 10, 2); // g/m²
            $t->decimal('largura_cm', 10, 2);
            $t->decimal('altura_cm', 10, 2);
            $t->decimal('pesado_folhas', 22, 4)->nullable(); // a última conferência na balança
            $t->decimal('pesado_kg', 22, 4)->nullable();
            $t->dateTime('pesado_em')->nullable();
            $t->unique(['business_id', 'variation_id'], 'papel_var_uq');
            $t->foreign('variation_id', 'papel_var_fk')->references('id')->on('variations')->cascadeOnDelete();
        });

        // Base = o que a tiragem usa sem perda nenhuma. Quantidades na unidade do estoque.
        $this->criar('mfg_acertos', function (Blueprint $t) {
            $t->unsignedInteger('transaction_id'); // a ordem (production_purchase)
            $t->unsignedInteger('variation_id');
            $t->decimal('pecas', 22, 4); // boas e perdidas da ordem quando a base foi calculada
            $t->decimal('base', 22, 4);
            $t->decimal('acerto', 22, 4);
            $t->decimal('tiragem_pct', 8, 4);
            $t->decimal('tiragem', 22, 4);
            $t->decimal('acerto_real', 22, 4)->nullable();
            $t->decimal('tiragem_real', 22, 4)->nullable();
            $t->dateTime('apontado_em')->nullable();
            $t->unsignedInteger('apontado_por')->nullable();
            $t->unique(['transaction_id', 'variation_id'], 'mfg_acerto_ordem_uq');
            $t->foreign('transaction_id', 'mfg_acerto_ordem_fk')->references('id')->on('transactions')->cascadeOnDelete();
            $t->foreign('variation_id', 'mfg_acerto_var_fk')->references('id')->on('variations')->cascadeOnDelete();
        });

        // Quem trocou o quê, e quem aceitou. Desfazer marca a linha, não apaga.
        $this->criar('mfg_trocas_insumo', function (Blueprint $t) {
            $t->unsignedInteger('transaction_id');
            $t->unsignedInteger('de_variation_id');
            $t->unsignedInteger('para_variation_id');
            $t->decimal('quantidade_de', 22, 4);
            $t->decimal('quantidade_para', 22, 4);
            $t->boolean('inteira');
            $t->string('aceite');
            $t->dateTime('desfeita_em')->nullable();
            $t->unsignedInteger('desfeita_por')->nullable();
            $t->index(['business_id', 'transaction_id'], 'mfg_troca_ordem_idx');
            $t->foreign('transaction_id', 'mfg_troca_ordem_fk')->references('id')->on('transactions')->cascadeOnDelete();
            $t->foreign('de_variation_id', 'mfg_troca_de_fk')->references('id')->on('variations')->cascadeOnDelete();
            $t->foreign('para_variation_id', 'mfg_troca_para_fk')->references('id')->on('variations')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['mfg_trocas_insumo', 'mfg_acertos', 'estoque_papeis'] as $tabela) {
            Schema::dropIfExists($tabela);
        }
        // O balcão de peças usa a mesma tabela: se a migration dele já rodou, é ele quem a tira.
        if (! DB::table('migrations')->where('migration', self::DO_BALCAO)->exists()) {
            Schema::dropIfExists('produtos_similares');
        }
    }

    private function criar(string $tabela, \Closure $colunas): void
    {
        if (Schema::hasTable($tabela)) {
            return;
        }
        Schema::create($tabela, function (Blueprint $t) use ($colunas, $tabela) {
            $t->id();
            $t->unsignedInteger('business_id');
            $colunas($t);
            $t->unsignedInteger('created_by')->nullable();
            $t->timestamps();
            $t->index('business_id', $tabela.'_biz_idx');
            $t->foreign('business_id', $tabela.'_biz_fk')->references('id')->on('business')->cascadeOnDelete();
        });
    }
};
