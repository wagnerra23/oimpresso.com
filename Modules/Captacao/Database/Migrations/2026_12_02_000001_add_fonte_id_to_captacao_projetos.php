<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Projeto ligado à fonte (US-CAPT-008 · ADR 0452 D4).
 *
 * Aditiva: uma coluna nullable com FK em `captacao_projetos`. Projeto antigo fica sem fonte até
 * alguém escolher; nada é preenchido por conta própria. A fonte é da mesma empresa — a FK não
 * garante isso, a validação do ProjetosController confere o business_id da sessão (ADR 0093).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('captacao_projetos', 'fonte_id')) {
            return;
        }
        Schema::table('captacao_projetos', function (Blueprint $t) {
            $t->unsignedBigInteger('fonte_id')->nullable()->after('lider_contact_id')
                ->comment('fonte do recurso (edital, lei, emenda...) a que o projeto concorre');
            $t->foreign('fonte_id', 'capt_proj_fonte_fk')->references('id')->on('captacao_fontes');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('captacao_projetos', 'fonte_id')) {
            return;
        }
        Schema::table('captacao_projetos', function (Blueprint $t) {
            $t->dropForeign('capt_proj_fonte_fk');
            $t->dropColumn('fonte_id');
        });
    }
};