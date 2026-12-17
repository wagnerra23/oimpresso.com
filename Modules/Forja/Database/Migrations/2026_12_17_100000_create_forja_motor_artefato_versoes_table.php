<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Artefatos da tela única da Jana — Corrigir e versões (UC-JUNICA-60, etapa 6).
 *
 * `forja_motor_artefato_versoes`: cada correção que o dono salva num artefato vira uma linha nova,
 * com o resultado inteiro (frase e tabelas) como ficou. A versão 1 é o resultado que a Jana
 * entregou e continua em `forja_motor_trabalhos.dados.relatorio`, intocado. Só se acrescenta: nada
 * aqui é editado nem apagado (charter, etapa 6: "a anterior continua consultável").
 *
 * Tabela POR EMPRESA: `business_id` em toda linha e toda consulta (ADR 0093), indexado. O número da
 * versão é único por artefato: dois "Salvar" ao mesmo tempo não viram a mesma versão. Sem FK física,
 * como as outras do motor (lane sqlite do CI).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('forja_motor_artefato_versoes')) {
            return;
        }
        Schema::create('forja_motor_artefato_versoes', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedBigInteger('trabalho_id');          // o artefato (forja_motor_trabalhos.id)
            $t->unsignedSmallInteger('numero');             // 2, 3, ... (a 1 é a da Jana)
            $t->string('origem', 16)->default('correcao');  // correcao (Pedir uma mudança entra depois)
            $t->unsignedInteger('user_id')->nullable();     // quem salvou
            $t->json('relatorio');                          // frase e tabelas como ficaram
            $t->timestamp('created_at')->nullable();

            $t->unique(['business_id', 'trabalho_id', 'numero'], 'fmav_biz_trab_num_uq');
            $t->index('business_id', 'fmav_biz_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forja_motor_artefato_versoes');
    }
};
