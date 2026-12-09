<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 12 colunas clínicas passam a guardar texto cifrado (ADR 0473 · C1-09, pedido do [W] em 2026-12-08).
 *
 * O texto cifrado ocupa perto do dobro do original e não é JSON válido: VARCHAR cortaria e a coluna
 * JSON do MySQL recusaria. Por isso viram LONGTEXT, mantendo NULL/NOT NULL. O dado que já existe
 * continua legível (o cast lê o texto puro) e é cifrado por `php artisan clinico:cifrar-legado
 * --aplicar`. MODIFY não dispara os triggers de imutabilidade. Só no MySQL; rodar de novo não muda nada.
 */
return new class extends Migration
{
    /** tabela => [coluna => aceita nulo] */
    private const COLUNAS = [
        'med_documentos' => ['conteudo' => false],
        'ef_baterias' => ['observacao' => true],
        'lc_evolucoes' => ['titulo' => false, 'resumo' => false],
        'lc_mural' => ['texto' => false],
        'nut_planos_alimentares' => ['refeicoes' => false, 'orientacao' => true],
        'nut_prescricoes_suplementos' => ['itens' => false, 'orientacao' => true],
        'nut_recordatorios' => ['itens' => false],
        'ss_fichas_socioeconomicas' => ['beneficios' => false],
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
            foreach ($colunas as $coluna => $nulo) {
                if (! Schema::hasColumn($tabela, $coluna)) {
                    continue;
                }
                DB::statement(sprintf(
                    "ALTER TABLE `%s` MODIFY `%s` LONGTEXT %s COMMENT 'cifrado pela aplicação (ADR 0473)'",
                    $tabela,
                    $coluna,
                    $nulo ? 'NULL' : 'NOT NULL',
                ));
            }
        }
    }

    public function down(): void
    {
        // Sem volta: voltar a VARCHAR/JSON cortaria ou recusaria o texto cifrado já gravado.
    }
};
