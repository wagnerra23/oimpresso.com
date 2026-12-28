<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** US-FIN-101 — rotinas da empresa grande (desligadas por empresa). Só acrescenta tabelas; nada do que existe muda. */
return new class extends Migration
{
    private const TABELAS = ['fin_cobradores', 'fin_dados_bancarios', 'fin_regras_lancamento', 'fin_contratos', 'fin_medicoes', 'fin_protestos', 'fin_grupos', 'fin_grupo_empresas', 'fin_trilha'];

    public function up(): void
    {
        $this->criar('fin_cobradores', function (Blueprint $t) {
            $t->unsignedInteger('cliente_id');
            $t->unsignedInteger('user_id');
            $t->decimal('meta', 22, 4)->default(0);
            $t->unique(['business_id', 'cliente_id'], 'fin_cobrador_cliente_uq');
        });
        // Uma linha por mudança: o que vale é a última confirmada, e a anterior fica como história.
        $this->criar('fin_dados_bancarios', function (Blueprint $t) {
            $t->unsignedInteger('contato_id');
            $t->string('chave_pix', 512);
            $t->string('situacao', 12); // pendente | confirmada | recusada
            $t->unsignedInteger('proposta_por');
            $t->unsignedInteger('conferida_por')->nullable();
            $t->index(['business_id', 'contato_id', 'situacao'], 'fin_dadobanc_contato_idx');
        });
        $this->criar('fin_regras_lancamento', function (Blueprint $t) {
            $t->string('texto', 120);
            $t->string('lado', 8); // receber | pagar
            $t->string('descricao', 120);
            $t->unsignedInteger('plano_conta_id');
            $t->boolean('ativa')->default(true);
            $t->unsignedInteger('created_by');
        });
        $this->criar('fin_contratos', function (Blueprint $t) {
            $t->string('numero', 60);
            $t->string('tipo', 8); // receber | pagar
            $t->unsignedInteger('contato_id');
            $t->string('objeto', 255);
            $t->decimal('valor', 22, 4);
            $t->decimal('retencao', 5, 2)->default(0); // % de garantia, devolvida no fim
            $t->date('fim');
            $t->unsignedInteger('plano_conta_id')->nullable();
            $t->unsignedInteger('created_by');
            $t->unique(['business_id', 'numero'], 'fin_contrato_numero_uq');
        });
        $this->criar('fin_medicoes', function (Blueprint $t) {
            $t->unsignedBigInteger('contrato_id');
            $t->unsignedSmallInteger('numero');
            $t->decimal('valor', 22, 4);
            $t->unsignedInteger('titulo_id');
            $t->unsignedInteger('created_by');
            $t->unique(['contrato_id', 'numero'], 'fin_medicao_numero_uq');
        });
        $this->criar('fin_protestos', function (Blueprint $t) {
            $t->unsignedInteger('titulo_id');
            $t->string('situacao', 12); // separada | aprovada | retirada
            $t->unsignedInteger('separada_por');
            $t->unsignedInteger('decidida_por')->nullable();
            $t->unique(['business_id', 'titulo_id'], 'fin_protesto_titulo_uq');
        });
        $this->criar('fin_grupos', function (Blueprint $t) {
            $t->string('nome', 120);
        });
        $this->criar('fin_grupo_empresas', function (Blueprint $t) {
            $t->unsignedBigInteger('grupo_id');
            $t->char('convite', 64)->nullable(); // só o hash do código
            $t->dateTime('vale_ate')->nullable();
            $t->unsignedInteger('aceita_por')->nullable();
            $t->index('grupo_id', 'fin_grupoemp_grupo_idx');
        });
        // Só cresce: cada linha leva a marca da anterior.
        $this->criar('fin_trilha', function (Blueprint $t) {
            $t->unsignedBigInteger('ordem');
            $t->string('oque', 60);
            $t->text('dados');
            $t->unsignedInteger('user_id')->nullable();
            $t->string('quando', 26);
            $t->char('anterior', 64);
            $t->char('marca', 64);
            $t->unique(['business_id', 'ordem'], 'fin_trilha_ordem_uq');
        });
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABELAS) as $tabela) {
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
