<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** US-ASSET-010 e 012: o que aconteceu com o bem (baixa, transferência, manutenção paga, conferência) e o plano preventivo. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('assets')) {
            return;
        }
        if (! Schema::hasTable('asset_events')) {
            Schema::create('asset_events', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('asset_id')->index();
                $t->string('tipo', 20)->comment('baixa, transferencia, manutencao ou conferencia');
                $t->date('data');
                $t->decimal('quantidade', 22, 4)->nullable();
                $t->decimal('valor', 22, 4)->nullable()->comment('Recebido na baixa, pago na manutenção');
                $t->decimal('residual', 22, 2)->nullable()->comment('Valor residual gerencial do que foi baixado, no dia');
                $t->string('motivo', 20)->nullable();
                $t->unsignedInteger('de_local')->nullable();
                $t->unsignedInteger('para_local')->nullable();
                $t->string('detalhe', 500)->nullable();
                $t->unsignedInteger('created_by');
                $t->timestamp('desfeito_em')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'tipo', 'data']);
                $t->foreign('business_id')->references('id')->on('business')->cascadeOnDelete();
            });
        }
        if (! Schema::hasTable('asset_maintenance_plans')) {
            Schema::create('asset_maintenance_plans', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('asset_id')->index();
                $t->string('nome', 100);
                $t->unsignedInteger('cada');
                $t->string('medida', 10)->default('dias')->comment('dias, horas ou km');
                $t->date('proxima_em')->nullable();
                $t->decimal('proximo_uso', 22, 2)->nullable();
                $t->decimal('uso_atual', 22, 2)->nullable();
                $t->timestamp('encerrado_em')->nullable();
                $t->timestamps();
                $t->foreign('business_id')->references('id')->on('business')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_maintenance_plans');
        Schema::dropIfExists('asset_events');
    }
};
