<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * US-FIN-033 · US-RB-059/061 — régua de cobrança por WhatsApp e e-mail.
 *
 * 1. `contacts.canal_cobranca` — por onde o cliente quer receber a cobrança: `whatsapp`, `email` ou
 *    `ambos`. NULL = ambos (o cliente que nunca escolheu recebe pelos canais que a empresa ligou).
 * 2. `fin_titulo_lembretes`: o UNIQUE (titulo_id, fase, etapa_dias) vira (titulo_id, fase, etapa_dias,
 *    canal) — o mesmo lembrete pode sair por e-mail e por WhatsApp, cada um com seu status e motivo.
 *    O UNIQUE novo nasce antes de soltar o antigo: a FK de `titulo_id` precisa de um índice que comece
 *    por ela o tempo todo (mesma receita da migration de `fase`).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('contacts') && ! Schema::hasColumn('contacts', 'canal_cobranca')) {
            Schema::table('contacts', function (Blueprint $t) {
                $t->string('canal_cobranca', 10)->nullable()
                    ->comment('whatsapp|email|ambos — NULL = ambos (US-RB-059)');
            });
        }

        if (! Schema::hasTable('fin_titulo_lembretes') || ! Schema::hasColumn('fin_titulo_lembretes', 'fase')
            || $this->temIndice('fin_tit_lembretes_titulo_fase_etapa_canal_uq')) {
            return;
        }
        Schema::table('fin_titulo_lembretes', function (Blueprint $t) {
            $t->unique(['titulo_id', 'fase', 'etapa_dias', 'canal'], 'fin_tit_lembretes_titulo_fase_etapa_canal_uq');
        });
        if ($this->temIndice('fin_tit_lembretes_titulo_fase_etapa_uq')) {
            Schema::table('fin_titulo_lembretes', function (Blueprint $t) {
                $t->dropUnique('fin_tit_lembretes_titulo_fase_etapa_uq');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('fin_titulo_lembretes') && $this->temIndice('fin_tit_lembretes_titulo_fase_etapa_canal_uq')) {
            // Volta ao UNIQUE sem canal só com um lembrete por etapa: os de WhatsApp saem.
            DB::table('fin_titulo_lembretes')->where('canal', 'whatsapp')->delete();
            Schema::table('fin_titulo_lembretes', function (Blueprint $t) {
                $t->unique(['titulo_id', 'fase', 'etapa_dias'], 'fin_tit_lembretes_titulo_fase_etapa_uq');
            });
            Schema::table('fin_titulo_lembretes', function (Blueprint $t) {
                $t->dropUnique('fin_tit_lembretes_titulo_fase_etapa_canal_uq');
            });
        }
        if (Schema::hasColumn('contacts', 'canal_cobranca')) {
            Schema::table('contacts', function (Blueprint $t) {
                $t->dropColumn('canal_cobranca');
            });
        }
    }

    private function temIndice(string $nome): bool
    {
        return collect(Schema::getIndexes('fin_titulo_lembretes'))->contains(fn ($i) => $i['name'] === $nome);
    }
};
