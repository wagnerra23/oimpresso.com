<?php

declare(strict_types=1);
// Cobre UC-VLOJ-805 e UC-VLOJ-806 (x42 e x43: "Novo cliente" gravava um "Sem nome", e os tamanhos sumiam em pessoa jurídica).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;

uses(DatabaseTransactions::class);

beforeEach(function () {
    CaixaDaLoja::semRede();
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->viz = (int) $this->seededSupportClientTenant()->id;
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['customer.view', 'customer.create', 'customer.update'], $this->empresa));
    $this->quantos = fn (): array => array_map(fn (int $b) => DB::table('contacts')->where('business_id', $b)->count(), [$this->biz, $this->viz]);
});

it('UC-VLOJ-805 · o cadastro nasce com o nome, só nesta empresa; nome em branco ou comprido demais não cria ninguém', function () {
    [$aqui, $la] = ($this->quantos)();
    foreach (['', '   ', str_repeat('a', 256)] as $nome) {
        $this->postJson('/cliente/draft', ['type' => 'customer', 'nome' => $nome])->assertStatus(422)->assertJsonValidationErrors('nome');
    }
    expect(($this->quantos)())->toBe([$aqui, $la]);

    $id = (int) $this->postJson('/cliente/draft', ['type' => 'customer', 'papel' => 'customer', 'nome' => ' Marina Teste '])->assertStatus(201)->json('id');
    $c = DB::table('contacts')->where('id', $id)->first();
    expect([$c->name, (int) $c->business_id, (int) $c->is_customer, $c->type])->toBe(['Marina Teste', $this->biz, 1, 'customer'])
        ->and(($this->quantos)())->toBe([$aqui + 1, $la]);
    // O que a gaveta grava em seguida, no id que voltou.
    $this->patchJson("/cliente/{$id}/identificacao", ['tipo' => 'PF'])->assertOk();
    $this->patchJson("/cliente/{$id}/identificacao", ['tamanho_blusa' => 'M'])->assertOk();
    expect(DB::table('contacts')->where('id', $id)->first(['tipo', 'tamanho_blusa']))->toEqual((object) ['tipo' => 'PF', 'tamanho_blusa' => 'M']);

    // Sem permissão de criar, nada nasce.
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['customer.view'], $this->empresa));
    $this->postJson('/cliente/draft', ['type' => 'customer', 'nome' => 'Outra Teste'])->assertForbidden();
    expect(($this->quantos)())->toBe([$aqui + 1, $la]);
});

it('UC-VLOJ-806 · a lista de clientes diz à ficha que a loja usa tamanhos só com a regra ligada nesta empresa', function () {
    $usa = fn (): bool => $this->get('/cliente?type=customer')->assertOk()->viewData('page')['props']['tamanhosDaCliente'];
    $regras = app(RegrasDaLoja::class);
    foreach ([$this->biz, $this->viz] as $b) {
        DB::table('business')->where('id', $b)->update(['common_settings' => null]);
    }
    expect($usa())->toBeFalse();
    $regras->definir($this->viz, 'tamanho_da_cliente', true);
    expect($usa())->toBeFalse();
    foreach (['tamanho_da_cliente', 'campanhas_da_loja'] as $regra) {
        $regras->definir($this->biz, $regra, true);
        expect($usa())->toBeTrue();
        $regras->definir($this->biz, $regra, null);
    }
    expect($usa())->toBeFalse();
});
