<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inter por arquivo (CNAB 400) no enum gateway_key — [W] 2026-12-24: a API do Inter está fechada para ele por
 * 6 meses e o banco aceita o boleto por arquivo.
 *
 * Tier 0: schema-only, não toca dados. SQLite no-op (TEXT sem CHECK). O down só tira 'inter_cnab' se
 * nenhuma credencial usa o valor (senão o MODIFY truncaria a linha).
 */
return new class extends Migration
{
    /** Enum vigente antes desta migration (pós sicredi_api, 2026-12-15). */
    private const ENUM_ANTES = [
        'inter', 'c6', 'asaas', 'bcb_pix', 'pesapal', 'pagarme',
        'bradesco_cnab', 'itau_cnab', 'bb_cnab', 'santander_cnab', 'caixa_cnab',
        'sicoob_cnab', 'ailos_cnab', 'sicredi_cnab', 'cresol_cnab', 'banrisul_cnab', 'btg_cnab',
        'bradesco_api', 'itau_api', 'bb_api', 'santander_api',
        'sicoob_api', 'cora', 'sicredi_api',
    ];

    public function up(): void
    {
        $this->enum([...self::ENUM_ANTES, 'inter_cnab']);
    }

    public function down(): void
    {
        if (Schema::hasTable('payment_gateway_credentials')
            && DB::table('payment_gateway_credentials')->where('gateway_key', 'inter_cnab')->exists()) {
            return;
        }
        $this->enum(self::ENUM_ANTES);
    }

    /** @param list<string> $valores */
    private function enum(array $valores): void
    {
        if (! Schema::hasTable('payment_gateway_credentials')) {
            return;
        }
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        $lista = "'" . implode("','", $valores) . "'";
        DB::statement("ALTER TABLE payment_gateway_credentials MODIFY COLUMN gateway_key ENUM({$lista}) NOT NULL");
    }
};
