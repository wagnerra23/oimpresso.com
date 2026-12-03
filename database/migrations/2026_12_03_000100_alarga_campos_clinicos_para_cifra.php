<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * ADR 0473 (C1-09): o texto cifrado ocupa ~2,5x o texto puro. Duas colunas clínicas eram
 * VARCHAR curto e estourariam ao gravar cifrado; viram TEXT. Só alarga (nenhum dado muda) e
 * não mexe em trigger. O limite de tamanho do que a pessoa digita continua na validação.
 * Só MySQL: no SQLite VARCHAR não limita e o ALTER recriaria a tabela (e os triggers).
 */
return new class extends Migration
{
    private const COLUNAS = [
        ['psi_evolucoes', 'texto', false, 'escrito pelo psicólogo para a equipe; nunca derivado do registro privado; cifrado (ADR 0473)'],
        ['ef_ajustes_dose', 'nota', true, 'cifrado (ADR 0473)'],
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }
        foreach (self::COLUNAS as [$tabela, $coluna, $nula, $comentario]) {
            if (! Schema::hasColumn($tabela, $coluna) || Schema::getColumnType($tabela, $coluna) === 'text') {
                continue;
            }
            DB::statement(sprintf('ALTER TABLE `%s` MODIFY `%s` TEXT %s COMMENT %s', $tabela, $coluna, $nula ? 'NULL' : 'NOT NULL', DB::getPdo()->quote($comentario)));
        }
    }

    public function down(): void
    {
        // Sem volta: reduzir para VARCHAR truncaria o texto cifrado já gravado.
    }
};
