<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * UC-PCROT-16 — as instruções de produção do item da venda (UC-V449) vão para a OS quando ela nasce,
 * como as medidas: equipamento/setor, prioridade, de onde requisitar o material, os dois prazos, a
 * observação de produção e o caminho do arquivo de arte. Cópia: mudar o item depois não muda a OS.
 *
 * Equipamento e local de estoque entram como NOME, não como id: a OS guarda o que foi pedido, mesmo que
 * o posto ou o local mude de nome ou seja desativado depois. A observação interna do item NÃO vem: ela
 * fica só na venda (UC-V450).
 *
 * Idempotente. Tier 0 (ADR 0093): a tabela já tem `business_id` com chave estrangeira.
 */
return new class extends Migration
{
    private const COLUNAS = ['equipamento', 'prioridade', 'requisitar_de', 'prazo_equipe', 'prazo_etapa', 'obs_producao', 'arquivo_arte'];

    public function up(): void
    {
        if (! Schema::hasTable('pcp_ordens') || Schema::hasColumn('pcp_ordens', 'prioridade')) {
            return;
        }
        Schema::table('pcp_ordens', function (Blueprint $t) {
            $t->string('equipamento', 160)->nullable();
            $t->string('prioridade', 20)->nullable();
            $t->string('requisitar_de', 160)->nullable();
            $t->date('prazo_equipe')->nullable();
            $t->date('prazo_etapa')->nullable();
            $t->text('obs_producao')->nullable();
            $t->string('arquivo_arte', 255)->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('pcp_ordens') && Schema::hasColumn('pcp_ordens', 'prioridade')) {
            Schema::table('pcp_ordens', fn (Blueprint $t) => $t->dropColumn(self::COLUNAS));
        }
    }
};
