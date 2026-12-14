<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Motor de decisão — onda B: degraus de confiança por tipo de tarefa (UC-MOTOR-185 a 188).
 *
 * - `forja_motor_degraus`: um degrau por empresa e tipo de tarefa (`acao` = `acao_tipo` da tarefa:
 *   cobrar_cliente, lembrar_antes_vencimento, lembrar_orcamento, avisar_atraso_os, repor_estoque,
 *   reativar_cliente e os tipos que vierem). `degrau`: `cada_um` (eu aprovo cada um, o padrão e o
 *   que vale sem linha), `lote` (aprovo em lote) ou `avisa` (faz e me avisa). Só o dono muda, por
 *   ação dele (tela ou frase na conversa). `limite_valor` e `min_titulos_pagos` são os limites da
 *   ADR 0498 para as ações que mandam mensagem ao cliente. `sugestao_dispensada_em` guarda o
 *   "agora não" do dono para a sugestão de subir de degrau.
 * - `forja_motor_degraus_mudancas`: cada mudança de degrau (de, para, quem, de onde). Só inserção.
 *
 * Migra a regra de envio da fase 4 (`forja_motor_regras_envio`, os dois degraus que existiam só
 * para cobrança) sem perder nada: regra ligada vira `avisa`, desligada vira `cada_um`, os dois com
 * os limites e o id da regra antiga (`regra_envio_id`, para o recibo antigo `regra:<id>` continuar
 * valendo). A tabela antiga fica como está, só para leitura (histórico).
 *
 * Tabelas POR EMPRESA: `business_id` em toda linha e HasBusinessScope nos models (ADR 0093).
 * Sem FK física para `business`, como as outras do motor (lane sqlite do CI).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('forja_motor_degraus')) {
            Schema::create('forja_motor_degraus', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->string('acao', 40);                              // acao_tipo da tarefa
                $t->string('degrau', 12)->default('cada_um');        // cada_um | lote | avisa
                $t->decimal('limite_valor', 14, 2)->nullable();      // ADR 0498: valor máximo por título
                $t->unsignedSmallInteger('min_titulos_pagos')->nullable();
                $t->unsignedBigInteger('regra_envio_id')->nullable(); // a regra da fase 4 que virou este degrau
                $t->timestamp('sugestao_dispensada_em')->nullable();
                $t->unsignedInteger('mudado_por')->nullable();
                $t->timestamps();

                $t->unique(['business_id', 'acao'], 'fmdg_biz_acao_uq');
            });
        }

        if (! Schema::hasTable('forja_motor_degraus_mudancas')) {
            Schema::create('forja_motor_degraus_mudancas', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->string('acao', 40);
                $t->string('de', 12);
                $t->string('para', 12);
                $t->string('origem', 12);                // tela | conversa | migracao
                $t->unsignedInteger('user_id')->nullable();
                $t->timestamps();

                $t->index(['business_id', 'acao'], 'fmdm_biz_acao_idx');
            });
        }

        $this->migrarRegrasDeEnvio();
    }

    public function down(): void
    {
        // A regra de envio antiga nunca foi apagada: voltar só tira as tabelas novas.
        Schema::dropIfExists('forja_motor_degraus_mudancas');
        Schema::dropIfExists('forja_motor_degraus');
    }

    /** Regra ligada vira "faz e me avisa"; desligada, "eu aprovo cada um". Os limites vão juntos. */
    private function migrarRegrasDeEnvio(): void
    {
        if (! Schema::hasTable('forja_motor_regras_envio')) {
            return;
        }
        $regras = DB::table('forja_motor_regras_envio')->orderBy('id')->get();
        foreach ($regras as $r) {
            $jaTem = DB::table('forja_motor_degraus')
                ->where('business_id', (int) $r->business_id)
                ->where('acao', (string) $r->acao)
                ->exists();
            if ($jaTem) {
                continue;
            }
            $degrau = (bool) $r->ativo ? 'avisa' : 'cada_um';
            DB::table('forja_motor_degraus')->insert([
                'business_id'       => (int) $r->business_id,
                'acao'              => (string) $r->acao,
                'degrau'            => $degrau,
                'limite_valor'      => $r->limite_valor,
                'min_titulos_pagos' => $r->min_titulos_pagos,
                'regra_envio_id'    => (int) $r->id,
                'mudado_por'        => $r->criado_por,
                'created_at'        => $r->created_at,
                'updated_at'        => $r->updated_at,
            ]);
            if ($degrau === 'avisa') {
                DB::table('forja_motor_degraus_mudancas')->insert([
                    'business_id' => (int) $r->business_id,
                    'acao'        => (string) $r->acao,
                    'de'          => 'cada_um',
                    'para'        => 'avisa',
                    'origem'      => 'migracao',
                    'user_id'     => $r->criado_por,
                    'created_at'  => $r->updated_at,
                    'updated_at'  => $r->updated_at,
                ]);
            }
        }
    }
};
