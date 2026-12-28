<?php

declare(strict_types=1);
// Cobre UC-VLOJ-238 (tamanhos que a cliente veste, na ficha).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

uses(DatabaseTransactions::class);

it('UC-VLOJ-238 · a ficha guarda blusa, calça e calçado, um de cada vez, e a lista devolve para a gaveta', function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    $empresa = $this->seededTenant();
    $papel = ['customer.view', 'customer.update', 'supplier.view'];
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes($papel, $empresa));
    $cliente = CaixaDaLoja::cliente((int) $empresa->id);
    DB::table('contacts')->where('id', $cliente)->update(['name' => 'Cliente dos tamanhos '.uniqid(), 'contact_status' => 'active', 'is_customer' => 1]);
    $gravar = fn (array $d) => $this->patchJson("/cliente/{$cliente}/identificacao", $d);

    $gravar(['tamanho_blusa' => 'M'])->assertOk()->assertJsonPath('contact.tamanho_blusa', 'M')->assertJsonPath('contact.tamanho_calca', null);
    $gravar(['tamanho_calca' => '40'])->assertOk();
    $gravar(['tamanho_calcado' => '38/39'])->assertOk();
    $gravar(['tamanho_calca' => '12345678901'])->assertUnprocessable()->assertJsonStructure(['errors' => ['tamanho_calca']]);
    $gravados = fn () => array_values((array) DB::table('contacts')->where('id', $cliente)->first(['tamanho_blusa', 'tamanho_calca', 'tamanho_calcado']));
    expect($gravados())->toBe(['M', '40', '38/39']);
    $gravar(['tamanho_blusa' => ''])->assertOk(); // apagar vale
    expect($gravados())->toBe([null, '40', '38/39']);

    // A gaveta lê a linha da lista.
    $this->get('/cliente?contact_id='.$cliente)->assertOk()->assertInertia(fn ($p) => $p->loadDeferredProps(
        fn ($d) => $d->where('customers', fn ($c) => collect(data_get($c, 'data') ?? data_get($c, 'rows'))->firstWhere('id', $cliente)['tamanho_calcado'] === '38/39')->etc()));

    // Da empresa vizinha: 404, e nada muda.
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes($papel, $this->seededSupportClientTenant()));
    $gravar(['tamanho_calca' => '44'])->assertNotFound();
    expect($gravados())->toBe([null, '40', '38/39']);
});
