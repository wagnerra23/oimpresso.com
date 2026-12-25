<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Visita técnica e equipe de rua (US-COMVIS-062..065): visita com medidas e fotos, presença da equipe na instalação,
 * serviço extra aceito pelo cliente no local, ocorrência (dano, material, diário) e treinamento com validade.
 *
 * Só acrescenta: tabelas novas e colunas nulas em `cv_instalacoes`. As funções nascem desligadas em `comvis_recursos`.
 * Multi-tenant Tier 0 (ADR 0093): business_id com FK e índice em toda tabela.
 */
return new class extends Migration
{
    private const TABELAS = ['comvis_treinamentos', 'comvis_ocorrencias', 'comvis_extras', 'comvis_fotos', 'comvis_visita_medidas', 'comvis_visitas'];

    public function up(): void
    {
        $this->criar('comvis_visitas', function (Blueprint $t) {
            $t->unsignedInteger('contato_id')->nullable();
            $t->unsignedBigInteger('orcamento_id')->nullable()->comment('orçamento que pediu a visita, ou que nasceu dela');
            $t->string('tipo', 20)->comment('ver RoteiroDaVisita::TIPOS');
            $t->unsignedInteger('tecnico_id');
            $t->dateTime('inicio');
            $t->dateTime('fim');
            $t->string('endereco', 255)->nullable();
            $t->string('contato_local', 120)->nullable();
            $t->string('telefone_local', 30)->nullable();
            $t->string('status', 20)->default('agendada')->comment('agendada, ausente, feita, cancelada');
            $t->json('respostas_json')->nullable();
            $t->text('relatorio')->nullable();
            $t->decimal('taxa', 15, 2)->default(0);
            $t->dateTime('taxa_paga_em')->nullable();
            $t->dateTime('taxa_abatida_em')->nullable();
            $t->decimal('taxa_abatida', 15, 2)->nullable()->comment('quanto dela está no desconto do orçamento hoje');
            $t->dateTime('feita_em')->nullable();
            $t->json('historico_json')->nullable()->comment('remarcações, ausências e cancelamento: quando, por quê, quem');
            $t->unsignedInteger('user_id')->nullable();
            $t->index(['business_id', 'inicio'], 'idx_cv_visitas_biz_inicio');
            $t->index(['business_id', 'tecnico_id', 'inicio'], 'idx_cv_visitas_biz_tecnico');
            $t->index(['business_id', 'orcamento_id'], 'idx_cv_visitas_biz_orc');
        });

        $this->criar('comvis_visita_medidas', function (Blueprint $t) {
            $t->unsignedBigInteger('visita_id');
            $t->unsignedBigInteger('orcamento_item_id')->nullable()->comment('peça do orçamento que esta medida confere');
            $t->unsignedBigInteger('material_id')->nullable();
            $t->string('descricao', 255);
            $t->decimal('largura_m', 8, 3);
            $t->decimal('altura_m', 8, 3);
            $t->unsignedInteger('quantidade')->default(1);
            $t->string('observacoes', 500)->nullable();
            $t->unsignedBigInteger('substituida_por')->nullable()->comment('medida corrigida: a antiga fica no histórico');
            $t->unsignedInteger('user_id')->nullable()->comment('quem mediu');
            $t->index(['business_id', 'visita_id'], 'idx_cv_medidas_biz_visita');
            $t->foreign('visita_id', 'fk_cv_medidas_visita')->references('id')->on('comvis_visitas')->onDelete('cascade');
        });

        $this->criar('comvis_fotos', function (Blueprint $t) {
            $t->string('dono', 20)->comment('visita, ocorrencia, ponto, loja, veiculo');
            $t->unsignedBigInteger('dono_id');
            $t->string('momento', 20)->nullable()->comment('antes, depois, avaria, prova');
            $t->string('legenda', 255)->nullable();
            $t->json('marcacoes_json')->nullable()->comment('cotas e observações em cima da foto, em fração 0..1');
            $t->unsignedInteger('user_id')->nullable();
            $t->index(['business_id', 'dono', 'dono_id'], 'idx_cv_fotos_biz_dono');
        });

        $this->criar('comvis_extras', function (Blueprint $t) {
            $t->unsignedBigInteger('os_id');
            $t->unsignedBigInteger('instalacao_id')->nullable();
            $t->string('descricao', 255);
            $t->decimal('valor', 15, 2);
            $t->char('token_hash', 64)->unique('uq_cv_extras_token');
            $t->dateTime('expira_em');
            $t->string('situacao', 20)->default('esperando')->comment('esperando, aceito, recusado');
            $t->string('decidido_por', 120)->nullable();
            $t->dateTime('decidido_em')->nullable();
            $t->string('ip', 45)->nullable();
            $t->unsignedInteger('user_id')->nullable();
            $t->index(['business_id', 'os_id'], 'idx_cv_extras_biz_os');
            $t->foreign('os_id', 'fk_cv_extras_os')->references('id')->on('comvis_os')->onDelete('cascade');
        });

        $this->criar('comvis_ocorrencias', function (Blueprint $t) {
            $t->unsignedBigInteger('os_id');
            $t->unsignedBigInteger('instalacao_id')->nullable();
            $t->string('tipo', 20)->comment('dano, material, diario ou risco');
            $t->string('descricao', 500);
            $t->string('responsavel', 20)->nullable()->comment('cliente, grafica ou terceiro');
            $t->decimal('custo', 15, 2)->default(0);
            $t->string('acerto', 500)->nullable();
            $t->dateTime('resolvida_em')->nullable();
            $t->json('dados_json')->nullable();
            $t->unsignedInteger('user_id')->nullable();
            $t->index(['business_id', 'os_id', 'tipo'], 'idx_cv_ocorrencias_biz_os');
            $t->foreign('os_id', 'fk_cv_ocorrencias_os')->references('id')->on('comvis_os')->onDelete('cascade');
        });

        $this->criar('comvis_treinamentos', function (Blueprint $t) {
            $t->unsignedInteger('user_id');
            $t->string('tipo', 20)->comment('altura (NR-35) ou eletrica (NR-10)');
            $t->date('validade');
            $t->unique(['business_id', 'user_id', 'tipo'], 'uq_cv_treinamentos_pessoa');
        });

        if (! Schema::hasColumn('cv_instalacoes', 'chegada_em')) {
            Schema::table('cv_instalacoes', function (Blueprint $t) {
                $t->dateTime('chegada_em')->nullable();
                $t->dateTime('saida_em')->nullable();
                $t->unsignedInteger('minutos_no_local')->default(0)->comment('soma das idas já encerradas');
                $t->json('exige_json')->nullable()->comment('altura, eletrica e risco: o que esta instalação exige da equipe');
                $t->string('ida', 20)->default('instalacao')->comment('instalacao, garantia (refação, sem cobrar), manutencao ou retirada');
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABELAS as $tabela) {
            Schema::dropIfExists($tabela);
        }
        if (Schema::hasColumn('cv_instalacoes', 'chegada_em')) {
            Schema::table('cv_instalacoes', fn (Blueprint $t) => $t->dropColumn(['chegada_em', 'saida_em', 'minutos_no_local', 'exige_json', 'ida']));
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
