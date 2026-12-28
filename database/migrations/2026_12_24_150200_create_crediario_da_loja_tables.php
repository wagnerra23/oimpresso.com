<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Crediário da loja (chave `crediario`): quem pode comprar na ficha da cliente e quem retirou cada venda.
 *
 * Do documento só entram os 4 últimos dígitos (`doc_final`): servem para conferir a pessoa no balcão e não
 * servem para mais nada. A venda guarda a cópia do nome: apagar a pessoa da ficha não muda o carnê já impresso.
 * Só tabelas novas; nada antigo muda.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('contact_autorizados')) {
            Schema::create('contact_autorizados', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contact_id');
                $t->string('nome', 120);
                $t->string('parentesco', 40)->nullable();
                $t->char('doc_final', 4)->nullable()->comment('Só os 4 últimos dígitos, nunca o documento inteiro');
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->softDeletes();
                $t->index(['business_id', 'contact_id'], 'contact_autorizados_biz_contato_idx');
            });
        }
        if (! Schema::hasTable('venda_retiradas')) {
            Schema::create('venda_retiradas', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('transaction_id');
                $t->unsignedBigInteger('autorizado_id');
                $t->string('nome', 120);
                $t->string('parentesco', 40)->nullable();
                $t->char('doc_final', 4)->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'transaction_id'], 'venda_retiradas_biz_venda_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('venda_retiradas');
        Schema::dropIfExists('contact_autorizados');
    }
};
