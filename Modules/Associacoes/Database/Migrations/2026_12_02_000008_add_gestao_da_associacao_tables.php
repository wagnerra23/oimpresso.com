<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Telas da gestão da associação (ADR 0470 · canvas aprovado em 2026-12-02).
 *
 *  - `assoc_associacoes.diretoria` (json): os nomes e cargos da diretoria vigente, confirmados à mão
 *    a partir da ata ("Trocar diretoria pela ata"). A ata continua em `assoc_documentos`.
 *  - `assoc_assembleias.deliberacoes` (json): os votos de cada item da pauta (a favor, contra,
 *    abstenção e resultado), que entram na ata.
 *  - `assoc_assembleia_confirmacoes`: a associada disse "Vou participar" no portal. Não é presença
 *    (a presença é marcada no dia); é só intenção.
 *  - `assoc_lembretes`: a configuração dos lembretes de mensalidade (ligado, canal e texto). O envio
 *    não está ligado neste lote.
 *  Toda tabela tem `business_id` NOT NULL, indexado e com FK (ADR 0093). Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('assoc_associacoes') && ! Schema::hasColumn('assoc_associacoes', 'diretoria')) {
            Schema::table('assoc_associacoes', function (Blueprint $t) {
                $t->json('diretoria')->nullable()->comment('[{cargo, nome}] da diretoria vigente, confirmado pela ata');
            });
        }
        if (Schema::hasTable('assoc_assembleias') && ! Schema::hasColumn('assoc_assembleias', 'deliberacoes')) {
            Schema::table('assoc_assembleias', function (Blueprint $t) {
                $t->json('deliberacoes')->nullable()->comment('[{item, favor, contra, abstencao, resultado}] por item da pauta');
            });
        }

        if (! Schema::hasTable('assoc_assembleia_confirmacoes')) {
            Schema::create('assoc_assembleia_confirmacoes', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('assembleia_id');
                $t->unsignedInteger('contact_id')->comment('a associada que confirmou pelo portal');
                $t->dateTime('confirmada_em');
                $t->timestamps();
                $t->unique(['business_id', 'assembleia_id', 'contact_id'], 'assoc_asmb_conf_unique');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('assembleia_id')->references('id')->on('assoc_assembleias');
                $t->foreign('contact_id')->references('id')->on('contacts');
            });
        }

        if (! Schema::hasTable('assoc_lembretes')) {
            Schema::create('assoc_lembretes', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->string('chave', 30)->comment('antes_3|no_dia|depois_7|assembleia');
                $t->boolean('ativo')->default(false);
                $t->string('canal', 20)->default('whatsapp')->comment('whatsapp|email');
                $t->text('modelo');
                $t->unsignedInteger('updated_by')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'chave'], 'assoc_lembrete_biz_chave_unique');
                $t->foreign('business_id')->references('id')->on('business');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assoc_lembretes');
        Schema::dropIfExists('assoc_assembleia_confirmacoes');
        foreach ([['assoc_assembleias', 'deliberacoes'], ['assoc_associacoes', 'diretoria']] as [$tabela, $coluna]) {
            if (Schema::hasColumn($tabela, $coluna)) {
                Schema::table($tabela, fn (Blueprint $t) => $t->dropColumn($coluna));
            }
        }
    }
};