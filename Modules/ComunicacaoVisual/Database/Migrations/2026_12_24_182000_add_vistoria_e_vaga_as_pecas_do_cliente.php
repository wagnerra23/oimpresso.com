<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Envelopamento de veículo (US-COMVIS-068): quilometragem, vistoria assinada, data de devolver, vaga da oficina e a
 * conferência da devolução. Só acrescenta colunas nulas em `comvis_pecas_do_cliente`.
 */
return new class extends Migration
{
    private const COLUNAS = ['km', 'vistoria_por', 'vistoria_em', 'devolver_em', 'vaga', 'vaga_de', 'vaga_ate', 'devolucao_json'];

    public function up(): void
    {
        if (Schema::hasColumn('comvis_pecas_do_cliente', 'vistoria_em')) {
            return;
        }
        Schema::table('comvis_pecas_do_cliente', function (Blueprint $t) {
            $t->unsignedInteger('km')->nullable();
            $t->string('vistoria_por', 120)->nullable()->comment('cliente que assinou a vistoria de entrada');
            $t->dateTime('vistoria_em')->nullable();
            $t->dateTime('devolver_em')->nullable()->comment('data combinada para devolver');
            $t->string('vaga', 40)->nullable();
            $t->dateTime('vaga_de')->nullable();
            $t->dateTime('vaga_ate')->nullable();
            $t->json('devolucao_json')->nullable()->comment('o que foi conferido na entrega e os cuidados passados');
            $t->index(['business_id', 'placa'], 'idx_cv_pecas_cli_biz_placa');
            $t->index(['business_id', 'vaga_de'], 'idx_cv_pecas_cli_biz_vaga');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('comvis_pecas_do_cliente', 'vistoria_em')) {
            Schema::table('comvis_pecas_do_cliente', function (Blueprint $t) {
                $t->dropIndex('idx_cv_pecas_cli_biz_placa');
                $t->dropIndex('idx_cv_pecas_cli_biz_vaga');
                $t->dropColumn(self::COLUNAS);
            });
        }
    }
};
