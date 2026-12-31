<?php

declare(strict_types=1);

// @covers-us US-NFE-009 — a empresa manda a lista ao contador dela e acompanha, sem ninguém da nossa equipe no meio.
// Contrato: resources/js/Pages/NfeBrasil/Tributacao/Index.casos.md — UC-NFTR-106 a 110.

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Modules\NfeBrasil\Mail\RevisaoContadorMail;
use Modules\NfeBrasil\Models\NfeContadorLink;
use Modules\NfeBrasil\Models\NfeFiscalRule;
use Modules\NfeBrasil\Services\Tributacao\RevisaoContadorService;

uses(Tests\TestCase::class);

/** MySQL-only · tenant fictício 98 e vizinho 99 (ADR 0358). Tudo na transação do teste. */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: regras, revisões e chamados vêm das migrações.');
    }
    DB::beginTransaction();
    $this->a = (int) $this->seededTenant()->id;
    $this->b = (int) $this->seededSupportClientTenant()->id;
    foreach (['nfe_revisoes_contador', 'nfe_contador_links', 'nfe_naturezas_produto', 'nfe_fiscal_rules'] as $t) {
        DB::table($t)->whereIn('business_id', [$this->a, $this->b])->delete();
    }
    Mail::fake();
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    NfeFiscalRule::esquecerVersionamento();
    RevisaoContadorService::esquecerTabela();
});

afterEach(function () {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

function eacRegra(int $biz, string $ncm): int
{
    // Direto no banco: é a regra cadastrada antes de existir a lista do contador.
    return (int) DB::table('nfe_fiscal_rules')->insertGetId(['business_id' => $biz, 'ncm' => $ncm, 'uf_origem' => 'ES', 'cfop' => '5102', 'csosn' => '102', 'aliquota_icms' => 0.17,
        'aliquota_pis' => 0, 'aliquota_cofins' => 0, 'aliquota_ipi' => 0, 'valida_de' => '2026-01-01', 'created_at' => now(), 'updated_at' => now()]);
}

function eacProduto(int $biz, string $nome): int
{
    return (int) DB::table('products')->insertGetId(['name' => $nome, 'business_id' => $biz, 'type' => 'single', 'tax_type' => 'exclusive', 'sku' => 'EAC-' . uniqid(), 'is_inactive' => 0,
        'created_by' => DB::table('business')->where('id', $biz)->value('owner_id'), 'created_at' => now(), 'updated_at' => now()]);
}

function eacEntrar(): \App\User
{
    $u = test()->usuarioComPermissoes(['nfe.tributacao.manage']);
    test()->actingAs($u)->withSession(['business.id' => test()->a, 'user.business_id' => test()->a]);

    return $u;
}

function eacEnviar(string $email = 'cont@contador.test'): \Illuminate\Testing\TestResponse
{
    return test()->postJson('/nfe-brasil/tributacao/revisoes/link', ['nome' => 'Contadora Teste', 'email' => $email, 'crc' => null]);
}

/** O contador, em outro navegador, abre o link e entra com o código que chegou a ele. */
function eacContadorEntra(string $url): void
{
    auth()->guard('web')->forgetUser();
    test()->flushSession();
    test()->get($url)->assertOk();
    $codigo = Mail::sent(RevisaoContadorMail::class, fn ($m) => $m->codigo !== null)->last()->codigo;
    test()->post($url, ['codigo' => $codigo])->assertStatus(303);
}

function eacSituacao(): array
{
    return test()->getJson('/nfe-brasil/tributacao/revisoes/envios')->assertOk()->json('envios.0');
}

it('UC-NFTR-106 · a empresa manda a lista inteira, inclusive a regra antiga e a natureza do produto, e copia o link', function () {
    eacRegra($this->a, '77170001');
    eacRegra($this->b, '77179901');
    $produto = eacProduto($this->a, 'Placa de teste EAC');
    DB::table('nfe_naturezas_produto')->insert(['business_id' => $this->a, 'product_id' => $produto, 'natureza' => 'servico', 'codigo_servico' => '24.01', 'fonte' => 'Súmula 156', 'created_at' => now(), 'updated_at' => now()]);
    eacEntrar();

    $r = eacEnviar()->assertOk();
    expect($r->json('envios.0'))->toMatchArray(['situacao' => 'enviado', 'itens' => 2, 'aprovados' => 0, 'email' => 'cont@contador.test']);
    $url = $r->json('envios.0.url');
    $email = Mail::sent(RevisaoContadorMail::class, fn ($m) => $m->url !== null)->last();
    expect($email->url)->toBe($url)->and($email->hasTo('cont@contador.test'))->toBeTrue();

    // O link copiado sozinho não mostra nada: pede o código do e-mail do contador.
    eacContadorEntra($url);
    $this->get($url)->assertOk()->assertSee('77170001')->assertSee('17%')->assertSee('Placa de teste EAC')->assertSee('serviço (ISS, NFS-e)')
        ->assertDontSee('77179901')->assertDontSee('aliquota_icms');
});

it('UC-NFTR-106 · sem nada cadastrado a tela diz o que fazer, e nada sai', function () {
    eacEntrar();
    eacEnviar()->assertStatus(422)->assertJsonValidationErrors(['lista' => 'Ainda não há imposto cadastrado']);
    Mail::assertNothingSent();
    expect(NfeContadorLink::query()->withoutGlobalScopes()->where('business_id', $this->a)->count())->toBe(0);
});

it('UC-NFTR-106 · e-mail que não sai não vira envio', function () {
    eacRegra($this->a, '77170001');
    eacEntrar();
    Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp fora'));
    eacEnviar()->assertStatus(422)->assertJsonValidationErrors(['email' => 'O e-mail não saiu']);
    expect(NfeContadorLink::query()->withoutGlobalScopes()->where('business_id', $this->a)->count())->toBe(0);
});

it('UC-NFTR-107 · enviado, aberto, aprovado, vencido e enviado de novo', function () {
    eacRegra($this->a, '77170001');
    $dono = eacEntrar();
    $url = eacEnviar()->json('envios.0.url');

    eacContadorEntra($url);
    $this->actingAs($dono)->withSession(['business.id' => $this->a, 'user.business_id' => $this->a]);
    expect(eacSituacao())->toMatchArray(['situacao' => 'aberto', 'itens' => 1, 'aprovados' => 0]);

    $this->travel(15)->days();
    expect(eacSituacao())->toMatchArray(['situacao' => 'vencido', 'url' => null]);
    $url = eacEnviar()->assertOk()->assertJsonCount(2, 'envios')->json('envios.0.url');

    eacContadorEntra($url);
    $link = NfeContadorLink::query()->withoutGlobalScopes()->where('business_id', $this->a)->latest('id')->first();
    $revisao = $link->revisao_ids[0];
    $this->postJson("/nfe-brasil/contador/link/{$link->id}/revisoes/{$revisao}/aceitar")->assertOk();
    $this->actingAs($dono)->withSession(['business.id' => $this->a, 'user.business_id' => $this->a]);
    expect(eacSituacao())->toMatchArray(['situacao' => 'aprovado', 'aprovados' => 1]);

    // Tudo aprovado: não há o que mandar de novo, e a tela diz isso.
    eacEnviar()->assertStatus(422)->assertJsonValidationErrors(['lista' => 'já aprovou tudo']);
});

it('UC-NFTR-108 · o ajuste pedido vira chamado da nossa equipe, a empresa vê, e a regra corrigida volta para a lista', function () {
    $regra = eacRegra($this->a, '77170001');
    $dono = eacEntrar();
    $url = eacEnviar()->json('envios.0.url');
    eacContadorEntra($url);
    $link = NfeContadorLink::query()->withoutGlobalScopes()->where('business_id', $this->a)->latest('id')->first();
    $this->postJson("/nfe-brasil/contador/link/{$link->id}/revisoes/{$link->revisao_ids[0]}/ajuste", ['comentario' => 'Aqui o ICMS é 12%.'])->assertOk();

    $chamado = DB::table('voz_sinais')->where('business_id', $this->a)->orderByDesc('id')->first();
    expect($chamado->texto)->toContain('Contadora Teste')->toContain('NCM 77170001')->toContain('Aqui o ICMS é 12%.')
        ->and((int) $chamado->user_id)->toBe((int) $dono->id);
    $this->actingAs($dono)->withSession(['business.id' => $this->a, 'user.business_id' => $this->a]);
    expect(eacSituacao())->toMatchArray(['situacao' => 'ajuste', 'ajustes' => ['Aqui o ICMS é 12%.']]);

    NfeFiscalRule::query()->withoutGlobalScopes()->findOrFail($regra)->novaVersao(['aliquota_icms' => 0.12]);
    expect(eacSituacao()['situacao'])->toBe('corrigido');
    eacEnviar()->assertOk()->assertJsonPath('envios.0.itens', 1)->assertJsonPath('envios.0.situacao', 'enviado');
});

it('UC-NFTR-109 · só quem gere a tributação envia e vê, e cada empresa só o que é dela', function () {
    DB::table('nfe_contador_links')->insert(['business_id' => $this->b, 'nome' => 'Da vizinha', 'email' => 'b@contador.test', 'expira_em' => now()->addDays(3), 'created_at' => now(), 'updated_at' => now()]);
    eacEntrar();
    expect($this->getJson('/nfe-brasil/tributacao/revisoes/envios')->assertOk()->json('envios'))->toBe([]);

    $this->actingAs($this->usuarioComPermissoes([]))->withSession(['business.id' => $this->a, 'user.business_id' => $this->a]);
    $this->getJson('/nfe-brasil/tributacao/revisoes/envios')->assertForbidden();
    eacEnviar()->assertForbidden();
});

it('UC-NFTR-110 · a empresa diz o que é serviço e o que é mercadoria, em lote, com a fonte pronta', function () {
    $placa = eacProduto($this->a, 'EAC Placa');
    $banner = eacProduto($this->a, 'EAC Banner');
    $caixa = eacProduto($this->a, 'EAC Caixa');
    $alheio = eacProduto($this->b, 'EAC Alheio');
    eacEntrar();
    $rota = '/nfe-brasil/tributacao/naturezas-dos-produtos';

    $this->postJson($rota, ['produtos' => [$placa, $banner], 'natureza' => 'servico'])->assertStatus(422)->assertJsonValidationErrors(['servico' => 'Escolha qual é o serviço.']);
    $this->postJson($rota, ['produtos' => [$placa, $banner], 'natureza' => 'servico', 'servico' => '240102'])->assertOk()->assertJsonPath('gravados', 2);
    $this->postJson($rota, ['produtos' => [$caixa], 'natureza' => 'mercadoria'])->assertOk();
    // Um produto de outra empresa derruba o lote inteiro.
    $this->postJson($rota, ['produtos' => [$caixa, $alheio], 'natureza' => 'servico', 'servico' => '240102'])->assertStatus(422);

    $gravado = DB::table('nfe_naturezas_produto')->whereIn('product_id', [$placa, $banner, $caixa, $alheio])->orderBy('product_id')->get(['natureza', 'codigo_servico', 'fonte']);
    expect($gravado->pluck('natureza')->all())->toBe(['servico', 'servico', 'mercadoria'])->and($gravado[0]->codigo_servico)->toBe('24.01')->and($gravado[0]->fonte)->toContain('LC 116/2003, item 24.01');

    $lista = $this->getJson($rota . '?q=EAC&situacao=servico')->assertOk();
    expect(array_column($lista->json('produtos'), 'nome'))->toBe(['EAC Banner', 'EAC Placa'])->and($lista->json('achados'))->toBe(2);

    // Entrou na lista do contador; trocar de ideia deixa só o que vale.
    $this->postJson($rota, ['produtos' => [$placa], 'natureza' => 'mercadoria'])->assertOk();
    eacEnviar()->assertOk()->assertJsonPath('envios.0.itens', 3);

    $this->actingAs($this->usuarioComPermissoes([]))->withSession(['business.id' => $this->a, 'user.business_id' => $this->a]);
    $this->getJson($rota)->assertForbidden();
    $this->postJson($rota, ['produtos' => [$placa], 'natureza' => 'mercadoria'])->assertForbidden();
});
