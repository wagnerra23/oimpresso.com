<?php

declare(strict_types=1);

// Contrato: Create.casos.md (UC-CCRE-06), Edit.casos.md (UC-CEDI-08) e Index.casos.md (UC-CIDX-57).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

/** O bairro, que a NF-e exige, no cadastro e na edição em página inteira. Cliente fictício, na empresa de teste. */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: o cadastro vem do schema real.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $mod = Mockery::mock(ModuleUtil::class)->makePartial();
    $mod->shouldReceive('isSubscribed')->andReturn(true);
    $this->instance(ModuleUtil::class, $mod);
    $this->actingAs($this->usuarioComPermissoes(['customer.create', 'customer.update', 'customer.view']));
    session(['user.business_id' => $this->biz, 'business.id' => $this->biz, 'user.id' => auth()->id()]);
    $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())]);

    $this->dados = fn (array $x = []): array => $x + ['type' => 'customer', 'contact_type_radio' => 'person', 'first_name' => 'Cliente do Bairro', 'mobile' => '48999990000',
        'address_line_1' => 'Rua D, 5', 'neighborhood' => '', 'city' => 'Tubarao', 'state' => 'SC', 'opening_balance' => '0', 'credit_limit' => ''];
    $this->cliente = fn (array $x): int => (int) DB::table('contacts')->insertGetId($x + ['business_id' => $this->biz, 'created_by' => auth()->id(), 'type' => 'customer', 'name' => 'Cliente do Bairro',
        'mobile' => '48999990000', 'created_at' => now(), 'updated_at' => now()]);
    $this->ler = fn (int $id): object => DB::table('contacts')->find($id);
});

it('UC-CCRE-06 · o cadastro novo grava o bairro, e sem ele também salva', function () {
    $this->post('/contacts', ($this->dados)(['first_name' => 'Com Bairro', 'neighborhood' => 'Vila Nova']))->assertSessionHasNoErrors();
    $this->post('/contacts', ($this->dados)(['first_name' => 'Sem Bairro']))->assertSessionHasNoErrors();
    $bairro = fn (string $nome) => DB::table('contacts')->where('business_id', $this->biz)->where('name', $nome)->first(['neighborhood', 'address_line_1']);
    expect($bairro('Com Bairro'))->toMatchObject(['neighborhood' => 'Vila Nova', 'address_line_1' => 'Rua D, 5'])
        ->and($bairro('Sem Bairro'))->not->toBeNull()->and($bairro('Sem Bairro')->neighborhood)->toBeNull();
    $this->post('/contacts', ($this->dados)(['neighborhood' => str_repeat('a', 121)]))->assertSessionHasErrors('neighborhood');
});

it('UC-CEDI-08 · a edição mostra o bairro gravado e salva o que a pessoa escreve', function () {
    $id = ($this->cliente)(['neighborhood' => 'Vila Nova']);
    expect($this->get("/contacts/{$id}/edit")->json('props.contact.neighborhood'))->toBe('Vila Nova');
    $this->put("/contacts/{$id}", ($this->dados)(['neighborhood' => 'Oficinas']))->assertSessionHasNoErrors();
    expect(($this->ler)($id)->neighborhood)->toBe('Oficinas');
});

it('UC-CEDI-08 · o bairro da coluna antiga aparece; salvar sem mexer não o copia, e apagar apaga de verdade', function () {
    $id = ($this->cliente)(['bairro' => 'Humaita']);
    expect($this->get("/contacts/{$id}/edit")->json('props.contact.neighborhood'))->toBe('Humaita');

    $this->put("/contacts/{$id}", ($this->dados)(['neighborhood' => 'Humaita']))->assertSessionHasNoErrors();
    expect(($this->ler)($id))->toMatchObject(['bairro' => 'Humaita', 'neighborhood' => null]);

    $this->put("/contacts/{$id}", ($this->dados)(['neighborhood' => '']))->assertSessionHasNoErrors();
    expect($this->get("/contacts/{$id}/edit")->json('props.contact.neighborhood'))->toBeNull();
});

it('UC-CEDI-08 · o endereço que veio do Delphi aparece na edição e na gaveta, e salvar sem mexer não o copia', function () {
    $id = ($this->cliente)(['rua' => 'Rua do Cadastro Antigo', 'numero' => '77', 'bairro' => 'Oficinas', 'cep' => '88701-000', 'city' => 'Tubarao', 'state' => 'SC']);
    $tela = $this->get("/contacts/{$id}/edit")->json('props.contact');
    expect($tela)->toMatchArray(['address_line_1' => 'Rua do Cadastro Antigo', 'numero' => '77', 'neighborhood' => 'Oficinas', 'zip_code' => '88701-000']);
    $gaveta = (new ReflectionMethod(\App\Http\Controllers\ContactController::class, 'contatoDoLink'))->invoke(app(\App\Http\Controllers\ContactController::class), $this->biz, $id);
    expect($gaveta)->toMatchArray(['address_line_1' => 'Rua do Cadastro Antigo', 'numero' => '77', 'neighborhood' => 'Oficinas', 'zip_code' => '88701-000']);

    $this->put("/contacts/{$id}", ($this->dados)(['address_line_1' => $tela['address_line_1'], 'neighborhood' => $tela['neighborhood'], 'zip_code' => $tela['zip_code']]))->assertSessionHasNoErrors();
    expect(($this->ler)($id))->toMatchObject(['rua' => 'Rua do Cadastro Antigo', 'bairro' => 'Oficinas', 'cep' => '88701-000', 'address_line_1' => null, 'neighborhood' => null, 'zip_code' => null]);

    $this->put("/contacts/{$id}", ($this->dados)(['address_line_1' => 'Rua Nova', 'neighborhood' => 'Oficinas', 'zip_code' => '88701-000']))->assertSessionHasNoErrors();
    expect($this->get("/contacts/{$id}/edit")->json('props.contact.address_line_1'))->toBe('Rua Nova');
});

it('UC-CIDX-57 · o botão da recusa leva à aba Endereço com o campo que falta, e campo desconhecido não passa', function () {
    config(['mwart.cliente_index.enabled' => true]); // como na produção: a ficha é a gaveta
    $id = ($this->cliente)([]);
    $this->get("/contacts/{$id}?tab=endereco&campo=bairro")->assertRedirect("/cliente?contact_id={$id}&tab=endereco&campo=bairro");
    $this->get("/contacts/{$id}?tab=endereco&campo=outro")->assertRedirect("/cliente?contact_id={$id}&tab=endereco");
    $this->get("/contacts/{$id}")->assertRedirect("/cliente?contact_id={$id}&tab=identificacao");
});
