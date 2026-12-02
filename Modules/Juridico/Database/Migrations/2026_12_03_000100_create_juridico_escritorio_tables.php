<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lote J2 do Juridico: o modo escritório, vendido como AdvPerícia (US-JURIDICO-013 · ADR 0468).
 *
 *  - jr_casos            → ganha `origem` (associacao|escritorio), `beneficio_alvo` e `contact_id` (o cliente do
 *                          escritório). No modo escritório não há autorização, plano nem paciente do LinhaCuidado:
 *                          as três colunas passam a aceitar nulo. O modo associação segue igual (preenche as três).
 *  - jr_quesitos         → catálogo global e versionado dos quesitos da perícia (CNJ e complementares). Sem
 *                          business_id: é referência, igual para todos os escritórios; nada do cliente fica aqui.
 *  - jr_provas           → cada prova do caso (registro do paciente, laudo, atestado, receita, CNIS) e a leitura.
 *  - jr_eventos_funcionais → a linha do tempo clínica e funcional do caso.
 *  - jr_prova_quesito    → que prova responde que quesito, com a força. Só inclusão: mudar = gravar outra linha.
 *  - jr_dossies          → cada dossiê gerado (versão, páginas, hash). Só inclusão.
 *
 * Toda tabela de negócio tem business_id indexado com FK (ADR 0093). O texto de saúde fica cifrado pelo model
 * (cast `encrypted`); o banco guarda o texto já cifrado.
 */
return new class extends Migration
{
    private const SO_INCLUSAO = ['jr_prova_quesito', 'jr_dossies'];

    public function up(): void
    {
        if (Schema::hasTable('jr_casos') && ! Schema::hasColumn('jr_casos', 'origem')) {
            Schema::table('jr_casos', function (Blueprint $t) {
                $t->string('origem', 12)->default('associacao')->after('business_id')->comment('associacao|escritorio');
                $t->string('beneficio_alvo', 30)->nullable()->after('tipo')->comment('config juridico.beneficios_alvo');
                $t->unsignedInteger('contact_id')->nullable()->after('paciente_id')->comment('cliente do escritório (contacts)');
                $t->index(['business_id', 'origem'], 'jr_casos_biz_origem_idx');
            });
            Schema::table('jr_casos', function (Blueprint $t) {
                $t->unsignedBigInteger('autorizacao_id')->nullable()->change();
                $t->unsignedBigInteger('plano_id')->nullable()->change();
                $t->unsignedBigInteger('paciente_id')->nullable()->change();
            });
        }

        if (! Schema::hasTable('jr_quesitos')) {
            Schema::create('jr_quesitos', function (Blueprint $t) {
                $t->id();
                $t->string('modelo', 40)->comment('config juridico.modelos_quesitos');
                $t->string('codigo', 10)->comment('Q1, Q2...');
                $t->text('texto');
                $t->string('origem', 12)->default('cnj')->comment('cnj|complementar');
                $t->unsignedSmallInteger('versao')->default(1);
                $t->unsignedSmallInteger('ordem')->default(0);
                $t->timestamps();
                $t->unique(['modelo', 'codigo', 'versao'], 'jr_quesitos_modelo_cod_ver_uq');
            });
        }

        if (! Schema::hasTable('jr_provas')) {
            Schema::create('jr_provas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('caso_id');
                $t->string('tipo', 20)->comment('config juridico.tipos_prova');
                $t->string('titulo', 160);
                $t->string('origem', 12)->default('escritorio')->comment('pacote|escritorio');
                $t->date('data_documento')->nullable();
                $t->string('arquivo', 255)->nullable();
                $t->longText('texto_lido')->nullable()->comment('cifrado pelo model');
                $t->string('leitura', 12)->default('pendente')->comment('pendente|lida|conferida|falhou');
                $t->unsignedInteger('conferida_por')->nullable();
                $t->timestamp('conferida_em')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'caso_id'], 'jr_provas_biz_caso_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('caso_id')->references('id')->on('jr_casos');
            });
        }

        if (! Schema::hasTable('jr_eventos_funcionais')) {
            Schema::create('jr_eventos_funcionais', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('caso_id');
                $t->date('data');
                $t->string('tipo', 12)->comment('clinico|funcional|trabalho|processo');
                $t->text('descricao')->comment('cifrado pelo model');
                $t->boolean('marco')->default(false);
                $t->unsignedBigInteger('prova_id')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'caso_id', 'data'], 'jr_eventos_biz_caso_data_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('caso_id')->references('id')->on('jr_casos');
                $t->foreign('prova_id')->references('id')->on('jr_provas');
            });
        }

        if (! Schema::hasTable('jr_prova_quesito')) {
            Schema::create('jr_prova_quesito', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('prova_id');
                $t->unsignedBigInteger('quesito_id');
                $t->string('forca', 8)->comment('forte|parcial|falta');
                $t->text('trecho')->nullable()->comment('cifrado pelo model');
                $t->unsignedInteger('registrado_por');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'prova_id'], 'jr_prova_quesito_biz_prova_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('prova_id')->references('id')->on('jr_provas');
                $t->foreign('quesito_id')->references('id')->on('jr_quesitos');
            });
        }

        if (! Schema::hasTable('jr_dossies')) {
            Schema::create('jr_dossies', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('caso_id');
                $t->unsignedSmallInteger('versao');
                $t->unsignedSmallInteger('paginas')->default(0);
                $t->char('hash', 64);
                $t->unsignedInteger('gerado_por');
                $t->timestamp('created_at')->useCurrent();
                $t->unique(['caso_id', 'versao'], 'jr_dossies_caso_versao_uq');
                $t->index(['business_id', 'caso_id'], 'jr_dossies_biz_caso_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('caso_id')->references('id')->on('jr_casos');
            });
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (self::SO_INCLUSAO as $tabela) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_UPDATE");
                DB::unprepared("CREATE TRIGGER trg_{$tabela}_no_UPDATE BEFORE UPDATE ON {$tabela} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela} so aceita inclusao (historico do caso).'");
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_DELETE");
                DB::unprepared("CREATE TRIGGER trg_{$tabela}_no_DELETE BEFORE DELETE ON {$tabela} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela} nao se apaga (historico do caso).'");
            }
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (self::SO_INCLUSAO as $tabela) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_UPDATE");
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_DELETE");
            }
        }
        Schema::dropIfExists('jr_dossies');
        Schema::dropIfExists('jr_prova_quesito');
        Schema::dropIfExists('jr_eventos_funcionais');
        Schema::dropIfExists('jr_provas');
        Schema::dropIfExists('jr_quesitos');
        if (Schema::hasTable('jr_casos') && Schema::hasColumn('jr_casos', 'origem')) {
            Schema::table('jr_casos', function (Blueprint $t) {
                $t->dropIndex('jr_casos_biz_origem_idx');
                $t->dropColumn(['origem', 'beneficio_alvo', 'contact_id']);
            });
        }
    }
};
