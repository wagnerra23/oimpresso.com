<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `serveMedia` localiza a mensagem dona pelo caminho do arquivo a cada foto aberta (US-WA-069).
 * Sem índice, cada miniatura da conversa varreria as mensagens da empresa. Idempotente.
 */
return new class extends Migration
{
    private const INDICES = [
        'media_url' => 'messages_media_url_idx',
        'media_thumbnail_url' => 'messages_media_thumb_idx',
    ];

    public function up(): void
    {
        foreach (self::INDICES as $coluna => $indice) {
            if (Schema::hasColumn('messages', $coluna) && ! Schema::hasIndex('messages', $indice)) {
                Schema::table('messages', fn (Blueprint $t) => $t->index($coluna, $indice));
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDICES as $indice) {
            if (Schema::hasTable('messages') && Schema::hasIndex('messages', $indice)) {
                Schema::table('messages', fn (Blueprint $t) => $t->dropIndex($indice));
            }
        }
    }
};
