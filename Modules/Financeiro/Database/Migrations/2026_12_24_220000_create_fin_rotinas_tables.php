<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** US-FIN-100 — rotinas do Financeiro (desligadas por empresa). Só acrescenta tabelas; nada do que existe muda. */
return new class extends Migration
{
    public function up(): void
    {
        // O que cada rotina fez, uma vez por envio.
        $this->criar('fin_rotinas_feitas', function (Blueprint $t) {
            $t->string('rotina', 60);
            $t->char('idempotency_key', 36);
            $t->string('resumo', 255);
            $t->unsignedInteger('user_id');
            $t->unique(['business_id', 'idempotency_key'], 'fin_rotfeita_idem_uq');
            $t->index(['business_id', 'rotina'], 'fin_rotfeita_rotina_idx');
        });
        $this->criar('fin_cheques', function (Blueprint $t) {
            $t->unsignedInteger('titulo_id');
            $t->string('banco', 100);
            $t->string('numero', 100);
            $t->string('emitente', 100);
            $t->decimal('valor', 22, 4);
            $t->date('bom_para');
            $t->string('situacao', 12); // em_maos | depositado | devolvido
            $t->unsignedInteger('baixa_id')->nullable();
            $t->unsignedInteger('conta_bancaria_id')->nullable();
            $t->unsignedSmallInteger('devolucoes')->default(0);
            $t->string('motivo_devolucao', 255)->nullable();
            $t->unsignedInteger('created_by');
            $t->index(['business_id', 'titulo_id'], 'fin_cheque_titulo_idx');
        });
        $this->criar('fin_promessas', function (Blueprint $t) {
            $t->unsignedInteger('titulo_id');
            $t->unsignedInteger('cliente_id')->nullable();
            $t->date('para');
            $t->decimal('valor', 22, 4);
            $t->string('conversa', 500);
            $t->unsignedInteger('created_by');
            $t->index(['business_id', 'titulo_id', 'para'], 'fin_promessa_titulo_idx');
        });
        $this->criar('fin_orcamentos', function (Blueprint $t) {
            $t->char('mes', 7);
            $t->unsignedInteger('plano_conta_id');
            $t->decimal('valor', 22, 4);
            $t->unsignedInteger('user_id');
            $t->unique(['business_id', 'mes', 'plano_conta_id'], 'fin_orcamento_uq');
        });
        $this->criar('fin_meses_fechados', function (Blueprint $t) {
            $t->char('mes', 7); // fechado até ele, inclusive
            $t->unsignedInteger('fechado_por');
            $t->dateTime('reaberto_em')->nullable();
            $t->unsignedInteger('reaberto_por')->nullable();
            $t->string('motivo', 255)->nullable();
            $t->index(['business_id', 'reaberto_em', 'mes'], 'fin_mesfechado_idx');
        });
        $this->criar('fin_aplicacoes', function (Blueprint $t) {
            $t->string('nome', 120);
            $t->decimal('saldo', 22, 4);
            $t->unsignedInteger('created_by');
        });
    }

    public function down(): void
    {
        foreach (['fin_aplicacoes', 'fin_meses_fechados', 'fin_orcamentos', 'fin_promessas', 'fin_cheques', 'fin_rotinas_feitas'] as $tabela) {
            Schema::dropIfExists($tabela);
        }
    }

    private function criar(string $tabela, \Closure $colunas): void
    {
        if (Schema::hasTable($tabela)) {
            return;
        }
        Schema::create($tabela, function (Blueprint $t) use ($colunas) {
            $t->id();
            $t->unsignedInteger('business_id');
            $colunas($t);
            $t->timestamps();
            $t->index('business_id');
        });
    }
};
