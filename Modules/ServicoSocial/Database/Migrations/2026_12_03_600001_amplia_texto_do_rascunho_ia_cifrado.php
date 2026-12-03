<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ss_rascunhos_ia.texto passa a LONGTEXT (PR C1 · ADR 0473 · C1-09).
 *
 * O rascunho da IA agora é cifrado em repouso (CifradoEmRepouso), e o texto cifrado ocupa perto do
 * dobro do original; num TEXT (64 KB) um rascunho longo seria cortado pelo banco. Só no MySQL; no
 * SQLite o tipo não limita. Rodar de novo não muda nada.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ss_rascunhos_ia') || DB::connection()->getDriverName() !== 'mysql') {
            return;
        }
        DB::statement("ALTER TABLE ss_rascunhos_ia MODIFY texto LONGTEXT NOT NULL COMMENT 'como a IA escreveu, cifrado pela aplicação; não muda'");
    }

    public function down(): void
    {
        // Sem volta: encurtar a coluna cortaria rascunhos cifrados já gravados.
    }
};
