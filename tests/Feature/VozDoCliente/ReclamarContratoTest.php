<?php

declare(strict_types=1);
// @covers-us US-INFRA-002
// Cobre UC-SHELL-05, UC-SHELL-06, UC-SHELL-07, UC-SHELL-08 (resources/js/Layouts/AppShellV2.casos.md)
// e UC-VOZ-14 (resources/js/Pages/VozDoCliente/Caixa.casos.md).

use App\Http\Middleware\HandleInertiaRequests;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\VozDoCliente\Entities\Sinal;
use Modules\VozDoCliente\Http\Controllers\SinalController;

/**
 * Botão "Reclamar ou sugerir" do AppShellV2 (ADR 0105). Contrato do POST /voz-do-cliente/sinal
 * como o botão chama (fetch JSON com tipo, texto, severidade, url_vista e tela) e do portão que
 * decide se o botão aparece (`shell.voz_do_cliente`).
 *
 * Mesma lane do CaixaContratoTest (acessos-pest.yml, MySQL): autentica, monta papel Spatie e
 * bate na rota com sessão de negócio. Tenant de teste 98 × cliente fictício 99 (ADR 0358).
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasTable('business_locations')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }
    // Sem a tabela e as colunas novas a lane NÃO mediu — falha alto em vez de pular (LC-13).
    expect(Schema::hasTable('voz_sinais'))->toBeTrue()
        ->and(Schema::hasColumn('voz_sinais', 'tela'))->toBeTrue()
        ->and(Schema::hasColumn('voz_sinais', 'tipo'))->toBeTrue();

    $this->business = $this->seededTenant();
});

function reclamarEntrar($teste, array $permissoes, $business = null)
{
    $business ??= $teste->business;
    $user = $teste->usuarioComPermissoes($permissoes, $business);
    $teste->actingAs($user);
    session(['user.business_id' => $business->id, 'user.id' => $user->id, 'business.id' => $business->id]);

    return $user;
}

function reclamarEnviar($teste, array $corpo = [])
{
    return $teste->postJson('/voz-do-cliente/sinal', array_merge([
        'tipo' => 'problema',
        'texto' => 'Cliquei em Salvar e a tela não respondeu.',
        'severidade' => 3,
        'url_vista' => '/fisio/pacientes/12?aba=documentos',
        'tela' => 'Fisio · Ficha do paciente · Exames e receitas',
    ], $corpo));
}

test('UC-SHELL-05 o botão só aparece com o VozDoCliente no pacote da empresa e permissão de relatar', function () {
    $middleware = app(HandleInertiaRequests::class);

    $comPermissao = reclamarEntrar($this, ['vozdocliente.reportar']);
    $this->mock(ModuleUtil::class, fn ($m) => $m->shouldReceive('hasThePermissionInSubscription')
        ->with($this->business->id, 'vozdocliente_module', 'superadmin_package')->andReturn(true));
    expect($middleware->vozDoClienteAtivo((int) $this->business->id, $comPermissao))->toBeTrue();

    // Empresa sem o módulo no pacote: botão some.
    $this->mock(ModuleUtil::class, fn ($m) => $m->shouldReceive('hasThePermissionInSubscription')->andReturn(false));
    expect($middleware->vozDoClienteAtivo((int) $this->business->id, $comPermissao))->toBeFalse();

    // Usuário sem `vozdocliente.reportar`: botão some, mesmo com o módulo (não leva a 403).
    $this->mock(ModuleUtil::class, fn ($m) => $m->shouldReceive('hasThePermissionInSubscription')->andReturn(true));
    $semPermissao = reclamarEntrar($this, ['vozdocliente.triar']);
    expect($middleware->vozDoClienteAtivo((int) $this->business->id, $semPermissao))->toBeFalse();

    // Erro técnico ao ler o pacote esconde o botão.
    $this->mock(ModuleUtil::class, fn ($m) => $m->shouldReceive('hasThePermissionInSubscription')->andThrow(new RuntimeException('sem pacote')));
    expect($middleware->vozDoClienteAtivo((int) $this->business->id, $comPermissao))->toBeFalse();
});

test('UC-SHELL-06 o envio grava tela, URL, tipo, severidade e autor no negócio da sessão', function () {
    $user = reclamarEntrar($this, ['vozdocliente.reportar']);

    $r = reclamarEnviar($this, ['business_id' => 99999])->assertCreated();
    expect($r->json('msg'))->toBe(SinalController::MSG_RECEBIDO)
        ->and($r->json('msg'))->toBe('Recebido. Obrigado — isso vai para a fila de melhorias.');

    $linha = DB::table('voz_sinais')->where('id', $r->json('id'))->first();
    expect((int) $linha->business_id)->toBe((int) $this->business->id) // business do corpo ignorado
        ->and((int) $linha->user_id)->toBe((int) $user->id)
        ->and($linha->tela)->toBe('Fisio · Ficha do paciente · Exames e receitas')
        ->and($linha->url_vista)->toBe('/fisio/pacientes/12?aba=documentos')
        ->and($linha->tipo)->toBe('problema')
        ->and((int) $linha->severidade)->toBe(3)
        ->and($linha->status)->toBe('pending')
        ->and($linha->canal)->toBe('sistema');

    // Clicar duas vezes não vira duas linhas (dedup por business + texto).
    reclamarEnviar($this)->assertOk();
    expect(DB::table('voz_sinais')->where('business_id', $this->business->id)->count())->toBe(1);

    // Sugestão sem severidade nem tela também vale.
    $s = reclamarEnviar($this, ['tipo' => 'sugestao', 'texto' => 'Poderia ter atalho para repetir a venda.', 'severidade' => null, 'tela' => null])->assertCreated();
    $sug = DB::table('voz_sinais')->where('id', $s->json('id'))->first();
    expect($sug->tipo)->toBe('sugestao')->and($sug->severidade)->toBeNull()->and($sug->tela)->toBeNull();
});

test('UC-SHELL-07 o relato de uma empresa não aparece para outra', function () {
    reclamarEntrar($this, ['vozdocliente.reportar']);
    reclamarEnviar($this, ['texto' => 'relato da empresa de teste'])->assertCreated();

    $outro = $this->seededSupportClientTenant();
    reclamarEntrar($this, ['vozdocliente.triar'], $outro);

    expect(Sinal::query()->where('texto', 'relato da empresa de teste')->exists())->toBeFalse();

    $lista = $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'VozDoCliente/Caixa',
        'X-Inertia-Partial-Data' => 'sinais',
    ])->get('/voz-do-cliente')->assertOk();
    expect($lista->getContent())->not->toContain('relato da empresa de teste');
});

test('UC-SHELL-08 sem login não grava, sem permissão 403, tipo inválido e texto curto 422', function () {
    $this->post('/voz-do-cliente/sinal', ['texto' => 'sem login aqui'])->assertStatus(302);

    reclamarEntrar($this, ['vozdocliente.triar']);
    reclamarEnviar($this)->assertForbidden();

    reclamarEntrar($this, ['vozdocliente.reportar']);
    reclamarEnviar($this, ['tipo' => 'xingamento'])->assertUnprocessable()->assertJsonValidationErrors('tipo');
    reclamarEnviar($this, ['texto' => 'oi'])->assertUnprocessable()->assertJsonValidationErrors('texto');
    reclamarEnviar($this, ['tela' => str_repeat('x', 121)])->assertUnprocessable()->assertJsonValidationErrors('tela');

    expect(DB::table('voz_sinais')->where('business_id', $this->business->id)->count())->toBe(0);
});

test('UC-VOZ-14 a caixa mostra a tela e o tipo que o botão mandou', function () {
    reclamarEntrar($this, ['vozdocliente.reportar', 'vozdocliente.triar']);
    reclamarEnviar($this, ['tipo' => 'elogio', 'texto' => 'A agenda nova ficou ótima.', 'severidade' => null])->assertCreated();

    $item = $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'VozDoCliente/Caixa',
        'X-Inertia-Partial-Data' => 'sinais',
    ])->get('/voz-do-cliente')->assertOk()->json('props.sinais.data.0');

    expect($item['tela'])->toBe('Fisio · Ficha do paciente · Exames e receitas')
        ->and($item['tipo'])->toBe('elogio')
        ->and($item['onde'])->toBe('/fisio/pacientes/12?aba=documentos');
});
