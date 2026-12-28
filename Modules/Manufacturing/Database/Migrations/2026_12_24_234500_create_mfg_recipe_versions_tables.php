<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US-ESTOQUE-010: cada versão da receita fica guardada, e a ordem sabe com qual nasceu. A receita pode ser mudada ou
 * excluída depois: por isso não há chave estrangeira para ela.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mfg_recipe_versions')) {
            Schema::create('mfg_recipe_versions', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('mfg_recipe_id');
                $t->unsignedInteger('versao');
                $t->char('impressao', 40)->comment('sha1 do conteúdo: receita igual não gera versão nova');
                $t->json('dados');
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'mfg_recipe_id', 'versao'], 'mfg_rec_versao_uq');
                $t->foreign('business_id')->references('id')->on('business')->cascadeOnDelete();
            });
        }
        if (! Schema::hasTable('mfg_ordem_receita')) {
            Schema::create('mfg_ordem_receita', function (Blueprint $t) {
                $t->unsignedInteger('transaction_id')->primary()->comment('A ordem (production_purchase)');
                $t->unsignedInteger('business_id')->index();
                $t->foreignId('mfg_recipe_version_id')->constrained('mfg_recipe_versions')->cascadeOnDelete();
                $t->foreign('transaction_id')->references('id')->on('transactions')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mfg_ordem_receita');
        Schema::dropIfExists('mfg_recipe_versions');
    }
};
