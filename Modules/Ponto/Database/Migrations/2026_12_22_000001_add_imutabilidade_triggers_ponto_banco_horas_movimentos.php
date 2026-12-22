<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ledger do banco de horas vira append-only também no BANCO (US-PONTO-011).
 *
 * Até aqui `ponto_banco_horas_movimentos` só tinha a trava no model
 * (`BancoHorasMovimento`): um `DB::table(...)->update()` ou um UPDATE pelo
 * phpMyAdmin reescrevia o extrato sem deixar rastro. O extrato é prova em
 * reclamatória (CLT Art. 59 §5º, compensação por acordo individual), então a
 * defesa é dupla, como em `ponto_marcacoes` (Portaria MTP 671/2021) e em
 * `ponto_competencias` (ADR 0413): model + trigger.
 *
 * Corrigir saldo é ACRESCENTAR movimento do tipo AJUSTE, nunca editar ou apagar.
 *
 * Idempotente: derruba o trigger se já existir antes de criar. Só MySQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS trg_ponto_bh_movimentos_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_ponto_bh_movimentos_no_delete');

        DB::unprepared(<<<SQL
            CREATE TRIGGER trg_ponto_bh_movimentos_no_update
            BEFORE UPDATE ON ponto_banco_horas_movimentos
            FOR EACH ROW
            BEGIN
                SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'ponto_banco_horas_movimentos é append-only (CLT Art. 59 §5º). Corrija com movimento AJUSTE.';
            END;
        SQL);

        DB::unprepared(<<<SQL
            CREATE TRIGGER trg_ponto_bh_movimentos_no_delete
            BEFORE DELETE ON ponto_banco_horas_movimentos
            FOR EACH ROW
            BEGIN
                SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'ponto_banco_horas_movimentos é append-only (CLT Art. 59 §5º). Corrija com movimento AJUSTE.';
            END;
        SQL);
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS trg_ponto_bh_movimentos_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_ponto_bh_movimentos_no_delete');
    }
};
