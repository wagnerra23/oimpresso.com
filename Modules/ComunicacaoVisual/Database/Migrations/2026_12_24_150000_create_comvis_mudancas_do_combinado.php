<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quando o combinado muda (US-COMVIS-024..029): chaves por empresa, histórico de mudanças da OS e da
 * instalação, versões do orçamento, serviço de terceiro, entrega em partes e pendências antes de instalar.
 *
 * Só acrescenta. Nenhum valor gravado muda: as colunas novas nascem nulas ou com o padrão de hoje
 * (`versao` = 1), e as funções que as usam nascem desligadas em `comvis_recursos`.
 *
 * Multi-tenant Tier 0 (ADR 0093): business_id com FK e índice em toda tabela.
 */
return new class extends Migration {
    private const TABELAS = ['comvis_os_pendencias', 'comvis_entrega_itens', 'comvis_entregas', 'comvis_terceiros', 'comvis_os_mudancas', 'comvis_recursos'];

    public function up(): void
    {
        $this->criar('comvis_recursos', function (Blueprint $t) {
            $t->string('recurso', 40);
            $t->boolean('ligado')->default(false);
            $t->unsignedInteger('user_id')->nullable()->comment('quem ligou ou desligou por último');
            $t->unique(['business_id', 'recurso'], 'uq_cv_recursos_biz_recurso');
        });

        $this->criar('comvis_os_mudancas', function (Blueprint $t) {
            $t->unsignedBigInteger('os_id');
            $t->unsignedBigInteger('instalacao_id')->nullable();
            $t->unsignedBigInteger('orcamento_id')->nullable()->comment('versão do orçamento que passou a valer');
            $t->string('tipo', 30)->comment('ver MudancaDaOs::TIPOS');
            $t->string('responsavel', 20)->nullable()->comment('cliente, grafica ou clima');
            $t->string('motivo', 500);
            $t->decimal('valor_cobrar', 15, 2)->default(0);
            $t->decimal('custo', 15, 2)->nullable()->comment('custo real até o momento da mudança');
            $t->json('dados_json')->nullable()->comment('antes e depois');
            $t->unsignedInteger('user_id')->nullable();
            $t->index(['business_id', 'os_id'], 'idx_cv_mudancas_biz_os');
            $t->index(['business_id', 'tipo'], 'idx_cv_mudancas_biz_tipo');
            $t->foreign('os_id', 'fk_cv_mudancas_os')->references('id')->on('comvis_os')->onDelete('cascade');
            $t->foreign('instalacao_id', 'fk_cv_mudancas_inst')->references('id')->on('cv_instalacoes')->onDelete('set null');
        });

        $this->criar('comvis_terceiros', function (Blueprint $t) {
            $t->unsignedBigInteger('os_id');
            $t->unsignedInteger('fornecedor_id')->nullable();
            $t->string('tipo', 20)->default('servico')->comment('servico (volta para a gráfica) ou equipamento (usado no dia)');
            $t->string('descricao', 255);
            $t->decimal('custo', 15, 2)->default(0);
            $t->date('enviado_em')->nullable();
            $t->date('prometido_para')->nullable();
            $t->date('devolvido_em')->nullable();
            $t->string('situacao', 20)->default('enviado')->comment('enviado, recebido, com_defeito, cancelado');
            $t->string('motivo', 500)->nullable()->comment('o defeito, ou por que cancelou');
            $t->unsignedBigInteger('refaz_id')->nullable()->comment('o envio com defeito que este refaz');
            $t->unsignedInteger('user_id')->nullable();
            $t->index(['business_id', 'os_id'], 'idx_cv_terceiros_biz_os');
            $t->index(['business_id', 'situacao', 'prometido_para'], 'idx_cv_terceiros_biz_sit');
            $t->foreign('os_id', 'fk_cv_terceiros_os')->references('id')->on('comvis_os')->onDelete('cascade');
        });

        $this->criar('comvis_entregas', function (Blueprint $t) {
            $t->unsignedBigInteger('os_id');
            $t->string('tipo', 20)->default('entrega')->comment('entrega (saiu) ou avaria (voltou para refazer)');
            $t->string('recebido_por', 120)->nullable();
            $t->unsignedSmallInteger('volumes')->default(1);
            $t->string('observacoes', 500)->nullable();
            $t->unsignedInteger('user_id')->nullable();
            $t->index(['business_id', 'os_id'], 'idx_cv_entregas_biz_os');
            $t->foreign('os_id', 'fk_cv_entregas_os')->references('id')->on('comvis_os')->onDelete('cascade');
        });

        $this->criar('comvis_entrega_itens', function (Blueprint $t) {
            $t->unsignedBigInteger('entrega_id');
            $t->unsignedBigInteger('os_item_id');
            $t->unsignedInteger('quantidade');
            $t->index(['business_id', 'os_item_id'], 'idx_cv_entrega_itens_biz_item');
            $t->foreign('entrega_id', 'fk_cv_entrega_itens_entrega')->references('id')->on('comvis_entregas')->onDelete('cascade');
            $t->foreign('os_item_id', 'fk_cv_entrega_itens_item')->references('id')->on('comvis_os_itens')->onDelete('cascade');
        });

        $this->criar('comvis_os_pendencias', function (Blueprint $t) {
            $t->unsignedBigInteger('os_id');
            $t->string('tipo', 20)->comment('local, documento, seguranca ou carga');
            $t->string('descricao', 255);
            $t->date('validade')->nullable()->comment('documento: licença, ART ou autorização vence neste dia');
            $t->timestamp('resolvida_em')->nullable();
            $t->unsignedInteger('resolvida_por')->nullable();
            $t->unsignedInteger('user_id')->nullable();
            $t->index(['business_id', 'os_id', 'tipo'], 'idx_cv_pendencias_biz_os');
            $t->foreign('os_id', 'fk_cv_pendencias_os')->references('id')->on('comvis_os')->onDelete('cascade');
        });

        if (! Schema::hasColumn('comvis_orcamentos', 'versao')) {
            Schema::table('comvis_orcamentos', function (Blueprint $t) {
                $t->unsignedSmallInteger('versao')->default(1);
                $t->unsignedBigInteger('origem_id')->nullable()->comment('orçamento de onde este nasceu (repetido, nova versão ou parte que o cliente deixou de fora)');
                $t->string('origem_tipo', 20)->nullable()->comment('repeticao, mudanca ou parte');
                $t->unsignedBigInteger('os_alterada_id')->nullable()->comment('OS que muda quando o cliente aceitar esta versão');
                $t->string('motivo_perda', 60)->nullable();
                $t->index(['business_id', 'origem_id'], 'idx_comvis_orc_biz_origem');
                $t->index(['business_id', 'os_alterada_id'], 'idx_comvis_orc_biz_os_alterada');
            });
        }
        $this->status(['rascunho', 'enviado', 'aprovado', 'recusado', 'expirado', 'substituido']);

        if (! Schema::hasColumn('comvis_os', 'pronta_em')) {
            Schema::table('comvis_os', function (Blueprint $t) {
                $t->timestamp('pronta_em')->nullable()->comment('quando a OS chegou à etapa Entrega');
                $t->string('prateleira', 40)->nullable()->comment('onde a peça pronta espera');
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABELAS as $tabela) {
            Schema::dropIfExists($tabela);
        }
        if (Schema::hasColumn('comvis_orcamentos', 'versao')) {
            DB::table('comvis_orcamentos')->where('status', 'substituido')->update(['status' => 'recusado']);
            $this->status(['rascunho', 'enviado', 'aprovado', 'recusado', 'expirado']);
            Schema::table('comvis_orcamentos', function (Blueprint $t) {
                $t->dropIndex('idx_comvis_orc_biz_origem');
                $t->dropIndex('idx_comvis_orc_biz_os_alterada');
                $t->dropColumn(['versao', 'origem_id', 'origem_tipo', 'os_alterada_id', 'motivo_perda']);
            });
        }
        if (Schema::hasColumn('comvis_os', 'pronta_em')) {
            Schema::table('comvis_os', fn (Blueprint $t) => $t->dropColumn(['pronta_em', 'prateleira']));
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

    /** @param list<string> $valores */
    private function status(array $valores): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return; // SQLite dos testes: o enum é texto com CHECK, e nenhum teste de lá usa o status novo
        }
        $lista = implode(',', array_map(fn ($v) => "'{$v}'", $valores));
        DB::statement("ALTER TABLE `comvis_orcamentos` MODIFY `status` ENUM({$lista}) NOT NULL DEFAULT 'rascunho'");
    }
};
