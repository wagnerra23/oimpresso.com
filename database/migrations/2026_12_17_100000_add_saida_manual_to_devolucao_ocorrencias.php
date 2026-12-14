<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Devolução V3.2 · onda 7 (Compras) — a mercadoria que sai sem a NF-e de devolução emitida por este
 * sistema: nota emitida fora (outro emissor, contador, o próprio fornecedor) ou saída sem nota
 * (ex.: recusada na entrega, voltou com a nota do fornecedor). A ocorrência passa a
 * `expedicao = 'manual'` e `saida_manual` guarda o registro: {tipo, chave, motivo, por, em}.
 *
 * Só estrutura: nenhuma linha existente muda. Tier 0: a coluna é da ocorrência, que já tem `business_id`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('devolucao_ocorrencias') && ! Schema::hasColumn('devolucao_ocorrencias', 'saida_manual')) {
            Schema::table('devolucao_ocorrencias', function (Blueprint $t) {
                $t->json('saida_manual')->nullable()->after('expedida_em');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('devolucao_ocorrencias', 'saida_manual')) {
            Schema::table('devolucao_ocorrencias', function (Blueprint $t) {
                $t->dropColumn('saida_manual');
            });
        }
    }
};
