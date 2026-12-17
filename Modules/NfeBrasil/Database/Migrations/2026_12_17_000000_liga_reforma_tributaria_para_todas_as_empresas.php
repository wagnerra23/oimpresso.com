<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Decisão [W] 2026-12-17: "Pode retirar essa trava e ligar para todos".
 *
 * Até aqui o grupo IBS/CBS (leiaute PL_010_V1) era opt-in por empresa do Simples/MEI
 * (US-FISCAL-021 / ADR 0321, default `legacy`). A partir desta migration ele fica LIGADO
 * em todas: as linhas `legacy` (ou nulas) viram `full` e o default da coluna passa a `full`.
 * Regime normal (CRT 3) já emitia sempre (ADR 0442) — não muda.
 *
 * A chave por empresa continua na tela Tributação > Config default: quem precisar voltar
 * ao leiaute atual escolhe "Desligado" lá. Por isso o down() não volta os dados (não há como
 * saber quem escolheu desligar depois), só o default da coluna.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nfe_business_configs')
            || ! Schema::hasColumn('nfe_business_configs', 'reforma_tributaria_modo')) {
            return;
        }

        DB::table('nfe_business_configs')
            ->where(fn ($q) => $q->whereNull('reforma_tributaria_modo')->orWhere('reforma_tributaria_modo', 'legacy'))
            ->update(['reforma_tributaria_modo' => 'full', 'updated_at' => now()]);

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE nfe_business_configs ALTER COLUMN reforma_tributaria_modo SET DEFAULT 'full'");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql'
            && Schema::hasTable('nfe_business_configs')
            && Schema::hasColumn('nfe_business_configs', 'reforma_tributaria_modo')) {
            DB::statement("ALTER TABLE nfe_business_configs ALTER COLUMN reforma_tributaria_modo SET DEFAULT 'legacy'");
        }
    }
};
