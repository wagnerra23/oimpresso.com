<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

/**
 * Páginas do site por ramo (migration 2026_12_11_180000), com o texto de venda do repositório.
 *
 * Contrato (memory/requisitos/Cms/TEXTOS-DE-VENDA.md §3, bloco Micro, regra 7):
 *   - o texto da página é o mesmo do arquivo do repositório, sem as tags [Tn];
 *   - rodar a migration de novo não duplica página;
 *   - página com o mesmo título já editada no painel não é sobrescrita.
 *
 * `cms_pages` é global (sem business_id — ADR 0093 §superadmin): nenhum tenant entra aqui.
 * ⚠️ SKIP em SQLite / sem schema: leia assertions, não "0 failed" (LC-13).
 */
function cmsPaginasRamoMigration(): object
{
    return require base_path('Modules/Cms/Database/Migrations/2026_12_11_180000_cms_paginas_por_ramo_do_texto_de_venda.php');
}

/** Título, subtítulo e benefícios do bloco Micro de um ramo, lidos do texto de venda. */
function cmsBlocoMicroDoTexto(string $secao): array
{
    $md = file_get_contents(base_path('memory/requisitos/Cms/TEXTOS-DE-VENDA.md'));
    $ini = strpos($md, $secao);
    expect($ini)->not->toBeFalse("seção {$secao} sumiu do TEXTOS-DE-VENDA.md");
    $bloco = substr($md, $ini, (strpos($md, "\n### ", $ini + 4) ?: strlen($md)) - $ini);
    $campo = function (string $nome) use ($bloco): string {
        preg_match('/\*\*'.$nome.':\*\* (.+)/u', $bloco, $m);
        expect($m)->not->toBeEmpty("campo {$nome} sumiu do bloco");

        return trim($m[1]);
    };
    $semTag = fn (string $s) => trim(preg_replace('/\s*\[T\d+\]/', '', $s));

    return [
        $campo('Título'),
        $campo('Subtítulo'),
        array_map($semTag, explode(' · ', $campo('Benefícios'))),
    ];
}

it('a página de cada ramo tem o mesmo texto do TEXTOS-DE-VENDA.md (sem as tags)', function () {
    $m = cmsPaginasRamoMigration();
    $secoes = [
        'Sistema para loja de roupa' => '### 3.1 Loja de vestuário',
        'Sistema para comunicação visual' => '### 3.2 Comunicação visual',
    ];

    expect(array_keys($m::PAGINAS))->toBe(array_keys($secoes));
    foreach ($secoes as $pagina => $secao) {
        expect($m::PAGINAS[$pagina])->toBe(cmsBlocoMicroDoTexto($secao));
        expect($m::html(...$m::PAGINAS[$pagina]))->not->toContain('[T');
    }
});

describe('com banco', function () {
    beforeEach(function () {
        if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('cms_pages')) {
            $this->markTestSkipped('Schema MySQL do CMS ausente.');
        }
        DB::table('cms_pages')->whereIn('title', array_keys(cmsPaginasRamoMigration()::PAGINAS))->delete();
    });

    afterEach(function () {
        DB::table('cms_pages')->whereIn('title', array_keys(cmsPaginasRamoMigration()::PAGINAS))->delete();
    });

    it('cria uma página por ramo e não duplica ao rodar de novo', function () {
        $m = cmsPaginasRamoMigration();
        $m->up();
        $m->up();

        foreach (array_keys($m::PAGINAS) as $titulo) {
            expect(DB::table('cms_pages')->where('title', $titulo)->count())->toBe(1);
        }
        $loja = DB::table('cms_pages')->where('title', 'Sistema para loja de roupa')->first();
        expect($loja->type)->toBe('page')
            ->and((int) $loja->is_enabled)->toBe(1)
            ->and($loja->content)->toContain('Venda com desconto e pagamento misto em 7 cliques');
    });

    it('não sobrescreve página do mesmo título editada no painel, e o down() não a apaga', function () {
        DB::table('cms_pages')->insert([
            'type' => 'page', 'title' => 'Sistema para loja de roupa', 'content' => '<p>editado no painel</p>',
            'is_enabled' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $m = cmsPaginasRamoMigration();
        $m->up();
        $m->down();

        expect(DB::table('cms_pages')->where('title', 'Sistema para loja de roupa')->value('content'))->toBe('<p>editado no painel</p>')
            ->and(DB::table('cms_pages')->where('title', 'Sistema para comunicação visual')->exists())->toBeFalse();
    });
});
