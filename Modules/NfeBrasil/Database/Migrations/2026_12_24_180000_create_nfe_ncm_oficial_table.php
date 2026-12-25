<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tabela NCM oficial (Siscomex), igual para todas as empresas. Preenchida por `fiscal:ncm-atualizar`. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nfe_ncm_oficial')) {
            return;
        }
        Schema::create('nfe_ncm_oficial', function (Blueprint $t) {
            $t->char('codigo', 8)->primary();
            $t->string('descricao', 500);
            $t->date('inicio')->nullable();
            $t->date('fim')->nullable()->index();
            $t->timestamp('conferido_em');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nfe_ncm_oficial');
    }
};
