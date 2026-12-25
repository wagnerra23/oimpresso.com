<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * US-FIN-097 — o boleto que veio do sistema antigo é pago sem ter cobrança aqui, e a sobra dele também precisa de
 * destino. `cobranca_id` passa a aceitar nulo; nenhuma linha muda. O único por (empresa, cobrança) segue valendo
 * para quem tem cobrança (o MySQL não compara nulos).
 */
return new class extends Migration
{
    private const TABELA = 'fin_pagamentos_sem_destino';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABELA)) {
            return;
        }

        Schema::table(self::TABELA, function (Blueprint $t) {
            $t->unsignedBigInteger('cobranca_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Com pendência sem cobrança gravada, voltar a coluna perderia dinheiro à espera de destino: fica como está.
        if (! Schema::hasTable(self::TABELA) || DB::table(self::TABELA)->whereNull('cobranca_id')->exists()) {
            return;
        }

        Schema::table(self::TABELA, function (Blueprint $t) {
            $t->unsignedBigInteger('cobranca_id')->nullable(false)->change();
        });
    }
};
