<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;

/**
 * SUSPENSA por decisão [W] 2026-12-22 ("Segurar até março") — ver up().
 *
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
        // [W] 2026-12-22: "Segurar até março". Esta migration virou no-op: onde ainda não rodou,
        // não liga nada. Onde já rodou, a 2026_12_22_000000 desfaz o que ela fez.
    }

    public function down(): void
    {
        // no-op (ver up()).
    }
};
