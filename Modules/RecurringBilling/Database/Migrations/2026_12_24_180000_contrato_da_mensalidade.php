<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US-RB-072 — o contrato da mensalidade: vigência, renovação, preço por licença, itens que entram na fatura,
 * acordo de dívida, bloqueio por atraso, índice de reajuste e a foto da carteira no fim do mês.
 *
 * Tudo aditivo e nulo: nenhuma linha existente muda, e nada disso é usado enquanto a empresa não ligar a função
 * (`FuncoesDaMensalidade`).
 */
return new class extends Migration
{
    private const COLUNAS = [
        'trial_ends_at', 'vigencia_fim', 'renovacao', 'vigencia_meses', 'fidelidade_ate', 'multa_fidelidade_percentual',
        'cancelar_em', 'preco_por_licenca_centavos', 'reajuste_indice', 'reajuste_em', 'reajuste_percentual', 'reajuste_teto', 'pagador_contact_id',
        'contrato_principal_id', 'pedido_do_cliente', 'vendedor_id', 'comissao_percentual', 'revenda_contact_id',
        'repasse_percentual', 'nivel_atendimento', 'preco_proprio', 'envio_chave',
    ];

    public function up(): void
    {
        if (Schema::hasTable('rb_subscriptions') && ! Schema::hasColumn('rb_subscriptions', 'vigencia_fim')) {
            Schema::table('rb_subscriptions', function (Blueprint $t) {
                $t->date('trial_ends_at')->nullable();
                $t->date('vigencia_fim')->nullable()->index('rb_subs_vigencia_idx');
                $t->string('renovacao', 12)->nullable()->comment('automatica | encerra');
                $t->unsignedSmallInteger('vigencia_meses')->nullable();
                $t->date('fidelidade_ate')->nullable();
                $t->decimal('multa_fidelidade_percentual', 5, 2)->nullable();
                $t->date('cancelar_em')->nullable()->index('rb_subs_cancelar_em_idx');
                $t->unsignedBigInteger('preco_por_licenca_centavos')->nullable();
                $t->string('reajuste_indice', 10)->nullable()->comment('ipca | igpm | fixo | nenhum');
                $t->date('reajuste_em')->nullable()->index('rb_subs_reajuste_em_idx');
                $t->decimal('reajuste_percentual', 5, 2)->nullable();
                $t->decimal('reajuste_teto', 5, 2)->nullable();
                $t->unsignedInteger('pagador_contact_id')->nullable();
                $t->unsignedBigInteger('contrato_principal_id')->nullable()->index('rb_subs_principal_idx');
                $t->string('pedido_do_cliente', 60)->nullable();
                $t->unsignedInteger('vendedor_id')->nullable();
                $t->decimal('comissao_percentual', 5, 2)->nullable();
                $t->unsignedInteger('revenda_contact_id')->nullable();
                $t->decimal('repasse_percentual', 5, 2)->nullable();
                $t->string('nivel_atendimento', 60)->nullable();
                // Contrato novo guarda o próprio preço (decisão de [W], 24/12/2026). Nulo = contrato de antes: segue o plano.
                $t->boolean('preco_proprio')->nullable();
                // Clique duplo em "Criar": a mesma tela não grava dois contratos.
                $t->uuid('envio_chave')->nullable();
                $t->unique(['business_id', 'envio_chave'], 'rb_subs_biz_envio_unique');
            });
        }

        if (! Schema::hasTable('rb_lancamentos')) {
            Schema::create('rb_lancamentos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->foreignId('subscription_id')->constrained('rb_subscriptions')->cascadeOnDelete();
                // item: soma sempre · unico: uma vez · desconto: abate N vezes · credito: abate até acabar
                $t->string('tipo', 14);
                $t->string('descricao', 150);
                $t->bigInteger('valor_centavos')->default(0)->comment('sempre positivo; o tipo diz se soma ou abate');
                $t->decimal('percentual', 5, 2)->nullable()->comment('desconto em % da mensalidade');
                $t->unsignedSmallInteger('vezes')->nullable()->comment('null = sem fim');
                $t->unsignedSmallInteger('usadas')->default(0);
                $t->bigInteger('consumido_centavos')->default(0);
                $t->date('a_partir_de')->nullable();
                $t->dateTime('encerrado_em')->nullable();
                $t->boolean('aguarda_aprovacao')->default(false);
                $t->unsignedInteger('aprovado_por')->nullable();
                $t->string('origem', 80)->nullable()->comment('chave de quem criou: não lança duas vezes');
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['subscription_id', 'encerrado_em'], 'rb_lanc_sub_idx');
                $t->unique(['business_id', 'origem'], 'rb_lanc_biz_origem_unique');
                $t->foreign('business_id', 'rb_lancamentos_business_fk')->references('id')->on('business')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('rb_cupons')) {
            Schema::create('rb_cupons', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->string('codigo', 30);
                $t->decimal('percentual', 5, 2)->nullable();
                $t->bigInteger('valor_centavos')->nullable();
                $t->unsignedSmallInteger('vezes')->nullable()->comment('em quantas faturas vale; null = todas');
                $t->date('valido_ate')->nullable();
                $t->unsignedInteger('limite')->nullable()->comment('quantos contratos podem usar');
                $t->unsignedInteger('usados')->default(0);
                $t->timestamps();
                $t->unique(['business_id', 'codigo'], 'rb_cupons_unique');
                $t->foreign('business_id', 'rb_cupons_business_fk')->references('id')->on('business')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('rb_acordos')) {
            Schema::create('rb_acordos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedInteger('contact_id')->index();
                $t->json('faturas_originais');
                $t->bigInteger('divida_centavos');
                $t->bigInteger('encargos_centavos')->default(0);
                $t->bigInteger('total_centavos');
                $t->unsignedSmallInteger('parcelas');
                $t->string('status', 12)->default('ativo')->comment('ativo | cumprido | quebrado');
                $t->dateTime('quebrado_em')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->foreign('business_id', 'rb_acordos_business_fk')->references('id')->on('business')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('rb_bloqueios')) {
            Schema::create('rb_bloqueios', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index()->comment('a empresa que cobra');
                $t->unsignedInteger('empresa_id')->index()->comment('a empresa do cliente');
                $t->unsignedInteger('contact_id');
                $t->unsignedSmallInteger('dias_de_atraso')->default(0);
                $t->dateTime('bloqueado_em')->nullable();
                $t->dateTime('liberado_em')->nullable();
                $t->string('liberado_por', 80)->nullable();
                $t->date('confianca_ate')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'empresa_id', 'liberado_em'], 'rb_bloq_aberto_idx');
                $t->foreign('business_id', 'rb_bloqueios_business_fk')->references('id')->on('business')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('rb_reajustes')) {
            Schema::create('rb_reajustes', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->uuid('lote')->index();
                $t->foreignId('subscription_id')->constrained('rb_subscriptions')->cascadeOnDelete();
                $t->string('indice', 10);
                $t->decimal('percentual', 6, 2);
                $t->string('periodo', 20)->nullable();
                $t->bigInteger('antes_centavos');
                $t->bigInteger('depois_centavos');
                $t->bigInteger('por_licenca_centavos')->nullable();
                $t->date('data_anterior')->nullable();
                $t->unsignedBigInteger('ultima_fatura')->default(0)->comment('a última fatura do contrato ao aplicar');
                $t->string('situacao', 10)->comment('aguarda | aplicado | recusado | desfeito');
                $t->unsignedInteger('created_by')->nullable();
                $t->unsignedInteger('aprovado_por')->nullable();
                $t->timestamps();
                $t->foreign('business_id', 'rb_reajustes_business_fk')->references('id')->on('business')->cascadeOnDelete();
            });
        }

        // Dado público e igual para todos (IPCA e IGP-M do Banco Central): sem empresa.
        if (! Schema::hasTable('rb_indices')) {
            Schema::create('rb_indices', function (Blueprint $t) {
                $t->id();
                $t->string('indice', 10);
                $t->char('mes', 7);
                $t->decimal('percentual', 8, 4);
                $t->string('fonte', 60);
                $t->timestamps();
                $t->unique(['indice', 'mes'], 'rb_indices_unique');
            });
        }

        if (! Schema::hasTable('rb_carteira_mensal')) {
            Schema::create('rb_carteira_mensal', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->char('mes', 7);
                $t->unsignedBigInteger('subscription_id');
                $t->unsignedInteger('contact_id');
                $t->string('situacao', 12);
                $t->bigInteger('mensal_centavos');
                $t->string('motivo_saida', 64)->nullable();
                $t->timestamp('created_at')->useCurrent();
                $t->unique(['business_id', 'mes', 'subscription_id'], 'rb_carteira_unique');
                $t->foreign('business_id', 'rb_carteira_business_fk')->references('id')->on('business')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['rb_carteira_mensal', 'rb_cupons', 'rb_indices', 'rb_bloqueios', 'rb_acordos', 'rb_lancamentos'] as $tabela) {
            Schema::dropIfExists($tabela);
        }
        if (Schema::hasColumn('rb_subscriptions', 'vigencia_fim')) {
            Schema::table('rb_subscriptions', function (Blueprint $t) {
                $t->dropUnique('rb_subs_biz_envio_unique');
                $t->dropColumn(self::COLUNAS);
            });
        }
    }
};
