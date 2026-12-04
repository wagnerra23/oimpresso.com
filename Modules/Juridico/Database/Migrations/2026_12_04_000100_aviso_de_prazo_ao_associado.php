<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aviso de prazo ao associado pelo WhatsApp (US-JURIDICO-007).
 *
 *  - jr_prazos.avisar_associado / o_que_levar → o advogado marca, NA CRIAÇÃO do prazo, que o associado recebe
 *    aviso, e o que levar (texto curto). O prazo continua imutável depois de criado (Entities\Prazo).
 *  - jr_autorizacoes.avisos_whatsapp → o ASSOCIADO pediu avisos. Sem o pedido, nada sai.
 *  - jr_avisos_prazo → um aviso por prazo e marco (`registro` | `vespera`): o mesmo aviso nunca sai duas vezes.
 *
 * O trigger de jr_autorizacoes já deixa `avisos_whatsapp` mudar enquanto a autorização está ativa (ele só barra
 * revogada, plano, paciente, advogado, escopo, concessão e empresa).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('jr_prazos')) {
            Schema::table('jr_prazos', function (Blueprint $t) {
                if (! Schema::hasColumn('jr_prazos', 'avisar_associado')) {
                    $t->boolean('avisar_associado')->default(false)->after('vence_em');
                }
                if (! Schema::hasColumn('jr_prazos', 'o_que_levar')) {
                    $t->string('o_que_levar', 160)->nullable()->after('avisar_associado');
                }
            });
        }

        if (Schema::hasTable('jr_autorizacoes') && ! Schema::hasColumn('jr_autorizacoes', 'avisos_whatsapp')) {
            Schema::table('jr_autorizacoes', function (Blueprint $t) {
                $t->boolean('avisos_whatsapp')->default(false)->after('meio')->comment('o associado pediu aviso de prazo pelo WhatsApp');
            });
        }

        if (! Schema::hasTable('jr_avisos_prazo')) {
            Schema::create('jr_avisos_prazo', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('prazo_id');
                $t->string('marco', 20)->comment('registro|vespera');
                $t->dateTime('enviado_em');
                $t->timestamps();
                $t->index(['business_id', 'prazo_id'], 'jr_avisos_prazo_biz_prazo_idx');
                $t->unique(['prazo_id', 'marco'], 'jr_avisos_prazo_prazo_marco_uq');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('prazo_id')->references('id')->on('jr_prazos');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('jr_avisos_prazo');
        if (Schema::hasColumn('jr_autorizacoes', 'avisos_whatsapp')) {
            Schema::table('jr_autorizacoes', function (Blueprint $t) {
                $t->dropColumn('avisos_whatsapp');
            });
        }
        foreach (['o_que_levar', 'avisar_associado'] as $col) {
            if (Schema::hasColumn('jr_prazos', $col)) {
                Schema::table('jr_prazos', function (Blueprint $t) use ($col) {
                    $t->dropColumn($col);
                });
            }
        }
    }
};
