<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quantas licenças (máquinas do Office Impresso) o cliente contratou nesta assinatura.
 *
 * Decisão [W] 2026-12-21: o número mora na assinatura do RecurringBilling, que é a cobrança
 * viva. Antes ele morava no pacote do superadmin (`packages.officeimpresso_limitemaquinas`),
 * mas as assinaturas do superadmin deixaram de ser renovadas — medido em produção no mesmo
 * dia: só 4 das 82 empresas com máquina tinham assinatura ativa ali.
 *
 * NULL = não informado (o Delphi não traz o número; ele é preenchido na assinatura).
 * 0 não tem significado especial aqui: "sem limite" não existe, quem paga contrata N.
 * Coluna aditiva e nula: nenhuma linha existente muda.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rb_subscriptions') || Schema::hasColumn('rb_subscriptions', 'licencas_contratadas')) {
            return;
        }

        Schema::table('rb_subscriptions', function (Blueprint $table) {
            $table->unsignedSmallInteger('licencas_contratadas')->nullable()->after('payment_method');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('rb_subscriptions', 'licencas_contratadas')) {
            Schema::table('rb_subscriptions', function (Blueprint $table) {
                $table->dropColumn('licencas_contratadas');
            });
        }
    }
};
