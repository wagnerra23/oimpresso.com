<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Entidades da plataforma (ADR 0477 · US-ASSOC-030) — aditiva, só colunas novas e vazias em assoc_mapa:
 *
 * Contatos, próximo passo, oportunidades, documentos e a pesquisa de nível moram no JSON `interno`
 * (formato lido também pelo Dossiê da entidade); o import do Gerente preserva essas chaves.
 *
 * - decisao: descartada | nao_contatar — tira a entidade da fila de prioridade.
 * - associacao_id: ficha em assoc_associacoes criada/achada ao ativar como cliente.
 * - ativada_em: quando virou cliente (idempotência do "Ativar como cliente").
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('assoc_mapa')) {
            return;
        }
        Schema::table('assoc_mapa', function (Blueprint $t) {
            if (! Schema::hasColumn('assoc_mapa', 'decisao')) {
                $t->string('decisao', 20)->nullable()->comment('descartada|nao_contatar — fora da fila');
            }
            if (! Schema::hasColumn('assoc_mapa', 'associacao_id')) {
                $t->unsignedBigInteger('associacao_id')->nullable()->comment('ficha em assoc_associacoes ao ativar como cliente');
            }
            if (! Schema::hasColumn('assoc_mapa', 'ativada_em')) {
                $t->dateTime('ativada_em')->nullable()->comment('virou cliente (ADR 0477 D5)');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('assoc_mapa')) {
            return;
        }
        foreach (['decisao', 'associacao_id', 'ativada_em'] as $c) {
            if (Schema::hasColumn('assoc_mapa', $c)) {
                Schema::table('assoc_mapa', fn (Blueprint $t) => $t->dropColumn($c));
            }
        }
    }
};
