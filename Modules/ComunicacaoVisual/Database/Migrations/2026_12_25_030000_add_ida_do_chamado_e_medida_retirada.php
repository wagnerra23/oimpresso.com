<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O chamado de quem ainda não tem OS vai para a agenda como visita de manutenção (US-COMVIS-069), e a medida lançada a mais
 * sai da conta sem ser apagada (US-COMVIS-062). Só cria coluna vazia: nada do que existe muda.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('comvis_chamados', 'visita_id')) {
            Schema::table('comvis_chamados', function (Blueprint $t) {
                $t->unsignedBigInteger('visita_id')->nullable()->comment('ida de quem não tem OS: visita do tipo manutencao');
                $t->index(['business_id', 'visita_id'], 'idx_cv_chamados_biz_visita');
            });
        }
        if (! Schema::hasColumn('comvis_visita_medidas', 'retirada_em')) {
            Schema::table('comvis_visita_medidas', function (Blueprint $t) {
                $t->dateTime('retirada_em')->nullable()->comment('lançada a mais: fica no histórico e não vai ao orçamento');
                $t->unsignedInteger('retirada_por')->nullable();
                $t->string('retirada_motivo', 255)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('comvis_chamados', 'visita_id')) {
            Schema::table('comvis_chamados', function (Blueprint $t) {
                $t->dropIndex('idx_cv_chamados_biz_visita');
                $t->dropColumn('visita_id');
            });
        }
        if (Schema::hasColumn('comvis_visita_medidas', 'retirada_em')) {
            Schema::table('comvis_visita_medidas', fn (Blueprint $t) => $t->dropColumn(['retirada_em', 'retirada_por', 'retirada_motivo']));
        }
    }
};
