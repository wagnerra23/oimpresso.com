<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `mkt_orders.buyer_external` e `raw_payload`: json → longtext.
 *
 * Os dois passam a ser cifrados em repouso (cast `CifradoEmRepousoJson`): o comprador traz CPF/CNPJ,
 * nome e endereço do faturamento do Mercado Livre, que a NF-e precisa — por isso cifra, não hash.
 * O texto cifrado não é JSON válido e o MySQL recusaria numa coluna JSON.
 *
 * Só muda o tipo: o conteúdo JSON vira o mesmo texto. Cifrar as linhas antigas é do comando
 * `marketplaces:cifrar-pedidos` (conta sem `--aplicar`); até lá o cast lê o texto puro.
 * Idempotente: só altera a coluna que ainda é json; no-op fora do MySQL.
 */
return new class extends Migration
{
    private const COLUNAS = ['buyer_external', 'raw_payload'];

    public function up(): void
    {
        foreach (self::COLUNAS as $coluna) {
            if (str_contains($this->tipo($coluna) ?? '', 'json')) {
                DB::statement("ALTER TABLE mkt_orders MODIFY {$coluna} LONGTEXT NULL");
            }
        }
    }

    public function down(): void
    {
        // Sem volta para JSON: as linhas cifradas não são JSON e o MySQL recusaria (o dado ficaria perdido).
    }

    private function tipo(string $coluna): ?string
    {
        if (DB::getDriverName() !== 'mysql' || ! Schema::hasTable('mkt_orders')) {
            return null;
        }
        $col = DB::selectOne(
            'SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['mkt_orders', $coluna]
        );

        return isset($col->DATA_TYPE) ? strtolower((string) $col->DATA_TYPE) : null;
    }
};
