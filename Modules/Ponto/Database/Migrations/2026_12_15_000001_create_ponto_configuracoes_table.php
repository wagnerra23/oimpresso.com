<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Parâmetros do Ponto por empresa (decisão [W] 2026-12-15: "Ponto pode editar sim").
 *
 * Uma linha por (empresa, chave) só quando a empresa muda o valor padrão de
 * `config/pontowr2.php`. Sem linha, vale o padrão do sistema — por isso a apuração de quem
 * nunca editou continua idêntica. Quem lê: Modules/Ponto/Services/ParametrosDaEmpresa.php.
 * Tier 0 (ADR 0093): business_id indexado + FK.
 */
class CreatePontoConfiguracoesTable extends Migration
{
    public function up()
    {
        if (Schema::hasTable('ponto_configuracoes')) {
            return;
        }

        Schema::create('ponto_configuracoes', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('business_id')->unsigned()->index();
            $table->string('chave', 80);
            $table->string('valor', 40);
            $table->integer('atualizado_por')->unsigned()->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'chave'], 'ponto_configuracoes_biz_chave_uq');
            $table->foreign('business_id')->references('id')->on('business')->onDelete('cascade');
        });
    }

    public function down()
    {
        Schema::dropIfExists('ponto_configuracoes');
    }
}
