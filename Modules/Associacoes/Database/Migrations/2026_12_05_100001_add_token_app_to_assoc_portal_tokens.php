<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Link antigo leva ao novo (ADR 0488 D3 · US-NP-018 passo c): quando o link da área é levado ao app do
 * paciente, guarda o link do app que nasceu dele, CIFRADO com a chave do app (`Crypt`), para que o mesmo
 * link antigo leve sempre ao mesmo link novo. Sem isto, cada abertura emitiria outro link e derrubaria o
 * anterior. O PIN não muda: o link novo nasce com o mesmo hash de PIN do antigo.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('assoc_portal_tokens') && ! Schema::hasColumn('assoc_portal_tokens', 'token_app_cifrado')) {
            Schema::table('assoc_portal_tokens', function (Blueprint $t) {
                $t->text('token_app_cifrado')->nullable()->after('pin_hash');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('assoc_portal_tokens') && Schema::hasColumn('assoc_portal_tokens', 'token_app_cifrado')) {
            Schema::table('assoc_portal_tokens', function (Blueprint $t) {
                $t->dropColumn('token_app_cifrado');
            });
        }
    }
};
