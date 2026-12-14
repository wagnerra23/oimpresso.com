<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Devolução V3.2 · onda 7 (Compras: expedição e conta a pagar) — quando o estoque sai na devolução
 * ao fornecedor (decisão 1 do roteiro, resposta do Luiz em 2026-12-11: "Emitiu a nota, baixou do
 * estoque").
 *
 * `devolucao_ocorrencias.expedicao` diz como a mercadoria daquela ocorrência sai:
 *   - null      → antes da onda 7 (ou com a chave desligada): saiu ao concluir, do local da compra;
 *   - conclusao → compra sem NF-e do fornecedor: sai ao concluir, do local de cada item;
 *   - nota      → compra com NF-e: sai quando a NF-e de devolução é autorizada e volta se ela for
 *                 cancelada. Enquanto `expedida_em` é null, a ocorrência está "a expedir".
 * `expedida_em` é a hora em que o estoque saiu (null = ainda não saiu, ou voltou).
 *
 * O local de saída de cada item vai em `devolucao_ocorrencia_itens.destino_location_id`, que já
 * existe (null = local da compra, como sempre foi).
 *
 * Só estrutura: nenhuma linha existente muda (dados da empresa 4 ficam como estão). Tier 0: as
 * colunas são da ocorrência, que já tem `business_id`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('devolucao_ocorrencias') && ! Schema::hasColumn('devolucao_ocorrencias', 'expedicao')) {
            Schema::table('devolucao_ocorrencias', function (Blueprint $t) {
                $t->string('expedicao', 10)->nullable()->after('estado');
                $t->timestamp('expedida_em')->nullable()->after('expedicao');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('devolucao_ocorrencias', 'expedicao')) {
            Schema::table('devolucao_ocorrencias', function (Blueprint $t) {
                $t->dropColumn(['expedicao', 'expedida_em']);
            });
        }
    }
};
