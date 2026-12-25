<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** US-FIN-102 — pausa da régua, devolução de Pix, arquivos e chave de integração (desligados por empresa). Só acrescenta tabelas. */
return new class extends Migration
{
    private const TABELAS = ['fin_pausas_regua', 'fin_devolucoes_pix', 'fin_arquivos', 'fin_chaves_integracao'];

    public function up(): void
    {
        $this->criar('fin_pausas_regua', function (Blueprint $t) {
            $t->unsignedInteger('cliente_id');
            $t->date('ate');
            $t->string('motivo', 255);
            $t->unsignedInteger('created_by');
            $t->unique(['business_id', 'cliente_id'], 'fin_pausa_cliente_uq');
        });
        $this->criar('fin_devolucoes_pix', function (Blueprint $t) {
            $t->unsignedBigInteger('cobranca_id');
            $t->unsignedInteger('centavos');
            $t->string('motivo', 140);
            $t->string('situacao', 15); // pedida | enviando | devolvida | recusada | sem_resposta
            $t->unsignedInteger('created_by');
            $t->index(['business_id', 'cobranca_id'], 'fin_devpix_cobranca_idx');
        });
        $this->criar('fin_arquivos', function (Blueprint $t) {
            $t->string('nome', 160);
            $t->string('situacao', 10); // montando | pronto | falhou
            $t->unsignedInteger('linhas')->default(0);
            $t->unsignedInteger('user_id');
        });
        $this->criar('fin_chaves_integracao', function (Blueprint $t) {
            $t->string('nome', 120);
            $t->char('chave', 64)->unique('fin_chave_uq'); // só o hash
            $t->unsignedInteger('created_by');
            $t->dateTime('usada_em')->nullable();
            $t->dateTime('revogada_em')->nullable();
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
