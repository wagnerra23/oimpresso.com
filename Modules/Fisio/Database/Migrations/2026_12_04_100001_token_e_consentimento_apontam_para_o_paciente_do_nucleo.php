<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * App do paciente (ADR 0485 D4, US-NP-014/015): o link e os consentimentos passam a valer para
 * qualquer paciente do núcleo, inclusive quem não tem ficha de fisioterapia.
 *
 * `fisio_portal_tokens.patient_id` e `fisio_consents.patient_id` nasceram com FK para
 * `fisio_patients`. O núcleo grava nessas tabelas (decisão D4: tabelas mantidas) o id do paciente em
 * `np_pacientes`, e quem não tem ficha não existe em `fisio_patients`, então o insert caía na FK.
 *
 * Esta migration troca o alvo das duas FKs para `np_pacientes`. Nenhum dado muda: a migration N2
 * (`2026_12_04_000002_copia_pacientes_para_o_nucleo`) copiou cada ficha para o núcleo com o MESMO id,
 * e a ficha nova nasce com o id do paciente do núcleo, então todo `patient_id` gravado até aqui já
 * existe em `np_pacientes`.
 *
 * - Só MySQL (o sqlite dos testes leves não tem FK nomeada para trocar).
 * - Confere órfãos antes. Se algum `patient_id` não existir no núcleo, não troca aquela FK e avisa
 *   no log; a FK antiga continua, sem quebrar o deploy.
 * - Idempotente: acha a FK pelo alvo atual em information_schema; se já aponta para `np_pacientes`,
 *   não faz nada.
 */
return new class extends Migration
{
    private const TABELAS = ['fisio_portal_tokens', 'fisio_consents'];

    public function up(): void
    {
        $this->trocar('fisio_patients', 'np_pacientes');
    }

    public function down(): void
    {
        $this->trocar('np_pacientes', 'fisio_patients');
    }

    private function trocar(string $de, string $para): void
    {
        if (DB::getDriverName() !== 'mysql' || ! Schema::hasTable($para)) {
            return;
        }

        foreach (self::TABELAS as $tabela) {
            if (! Schema::hasTable($tabela)) {
                continue;
            }

            $fk = DB::selectOne(
                'SELECT CONSTRAINT_NAME AS nome FROM information_schema.KEY_COLUMN_USAGE
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
                    AND REFERENCED_TABLE_NAME = ?',
                [$tabela, 'patient_id', $de]
            );
            if ($fk === null) {
                continue; // já aponta para o destino (ou não tem FK): nada a fazer
            }

            $orfaos = (int) DB::table($tabela)
                ->whereNotIn('patient_id', DB::table($para)->select('id'))
                ->count();
            if ($orfaos > 0) {
                Log::warning("[D4] {$tabela}.patient_id tem {$orfaos} linha(s) sem paciente em {$para}; FK mantida em {$de}.");

                continue;
            }

            $nova = "{$tabela}_paciente_fk";
            DB::statement("ALTER TABLE `{$tabela}` DROP FOREIGN KEY `{$fk->nome}`");
            DB::statement("ALTER TABLE `{$tabela}` ADD CONSTRAINT `{$nova}` FOREIGN KEY (`patient_id`) REFERENCES `{$para}` (`id`)");
        }
    }
};
