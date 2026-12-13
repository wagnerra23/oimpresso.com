<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Núcleo da gráfica na Venda V3 · F1 (US-SELL-081, UC-V417..V420) — medidas e dados de produção de
 * cada linha da venda: peças × altura × largura, a área que virou a quantidade, o tipo de impressão,
 * o local da aplicação e o funcionário. Antes a V3 mandava só a quantidade e o resto se perdia ao
 * gravar (UC-V416).
 *
 * Uma linha da venda tem no máximo uma linha aqui (único por `transaction_sell_line_id`). Quem grava é
 * `App\Services\Sells\MedidasDaLinhaV3`, só pelo ramo `origem_tela` do SellPosController; quem lê a OS
 * da produção usa `MedidasDaLinhaV3::daLinha`. `transaction_id` deixa reabrir a venda com uma consulta
 * e apagar as medidas de linha removida na edição.
 *
 * Tier 0 (ADR 0093): `business_id` em toda linha e em toda consulta. Não guarda valor nem estoque: a
 * quantidade faturada continua só em `transaction_sell_lines`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sell_line_producao')) {
            return;
        }

        Schema::create('sell_line_producao', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id')->index();
            $t->unsignedInteger('transaction_id')->index();
            $t->unsignedInteger('transaction_sell_line_id')->unique();
            $t->unsignedInteger('pecas')->default(1);
            // metros, 4 casas como as quantidades da venda
            $t->decimal('altura', 12, 4)->nullable();
            $t->decimal('largura', 12, 4)->nullable();
            $t->decimal('area', 14, 4)->nullable();
            $t->string('tipo_impressao', 80)->nullable();
            $t->string('local_aplicacao', 80)->nullable();
            $t->unsignedInteger('funcionario_id')->nullable();
            $t->timestamps();

            $t->index(['business_id', 'transaction_id'], 'sell_line_producao_biz_venda_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sell_line_producao');
    }
};
