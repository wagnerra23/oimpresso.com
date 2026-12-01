<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Camada de dados do TerapiaOcupacional (ADR 0461 D4 · US-TO-001/002).
 *
 *  - to_registros  → prontuário de TO da Res. COFFITO 415/2012: perfil ocupacional, diagnóstico e
 *                    prognóstico terapêutico-ocupacional e evolução, cada um assinado (hash do conteúdo +
 *                    CREFITO do autor) e com a data até onde a guarda é obrigatória (5 anos). Só inclusão:
 *                    corrigir é um registro novo que aponta o anterior (`retifica_id`).
 *  - to_aplicacoes → aplicações do WHODAS 2.0 (12 e 36), Barthel e Lawton: respostas por código de item,
 *                    soma e detalhe por domínio. Só inclusão: é a série histórica do laudo (US-TO-003).
 *
 * Toda tabela tem business_id com FK (ADR 0093). Plano (`lc_planos.id`) e paciente (NucleoPaciente) são
 * lidos só pelos Models do módulo dono, sem FK para tabela de outro módulo (ADR 0461 D5). O banco recusa
 * UPDATE e DELETE nas duas tabelas.
 */
return new class extends Migration
{
    private const TABELAS = ['to_registros', 'to_aplicacoes'];

    public function up(): void
    {
        if (! Schema::hasTable('to_registros')) {
            Schema::create('to_registros', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                // Plano e paciente do LinhaCuidado; sem FK: lidos pelo Model do dono (ADR 0461 D5).
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->string('tipo', 20)->comment('perfil_ocupacional|diagnostico|prognostico|evolucao (Res. COFFITO 415/2012)');
                $t->text('texto');
                $t->unsignedBigInteger('retifica_id')->nullable()->comment('registro corrigido por este; o original fica');
                $t->unsignedInteger('autor_id');
                $t->string('crefito_registro', 20)->comment('CREFITO do autor na hora do registro');
                $t->char('crefito_uf', 2);
                $t->char('assinatura_hash', 64)->comment('SHA-256 do conteúdo assinado pelo autor autenticado');
                $t->date('guardar_ate')->comment('guarda mínima de 5 anos (Res. COFFITO 415/2012)');
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'plano_id', 'created_at'], 'to_registros_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('autor_id')->references('id')->on('users');
                $t->foreign('retifica_id')->references('id')->on('to_registros');
            });
        }

        if (! Schema::hasTable('to_aplicacoes')) {
            Schema::create('to_aplicacoes', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('plano_id');
                $t->unsignedBigInteger('paciente_id');
                $t->string('instrumento', 12)->comment('whodas12|whodas36|barthel|lawton');
                $t->date('aplicado_em');
                $t->string('momento', 40)->nullable()->comment('rótulo livre do momento: basal, 3 meses...');
                $t->boolean('trabalha')->nullable()->comment('WHODAS 36: responde D5.5 a D5.8');
                $t->json('respostas')->comment('código do item => valor; sem enunciado');
                $t->decimal('escore', 6, 1);
                $t->decimal('escore_minimo', 6, 1);
                $t->decimal('escore_maximo', 6, 1);
                $t->decimal('percentual', 4, 1);
                $t->json('detalhe')->comment('WHODAS: soma, n e percentual por domínio');
                $t->unsignedInteger('autor_id');
                $t->string('crefito_registro', 20);
                $t->char('crefito_uf', 2);
                $t->timestamp('created_at')->useCurrent();
                $t->index(['business_id', 'paciente_id', 'aplicado_em'], 'to_aplicacoes_biz_pac_idx');
                $t->index(['business_id', 'plano_id', 'aplicado_em'], 'to_aplicacoes_biz_plano_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('autor_id')->references('id')->on('users');
            });
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (self::TABELAS as $tabela) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_UPDATE");
                DB::unprepared("CREATE TRIGGER trg_{$tabela}_no_UPDATE BEFORE UPDATE ON {$tabela} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela} so aceita inclusao (Res. COFFITO 415/2012).'");
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_DELETE");
                DB::unprepared("CREATE TRIGGER trg_{$tabela}_no_DELETE BEFORE DELETE ON {$tabela} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tabela} nao se apaga (Res. COFFITO 415/2012).'");
            }
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (self::TABELAS as $tabela) {
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_UPDATE");
                DB::unprepared("DROP TRIGGER IF EXISTS trg_{$tabela}_no_DELETE");
            }
        }
        Schema::dropIfExists('to_aplicacoes');
        Schema::dropIfExists('to_registros');
    }
};