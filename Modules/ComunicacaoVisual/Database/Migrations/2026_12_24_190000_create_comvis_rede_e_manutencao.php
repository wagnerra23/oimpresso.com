<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Depois da entrega e rede de lojas (US-COMVIS-069..076): garantia por parte, chamado, contrato com medição, campanha em
 * muitas lojas, pontos instalados com etiqueta, instalador terceirizado, portfólio e as páginas sem login.
 *
 * Só acrescenta: tabelas novas e colunas nulas em `cv_instalacoes`. As funções nascem desligadas em `comvis_recursos`.
 * Multi-tenant Tier 0 (ADR 0093): business_id com FK e índice em toda tabela.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->criar('comvis_links', function (Blueprint $t) {
            $t->string('tipo', 20)->comment('campanha, loja, parceiro, medicao, portfolio');
            $t->unsignedBigInteger('ref_id');
            $t->char('token_hash', 64)->unique('uq_cv_links_token');
            $t->dateTime('expira_em')->nullable();
            $t->dateTime('respondido_em')->nullable();
            $t->string('respondido_por', 120)->nullable();
            $t->string('ip', 45)->nullable();
            $t->unsignedInteger('user_id')->nullable();
            $t->index(['business_id', 'tipo', 'ref_id'], 'idx_cv_links_biz_ref');
        });

        $this->criar('comvis_garantias', function (Blueprint $t) {
            $t->unsignedBigInteger('os_id');
            $t->string('parte', 30);
            $t->date('vale_ate');
            $t->index(['business_id', 'os_id'], 'idx_cv_garantias_biz_os');
        });

        $this->criar('comvis_contratos', function (Blueprint $t) {
            $t->unsignedInteger('contato_id');
            $t->string('nome', 120);
            $t->date('inicio');
            $t->date('fim')->nullable();
            $t->unsignedInteger('a_cada_meses')->nullable()->comment('visita preventiva; nulo = só atende chamado');
            $t->date('proxima_visita')->nullable();
            $t->unsignedInteger('prazo_horas')->nullable()->comment('prazo de atendimento do chamado');
            $t->json('precos_json')->nullable()->comment('lista de serviço, valor, vale_de e vale_ate');
            $t->boolean('ativo')->default(true);
            $t->unsignedInteger('user_id')->nullable();
            $t->index(['business_id', 'ativo'], 'idx_cv_contratos_biz');
        });

        $this->criar('comvis_locais', function (Blueprint $t) {
            $t->unsignedInteger('contato_id');
            $t->string('codigo', 40)->nullable();
            $t->string('nome', 120);
            $t->string('endereco', 255)->nullable();
            $t->string('cidade', 80)->nullable();
            $t->string('uf', 2)->nullable();
            $t->string('regiao', 60)->nullable();
            $t->string('modelo', 40)->nullable()->comment('modelo de loja: pequena, média, grande');
            $t->string('responsavel', 120)->nullable();
            $t->string('telefone', 30)->nullable();
            $t->unsignedInteger('user_id')->nullable();
            $t->index(['business_id', 'contato_id'], 'idx_cv_locais_biz_contato');
        });

        $this->criar('comvis_pontos', function (Blueprint $t) {
            $t->unsignedBigInteger('local_id');
            $t->unsignedBigInteger('os_id')->nullable();
            $t->unsignedInteger('numero');
            $t->string('tipo', 40)->nullable();
            $t->string('descricao', 255);
            $t->string('texto', 500)->nullable()->comment('o que está escrito na placa');
            $t->string('material', 120)->nullable();
            $t->date('instalado_em')->nullable();
            $t->unsignedInteger('vida_util_meses')->nullable();
            $t->decimal('planta_x', 6, 4)->nullable()->comment('posição na planta, em fração 0..1');
            $t->decimal('planta_y', 6, 4)->nullable();
            $t->json('conferencia_json')->nullable()->comment('braile, contraste, altura, rota de fuga');
            $t->string('situacao', 20)->default('previsto')->comment('previsto, aprovado, instalado, retirado');
            $t->string('codigo_qr', 24)->unique('uq_cv_pontos_qr')->comment('vai impresso na etiqueta');
            $t->unsignedInteger('user_id')->nullable();
            $t->index(['business_id', 'local_id'], 'idx_cv_pontos_biz_local');
        });

        $this->criar('comvis_chamados', function (Blueprint $t) {
            $t->unsignedInteger('contato_id')->nullable();
            $t->unsignedBigInteger('os_id')->nullable();
            $t->unsignedBigInteger('ponto_id')->nullable();
            $t->unsignedBigInteger('contrato_id')->nullable();
            $t->string('origem', 20)->comment('equipe, cliente ou contrato');
            $t->string('descricao', 500);
            $t->string('servico', 120)->nullable()->comment('serviço da tabela do contrato');
            $t->string('parte', 30)->nullable()->comment('parte com garantia própria');
            $t->boolean('em_garantia')->default(false);
            $t->string('quem', 120)->nullable();
            $t->string('telefone', 30)->nullable();
            $t->dateTime('prazo_em')->nullable();
            $t->string('situacao', 20)->default('aberto')->comment('aberto, agendado, resolvido, cancelado');
            $t->unsignedBigInteger('instalacao_id')->nullable();
            $t->unsignedBigInteger('orcamento_id')->nullable();
            $t->string('solucao', 500)->nullable();
            $t->dateTime('resolvido_em')->nullable();
            $t->unsignedBigInteger('medicao_id')->nullable();
            $t->unsignedInteger('user_id')->nullable();
            $t->index(['business_id', 'situacao', 'prazo_em'], 'idx_cv_chamados_biz_sit');
            $t->index(['business_id', 'os_id'], 'idx_cv_chamados_biz_os');
            $t->index(['business_id', 'ponto_id'], 'idx_cv_chamados_biz_ponto');
        });

        $this->criar('comvis_recebimentos', function (Blueprint $t) {
            $t->unsignedBigInteger('os_id');
            $t->decimal('valor', 15, 2)->comment('negativo = devolvido ao cliente');
            $t->decimal('na_venda', 15, 2)->default(0)->comment('quanto dele já entrou como pagamento em venda');
            $t->string('forma', 40)->comment('forma de pagamento do núcleo');
            $t->date('recebido_em');
            $t->unsignedInteger('transaction_id')->nullable()->comment('última venda em que entrou como pagamento');
            $t->dateTime('desfeito_em')->nullable();
            $t->unsignedInteger('user_id')->nullable();
            $t->index(['business_id', 'os_id'], 'idx_cv_recebimentos_biz_os');
        });

        $this->criar('comvis_medicoes', function (Blueprint $t) {
            $t->unsignedBigInteger('contrato_id');
            $t->char('mes', 7)->comment('AAAA-MM');
            $t->json('itens_json')->nullable();
            $t->decimal('total', 15, 2)->default(0);
            $t->string('situacao', 20)->default('aberta')->comment('aberta, conferida, contestada, faturada');
            $t->string('conferido_por', 120)->nullable();
            $t->dateTime('conferido_em')->nullable();
            $t->string('observacao', 500)->nullable();
            $t->unsignedBigInteger('orcamento_id')->nullable();
            $t->unsignedInteger('user_id')->nullable();
            $t->index(['business_id', 'contrato_id', 'mes'], 'idx_cv_medicoes_biz_mes');
        });

        $this->criar('comvis_campanhas', function (Blueprint $t) {
            $t->unsignedInteger('contato_id');
            $t->string('nome', 120);
            $t->date('prazo')->nullable();
            $t->json('modelos_json')->nullable()->comment('itens de cada modelo de loja');
            $t->unsignedBigInteger('piloto_id')->nullable()->comment('loja piloto');
            $t->dateTime('piloto_aprovado_em')->nullable();
            $t->string('piloto_aprovado_por', 120)->nullable();
            $t->unsignedInteger('arte_versao')->default(1);
            $t->string('situacao', 20)->default('aberta')->comment('aberta ou encerrada');
            $t->unsignedInteger('user_id')->nullable();
            $t->index(['business_id', 'situacao'], 'idx_cv_campanhas_biz');
        });

        $this->criar('comvis_campanha_lojas', function (Blueprint $t) {
            $t->unsignedBigInteger('campanha_id');
            $t->unsignedBigInteger('local_id');
            $t->json('itens_json')->nullable()->comment('descricao, material_id, largura_m, altura_m, quantidade');
            $t->unsignedInteger('onda')->nullable();
            $t->date('data_prevista')->nullable();
            $t->unsignedBigInteger('os_id')->nullable();
            $t->unsignedBigInteger('visita_id')->nullable();
            $t->unsignedInteger('arte_versao')->nullable();
            $t->string('situacao', 20)->default('aberta')->comment('aberta, liberada, instalada, cancelada');
            $t->string('problema', 500)->nullable();
            $t->dateTime('confirmada_em')->nullable();
            $t->string('confirmada_por', 120)->nullable();
            $t->boolean('loja_instala')->default(false)->comment('a própria loja instala e manda a foto');
            $t->string('ia_parecer', 500)->nullable();
            $t->index(['business_id', 'campanha_id'], 'idx_cv_camp_lojas_biz');
        });

        $this->criar('comvis_parceiros', function (Blueprint $t) {
            $t->unsignedInteger('contato_id')->nullable()->comment('fornecedor no cadastro');
            $t->string('nome', 120);
            $t->string('cidade', 80)->nullable();
            $t->string('telefone', 30)->nullable();
            $t->decimal('valor_servico', 15, 2)->default(0);
            $t->json('documentos_json')->nullable()->comment('nome => validade');
            $t->boolean('ativo')->default(true);
            $t->index(['business_id', 'ativo'], 'idx_cv_parceiros_biz');
        });

        $this->criar('comvis_portfolio', function (Blueprint $t) {
            $t->unsignedBigInteger('os_id');
            $t->string('titulo', 120);
            $t->string('situacao', 20)->default('pedido')->comment('pedido, autorizado, recusado');
            $t->string('autorizado_por', 120)->nullable();
            $t->dateTime('autorizado_em')->nullable();
            $t->unsignedInteger('user_id')->nullable();
            $t->index(['business_id', 'situacao'], 'idx_cv_portfolio_biz');
        });

        if (! Schema::hasColumn('cv_instalacoes', 'parceiro_id')) {
            Schema::table('cv_instalacoes', function (Blueprint $t) {
                $t->unsignedBigInteger('parceiro_id')->nullable()->comment('terceirizado que faz esta instalação');
                $t->decimal('parceiro_valor', 15, 2)->nullable()->comment('combinado com o terceirizado');
                $t->dateTime('parceiro_pago_em')->nullable();
                $t->unsignedInteger('parceiro_transacao_id')->nullable()->comment('despesa lançada no Financeiro');
                $t->unsignedInteger('responsavel_id')->nullable()->comment('quem responde pela obra quando há várias equipes');
                $t->unsignedInteger('filial_id')->nullable()->comment('local da empresa que faz a instalação');
            });
        }
    }

    public function down(): void
    {
        foreach (['comvis_portfolio', 'comvis_parceiros', 'comvis_campanha_lojas', 'comvis_campanhas', 'comvis_medicoes', 'comvis_recebimentos', 'comvis_chamados', 'comvis_pontos', 'comvis_locais', 'comvis_contratos', 'comvis_garantias', 'comvis_links'] as $tabela) {
            Schema::dropIfExists($tabela);
        }
        if (Schema::hasColumn('cv_instalacoes', 'parceiro_id')) {
            Schema::table('cv_instalacoes', fn (Blueprint $t) => $t->dropColumn(['parceiro_id', 'parceiro_valor', 'parceiro_pago_em', 'parceiro_transacao_id', 'responsavel_id', 'filial_id']));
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
