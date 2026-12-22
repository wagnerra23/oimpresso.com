<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

/**
 * Página pública da Jana (migration 2026_12_22_100000) e a seção da home dizem o mesmo que
 * memory/requisitos/Cms/TEXTOS-DE-VENDA.md §3.4. `cms_pages` é global (sem business_id).
 */
function cmsPaginaDaJana(): object
{
    return require base_path('Modules/Cms/Database/Migrations/2026_12_22_100000_cms_pagina_da_jana.php');
}

it('UC-SHOME-04 · a página e a seção da home têm o texto do TEXTOS-DE-VENDA.md, sem as tags', function () {
    $m = cmsPaginaDaJana();
    $md = file_get_contents(base_path('memory/requisitos/Cms/TEXTOS-DE-VENDA.md'));
    $ini = strpos($md, '### 3.4 Jana');
    expect($ini)->not->toBeFalse();
    $bloco = substr($md, $ini, strpos($md, "\n## ", $ini) - $ini);
    $campo = function (string $nome) use ($bloco): string {
        preg_match('/\*\*'.$nome.':\*\* (.+)/u', $bloco, $x);

        return trim(preg_replace('/\s*\[T\d+\]/', '', $x[1] ?? ''));
    };

    expect($campo('Título'))->toBe($m::TITULO)
        ->and($campo('Subtítulo'))->toBe($m::SUBTITULO)
        ->and(explode(' · ', $campo('Benefícios')))->toBe($m::BENEFICIOS)
        ->and($campo('Aviso'))->toBe($m::AVISO)
        ->and(rtrim($campo('Chamada'), '.'))->toBe($m::CHAMADA)
        ->and(str_contains($m::html(), '[T'))->toBeFalse();

    $secao = file_get_contents(base_path('resources/js/Components/Site/JanaSection.tsx'));
    foreach ([$m::TITULO, $m::SUBTITULO, $m::CHAMADA, ...$m::BENEFICIOS] as $texto) {
        expect(str_contains($secao, $texto))->toBeTrue("fora da home: {$texto}");
    }
});

describe('com banco', function () {
    beforeEach(function () {
        if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('cms_pages')) {
            $this->markTestSkipped('Schema MySQL do CMS ausente.');
        }
        DB::beginTransaction();
        DB::table('cms_pages')->where('title', 'Jana')->delete();
    });

    afterEach(fn () => DB::rollBack());

    it('UC-SHOME-04 · cria a página uma vez e ela abre sem login', function () {
        cmsPaginaDaJana()->up();
        cmsPaginaDaJana()->up();

        expect(DB::table('cms_pages')->where('title', 'Jana')->count())->toBe(1);
        $this->get('/c/page/Jana')->assertOk()->assertInertia(
            fn ($p) => $p->component('Site/Page', false)->where('page.title', 'Jana')
        );
    });

    it('UC-SHOME-04 · não sobrescreve nem apaga a página editada no painel', function () {
        DB::table('cms_pages')->insert(['type' => 'page', 'title' => 'Jana', 'content' => '<p>editado</p>',
            'created_by' => 0, 'is_enabled' => 1, 'created_at' => now(), 'updated_at' => now()]);
        cmsPaginaDaJana()->up();
        cmsPaginaDaJana()->down();

        expect(DB::table('cms_pages')->where('title', 'Jana')->value('content'))->toBe('<p>editado</p>');
    });
});
