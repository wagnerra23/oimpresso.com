<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US-FIN-099 — funções novas do Financeiro, cada uma ligada por empresa (RecursosDoFinanceiro). Só acrescenta: sem linha
 * em `fin_recursos`, a empresa trabalha como antes e nenhuma das outras tabelas recebe nada.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->criar('fin_recursos', function (Blueprint $t) {
            $t->string('recurso', 40);
            $t->boolean('ligado')->default(false);
            $t->json('opcoes')->nullable();
            $t->unsignedInteger('user_id')->nullable();
            $t->unique(['business_id', 'recurso'], 'fin_recursos_uq');
        });

        // Sangria, suprimento e a conferência do fechamento, ao lado do turno do núcleo (cash_registers não muda).
        $this->criar('fin_caixa_sangrias', function (Blueprint $t) {
            $t->unsignedInteger('cash_register_id');
            $t->unsignedInteger('cash_register_transaction_id')->nullable();
            $t->string('tipo', 12); // sangria | suprimento
            $t->decimal('valor', 22, 4);
            $t->string('motivo', 255);
            $t->unsignedInteger('conta_bancaria_id')->nullable(); // para onde foi ou de onde veio o dinheiro
            $t->char('idempotency_key', 36)->nullable();
            $t->unsignedInteger('created_by');
            $t->unique(['business_id', 'idempotency_key'], 'fin_cxsang_idem_uq');
            $t->index(['business_id', 'cash_register_id'], 'fin_cxsang_turno_idx');
        });
        $this->criar('fin_caixa_conferencias', function (Blueprint $t) {
            $t->unsignedInteger('cash_register_id');
            $t->json('formas'); // forma => {esperado, contado, diferenca}, em centavos
            $t->bigInteger('diferenca_centavos');
            $t->string('justificativa', 500)->nullable();
            $t->unsignedInteger('fechado_por');
            $t->unsignedInteger('conferido_por')->nullable();
            $t->dateTime('conferido_em')->nullable();
            $t->unique(['business_id', 'cash_register_id'], 'fin_cxconf_turno_uq');
        });

        // Uma linha do extrato paga várias contas, ou várias linhas pagam uma: cada parte com a baixa que ela gerou.
        $this->criar('fin_conciliacao_partes', function (Blueprint $t) {
            $t->string('origem', 3); // ofx | api
            $t->unsignedBigInteger('linha_id');
            $t->unsignedInteger('titulo_id');
            $t->unsignedInteger('baixa_id')->nullable();
            $t->decimal('valor', 22, 4);
            $t->boolean('criou_titulo')->default(false);
            $t->dateTime('desfeita_em')->nullable();
            $t->unsignedInteger('created_by')->nullable();
            $t->index(['business_id', 'origem', 'linha_id'], 'fin_concp_linha_idx');
        });
    }

    public function down(): void
    {
        foreach (['fin_conciliacao_partes', 'fin_caixa_conferencias', 'fin_caixa_sangrias', 'fin_recursos'] as $tabela) {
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
        });
    }
};
