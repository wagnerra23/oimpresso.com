<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Licença, ART e autorização com os dados que o fiscal e o shopping pedem (US-COMVIS-064): número, responsável e o horário
 * permitido. Só cria coluna vazia; o documento que já existe continua valendo como está.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comvis_os_pendencias', function (Blueprint $t) {
            $t->string('numero', 60)->nullable();
            $t->string('responsavel', 120)->nullable();
            $t->string('hora_de', 5)->nullable();
            $t->string('hora_ate', 5)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('comvis_os_pendencias', fn (Blueprint $t) => $t->dropColumn(['numero', 'responsavel', 'hora_de', 'hora_ate']));
    }
};
