<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Motor de decisão — quem responde por cada área da empresa (ADR 0506, UC-MOTOR-500 a 505).
 *
 * Uma linha por empresa e área (`financeiro`, `fiscal`, `producao`, `compras`, `comercial`,
 * `pessoas`). A área `dono` não tem linha: fica sempre com o dono. Sem linha, a área continua
 * com o dono, como era antes desta tabela. Só o dono grava (ResponsaveisDoMotor::definir).
 *
 * Tabela POR EMPRESA: `business_id` em toda linha e HasBusinessScope no model (ADR 0093).
 * Sem FK física para `business` nem `users`, como as outras do motor (lane sqlite do CI).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('forja_motor_responsaveis')) {
            return;
        }
        Schema::create('forja_motor_responsaveis', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->string('area', 20);
            $t->unsignedInteger('user_id');
            $t->unsignedInteger('mudado_por')->nullable();
            $t->timestamps();

            $t->unique(['business_id', 'area'], 'fmresp_biz_area_uq');
            $t->index(['business_id', 'user_id'], 'fmresp_biz_user_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forja_motor_responsaveis');
    }
};
