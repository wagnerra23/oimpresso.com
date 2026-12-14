<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gerente de gabinete — onda C, trabalho longo em segundo plano (US-FORJA-017).
 *
 * `forja_motor_gastos_ia`: quanto o trabalhador do gerente gastou com IA por empresa e por dia
 * (em dólar, a moeda em que o provedor cobra). Uma linha por empresa e dia, somada a cada chamada,
 * para o teto diário (`projectmgmt.motor.trabalho_longo_teto_dia_usd`) valer mesmo com vários
 * trabalhos rodando no mesmo dia e com duas rodadas ao mesmo tempo (unique + incremento no banco).
 *
 * Por que tabela e não um campo no trabalho: o teto é da EMPRESA no dia, não de um trabalho; somar
 * o JSON de todos os trabalhos do dia a cada chamada seria lento e sujeito a corrida.
 *
 * Tabela POR EMPRESA (`business_id` em toda linha, ADR 0093). Sem FK física, como as outras do motor.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('forja_motor_gastos_ia')) {
            return;
        }
        Schema::create('forja_motor_gastos_ia', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->date('dia');                                   // no fuso America/Sao_Paulo
            $t->decimal('custo_usd', 12, 6)->default(0);
            $t->unsignedInteger('chamadas')->default(0);
            $t->timestamps();

            $t->unique(['business_id', 'dia'], 'fmgi_biz_dia_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forja_motor_gastos_ia');
    }
};
