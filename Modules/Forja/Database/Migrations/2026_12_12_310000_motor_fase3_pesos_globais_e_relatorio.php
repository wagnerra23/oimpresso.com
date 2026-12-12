<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Motor de decisão — fase 3 (aprendizado entre empresas e relatório do mês). ADR 0496.
 *
 * - `forja_motor_politicas.compartilha_aprendizado`: a empresa deixa (padrão) ou não
 *   que as contagens dela entrem na soma entre empresas. Desligar tira a empresa da
 *   próxima recontagem semanal; nada dela fica guardado na tabela global.
 *
 * - `forja_motor_pesos_globais`: DADO DE PLATAFORMA, sem `business_id` DE PROPÓSITO.
 *   SUPERADMIN: é a única tabela do motor sem empresa, porque guarda só a soma de
 *   sucessos/tentativas por tipo de ação (acao_chave) de várias empresas, e quantas
 *   empresas entraram na soma. Não tem id de empresa, cliente, valor em R$, nome nem
 *   uma linha por empresa — não há como voltar dela para uma empresa (ADR 0496 item 5:
 *   "entre empresas só circulam contagens agregadas"). Só existe linha quando ao menos
 *   `projectmgmt.motor.pesos_globais_min_empresas` (padrão 5) empresas contribuíram
 *   (k-anonimato). Quem escreve é só PesosEntreEmpresas (comando semanal); quem lê é o
 *   ciclo, como ponto de partida da chance (ChanceComPrior). MotorArquiteturaTest tem
 *   esta tabela numa lista de exceção com este motivo.
 *
 * - `forja_motor_relatorios`: o relatório mensal tratado × controle de cada empresa
 *   (um por mês). Por empresa desde o nascimento (`business_id` + escopo global).
 *   O texto é montado por regra; nenhum número sai da IA.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('forja_motor_politicas') && ! Schema::hasColumn('forja_motor_politicas', 'compartilha_aprendizado')) {
            Schema::table('forja_motor_politicas', function (Blueprint $t) {
                $t->boolean('compartilha_aprendizado')->default(true);
            });
        }

        // Exceção deliberada ao business_id (ver docblock): só contagens agregadas.
        if (! Schema::hasTable('forja_motor_pesos_globais')) {
            Schema::create('forja_motor_pesos_globais', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->string('acao_chave', 60)->unique();
                $t->unsignedBigInteger('sucessos')->default(0);
                $t->unsignedBigInteger('tentativas')->default(0);
                $t->unsignedInteger('empresas')->default(0); // quantas empresas entraram na soma (≥ mínimo)
                $t->date('atualizado_em');
            });
        }

        if (! Schema::hasTable('forja_motor_relatorios')) {
            Schema::create('forja_motor_relatorios', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id')->index('fmrel_biz_idx');
                $t->date('mes');                 // primeiro dia do mês
                $t->json('dados');               // linhas por ação e totais
                $t->text('texto');               // montado por regra
                $t->timestamps();

                $t->unique(['business_id', 'mes'], 'fmrel_biz_mes_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('forja_motor_relatorios');
        Schema::dropIfExists('forja_motor_pesos_globais');
        if (Schema::hasTable('forja_motor_politicas') && Schema::hasColumn('forja_motor_politicas', 'compartilha_aprendizado')) {
            Schema::table('forja_motor_politicas', function (Blueprint $t) {
                $t->dropColumn('compartilha_aprendizado');
            });
        }
    }
};
