<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Distribuir a semana (US-PCP-036 · UC-PCPES-01).
 *
 * 1. `pcp_programacoes.programada_em`: toda etapa nasce com um horário de previsão (copiado do roteiro), que ninguém
 *    escolheu. Nulo = só previsão; preenchido = alguém (alocador, Linha do tempo ou a distribuição) pôs a etapa num dia.
 *    As que já foram movidas à mão antes desta coluna são reconhecidas pelo evento `etapa_alocada`, que guarda o antes e
 *    o depois: só conta a que mudou de horário (trocar só a pessoa não marca dia).
 * 2. `pcp_pessoas`: horário e setor de quem não segue o turno da empresa. Sem linha, vale o turno da empresa. O que cada
 *    um sabe operar continua em `pcp_posto_operadores` (US-PCP-030), que não muda.
 *
 * Tier 0 (ADR 0093): `business_id` indexado + FK, e a chave única inclui a empresa.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pcp_programacoes') && ! Schema::hasColumn('pcp_programacoes', 'programada_em')) {
            Schema::table('pcp_programacoes', function (Blueprint $t) {
                $t->dateTime('programada_em')->nullable()->after('fim_previsto');
            });
            $this->reconhecerAsJaProgramadas();
        }

        if (! Schema::hasTable('pcp_pessoas')) {
            Schema::create('pcp_pessoas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedInteger('user_id');
                $t->string('setor', 60)->nullable();
                $t->time('inicio')->nullable();
                $t->time('fim')->nullable();
                $t->unsignedInteger('updated_by')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'user_id'], 'pcp_pessoas_biz_user_uq');
                $t->foreign('business_id', 'fk_pcp_pessoas_business')->references('id')->on('business')->cascadeOnDelete();
                $t->foreign('user_id', 'fk_pcp_pessoas_user')->references('id')->on('users')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pcp_pessoas');
        if (Schema::hasTable('pcp_programacoes') && Schema::hasColumn('pcp_programacoes', 'programada_em')) {
            Schema::table('pcp_programacoes', fn (Blueprint $t) => $t->dropColumn('programada_em'));
        }
    }

    private function reconhecerAsJaProgramadas(): void
    {
        if (! Schema::hasTable('pcp_eventos')) {
            return;
        }
        DB::table('pcp_eventos')->where('tipo', 'etapa_alocada')->chunkById(500, function ($eventos) {
            foreach ($eventos as $e) {
                $d = json_decode((string) $e->dados, true);
                $antes = $d['antes']['inicio_previsto'] ?? null;
                $depois = $d['depois']['inicio_previsto'] ?? null;
                if (empty($d['programacao_id']) || $depois === null || $antes === $depois) {
                    continue;
                }
                DB::table('pcp_programacoes')->where('business_id', $e->business_id)->where('id', (int) $d['programacao_id'])
                    ->update(['programada_em' => $e->created_at]);
            }
        });
    }
};
