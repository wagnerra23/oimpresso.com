<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gráfica média e grande (US-COMVIS-039..047): fila com urgência e prazo por peça, refugo e lote no apontamento, combinado
 * com o cliente (quem aprova, padrão de cor, quem recebe, pedido de compra), duas aprovações, laudo, dado variável,
 * link de andamento e faturamento em partes. Só acrescenta; as funções nascem desligadas em `comvis_recursos`.
 *
 * Multi-tenant Tier 0 (ADR 0093): business_id com FK e índice em toda tabela.
 */
return new class extends Migration {
    /** tabela => colunas que esta migration acrescenta */
    private const COLUNAS = [
        'comvis_recursos' => ['config_json'],
        'comvis_os' => ['urgente', 'andamento_token'],
        'comvis_os_itens' => ['data_prazo'],
        'comvis_apontamentos' => ['m2_refugo', 'refugo_motivo', 'lote'],
        'comvis_materiais' => ['secagem_horas'],
        'comvis_orcamentos' => ['entregar_a', 'entregar_endereco', 'pedido_cliente'],
        'comvis_entregas' => ['transportadora', 'rastreio'],
    ];

    private const TABELAS = ['comvis_faturas_parciais', 'comvis_dados_variaveis', 'comvis_laudos', 'comvis_aprovacoes', 'comvis_padroes_cor', 'comvis_autorizados'];

    public function up(): void
    {
        $this->colunas('comvis_recursos', fn (Blueprint $t) => $t->json('config_json')->nullable());
        $this->colunas('comvis_os', function (Blueprint $t) {
            $t->boolean('urgente')->default(false);
            $t->char('andamento_token', 48)->nullable()->unique('uq_cv_os_andamento');
        });
        $this->colunas('comvis_os_itens', fn (Blueprint $t) => $t->date('data_prazo')->nullable()->comment('prazo só desta peça'));
        $this->colunas('comvis_apontamentos', function (Blueprint $t) {
            $t->decimal('m2_refugo', 10, 3)->nullable();
            $t->string('refugo_motivo', 60)->nullable();
            $t->string('lote', 60)->nullable()->comment('lote da bobina usada');
        });
        $this->colunas('comvis_materiais', fn (Blueprint $t) => $t->unsignedSmallInteger('secagem_horas')->nullable());
        $this->colunas('comvis_orcamentos', function (Blueprint $t) {
            $t->string('entregar_a', 150)->nullable()->comment('agência compra, outro recebe');
            $t->string('entregar_endereco', 255)->nullable();
            $t->string('pedido_cliente', 60)->nullable()->comment('pedido de compra do cliente');
        });
        $this->colunas('comvis_entregas', function (Blueprint $t) {
            $t->string('transportadora', 100)->nullable();
            $t->string('rastreio', 60)->nullable();
        });

        $this->criar('comvis_autorizados', function (Blueprint $t) {
            $t->unsignedInteger('contato_id');
            $t->string('nome', 120);
            $t->boolean('ativo')->default(true);
            $t->index(['business_id', 'contato_id'], 'idx_cv_autorizados_biz_cli');
            $t->foreign('contato_id', 'fk_cv_autorizados_contato')->references('id')->on('contacts')->onDelete('cascade');
        });
        $this->criar('comvis_padroes_cor', function (Blueprint $t) {
            $t->unsignedInteger('contato_id');
            $t->string('nome', 120)->comment('marca ou cor');
            $t->string('referencia', 120)->comment('Pantone, CMYK ou a amostra guardada');
            $t->string('prova_aprovada_por', 120)->nullable();
            $t->date('prova_aprovada_em')->nullable();
            $t->date('vale_ate')->nullable();
            $t->boolean('ativo')->default(true);
            $t->index(['business_id', 'contato_id'], 'idx_cv_padroes_biz_cli');
            $t->foreign('contato_id', 'fk_cv_padroes_contato')->references('id')->on('contacts')->onDelete('cascade');
        });
        $this->criar('comvis_aprovacoes', function (Blueprint $t) {
            $t->unsignedBigInteger('orcamento_id');
            $t->string('papel', 20)->comment('comercial ou financeiro');
            $t->decimal('total', 15, 2)->comment('valor aprovado; se o total mudar, a aprovação não vale');
            $t->unsignedInteger('user_id');
            $t->index(['business_id', 'orcamento_id'], 'idx_cv_aprovacoes_biz_orc');
            $t->foreign('orcamento_id', 'fk_cv_aprovacoes_orc')->references('id')->on('comvis_orcamentos')->onDelete('cascade');
        });
        $this->criar('comvis_laudos', function (Blueprint $t) {
            $t->unsignedBigInteger('os_id');
            $t->json('verificacoes_json');
            $t->boolean('aprovado');
            $t->string('responsavel', 120);
            $t->string('observacoes', 500)->nullable();
            $t->unsignedInteger('user_id')->nullable();
            $t->index(['business_id', 'os_id'], 'idx_cv_laudos_biz_os');
            $t->foreign('os_id', 'fk_cv_laudos_os')->references('id')->on('comvis_os')->onDelete('cascade');
        });
        $this->criar('comvis_dados_variaveis', function (Blueprint $t) {
            $t->unsignedBigInteger('os_item_id');
            $t->unsignedInteger('linha');
            $t->string('valor', 500);
            $t->string('situacao', 20)->default('ok')->comment('ok, falhou ou reimpresso');
            $t->unique(['os_item_id', 'linha'], 'uq_cv_dados_item_linha');
            $t->index(['business_id', 'os_item_id'], 'idx_cv_dados_biz_item');
            $t->foreign('os_item_id', 'fk_cv_dados_item')->references('id')->on('comvis_os_itens')->onDelete('cascade');
        });
        $this->criar('comvis_faturas_parciais', function (Blueprint $t) {
            $t->unsignedBigInteger('os_id');
            $t->unsignedBigInteger('entrega_id')->unique('uq_cv_fat_entrega');
            $t->unsignedInteger('transaction_id');
            $t->json('itens_json')->comment('centavos cobrados por peça');
            $t->decimal('valor', 15, 2);
            $t->index(['business_id', 'os_id'], 'idx_cv_fat_biz_os');
            $t->foreign('os_id', 'fk_cv_fat_os')->references('id')->on('comvis_os')->onDelete('cascade');
            $t->foreign('entrega_id', 'fk_cv_fat_entrega')->references('id')->on('comvis_entregas')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        foreach (self::TABELAS as $tabela) {
            Schema::dropIfExists($tabela);
        }
        foreach (self::COLUNAS as $tabela => $colunas) {
            if (Schema::hasColumn($tabela, $colunas[0])) {
                Schema::table($tabela, fn (Blueprint $t) => $t->dropColumn($colunas));
            }
        }
    }

    private function colunas(string $tabela, \Closure $novas): void
    {
        if (! Schema::hasColumn($tabela, self::COLUNAS[$tabela][0])) {
            Schema::table($tabela, $novas);
        }
    }

    private function criar(string $tabela, \Closure $colunas): void
    {
        if (Schema::hasTable($tabela)) {
            return;
        }
        Schema::create($tabela, function (Blueprint $t) use ($tabela, $colunas) {
            $t->id();
            $t->unsignedInteger('business_id');
            $colunas($t);
            $t->timestamps();
            $t->foreign('business_id', 'fk_'.$tabela.'_business')->references('id')->on('business')->onDelete('cascade');
        });
    }
};
