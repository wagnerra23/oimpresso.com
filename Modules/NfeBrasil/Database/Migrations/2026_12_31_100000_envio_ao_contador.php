<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** O cliente manda a lista ao contador e acompanha (UC-NFTR-106 a 109). Só acrescenta coluna: nada gravado muda. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nfe_contador_links') && ! Schema::hasColumn('nfe_contador_links', 'aberto_em')) {
            Schema::table('nfe_contador_links', function (Blueprint $t) {
                $t->timestamp('aberto_em')->nullable()->comment('primeira vez que a página foi aberta');
                $t->json('revisao_ids')->nullable()->comment('o que foi mandado neste envio');
            });
        }
        if (Schema::hasTable('nfe_revisoes_contador') && ! Schema::hasColumn('nfe_revisoes_contador', 'product_id')) {
            Schema::table('nfe_revisoes_contador', function (Blueprint $t) {
                $t->unsignedBigInteger('regra_id')->nullable()->change();
                $t->string('status', 20)->default('pendente')->comment('pendente · aceita · ajuste_pedido · substituida')->change();
                $t->unsignedInteger('product_id')->nullable()->comment('revisão da natureza do produto: mercadoria ou serviço')->index('nfe_revisoes_contador_produto_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('nfe_revisoes_contador') && Schema::hasColumn('nfe_revisoes_contador', 'product_id')) {
            DB::table('nfe_revisoes_contador')->whereNull('regra_id')->delete();
            Schema::table('nfe_revisoes_contador', function (Blueprint $t) {
                $t->dropIndex('nfe_revisoes_contador_produto_idx');
                $t->dropColumn('product_id');
                $t->unsignedBigInteger('regra_id')->nullable(false)->change();
                $t->enum('status', ['pendente', 'aceita', 'ajuste_pedido'])->default('pendente')->change();
            });
        }
        if (Schema::hasTable('nfe_contador_links') && Schema::hasColumn('nfe_contador_links', 'aberto_em')) {
            Schema::table('nfe_contador_links', fn (Blueprint $t) => $t->dropColumn(['aberto_em', 'revisao_ids']));
        }
    }
};
