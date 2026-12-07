<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aviso de prazo também na véspera (US-JURIDICO-007): `jr_avisos_prazo` passa a guardar um aviso por prazo E por
 * antecedência (`dias_antes`: 2 e 1). As linhas já gravadas são do aviso de 2 dias antes (o único que existia).
 *
 * O UNIQUE novo (prazo_id, dias_antes) nasce ANTES de sair o antigo: a FK de prazo_id precisa de um índice que
 * comece por ela, e o novo atende. Aditiva: nenhuma linha muda além do default da coluna nova.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('jr_avisos_prazo') || Schema::hasColumn('jr_avisos_prazo', 'dias_antes')) {
            return;
        }
        Schema::table('jr_avisos_prazo', function (Blueprint $t) {
            $t->unsignedTinyInteger('dias_antes')->default(2)->after('prazo_id')->comment('antecedência do aviso: 2 = dois dias antes, 1 = véspera');
            $t->unique(['prazo_id', 'dias_antes'], 'jr_avisos_prazo_prazo_dias_uq');
        });
        Schema::table('jr_avisos_prazo', function (Blueprint $t) {
            $t->dropUnique('jr_avisos_prazo_prazo_uq');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('jr_avisos_prazo') || ! Schema::hasColumn('jr_avisos_prazo', 'dias_antes')) {
            return;
        }
        // A volta só é segura sem avisos de véspera: com eles, o UNIQUE antigo (prazo_id) não cabe.
        Schema::table('jr_avisos_prazo', function (Blueprint $t) {
            $t->unique(['prazo_id'], 'jr_avisos_prazo_prazo_uq');
        });
        Schema::table('jr_avisos_prazo', function (Blueprint $t) {
            $t->dropUnique('jr_avisos_prazo_prazo_dias_uq');
            $t->dropColumn('dias_antes');
        });
    }
};
