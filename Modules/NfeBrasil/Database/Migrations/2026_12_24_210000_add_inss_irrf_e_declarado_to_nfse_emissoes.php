<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * INSS e imposto de renda retidos na NFS-e, e o que quem emitiu marcou (alíquotas, material e obra), para a nota que
 * substituir esta sair igual. Só colunas novas: nota gravada antes fica com zero e nulo. Mora no NfeBrasil por D-NFSE-CONSOLIDA.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nfse_emissoes')) {
            return;
        }
        Schema::table('nfse_emissoes', function (Blueprint $table) {
            foreach (['valor_ret_inss', 'valor_ret_irrf'] as $coluna) {
                if (! Schema::hasColumn('nfse_emissoes', $coluna)) {
                    $table->decimal($coluna, 15, 2)->default(0);
                }
            }
            if (! Schema::hasColumn('nfse_emissoes', 'declarado')) {
                $table->json('declarado')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Append-only (ADR 0093): as colunas ficam; o valor padrão não muda nada.
    }
};
