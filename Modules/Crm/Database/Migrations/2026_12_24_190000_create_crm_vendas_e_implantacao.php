<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Venda e implantação (US-CRM-099 a US-CRM-113): funções por empresa, negócio completo, proposta com
 * itens e aceite, fechamento, implantação, primeiros 90 dias e fila de migração.
 *
 * Só acrescenta. Nenhuma linha gravada muda: `crm_deals.stage` passa de lista fixa para texto com os
 * mesmos valores (a empresa pode ter etapas próprias) e as colunas novas nascem nulas ou com o padrão
 * de hoje. Tudo o que usa estas tabelas nasce desligado em `crm_recursos`.
 *
 * Multi-tenant Tier 0 (ADR 0093): business_id com FK e índice em toda tabela.
 */
return new class extends Migration {
    private const TABELAS = [
        'crm_lotes_importacao', 'crm_migracoes', 'crm_implantacao_registros', 'crm_implantacao_tarefas', 'crm_implantacoes',
        'crm_implantacao_modelos', 'crm_fechamentos', 'crm_oferta_aprovacoes', 'crm_oferta_itens', 'crm_ofertas', 'crm_tabela_precos',
        'crm_negocio_pessoas', 'crm_negocio_eventos', 'crm_negocio_tarefas', 'crm_funis', 'crm_vendas_ajustes', 'crm_recursos',
    ];

    public function up(): void
    {
        $this->criar('crm_recursos', function (Blueprint $t) {
            $t->string('recurso', 40);
            $t->boolean('ligado')->default(false);
            $t->unsignedInteger('user_id')->nullable()->comment('quem ligou ou desligou por último');
            $t->unique(['business_id', 'recurso'], 'uq_crm_recursos_biz_recurso');
        });

        $this->criar('crm_vendas_ajustes', function (Blueprint $t) {
            $t->string('chave', 40)->comment('ver AjustesDeVendas::PADRAO');
            $t->json('valor');
            $t->unsignedInteger('user_id')->nullable();
            $t->unique(['business_id', 'chave'], 'uq_crm_ajustes_biz_chave');
        });

        $this->criar('crm_funis', function (Blueprint $t) {
            $t->string('nome', 80);
            $t->string('uso', 20)->default('venda')->comment('venda, migracao ou cliente');
            $t->json('etapas')->comment('id, rotulo, chance, prazo_dias, obrigatorios');
            $t->boolean('ativo')->default(true);
            $t->unsignedSmallInteger('ordem')->default(0);
        });

        if (Schema::hasTable('crm_deals')) {
            if (DB::getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE crm_deals MODIFY stage VARCHAR(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'lead'");
            }
            Schema::table('crm_deals', function (Blueprint $t) {
                foreach ([
                    'funil_id' => fn () => $t->unsignedBigInteger('funil_id')->nullable(),
                    'etapa_desde' => fn () => $t->dateTime('etapa_desde')->nullable(),
                    'fechado_em' => fn () => $t->dateTime('fechado_em')->nullable(),
                    'motivo_perda' => fn () => $t->string('motivo_perda', 40)->nullable(),
                    'primeiro_retorno_em' => fn () => $t->dateTime('primeiro_retorno_em')->nullable(),
                    'qualificacao' => fn () => $t->json('qualificacao')->nullable()->comment('porte, ramo, sistema atual, urgência'),
                    'indicado_por_id' => fn () => $t->unsignedInteger('indicado_por_id')->nullable()->comment('contato que indicou'),
                    'valor_confirmado' => fn () => $t->boolean('valor_confirmado')->default(false),
                    'versao' => fn () => $t->unsignedInteger('versao')->default(0),
                    'conversa_id' => fn () => $t->unsignedBigInteger('conversa_id')->nullable()->comment('conversa do WhatsApp que virou negócio'),
                ] as $coluna => $por) {
                    if (! Schema::hasColumn('crm_deals', $coluna)) {
                        $por();
                    }
                }
            });
            $this->indice('crm_deals', 'idx_crm_deals_biz_etapa', ['business_id', 'stage', 'updated_at']);
            $this->indice('crm_deals', 'idx_crm_deals_biz_dono', ['business_id', 'owner_user_id']);
        }

        $this->criar('crm_negocio_tarefas', function (Blueprint $t) {
            $t->unsignedBigInteger('deal_id');
            $t->string('tipo', 20)->default('retorno')->comment('retorno, ligacao, reuniao, demonstracao, proposta ou aviso');
            $t->string('titulo', 191);
            $t->string('link', 500)->nullable()->comment('sala da demonstração ou da reunião');
            $t->dateTime('vence_em');
            $t->unsignedInteger('responsavel_id');
            $t->dateTime('feita_em')->nullable();
            $t->unsignedInteger('feita_por')->nullable();
            $t->string('resultado', 1000)->nullable();
            $t->string('regra', 60)->nullable()->comment('regra que criou a tarefa; nula = criada por pessoa');
            $t->index(['business_id', 'feita_em', 'vence_em'], 'idx_crm_ntar_biz_venc');
            $t->index(['deal_id', 'feita_em'], 'idx_crm_ntar_deal');
            $t->foreign('deal_id', 'fk_crm_ntar_deal')->references('id')->on('crm_deals')->onDelete('cascade');
        });

        $this->criar('crm_negocio_eventos', function (Blueprint $t) {
            $t->unsignedBigInteger('deal_id');
            $t->string('tipo', 30);
            $t->string('texto', 1000);
            $t->json('dados')->nullable()->comment('antes e depois');
            $t->unsignedInteger('user_id')->nullable();
            $t->index(['deal_id', 'id'], 'idx_crm_neve_deal');
            $t->foreign('deal_id', 'fk_crm_neve_deal')->references('id')->on('crm_deals')->onDelete('cascade');
        });

        $this->criar('crm_negocio_pessoas', function (Blueprint $t) {
            $t->unsignedBigInteger('deal_id');
            $t->string('nome', 120);
            $t->string('papel', 20)->comment('decide, usa, paga ou influencia');
            $t->string('email', 160)->nullable();
            $t->string('telefone', 30)->nullable();
            $t->index('deal_id', 'idx_crm_npes_deal');
            $t->foreign('deal_id', 'fk_crm_npes_deal')->references('id')->on('crm_deals')->onDelete('cascade');
        });

        $this->criar('crm_tabela_precos', function (Blueprint $t) {
            $t->string('nome', 120);
            $t->string('tipo', 10)->comment('mensal ou unico');
            $t->decimal('preco', 15, 2);
            $t->unsignedInteger('horas')->nullable()->comment('horas de implantação incluídas');
            $t->boolean('ativo')->default(true);
        });

        $this->criar('crm_ofertas', function (Blueprint $t) {
            $t->unsignedBigInteger('deal_id');
            $t->unsignedInteger('contact_id')->nullable();
            $t->unsignedInteger('numero');
            $t->unsignedSmallInteger('versao')->default(1);
            $t->unsignedBigInteger('anterior_id')->nullable()->comment('versão que esta substitui');
            $t->string('situacao', 20)->default('rascunho')->comment('rascunho, aprovacao, liberada, enviada, aceita, recusada, cancelada ou substituida');
            $t->string('titulo', 191);
            $t->text('texto')->nullable();
            $t->json('opcoes')->comment('nome e totais de cada opção');
            $t->json('comparativo')->nullable()->comment('migração: o que muda no preço e no uso');
            $t->decimal('desconto_pct', 7, 4)->default(0)->comment('maior desconto entre as opções');
            $t->unsignedTinyInteger('niveis_exigidos')->default(0);
            $t->date('valida_ate');
            $t->char('token_hash', 64)->nullable()->unique('uq_crm_ofertas_token');
            $t->dateTime('enviada_em')->nullable();
            $t->dateTime('aberta_em')->nullable();
            $t->dateTime('ultima_abertura_em')->nullable();
            $t->unsignedInteger('aberturas')->default(0);
            $t->dateTime('decidida_em')->nullable();
            $t->unsignedTinyInteger('opcao_aceita')->nullable();
            $t->string('decidida_por', 120)->nullable();
            $t->string('decidida_cargo', 80)->nullable();
            $t->string('decidida_ip', 45)->nullable();
            $t->string('decidida_navegador', 255)->nullable();
            $t->string('motivo', 1000)->nullable();
            $t->longText('retrato')->nullable()->comment('o que foi aceito ou recusado, como o cliente viu; texto puro porque a coluna JSON reordena e a prova (retrato_hash) deixaria de bater');
            $t->char('retrato_hash', 64)->nullable();
            $t->unsignedInteger('created_by')->nullable();
            $t->json('autores')->nullable()->comment('quem criou ou mudou os valores; nenhum deles aprova o desconto');
            $t->unsignedInteger('edicao')->default(0)->comment('sobe a cada mudança; a tela manda a que leu');
            $t->unique(['business_id', 'numero', 'versao'], 'uq_crm_ofertas_numero');
            $t->index(['business_id', 'situacao', 'valida_ate'], 'idx_crm_ofertas_sit');
            $t->foreign('deal_id', 'fk_crm_ofertas_deal')->references('id')->on('crm_deals')->onDelete('cascade');
        });

        $this->criar('crm_oferta_itens', function (Blueprint $t) {
            $t->unsignedBigInteger('oferta_id');
            $t->unsignedTinyInteger('opcao')->default(1);
            $t->unsignedSmallInteger('ordem')->default(0);
            $t->unsignedBigInteger('tabela_id')->nullable();
            $t->string('descricao', 191);
            $t->string('tipo', 10)->comment('mensal ou unico');
            $t->string('loja', 120)->nullable()->comment('rede: preço por loja');
            $t->decimal('quantidade', 12, 3)->default(1);
            $t->decimal('preco', 15, 2);
            $t->decimal('desconto_pct', 7, 4)->default(0);
            $t->decimal('total', 15, 2);
            $t->unsignedInteger('horas')->nullable();
            $t->index(['oferta_id', 'opcao', 'ordem'], 'idx_crm_oitens');
            $t->foreign('oferta_id', 'fk_crm_oitens_oferta')->references('id')->on('crm_ofertas')->onDelete('cascade');
        });

        $this->criar('crm_oferta_aprovacoes', function (Blueprint $t) {
            $t->unsignedBigInteger('oferta_id');
            $t->unsignedTinyInteger('nivel');
            $t->boolean('aprovada');
            $t->string('comentario', 500)->nullable();
            $t->unsignedInteger('user_id');
            $t->unique(['oferta_id', 'nivel'], 'uq_crm_oaprov');
            $t->foreign('oferta_id', 'fk_crm_oaprov_oferta')->references('id')->on('crm_ofertas')->onDelete('cascade');
        });

        $this->criar('crm_fechamentos', function (Blueprint $t) {
            $t->unsignedBigInteger('deal_id');
            $t->unsignedInteger('contact_id');
            $t->unsignedBigInteger('oferta_id')->nullable();
            $t->unsignedBigInteger('aditivo_de_id')->nullable()->comment('o contrato que este aditivo completa');
            $t->json('itens');
            $t->decimal('valor_mensal', 15, 2)->default(0);
            $t->decimal('valor_unico', 15, 2)->default(0);
            $t->unsignedInteger('horas_vendidas')->default(0);
            $t->date('inicio')->nullable();
            $t->string('aceito_por', 120)->nullable();
            $t->dateTime('aceito_em')->nullable();
            $t->text('prometido')->nullable()->comment('o que o vendedor prometeu, por escrito');
            $t->unsignedBigInteger('assinatura_id')->nullable()->comment('rb_subscriptions.id');
            $t->dateTime('assinado_em')->nullable()->comment('quando o PDF assinado foi guardado');
            $t->json('assinantes')->nullable()->comment('nome e emissor de cada assinatura digital conferida');
            $t->string('assinado_arquivo', 191)->nullable();
            $t->unsignedInteger('created_by')->nullable();
            $t->unique('deal_id', 'uq_crm_fech_deal');
            $t->index(['business_id', 'contact_id'], 'idx_crm_fech_contato');
            $t->foreign('deal_id', 'fk_crm_fech_deal')->references('id')->on('crm_deals')->onDelete('cascade');
        });

        $this->criar('crm_implantacao_modelos', function (Blueprint $t) {
            $t->string('nome', 120);
            $t->string('ramo', 40);
            $t->json('tarefas')->comment('chave, fase, titulo, de_quem, dias, depende_de');
            $t->boolean('ativo')->default(true);
        });

        $this->criar('crm_implantacoes', function (Blueprint $t) {
            $t->unsignedBigInteger('deal_id')->nullable();
            $t->unsignedBigInteger('fechamento_id')->nullable();
            $t->unsignedInteger('contact_id');
            $t->unsignedBigInteger('rede_de_id')->nullable()->comment('projeto da rede; nulo = projeto sozinho ou o principal');
            $t->unsignedInteger('empresa_id')->nullable()->comment('empresa do cliente no sistema; só a operadora preenche');
            $t->string('titulo', 191);
            $t->string('ramo', 40);
            $t->string('situacao', 20)->default('andamento')->comment('andamento, pausada, concluida ou cancelada');
            $t->unsignedInteger('responsavel_id');
            $t->date('inicio');
            $t->date('prazo')->nullable();
            $t->text('prometido')->nullable();
            $t->unsignedInteger('horas_vendidas')->default(0);
            $t->decimal('valor_vendido', 15, 2)->default(0);
            $t->date('pausada_desde')->nullable();
            $t->string('pausa_de', 10)->nullable()->comment('cliente ou equipe');
            $t->string('pausa_motivo', 500)->nullable();
            $t->unsignedInteger('dias_pausada_cliente')->default(0);
            $t->date('entrou_em_uso')->nullable();
            $t->dateTime('concluida_em')->nullable();
            $t->string('aceita_por', 120)->nullable();
            $t->char('token_hash', 64)->nullable()->unique('uq_crm_impl_token');
            $t->unsignedInteger('created_by')->nullable();
            $t->unique('fechamento_id', 'uq_crm_impl_fech');
            $t->index(['business_id', 'situacao'], 'idx_crm_impl_sit');
        });

        $this->criar('crm_implantacao_tarefas', function (Blueprint $t) {
            $t->unsignedBigInteger('implantacao_id');
            $t->string('chave', 40);
            $t->string('fase', 60);
            $t->string('titulo', 191);
            $t->string('de_quem', 10)->default('equipe')->comment('equipe ou cliente');
            $t->unsignedSmallInteger('dias')->default(1)->comment('dias úteis para fazer');
            $t->unsignedSmallInteger('empurrada')->default(0)->comment('dias úteis de espera do cliente, que não contam como atraso');
            $t->string('depende_de', 40)->nullable();
            $t->date('prazo')->nullable();
            $t->unsignedInteger('responsavel_id')->nullable();
            $t->dateTime('feita_em')->nullable();
            $t->unsignedInteger('feita_por')->nullable();
            $t->string('feita_por_nome', 120)->nullable()->comment('cliente que marcou pelo link');
            $t->unsignedSmallInteger('ordem')->default(0);
            $t->unique(['implantacao_id', 'chave'], 'uq_crm_itar_chave');
            $t->foreign('implantacao_id', 'fk_crm_itar_impl')->references('id')->on('crm_implantacoes')->onDelete('cascade');
        });

        $this->criar('crm_implantacao_registros', function (Blueprint $t) {
            $t->unsignedBigInteger('implantacao_id');
            $t->string('tipo', 20)->comment('hora, treino, risco, contato, satisfacao, aceite, reuniao, retencao ou nota');
            $t->string('titulo', 191);
            $t->text('texto')->nullable();
            $t->date('data')->nullable()->comment('quando aconteceu ou quando é para acontecer');
            $t->unsignedInteger('minutos')->nullable();
            $t->unsignedTinyInteger('nota')->nullable();
            $t->json('dados')->nullable();
            $t->unsignedInteger('responsavel_id')->nullable();
            $t->dateTime('feito_em')->nullable();
            $t->unsignedInteger('user_id')->nullable();
            $t->index(['implantacao_id', 'tipo'], 'idx_crm_ireg_tipo');
            $t->index(['business_id', 'tipo', 'feito_em', 'data'], 'idx_crm_ireg_agenda');
            $t->foreign('implantacao_id', 'fk_crm_ireg_impl')->references('id')->on('crm_implantacoes')->onDelete('cascade');
        });

        $this->criar('crm_migracoes', function (Blueprint $t) {
            $t->unsignedInteger('empresa_id')->comment('empresa que usa o programa instalado');
            $t->string('situacao', 20)->default('fila')->comment('fila, preparando, simulada, marcada, virada, confirmada, voltou ou desistiu');
            $t->unsignedSmallInteger('onda')->nullable();
            $t->integer('prioridade')->default(0);
            $t->date('virada_em')->nullable()->comment('dia da virada: antes fica no antigo, a partir daqui no novo');
            $t->date('juntos_ate')->nullable()->comment('até quando os dois rodam juntos');
            $t->unsignedInteger('responsavel_id')->nullable();
            $t->json('conferencia')->nullable();
            $t->json('historico')->nullable();
            $t->unique(['business_id', 'empresa_id'], 'uq_crm_migr_empresa');
            $t->index(['business_id', 'situacao', 'onda'], 'idx_crm_migr_sit');
        });

        $this->criar('crm_lotes_importacao', function (Blueprint $t) {
            $t->string('tipo', 20)->comment('contatos ou titulos');
            $t->string('origem', 80)->nullable();
            $t->string('situacao', 20)->default('fila')->comment('fila, rodando, pronta, falhou ou desfeita');
            $t->unsignedInteger('linhas')->default(0);
            $t->unsignedInteger('lidas')->default(0);
            $t->unsignedInteger('entraram')->default(0);
            $t->longText('pulados')->nullable()->comment('linha e motivo');
            $t->longText('ids')->nullable()->comment('o que este lote criou, para desfazer');
            $t->longText('conteudo')->nullable()->comment('linhas ainda não lidas');
            $t->unsignedInteger('user_id')->nullable();
        });
    }

    public function down(): void
    {
        foreach (self::TABELAS as $t) {
            Schema::dropIfExists($t);
        }
        if (Schema::hasTable('crm_deals')) {
            Schema::table('crm_deals', function (Blueprint $t) {
                $t->dropIndex('idx_crm_deals_biz_etapa');
                $t->dropIndex('idx_crm_deals_biz_dono');
                $t->dropColumn(['funil_id', 'etapa_desde', 'fechado_em', 'motivo_perda', 'primeiro_retorno_em', 'qualificacao', 'indicado_por_id', 'valor_confirmado', 'versao', 'conversa_id']);
            });
        }
        // `crm_deals.stage` fica como texto: voltar à lista fixa apagaria etapas próprias já usadas.
    }

    private function criar(string $tabela, callable $colunas): void
    {
        if (Schema::hasTable($tabela)) {
            return;
        }
        Schema::create($tabela, function (Blueprint $t) use ($colunas, $tabela) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $colunas($t);
            $t->timestamps();
            $t->foreign('business_id', 'fk_'.substr($tabela, 4).'_biz')->references('id')->on('business')->onDelete('cascade');
        });
    }

    /** @param list<string> $colunas */
    private function indice(string $tabela, string $nome, array $colunas): void
    {
        if (! collect(Schema::getIndexes($tabela))->contains(fn (array $i) => $i['name'] === $nome)) {
            Schema::table($tabela, fn (Blueprint $t) => $t->index($colunas, $nome));
        }
    }
};
