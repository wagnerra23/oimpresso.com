<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Preço unitário com até 10 casas (UC-V424), como o leiaute da NF-e aceita em vUnCom e vUnTrib.
 *
 * Antes as colunas eram decimal(22,4): uma nota de importação com unitário de 10 casas (comum na
 * conversão da moeda estrangeira) perdia da 5ª casa em diante ao gravar a compra, e a venda do mesmo
 * item herdava o arredondamento. A quantidade continua com 4 casas, que é o que a NF-e aceita em qCom.
 *
 * decimal(28,10) mantém as 18 casas inteiras de antes (22 − 4), então nenhum valor gravado muda nem
 * deixa de caber: só ganham zeros à direita. Os atributos de cada coluna (NOT NULL, DEFAULT,
 * COMMENT) são os do schema de produção (database/schema/mysql-schema.sql), repetidos à mão porque
 * MODIFY troca a definição inteira.
 *
 * Só MySQL/MariaDB: o sqlite dos testes não impõe casas em DECIMAL, então lá não há o que mudar.
 * O down volta a 4 casas e arredonda o que tiver mais que isso.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        DB::statement("ALTER TABLE `transaction_sell_lines`
            MODIFY `unit_price_before_discount` decimal(28,10) NOT NULL DEFAULT 0,
            MODIFY `unit_price` decimal(28,10) DEFAULT NULL COMMENT 'Sell price excluding tax',
            MODIFY `unit_price_inc_tax` decimal(28,10) DEFAULT NULL COMMENT 'Sell price including tax'");

        DB::statement("ALTER TABLE `purchase_lines`
            MODIFY `pp_without_discount` decimal(28,10) NOT NULL DEFAULT 0 COMMENT 'Purchase price before inline discounts',
            MODIFY `purchase_price` decimal(28,10) NOT NULL,
            MODIFY `purchase_price_inc_tax` decimal(28,10) NOT NULL DEFAULT 0");
    }

    public function down(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        DB::statement("ALTER TABLE `transaction_sell_lines`
            MODIFY `unit_price_before_discount` decimal(22,4) NOT NULL DEFAULT 0,
            MODIFY `unit_price` decimal(22,4) DEFAULT NULL COMMENT 'Sell price excluding tax',
            MODIFY `unit_price_inc_tax` decimal(22,4) DEFAULT NULL COMMENT 'Sell price including tax'");

        DB::statement("ALTER TABLE `purchase_lines`
            MODIFY `pp_without_discount` decimal(22,4) NOT NULL DEFAULT 0 COMMENT 'Purchase price before inline discounts',
            MODIFY `purchase_price` decimal(22,4) NOT NULL,
            MODIFY `purchase_price_inc_tax` decimal(22,4) NOT NULL DEFAULT 0");
    }
};
