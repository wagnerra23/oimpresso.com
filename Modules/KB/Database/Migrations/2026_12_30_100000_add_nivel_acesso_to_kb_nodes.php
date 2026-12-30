<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nível de acesso do documento: `equipe` ou `interno`. Vazio conta como interno.
 *
 * Não confundir com `nivel`, que é a dificuldade do artigo. O artigo que a própria empresa escreveu entra
 * como `equipe`; o documento que vem do git fica vazio. Só vale na empresa que liga `kb.niveis_de_acesso`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('kb_nodes') || Schema::hasColumn('kb_nodes', 'nivel_acesso')) {
            return;
        }

        Schema::table('kb_nodes', function (Blueprint $table) {
            $table->string('nivel_acesso', 20)->nullable()->after('nivel')->comment('equipe | interno; vazio = interno');
        });

        // Query builder de propósito: não mexe em `updated_at`, que é a ordem da lista.
        DB::table('kb_nodes')->where('type', 'article')->where('is_editable', true)->whereNull('source_doc_id')
            ->update(['nivel_acesso' => 'equipe']);
    }

    public function down(): void
    {
        if (Schema::hasColumn('kb_nodes', 'nivel_acesso')) {
            Schema::table('kb_nodes', fn (Blueprint $table) => $table->dropColumn('nivel_acesso'));
        }
    }
};
