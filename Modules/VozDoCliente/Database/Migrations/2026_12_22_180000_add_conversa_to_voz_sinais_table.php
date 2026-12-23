<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O chamado conversa com quem relatou: documento, fotos, resposta, pergunta e repetido.
 *
 * Só colunas opcionais: o chamado antigo continua valendo sem nenhuma delas. O texto de cada
 * pergunta e resposta fica em `voz_sinal_movimentos.motivo`, que não se edita.
 *
 * Idempotente (hasColumn) + reversível.
 */
return new class extends Migration
{
    private const COLUNAS = ['documento', 'fotos', 'resposta', 'tem_novidade', 'vez', 'igual_a'];

    public function up(): void
    {
        if (! Schema::hasTable('voz_sinais')) {
            return;
        }

        $falta = fn (string $coluna): bool => ! Schema::hasColumn('voz_sinais', $coluna);
        $semNovidade = $falta('tem_novidade');
        $semIgual = $falta('igual_a');

        Schema::table('voz_sinais', function (Blueprint $t) use ($falta, $semNovidade, $semIgual) {
            if ($falta('documento')) {
                $t->string('documento', 40)->nullable()->comment('Pedido, OS ou nota que a pessoa citou');
            }
            if ($falta('fotos')) {
                $t->json('fotos')->nullable()->comment('Ids em arquivos; o arquivo e servido so pelo chamado');
            }
            if ($falta('resposta')) {
                $t->string('resposta', 500)->nullable()->comment('O que quem relatou le quando termina');
            }
            if ($semNovidade) {
                $t->boolean('tem_novidade')->default(false)->comment('Quem relatou tem algo novo para ler');
                $t->index(['business_id', 'user_id', 'tem_novidade'], 'voz_sinais_novidade_idx');
            }
            if ($falta('vez')) {
                $t->string('vez', 10)->nullable()->comment('pessoa = pergunta sem resposta | equipe = a pessoa respondeu');
            }
            if ($semIgual) {
                $t->unsignedBigInteger('igual_a')->nullable()->comment('Chamado que ja existia; os dois recebem a mesma resposta');
                $t->index('igual_a', 'voz_sinais_igual_a_idx');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('voz_sinais')) {
            return;
        }

        $existem = array_values(array_filter(self::COLUNAS, fn (string $c): bool => Schema::hasColumn('voz_sinais', $c)));

        Schema::table('voz_sinais', function (Blueprint $t) use ($existem) {
            if (in_array('tem_novidade', $existem, true)) {
                $t->dropIndex('voz_sinais_novidade_idx');
            }
            if (in_array('igual_a', $existem, true)) {
                $t->dropIndex('voz_sinais_igual_a_idx');
            }
            if ($existem !== []) {
                $t->dropColumn($existem);
            }
        });
    }
};
