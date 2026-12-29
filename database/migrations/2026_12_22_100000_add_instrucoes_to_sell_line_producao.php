<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Venda V3 · detalhe do item gravando (UC-V449, UC-V450): as instruções de produção e a observação
 * interna de cada linha passam a gravar. Até aqui a aba Produção gravava só o tipo de impressão, o
 * local de aplicação e o funcionário (UC-V433), e o resto do protótipo não tinha onde ficar.
 *
 * - `acabamento`: texto da lista da venda (linha comum; a da gráfica traz os acabamentos na
 *   `composicao`).
 * - `posto_id`: equipamento ou setor = um posto da Produção (`pcp_postos`), desta empresa. Sem FK:
 *   a tabela é do módulo Produção, que pode não estar instalado.
 * - `prioridade`: normal | urgente | programada.
 * - `local_estoque_id`: de onde a produção retira o material (`business_locations`, desta empresa);
 *   null = não requisita (serviço). Só INSTRUÇÃO: não reserva nem baixa estoque.
 * - `prazo_equipe`, `prazo_etapa`: datas combinadas com a produção.
 * - `obs_producao`, `obs_interna`: não saem no documento do cliente (a que sai é `sell_line_note`).
 * - `arquivo_arte`: caminho do arquivo na rede. Não é upload.
 *
 * Tier 0 (ADR 0093): a tabela já tem `business_id` e toda leitura e escrita filtra por ele. Não guarda
 * valor nem estoque. Idempotente: só acrescenta se a coluna ainda não existe.
 */
return new class extends Migration
{
    private const COLUNAS = ['acabamento', 'posto_id', 'prioridade', 'local_estoque_id', 'prazo_equipe',
        'prazo_etapa', 'obs_producao', 'arquivo_arte', 'obs_interna'];

    public function up(): void
    {
        if (! Schema::hasTable('sell_line_producao') || Schema::hasColumn('sell_line_producao', 'acabamento')) {
            return;
        }

        Schema::table('sell_line_producao', function (Blueprint $t) {
            $t->string('acabamento', 80)->nullable();
            $t->unsignedBigInteger('posto_id')->nullable();
            $t->string('prioridade', 20)->nullable();
            $t->unsignedInteger('local_estoque_id')->nullable();
            $t->date('prazo_equipe')->nullable();
            $t->date('prazo_etapa')->nullable();
            $t->text('obs_producao')->nullable();
            $t->string('arquivo_arte', 255)->nullable();
            $t->text('obs_interna')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('sell_line_producao') && Schema::hasColumn('sell_line_producao', 'acabamento')) {
            Schema::table('sell_line_producao', fn (Blueprint $t) => $t->dropColumn(self::COLUNAS));
        }
    }
};
