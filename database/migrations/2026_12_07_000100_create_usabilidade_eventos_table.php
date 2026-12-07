<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Uso real das tarefas principais (venda de balcão, cliente novo, receber título,
 * OS da oficina) — uma linha por tentativa medida no navegador.
 *
 * ZERO dado pessoal por construção: não há coluna de texto livre, de valor, de
 * user_id nem de conteúdo de campo. `papel` = nome do papel (sem o sufixo #empresa)
 * e `sessao_hash` = 12 hex de HMAC(sessão + dia), que troca todo dia.
 *
 * Multi-tenant Tier 0 (ADR 0093): `business_id` obrigatório, indexado, FK para
 * `business` + HasBusinessScope no model. Sem expurgo por prazo (§5 2026-07-27):
 * retenção, se um dia houver, é decisão [W].
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('usabilidade_eventos')) {
            return;
        }

        Schema::create('usabilidade_eventos', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->string('tarefa', 40);
            $t->string('tela', 80);
            // concluiu | abandonou
            $t->string('resultado', 12);
            $t->unsignedInteger('duracao_ms');
            $t->unsignedInteger('cliques')->default(0);
            $t->unsignedInteger('campos')->default(0);
            $t->unsignedInteger('erros_validacao')->default(0);
            $t->unsignedInteger('erros_console')->default(0);
            $t->string('papel', 60)->nullable();
            $t->char('sessao_hash', 12);
            $t->unsignedSmallInteger('versao_coletor')->default(1);
            $t->timestamp('created_at')->nullable();

            $t->index('business_id', 'usab_ev_biz_idx');
            $t->index(['business_id', 'tarefa', 'created_at'], 'usab_ev_biz_tarefa_data_idx');
            $t->foreign('business_id', 'usab_ev_biz_fk')
                ->references('id')->on('business')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usabilidade_eventos');
    }
};
