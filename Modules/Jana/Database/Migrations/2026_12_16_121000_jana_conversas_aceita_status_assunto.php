<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A conversa de um assunto (UC-JUNICA-55) fica em `jana_conversas` com status `assunto`. A coluna nasceu
 * enum('ativa','arquivada') (2026_04_24_000005): sem esta mudança o MySQL recusa a conversa do assunto.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('jana_conversas', 'status')) {
            return;
        }
        Schema::table('jana_conversas', function (Blueprint $t) {
            $t->enum('status', ['ativa', 'arquivada', 'assunto'])->default('ativa')->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('jana_conversas', 'status')) {
            return;
        }
        // As conversas de assunto voltam a ser conversas comuns arquivadas antes de a coluna encolher.
        DB::table('jana_conversas')->where('status', 'assunto')->update(['status' => 'arquivada']);
        Schema::table('jana_conversas', function (Blueprint $t) {
            $t->enum('status', ['ativa', 'arquivada'])->default('ativa')->change();
        });
    }
};
