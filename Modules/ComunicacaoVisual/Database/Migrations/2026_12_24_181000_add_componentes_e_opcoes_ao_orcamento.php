<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Orçamento próprio da comunicação visual (US-COMVIS-044 e 045): preço por peça (letra, veículo), estrutura em barras,
 * LED e fonte, o que fica por conta do cliente e opções na mesma proposta. Só acrescenta colunas nulas.
 */
return new class extends Migration
{
    private const COLUNAS = [
        'comvis_regras_preco' => ['fator'],
        'comvis_orcamento_itens' => ['regra_peca_id'],
        'comvis_orcamentos' => ['por_conta_cliente', 'opcao_grupo', 'opcao_nome'],
    ];

    public function up(): void
    {
        if (! Schema::hasColumn('comvis_regras_preco', 'fator')) {
            Schema::table('comvis_regras_preco', fn (Blueprint $t) => $t->decimal('fator', 12, 3)->nullable()->comment('estrutura: distância entre travessas (m); LED: watts por módulo'));
        }
        if (! Schema::hasColumn('comvis_orcamento_itens', 'regra_peca_id')) {
            Schema::table('comvis_orcamento_itens', fn (Blueprint $t) => $t->unsignedBigInteger('regra_peca_id')->nullable()->comment('preço por peça escolhido: letra caixa ou parte do veículo'));
        }
        if (! Schema::hasColumn('comvis_orcamentos', 'opcao_grupo')) {
            Schema::table('comvis_orcamentos', function (Blueprint $t) {
                $t->string('por_conta_cliente', 1000)->nullable()->comment('o que o cliente providencia: energia, andaime, licença');
                $t->unsignedBigInteger('opcao_grupo')->nullable()->comment('id do 1º orçamento da proposta com opções');
                $t->string('opcao_nome', 60)->nullable();
                $t->index(['business_id', 'opcao_grupo'], 'idx_cv_orc_biz_opcao');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('comvis_orcamentos', 'opcao_grupo')) {
            Schema::table('comvis_orcamentos', fn (Blueprint $t) => $t->dropIndex('idx_cv_orc_biz_opcao'));
        }
        foreach (self::COLUNAS as $tabela => $colunas) {
            $tem = array_values(array_filter($colunas, fn ($c) => Schema::hasColumn($tabela, $c)));
            if ($tem !== []) {
                Schema::table($tabela, fn (Blueprint $t) => $t->dropColumn($tem));
            }
        }
    }
};
