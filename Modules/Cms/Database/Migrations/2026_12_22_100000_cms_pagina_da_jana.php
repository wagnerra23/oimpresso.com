<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Página pública da Jana, a funcionária virtual (/c/page/Jana). Pedido do [W] em 2026-12-22.
 *
 * O texto é cópia literal de memory/requisitos/Cms/TEXTOS-DE-VENDA.md §3.4, sem as tags [Tn]; o teste
 * CmsPaginaDaJanaTest falha se os dois divergirem. Mesmo molde de 2026_12_11_180000: idempotente,
 * não toca em página já existente, e `down()` remove só o conteúdo desta migration.
 */
return new class extends Migration
{
    public const PAGINA = 'Jana';

    public const TITULO = 'A funcionária virtual que traz as decisões do dia para você.';

    public const SUBTITULO = 'A Jana olha as contas e deixa o trabalho pronto. Quem decide é você.';

    public const BENEFICIOS = [
        'Resumo da manhã no celular, com as decisões do dia',
        'Lembrete de cobrança pronto, esperando o seu sim',
        'Mudou de ideia? Dá para desfazer',
        'Você também diz não, com o motivo',
    ];

    public const AVISO = 'O envio de mensagens aos seus clientes começa desligado. Você liga quando quiser.';

    public const CHAMADA = 'Quero ver a Jana trabalhando';

    public static function html(): string
    {
        $e = fn (string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

        return '<h2>'.$e(self::TITULO).'</h2>'
            .'<p>'.$e(self::SUBTITULO).'</p>'
            .'<ul>'.implode('', array_map(fn ($b) => '<li>'.$e($b).'</li>', self::BENEFICIOS)).'</ul>'
            .'<p>'.$e(self::AVISO).'</p>'
            .'<p><a href="/c/contact-us">'.$e(self::CHAMADA).'</a></p>';
    }

    public function up(): void
    {
        if (! Schema::hasTable('cms_pages') || DB::table('cms_pages')->where('title', self::PAGINA)->exists()) {
            return;
        }

        DB::table('cms_pages')->insert([
            'type' => 'page',
            'layout' => null,
            'title' => self::PAGINA,
            'content' => self::html(),
            'meta_description' => self::TITULO.' '.self::SUBTITULO,
            'priority' => null,
            'created_by' => 0,
            'is_enabled' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('cms_pages')) {
            DB::table('cms_pages')->where('title', self::PAGINA)->where('content', self::html())->delete();
        }
    }
};
