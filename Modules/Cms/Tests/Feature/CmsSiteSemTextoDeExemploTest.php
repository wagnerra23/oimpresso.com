<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

/**
 * O site público não mostra texto de exemplo nem promessa sem prova (migration 2026_12_22_090000).
 * `cms_pages` e `cms_site_details` são globais (sem business_id): nenhum tenant entra aqui.
 * Escrita só dentro de transação revertida: o banco do CT 100 persiste entre runs.
 */
function siteSemExemploMigration(): object
{
    return require base_path('Modules/Cms/Database/Migrations/2026_12_22_090000_cms_site_sem_texto_de_exemplo.php');
}

it('UC-SHOME-03 · o texto da migration é o mesmo dos componentes do site e do texto de venda', function () {
    $m = siteSemExemploMigration();
    $grade = file_get_contents(base_path('resources/js/Components/Site/FeatureGrid.tsx'));
    $faqs = file_get_contents(base_path('resources/js/Components/Site/Faqs.tsx'));
    $venda = file_get_contents(base_path('memory/requisitos/Cms/TEXTOS-DE-VENDA.md'));

    foreach ($m::DESTAQUES as $d) {
        expect(str_contains($grade, "title: '{$d['title']}'"))->toBeTrue("destaque fora da tela: {$d['title']}");
        expect(str_contains($grade, "description: '{$d['description']}'"))->toBeTrue("texto fora da tela: {$d['title']}");
        expect(str_contains($venda, "| {$d['title']}: "))->toBeTrue("destaque sem tarefa medida: {$d['title']}");
    }
    foreach ($m::PERGUNTAS as $p) {
        expect(str_contains($faqs, $p['answer']))->toBeTrue("resposta fora da tela: {$p['question']}");
    }
});

it('UC-SHOME-03 · UC-SPRIC-03 · os componentes do site não trazem valor redigido, teste grátis nem fidelidade falsa', function () {
    foreach (glob(base_path('resources/js/Components/Site/*.tsx')) as $arquivo) {
        // A expressão que TROCA o nome do pacote com promessa (`/…/i.test(pkg.name)`) não é texto exibido.
        $src = preg_replace('~/[^/\r\n]+/i\.test\(pkg\.name\)~', '', file_get_contents($arquivo));
        foreach (['[redacted', 'Começar grátis', '14 dias', 'CT-e', 'nem fidelidade', 'ROTA LIVRE'] as $proibido) {
            expect(str_contains($src, $proibido))->toBeFalse(basename($arquivo)." ainda traz: {$proibido}");
        }
    }
});

describe('com banco', function () {
    beforeEach(function () {
        if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('cms_pages')) {
            $this->markTestSkipped('Schema MySQL do CMS ausente.');
        }
        DB::beginTransaction();
        DB::table('cms_pages')->where('type', 'testimonial')->delete();
        DB::table('cms_pages')->where('layout', 'contact')->delete();
        DB::table('cms_site_details')->where('site_key', 'faqs')->delete();
    });

    afterEach(fn () => DB::rollBack());

    $pagina = fn (array $v) => DB::table('cms_pages')->insert($v + ['created_by' => 0, 'is_enabled' => 1, 'created_at' => now(), 'updated_at' => now()]);

    it('UC-SHOME-03 · desativa o depoimento de exemplo e traduz contato e perguntas', function () use ($pagina) {
        $pagina(['type' => 'testimonial', 'title' => 'Krishna Watt', 'content' => '<p>We have used this for 9 months now. It has helped</p>']);
        $pagina(['type' => 'page', 'layout' => 'contact', 'title' => 'Contact Us', 'content' => '<p>x</p>']);
        DB::table('cms_site_details')->insert(['site_key' => 'faqs', 'site_value' => json_encode([['question' => 'Why should we switch to cloud-based software?', 'answer' => 'a']])]);

        siteSemExemploMigration()->up();
        siteSemExemploMigration()->up();

        expect((int) DB::table('cms_pages')->where('title', 'Krishna Watt')->value('is_enabled'))->toBe(0)
            ->and(DB::table('cms_pages')->where('layout', 'contact')->value('title'))->toBe('Fale com a gente')
            ->and(json_decode((string) DB::table('cms_site_details')->where('site_key', 'faqs')->value('site_value'), true))
            ->toBe(siteSemExemploMigration()::PERGUNTAS);
    });

    it('UC-SHOME-03 · não toca no que foi editado no painel', function () use ($pagina) {
        $pagina(['type' => 'testimonial', 'title' => 'Krishna Watt', 'content' => '<p>Depoimento real</p>']);
        $pagina(['type' => 'page', 'layout' => 'contact', 'title' => 'Contato da loja', 'content' => '<p>editado</p>']);
        DB::table('cms_site_details')->insert(['site_key' => 'faqs', 'site_value' => json_encode([['question' => 'Minha pergunta', 'answer' => 'a']])]);

        siteSemExemploMigration()->up();

        expect((int) DB::table('cms_pages')->where('title', 'Krishna Watt')->value('is_enabled'))->toBe(1)
            ->and(DB::table('cms_pages')->where('layout', 'contact')->value('content'))->toBe('<p>editado</p>')
            ->and((string) DB::table('cms_site_details')->where('site_key', 'faqs')->value('site_value'))->toContain('Minha pergunta');
    });
});
