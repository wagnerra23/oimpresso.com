<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O CEP da loja cabia em 7 caracteres, e o brasileiro tem 8 números (9 com o hífen): o banco cortava o fim sem avisar.
 * Só aumenta o campo; nenhum valor gravado muda.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql' && Schema::hasColumn('business_locations', 'zip_code')) {
            DB::statement('ALTER TABLE business_locations MODIFY zip_code VARCHAR(10) NOT NULL');
        }
    }

    /** Volta ao tamanho antigo só se nenhum CEP for cortado; senão deixa o campo como está. */
    public function down(): void
    {
        if (DB::getDriverName() === 'mysql' && Schema::hasColumn('business_locations', 'zip_code') && $this->cabeEmSete()) {
            DB::statement('ALTER TABLE business_locations MODIFY zip_code CHAR(7) NOT NULL');
        }
    }

    public function cabeEmSete(): bool
    {
        return ! DB::table('business_locations')->whereRaw('CHAR_LENGTH(zip_code) > 7')->exists();
    }
};
