<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * US-PROD-032, item 1: as alíquotas efetivas do Simples que saem na DAS do mês, uma para mercadoria (NF-e) e outra
 * para serviço (NFS-e). Uma linha por empresa e competência, para o histórico ficar. Vazio = a empresa não teve
 * aquela receita no mês. Só cria tabela; `business_id` + FK (ADR 0093).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nfe_aliquotas_simples')) {
            return;
        }

        Schema::create('nfe_aliquotas_simples', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('business_id');
            $table->char('competencia', 7)->comment('AAAA-MM');
            $table->decimal('mercadoria', 7, 4)->nullable()->comment('Em pontos: 8.0000 = 8%');
            $table->decimal('servico', 7, 4)->nullable()->comment('Em pontos: 12.0000 = 12%');
            $table->unsignedInteger('informado_por')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'competencia'], 'nfe_aliquotas_simples_biz_comp_uq');
            $table->foreign('business_id', 'nfe_aliquotas_simples_business_fk')
                ->references('id')->on('business')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nfe_aliquotas_simples');
    }
};
