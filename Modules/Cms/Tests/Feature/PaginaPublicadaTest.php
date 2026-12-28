<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Cms\Entities\CmsPage;

uses(Tests\TestCase::class);

// @covers-us US-CMS-005

/**
 * UC-SPAGE-04 — `/c/page/{título}` e `/c/page/{título}/old` só abrem página publicada.
 *
 * A busca era só pelo título: página desabilitada, post e depoimento em rascunho abriam em
 * público. `cms_pages` é global (sem business_id); a escrita fica em transação revertida.
 * SKIP em SQLite: leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('cms_pages')) {
        $this->markTestSkipped('Schema MySQL do CMS ausente.');
    }
    DB::beginTransaction();
});

afterEach(fn () => DB::rollBack());

function paginaDeTeste(array $attrs = []): CmsPage
{
    return CmsPage::create(array_merge([
        'type' => 'page', 'title' => 'Pagpub contrato', 'content' => '<p>Texto da página</p>', 'is_enabled' => 1,
    ], $attrs));
}

dataset('enderecos', ['atual' => '/c/page/pagpub-contrato', 'antigo' => '/c/page/pagpub-contrato/old']);

it('UC-SPAGE-04 · página publicada abre, e a mesma página desabilitada dá 404', function (string $url) {
    $pagina = paginaDeTeste();
    $this->get($url)->assertOk();

    $pagina->update(['is_enabled' => 0]);
    $this->get($url)->assertNotFound();
})->with('enderecos');

it('UC-SPAGE-04 · post e depoimento não abrem como página, nem publicados', function (string $url) {
    foreach (['blog', 'testimonial'] as $tipo) {
        $registro = paginaDeTeste(['type' => $tipo]);
        $this->get($url)->assertNotFound();
        $registro->delete();
    }
})->with('enderecos');

it('UC-SPAGE-04 · com título repetido, abre a publicada e não o rascunho mais antigo', function () {
    paginaDeTeste(['content' => '<p>rascunho</p>', 'is_enabled' => 0]);
    $publicada = paginaDeTeste(['content' => '<p>publicado</p>']);

    $this->get('/c/page/pagpub-contrato')->assertOk()->assertInertia(
        fn ($p) => $p->component('Site/Page', false)->where('page.id', $publicada->id)
    );
});

it('UC-SPAGE-04 · as páginas por ramo e a da Jana, criadas por migration, continuam abrindo', function () {
    $ramos = require base_path('Modules/Cms/Database/Migrations/2026_12_11_180000_cms_paginas_por_ramo_do_texto_de_venda.php');
    $jana = require base_path('Modules/Cms/Database/Migrations/2026_12_22_100000_cms_pagina_da_jana.php');
    $titulos = [...array_keys($ramos::PAGINAS), 'Jana'];
    DB::table('cms_pages')->whereIn('title', $titulos)->delete();
    $ramos->up();
    $jana->up();

    foreach ($titulos as $titulo) {
        $this->get('/c/page/'.rawurlencode(str_replace(' ', '-', $titulo)))->assertOk()->assertInertia(
            fn ($p) => $p->component('Site/Page', false)->where('page.title', $titulo)
        );
    }
});

// As versões antigas em Blade imprimiam o HTML como veio do banco; as atuais já filtravam.
it('UC-SPAGE-03 · as versões antigas tiram código do conteúdo e mantêm a formatação', function () {
    $texto = '<h2>Título</h2><p class="lead">Texto <strong>forte</strong> e <a href="https://exemplo.test/x">link</a></p><ul><li>item</li></ul>';
    $ruim = '<script>alert("oi-cms")</script><img src="x" onerror="alert(1)"><a href="javascript:alert(2)">clique</a>';
    CmsPage::whereIn('type', ['testimonial'])->orWhere('layout', 'home')->delete();
    $home = paginaDeTeste(['layout' => 'home', 'title' => 'Inicio', 'content' => $texto.$ruim]);
    foreach (['feature', 'industry'] as $bloco) {
        $home->pageMeta()->create(['meta_key' => $bloco, 'meta_value' => json_encode(['title' => 'B', 'description' => $texto.$ruim])]);
    }
    paginaDeTeste(['type' => 'testimonial', 'title' => 'Depoimento', 'content' => $texto.$ruim]);
    paginaDeTeste(['content' => $texto.$ruim]);
    $post = paginaDeTeste(['type' => 'blog', 'title' => 'Post', 'content' => $texto.$ruim]);

    foreach (['/old' => 4, '/c/page/pagpub-contrato/old' => 1, "/c/blog/post-{$post->id}/old" => 1] as $url => $vezes) {
        $html = $this->get($url)->assertOk()->getContent();

        expect(substr_count($html, '<p class="lead">Texto <strong>forte</strong>'))->toBe($vezes, "formatação perdida em {$url}");
        expect(substr_count($html, '<li>item</li>'))->toBe($vezes, "lista perdida em {$url}");
        foreach (['alert("oi-cms")', 'onerror="alert(1)"', 'javascript:alert(2)'] as $codigo) {
            expect(str_contains($html, $codigo))->toBeFalse("código saiu em {$url}: {$codigo}");
        }
    }
});
