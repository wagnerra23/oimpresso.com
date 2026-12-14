<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Voucher dos parceiros da associação (US-ASSOC-048).
 *
 *  - `assoc_parceiros_exame` passa a guardar também CONSULTA (tabela de consultas por especialidade,
 *    como a da Provida), o preço particular ao lado do preço com desconto e se o parceiro exige que a
 *    associação aprove antes (gratuidade com vagas, como a Santa Cannabis).
 *  - `assoc_vouchers`: o pedido do associado. Desconto sai liberado na hora; gratuidade fica pendente
 *    até a associação aprovar. O código é aleatório (não carrega dado pessoal) e o parceiro confere
 *    pelo QR, que abre `/associacoes/voucher/{codigo}`.
 *
 * Tabela nova com `business_id` NOT NULL, indexado e com FK (ADR 0093). Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('assoc_parceiros_exame') && ! Schema::hasColumn('assoc_parceiros_exame', 'tipo')) {
            Schema::table('assoc_parceiros_exame', function (Blueprint $t) {
                $t->string('tipo', 20)->default('exame')->after('parceiro')->comment('exame | consulta');
                $t->decimal('preco_particular', 22, 4)->nullable()->after('exame');
                $t->boolean('exige_aprovacao')->default(false)->after('preco_desconto')
                    ->comment('a associação aprova cada voucher antes (gratuidade com vagas)');
            });
        }

        if (! Schema::hasTable('assoc_vouchers')) {
            Schema::create('assoc_vouchers', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('associacao_id');
                $t->unsignedBigInteger('associada_id');
                $t->unsignedBigInteger('parceiro_exame_id');
                $t->string('codigo', 16)->unique()->comment('aleatório, sem dado pessoal; o QR abre a conferência');
                $t->string('status', 20)->default('pendente')->comment('pendente | liberado | recusado');
                $t->date('valido_ate')->nullable();
                $t->string('motivo_recusa', 255)->nullable();
                $t->unsignedInteger('decidido_por')->nullable();
                $t->dateTime('decidido_em')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'associacao_id', 'status'], 'assoc_vouch_biz_assoc_st_idx');
                $t->index(['business_id', 'associada_id'], 'assoc_vouch_biz_assocd_idx');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('associacao_id')->references('id')->on('assoc_associacoes');
                $t->foreign('associada_id')->references('id')->on('assoc_associadas');
                $t->foreign('parceiro_exame_id')->references('id')->on('assoc_parceiros_exame');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assoc_vouchers');
        if (Schema::hasTable('assoc_parceiros_exame') && Schema::hasColumn('assoc_parceiros_exame', 'tipo')) {
            Schema::table('assoc_parceiros_exame', function (Blueprint $t) {
                $t->dropColumn(['tipo', 'preco_particular', 'exige_aprovacao']);
            });
        }
    }
};
