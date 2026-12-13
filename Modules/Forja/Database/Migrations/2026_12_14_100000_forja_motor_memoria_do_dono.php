<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Motor de decisão — onda C: a memória única do dono (US-FORJA-015, UC-MOTOR-230 a 249).
 *
 * `forja_motor_memoria`: o que o gerente sabe do dono e que ainda não tinha lugar. As regras que já
 * existem continuam nas tabelas delas (`forja_motor_regras_cliente` para "não cobrar" e tom,
 * `forja_motor_degraus` para quanto o motor faz sozinho); a memória única é a VISÃO que junta essas
 * regras com esta tabela ({@see \Modules\Forja\Services\Motor\Memoria\MemoriaDoDono}).
 *
 * - `tipo`: regra | pessoa | pendencia | preferencia.
 * - `origem`: dono (o dono disse) | palpite (o gerente notou). Palpite nunca muda o que o motor faz:
 *   só vira regra quando o dono confirma. Palpite descartado fica guardado (`descartado_em`) para o
 *   gerente não sugerir de novo.
 * - `chave`: o que o motor sabe aplicar sozinho. `ja_falei` (regra: não propor nada que mande algo
 *   a esta pessoa até `vence_em`), `ja_falei_dias` (preferência: quantos dias o "já falei" segura) e
 *   `nao_cobrar` (palpite que, confirmado, vira a regra de `forja_motor_regras_cliente`). Sem chave =
 *   anotação do dono, que a Jana lê e o motor não aplica.
 * - `pessoa_tipo` + `pessoa_id`: cliente, fornecedor, parceiro (contacts) ou funcionário (users),
 *   sempre da própria empresa. `pessoa_nome` guarda o nome como estava, para a tela.
 * - `vence_em`: data da pendência, ou até quando vale o "já falei".
 * - `dados`: os cartões que o "já falei" segurou (para o dono ver o motivo) e os dias da preferência.
 *
 * Tabela POR EMPRESA: `business_id` em toda linha e em toda consulta (ADR 0093). Sem FK física para
 * `business`, como as outras do motor (lane sqlite do CI).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('forja_motor_memoria')) {
            return;
        }
        Schema::create('forja_motor_memoria', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->string('tipo', 20);                          // regra | pessoa | pendencia | preferencia
            $t->string('origem', 10)->default('dono');       // dono | palpite
            $t->string('chave', 30)->nullable();             // ja_falei | ja_falei_dias | nao_cobrar
            $t->string('texto', 300);
            $t->string('pessoa_tipo', 20)->nullable();       // cliente | fornecedor | parceiro | funcionario
            $t->unsignedBigInteger('pessoa_id')->nullable();
            $t->string('pessoa_nome', 150)->nullable();
            $t->date('vence_em')->nullable();
            $t->json('dados')->nullable();
            $t->unsignedInteger('criado_por')->nullable();
            $t->unsignedInteger('confirmado_por')->nullable();
            $t->timestamp('confirmado_em')->nullable();
            $t->timestamp('descartado_em')->nullable();
            $t->timestamps();

            $t->index(['business_id', 'tipo'], 'fmmem_biz_tipo_idx');
            $t->index(['business_id', 'pessoa_tipo', 'pessoa_id'], 'fmmem_biz_pessoa_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forja_motor_memoria');
    }
};
