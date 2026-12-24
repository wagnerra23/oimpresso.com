<?php

declare(strict_types=1);
// Cobre UC-VLOJ-450 a UC-VLOJ-454 (tela Regras da loja: permissão, liga e desliga, número, histórico e desfazer).

use App\Services\Loja\MenuDaLoja;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\CaixaDaLoja;

uses(DatabaseTransactions::class);

beforeEach(function () {
    CaixaDaLoja::semRede();
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->vizinha = $this->seededSupportClientTenant();
    $this->gerente = $this->usuarioComPermissoes(['business_settings.access'], $this->empresa);
    $this->gerente->forceFill(['first_name' => 'Gerente', 'last_name' => 'Fictícia'])->save();
    $this->regras = app(RegrasDaLoja::class);
    $this->tela = fn (string $q = ''): array => $this->get('/loja/regras'.$q)->assertOk()->viewData('page')['props'];
    $this->regra = fn (array $p, string $chave): array => collect($p['grupos'])->flatMap(fn ($g) => $g['regras'])->firstWhere('chave', $chave);
});

it('UC-VLOJ-450 · só quem mexe nas configurações da empresa abre a tela, grava ou desfaz', function () {
    $vendedora = $this->usuarioComPermissoes(['sell.create'], $this->empresa);
    CaixaDaLoja::entrar($this, $vendedora);
    $this->get('/loja/regras')->assertForbidden();
    $this->postJson('/loja/regras', ['regra' => 'cupom', 'ligar' => true])->assertForbidden();
    $this->postJson('/loja/regras/desfazer', ['id' => 1])->assertForbidden();
    expect($this->regras->ligada($this->biz, 'cupom'))->toBeFalse()
        ->and(array_column(app(MenuDaLoja::class)->itens($vendedora), 'url'))->not->toContain('/loja/regras');

    CaixaDaLoja::entrar($this, $this->gerente);
    $p = ($this->tela)();
    // Toda chave conhecida aparece uma vez, com texto; e o item do menu não espera chave ligada.
    $chaves = collect($p['grupos'])->flatMap(fn ($g) => $g['regras'])->pluck('chave');
    expect($chaves->sort()->values()->all())->toBe(collect(array_keys(RegrasDaLoja::REGRAS))->sort()->values()->all())
        ->and($p['empresas'])->toBeNull()->and($p['historico'])->toBe([])
        ->and(array_column(app(MenuDaLoja::class)->itens($this->gerente), 'url'))->toContain('/loja/regras');
});

it('UC-VLOJ-451 · [T0] liga e desliga pela tela só na própria empresa; pedir outra dá 403, e o superadmin escolhe', function () {
    $viz = (int) $this->vizinha->id;
    CaixaDaLoja::entrar($this, $this->gerente);
    $this->postJson('/loja/regras', ['regra' => 'cupom', 'ligar' => true])->assertOk();
    expect($this->regras->ligada($this->biz, 'cupom'))->toBeTrue()->and($this->regras->todas($viz))->toBe([])
        ->and(($this->regra)(($this->tela)(), 'cupom')['ligada'])->toBeTrue();
    $this->postJson('/loja/regras', ['regra' => 'cupom', 'ligar' => true, 'empresa' => $viz])->assertForbidden();
    $this->get("/loja/regras?empresa={$viz}")->assertForbidden();
    $this->postJson('/loja/regras', ['regra' => 'nao_existe', 'ligar' => true])->assertStatus(422);
    $this->postJson('/loja/regras', ['regra' => 'cupom', 'ligar' => false])->assertOk();
    expect($this->regras->todas($this->biz))->toBe([])->and($this->regras->todas($viz))->toBe([]);

    $super = $this->usuarioComPermissoes(['superadmin'], $this->empresa);
    config(['constants.administrator_usernames' => $super->username]);
    CaixaDaLoja::entrar($this, $super);
    expect(($this->tela)("?empresa={$viz}")['empresa']['id'])->toBe($viz);
    $this->postJson('/loja/regras', ['regra' => 'cupom', 'ligar' => true, 'empresa' => $viz])->assertOk();
    expect($this->regras->ligada($viz, 'cupom'))->toBeTrue()->and($this->regras->todas($this->biz))->toBe([]);
});

it('UC-VLOJ-452 · a regra que é um número só liga com o número certo, e o prazo da condicional é opcional', function () {
    CaixaDaLoja::entrar($this, $this->gerente);
    $post = fn (string $regra, mixed $numero) => $this->postJson('/loja/regras', ['regra' => $regra, 'ligar' => true, 'numero' => $numero]);
    $post('bloqueio_por_atraso', null)->assertStatus(422)->assertJsonValidationErrors('numero');
    $post('bloqueio_por_atraso', 0)->assertStatus(422);
    $post('bloqueio_por_atraso', 2.5)->assertStatus(422);
    $post('bloqueio_por_atraso', 366)->assertStatus(422);
    expect($this->regras->todas($this->biz))->toBe([]);
    $post('bloqueio_por_atraso', 30)->assertOk();
    $post('crediario_juros_mes_pct', 1.99)->assertOk();
    $post('condicional', null)->assertOk();
    expect($this->regras->todas($this->biz))->toBe(['bloqueio_por_atraso' => 30, 'crediario_juros_mes_pct' => 1.99, 'condicional' => true]);
});

it('UC-VLOJ-453 · o histórico diz quem, o quê e quando, inclusive pelo comando, e desfaz a última mudança', function () {
    CaixaDaLoja::entrar($this, $this->gerente);
    $this->postJson('/loja/regras', ['regra' => 'bloqueio_por_atraso', 'ligar' => true, 'numero' => 30])->assertOk();
    $this->postJson('/loja/regras', ['regra' => 'bloqueio_por_atraso', 'ligar' => true, 'numero' => 45])->assertOk();
    $this->postJson('/loja/regras', ['regra' => 'bloqueio_por_atraso', 'ligar' => true, 'numero' => 45])->assertOk(); // igual: não é mudança
    $h = ($this->tela)()['historico'];
    expect($h)->toHaveCount(2)
        ->and($h[0])->toMatchArray(['nome' => 'Bloquear quem está em atraso', 'quem' => 'Gerente Fictícia', 'antes' => '30 dias', 'depois' => '45 dias', 'desfaz' => true])
        ->and($h[1])->toMatchArray(['antes' => 'desligada', 'depois' => '30 dias', 'desfaz' => false]);

    $this->postJson('/loja/regras/desfazer', ['id' => $h[1]['id']])->assertStatus(422); // já mudou depois
    $this->postJson('/loja/regras/desfazer', ['id' => $h[0]['id']])->assertOk();
    expect($this->regras->valor($this->biz, 'bloqueio_por_atraso'))->toBe(30);

    auth()->logout();
    $this->artisan("loja:regras {$this->biz} --desligar=bloqueio_por_atraso")->assertSuccessful();
    CaixaDaLoja::entrar($this, $this->gerente);
    expect(($this->tela)()['historico'][0])->toMatchArray(['quem' => 'Pelo computador', 'depois' => 'desligada']);

    // A mudança de uma empresa não aparece nem se desfaz na outra.
    $daVizinha = $this->usuarioComPermissoes(['business_settings.access'], $this->vizinha);
    CaixaDaLoja::entrar($this, $daVizinha);
    expect(($this->tela)()['historico'])->toBe([]);
    $this->postJson('/loja/regras/desfazer', ['id' => $h[0]['id']])->assertNotFound();
});

it('UC-VLOJ-454 · a tela avisa do cadastro ou da outra chave de que a regra depende, e o aviso some quando resolve', function () {
    CaixaDaLoja::entrar($this, $this->gerente);
    Illuminate\Support\Facades\DB::table('discounts')->where('business_id', $this->biz)->delete();
    $aviso = fn (string $c): array => array_column(($this->regra)(($this->tela)(), $c)['avisos'], 'texto');
    expect($aviso('promocao_no_caixa'))->toBe(['Cadastre a promoção em Descontos.'])
        ->and($aviso('juros_no_crediario'))->toBe(['Só vale com "Multa do atraso" ou "Juros do atraso" ligada.'])
        ->and($aviso('crediario_multa_pct'))->toBe(['Só vale com "Multa e juros no atraso" ligada.']);
    $loja = Tests\Support\EstoqueFixture::locationId($this->biz, '-REGRA'.uniqid());
    CaixaDaLoja::promocao($this->biz, $loja, 'percentage', 10);
    $this->postJson('/loja/regras', ['regra' => 'crediario_multa_pct', 'ligar' => true, 'numero' => 2])->assertOk();
    expect($aviso('promocao_no_caixa'))->toBe([])->and($aviso('juros_no_crediario'))->toBe([]);
});
