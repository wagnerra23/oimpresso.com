<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Texto livre da ficha da Fisioterapia passa de VARCHAR a TEXT, para caber cifrado quando a empresa liga
 * "Guardar o prontuário cifrado". O limite do que a pessoa digita continua o mesmo, na validação da tela.
 * Só alarga a coluna: nenhum dado muda. Só no MySQL; no SQLite o tipo não limita. Rodar de novo não muda nada.
 */
return new class extends Migration
{
    private const COLUNAS = [
        'fisio_patient_medications' => ['name' => 'NOT NULL', 'dose' => 'NULL', 'frequency' => 'NULL', 'removed_reason' => 'NULL'],
        'fisio_patient_social' => ['comorbidades_outras' => 'NULL'],
        'fisio_patient_documents' => ['note' => 'NULL', 'removed_reason' => 'NULL'],
        'fisio_progression_decisions' => ['note' => 'NULL'],
        'fisio_appointments' => ['patient_note' => "NULL COMMENT 'recado ao marcar (A20)'", 'cancel_reason' => 'NULL'],
    ];

    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }
        foreach (self::COLUNAS as $tabela => $colunas) {
            if (! Schema::hasTable($tabela)) {
                continue;
            }
            $mudar = [];
            foreach ($colunas as $coluna => $resto) {
                if (Schema::hasColumn($tabela, $coluna) && Schema::getColumnType($tabela, $coluna) === 'varchar') {
                    $mudar[] = "MODIFY `{$coluna}` TEXT {$resto}";
                }
            }
            if ($mudar !== []) {
                DB::statement("ALTER TABLE `{$tabela}` ".implode(', ', $mudar));
            }
        }
    }

    public function down(): void
    {
        // Sem volta: encurtar a coluna cortaria o texto cifrado já gravado.
    }
};
