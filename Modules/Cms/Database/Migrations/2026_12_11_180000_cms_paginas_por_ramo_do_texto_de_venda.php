<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Páginas públicas do site por ramo, com o texto de venda do repositório
 * (memory/requisitos/Cms/TEXTOS-DE-VENDA.md §3, bloco Micro). Pedido do [W] em 2026-12-11:
 * "os textos de venda na parte comercial".
 *
 * Só entram os ramos cujo bloco tem promessa provada por tarefa de usabilidade (regra 7 do texto,
 * conferida por `usabilidade-historico.mjs --promessas`): loja de roupa e comunicação visual.
 * A oficina fica de fora enquanto a T3 estiver abaixo do piso. As tags [Tn] não vão ao site.
 *
 * O site já mostra página do CMS em /c/page/{título com hífens} (CmsPageController@showPage),
 * então não há tela nova. O texto é cópia literal do arquivo do repositório; o teste
 * CmsPaginasRamoMigrationTest falha se os dois divergirem.
 *
 * Idempotente e conservadora: cria a página só se não existe outra com o mesmo título. Página que
 * já existe (criada ou editada por alguém no painel) fica intocada. `down()` remove só a página
 * cujo conteúdo ainda é o desta migration.
 */
return new class extends Migration
{
    /** Título da página (vira a URL) => [título do texto, subtítulo, benefícios]. */
    public const PAGINAS = [
        'Sistema para loja de roupa' => [
            'Sua loja de roupa organizada, do balcão ao financeiro.',
            'Vende, recebe e acha qualquer venda sem caderno nem planilha.',
            [
                'Venda com desconto e pagamento misto em 7 cliques',
                'Reimprime o recibo de uma venda antiga na hora',
                'Vê quem está devendo e dá baixa em 2 cliques',
            ],
        ],
        'Sistema para comunicação visual' => [
            'Orçamento de lona e adesivo pelo m², com aprovação do cliente pelo celular.',
            'O preço sai pela medida e o cliente aprova pelo link, sem você ligar.',
            [
                'Orçamento por m² com link de aprovação em 6 cliques',
                'Cliente novo cadastrado com o endereço pelo CEP',
                'Vê quem está devendo e dá baixa em 2 cliques',
            ],
        ],
    ];

    public static function html(string $titulo, string $subtitulo, array $beneficios): string
    {
        $e = fn (string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $itens = implode('', array_map(fn ($b) => '<li>'.$e($b).'</li>', $beneficios));

        return '<h2>'.$e($titulo).'</h2>'
            .'<p>'.$e($subtitulo).'</p>'
            .'<ul>'.$itens.'</ul>'
            .'<p><a href="/c/contact-us">Fale com a gente</a></p>';
    }

    public function up(): void
    {
        if (! Schema::hasTable('cms_pages')) {
            return;
        }

        foreach (self::PAGINAS as $pagina => [$titulo, $subtitulo, $beneficios]) {
            if (DB::table('cms_pages')->where('title', $pagina)->exists()) {
                continue;
            }

            DB::table('cms_pages')->insert([
                'type' => 'page',
                'layout' => null,
                'title' => $pagina,
                'content' => self::html($titulo, $subtitulo, $beneficios),
                'meta_description' => $subtitulo,
                'priority' => null,
                'created_by' => 0,
                'is_enabled' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('cms_pages')) {
            return;
        }

        foreach (self::PAGINAS as $pagina => [$titulo, $subtitulo, $beneficios]) {
            DB::table('cms_pages')
                ->where('title', $pagina)
                ->where('content', self::html($titulo, $subtitulo, $beneficios))
                ->delete();
        }
    }
};
