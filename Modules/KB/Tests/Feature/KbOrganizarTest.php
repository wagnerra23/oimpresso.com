<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\KB\Services\KbAutoClassifierService;
use Modules\KB\Services\Manuais\HtmlParaBlocos;

/**
 * kb:organizar — seis categorias e manuais do Essenciais na /kb.
 *
 * @covers-us US-KB-015
 *
 * Empresa fictícia 98, adversária 99 (ADR 0358).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Precisa de MySQL (CI ou CT 100).');
    }
    kbBootstrapSchema();
    kbCreateBusinessRow(98);
    kbCreateBusinessRow(99);
    DB::table('essentials_kb')->whereIn('business_id', [98, 99])->delete();
});

afterEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        return;
    }
    DB::table('essentials_kb')->whereIn('business_id', [98, 99])->delete();
    kbTeardownSchema();
});

/** Como a empresa estava antes: tudo em "Governança". */
function kbOrgGovernanca(int $biz, string $tipo, string $slug): int
{
    $cat = DB::table('kb_categories')->where('business_id', $biz)->where('slug', 'governance')->value('id')
        ?? DB::table('kb_categories')->insertGetId(['business_id' => $biz, 'slug' => 'governance', 'label' => 'Governança', 'created_at' => now(), 'updated_at' => now()]);
    $sub = DB::table('kb_subcategories')->where('category_id', $cat)->where('slug', $tipo)->value('id')
        ?? DB::table('kb_subcategories')->insertGetId(['business_id' => $biz, 'category_id' => $cat, 'slug' => $tipo, 'label' => $tipo,
            'auto_match' => json_encode(['field' => 'type', 'op' => '=', 'value' => $tipo]), 'created_at' => now(), 'updated_at' => now()]);

    return DB::table('kb_nodes')->insertGetId(['business_id' => $biz, 'type' => $tipo, 'slug' => $slug, 'title' => $slug, 'is_editable' => false, 'status' => 'ok',
        'category_id' => $cat, 'subcategory_id' => $sub, 'created_at' => '2026-01-02 03:04:05', 'updated_at' => '2026-01-02 03:04:05']);
}

function kbOrgItem(int $biz, string $tipo, string $titulo, string $html, ?int $pai = null, ?string $acesso = null): int
{
    return DB::table('essentials_kb')->insertGetId(['business_id' => $biz, 'title' => $titulo, 'content' => $html, 'status' => 'active', 'kb_type' => $tipo,
        'parent_id' => $pai, 'share_with' => $acesso, 'created_by' => 1, 'created_at' => '2021-11-10 07:00:00', 'updated_at' => '2021-11-16 08:00:00']);
}

function kbOrgCategoriaDo(int $no): ?string
{
    return DB::table('kb_nodes as n')->join('kb_categories as c', 'c.id', '=', 'n.category_id')->where('n.id', $no)->value('c.slug');
}

it('sem --apply não grava nada', function () {
    $no = kbOrgGovernanca(98, 'adr', 'adr-98');
    kbOrgItem(98, 'knowledge_base', 'Livro', '<p>'.str_repeat('texto do manual ', 20).'</p>', null, 'public');

    expect(Artisan::call('kb:organizar', ['--business' => 98]))->toBe(0);

    expect(kbOrgCategoriaDo($no))->toBe('governance')
        ->and(DB::table('kb_nodes')->where('business_id', 98)->count())->toBe(1)
        ->and(DB::table('kb_categories')->where('business_id', 98)->count())->toBe(1);
});

it('exige a empresa', function () {
    expect(Artisan::call('kb:organizar', ['--apply' => true]))->toBe(1);
});

it('cada tipo vai para a sua categoria, sem mexer na data nem na outra empresa', function () {
    $destinos = ['adr' => 'decisoes', 'session' => 'diario', 'charter' => 'telas', 'runbook' => 'modulos', 'briefing' => 'modulos',
        'spec' => 'modulos', 'reference' => 'referencia', 'comparativo' => 'referencia'];
    $nos = [];
    foreach (array_keys($destinos) as $tipo) {
        $nos[$tipo] = kbOrgGovernanca(98, $tipo, "{$tipo}-98");
    }
    $alheio = kbOrgGovernanca(99, 'adr', 'adr-99');

    Artisan::call('kb:organizar', ['--business' => 98, '--apply' => true]);

    foreach ($destinos as $tipo => $categoria) {
        expect(kbOrgCategoriaDo($nos[$tipo]))->toBe($categoria);
    }
    expect((string) DB::table('kb_nodes')->where('id', $nos['adr'])->value('updated_at'))->toBe('2026-01-02 03:04:05')
        ->and(kbOrgCategoriaDo($alheio))->toBe('governance');
});

it('documento novo cai na categoria nova, não em Governança', function () {
    kbOrgGovernanca(98, 'adr', 'adr-velha');
    Artisan::call('kb:organizar', ['--business' => 98, '--apply' => true]);
    $novo = DB::table('kb_nodes')->insertGetId(['business_id' => 98, 'type' => 'adr', 'slug' => 'adr-nova', 'title' => 'Nova', 'is_editable' => false,
        'status' => 'ok', 'created_at' => now(), 'updated_at' => now()]);

    app(KbAutoClassifierService::class)->classify(98, apply: true);

    expect(kbOrgCategoriaDo($novo))->toBe('decisoes');
});

it('traz o manual com o texto e a data dele, e rodar de novo não duplica', function () {
    $livro = kbOrgItem(98, 'knowledge_base', 'Marketing', '<p>capa</p>', null, 'public');
    $secao = kbOrgItem(98, 'section', 'Frases', '<p>&nbsp;</p>', $livro);
    $artigo = kbOrgItem(98, 'article', 'Frases de efeito', '<p>'.str_repeat('Voc&ecirc; vende valor. ', 12).'</p>', $secao);

    Artisan::call('kb:organizar', ['--business' => 98, '--apply' => true]);
    DB::table('kb_nodes')->where('business_id', 98)->where('slug', "manual-essenciais-{$artigo}")->update(['title' => 'Título editado']);
    Artisan::call('kb:organizar', ['--business' => 98, '--apply' => true]);

    $nos = DB::table('kb_nodes')->where('business_id', 98)->get();
    expect($nos)->toHaveCount(1); // capa e seção vazia não entram
    $no = $nos->first();
    expect($no->title)->toBe('Título editado')
        ->and($no->type)->toBe('article')
        ->and((int) $no->is_editable)->toBe(1)
        ->and((string) $no->updated_at)->toBe('2021-11-16 08:00:00')
        ->and(json_decode($no->body_blocks, true)[0]['t'])->toContain('Você vende valor.')
        ->and(kbOrgCategoriaDo((int) $no->id))->toBe('manuais')
        ->and(DB::table('kb_subcategories')->where('id', $no->subcategory_id)->value('label'))->toBe('Marketing')
        ->and(DB::table('essentials_kb')->where('business_id', 98)->count())->toBe(3);
});

it('livro restrito, página colada e manual de outra empresa não entram', function () {
    $texto = '<p>'.str_repeat('conteudo bem comprido ', 20).'</p>';
    $restrito = kbOrgItem(98, 'knowledge_base', 'Só diretoria', $texto, null, 'only_with');
    kbOrgItem(98, 'article', 'Dentro do restrito', $texto, $restrito);
    kbOrgItem(98, 'knowledge_base', 'Página colada', $texto.'<form><input></form>', null, 'public');
    kbOrgItem(99, 'knowledge_base', 'Da outra empresa', $texto, null, 'public');

    Artisan::call('kb:organizar', ['--business' => 98, '--apply' => true]);

    expect(DB::table('kb_nodes')->whereIn('business_id', [98, 99])->count())->toBe(0);
});

it('converte título, lista, tabela e código sem perder texto nem levar marcação', function () {
    $html = '<h2>T&iacute;tulo</h2><p>um<br>dois</p><ul><li>pai<ul><li>filho</li></ul></li></ul>'
        .'<table><tr><td>&nbsp;</td><td>API</td></tr><tr><td>Offline</td><td>&radic;</td></tr></table>'
        ."<pre>  &lt;Tag&gt;\n    x</pre>".'<p onclick="x()">fim</p>';
    $blocos = (new HtmlParaBlocos)->converter($html);

    expect($blocos)->toBe([
        ['kind' => 'h2', 't' => 'Título'],
        ['kind' => 'para', 't' => "um\ndois"],
        ['kind' => 'list', 'items' => ['pai', 'filho']],
        ['kind' => 'table', 'rows' => [['', 'API'], ['Offline', '√']]],
        ['kind' => 'code', 't' => "  <Tag>\n    x"],
        ['kind' => 'para', 't' => 'fim'],
    ])->and(HtmlParaBlocos::letrasDosBlocos($blocos))->toBe(HtmlParaBlocos::letrasDoHtml($html));
});
