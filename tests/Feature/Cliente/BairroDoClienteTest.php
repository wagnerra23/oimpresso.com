<?php

declare(strict_types=1);

// Contrato: Create.casos.md (UC-CCRE-06), Edit.casos.md (UC-CEDI-09) e Index.casos.md (UC-CIDX-57).

use App\Support\BR\EnderecoDoContato;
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

it('UC-CEDI-09 · a edição mostra o bairro gravado e salva o que a pessoa escreve', function () {
    $id = ($this->cliente)(['neighborhood' => 'Vila Nova']);
    expect($this->get("/contacts/{$id}/edit")->json('props.contact.neighborhood'))->toBe('Vila Nova');
    $this->put("/contacts/{$id}", ($this->dados)(['neighborhood' => 'Oficinas']))->assertSessionHasNoErrors();
    expect(($this->ler)($id)->neighborhood)->toBe('Oficinas');
});

it('UC-CEDI-09 · o bairro da coluna antiga aparece; salvar sem mexer não o copia, e apagar apaga de verdade', function () {
    $id = ($this->cliente)(['bairro' => 'Humaita']);
    expect($this->get("/contacts/{$id}/edit")->json('props.contact.neighborhood'))->toBe('Humaita');

    $this->put("/contacts/{$id}", ($this->dados)(['neighborhood' => 'Humaita']))->assertSessionHasNoErrors();
    expect(($this->ler)($id))->toMatchObject(['bairro' => 'Humaita', 'neighborhood' => null]);

    $this->put("/contacts/{$id}", ($this->dados)(['neighborhood' => '']))->assertSessionHasNoErrors();
    expect($this->get("/contacts/{$id}/edit")->json('props.contact.neighborhood'))->toBeNull();
});

it('UC-CEDI-09 · o endereço que veio do Delphi aparece na edição e na gaveta, e salvar sem mexer não o copia', function () {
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

/** O que a nota leva e o que a edição mostra: têm de dizer o mesmo. */
function enderecoQueVale(object $t, int $id): array
{
    $c = DB::table('contacts')->find($id);
    $nota = ['rua' => EnderecoDoContato::rua($c), 'numero' => EnderecoDoContato::numero($c), 'bairro' => EnderecoDoContato::bairro($c), 'cep' => EnderecoDoContato::cep($c)];
    $tela = $t->get("/contacts/{$id}/edit")->json('props.contact');
    expect(['rua' => (string) $tela['address_line_1'], 'numero' => (string) $tela['numero'], 'bairro' => (string) $tela['neighborhood'], 'cep' => preg_replace('/\D/', '', (string) $tela['zip_code'])])->toBe($nota);

    return $nota;
}
const DA_CARGA = ['rua' => 'Rua Velha', 'numero' => '77', 'bairro' => 'Oficinas', 'cep' => '88701-000', 'city' => 'Tubarao', 'state' => 'SC'];
const VALE_A_CARGA = ['rua' => 'Rua Velha', 'numero' => '77', 'bairro' => 'Oficinas', 'cep' => '88701000'];
dataset('formatos', [
    'só a carga' => [[]],
    'os dois, com a mesma rua' => [['address_line_1' => 'RUA VELHA', 'neighborhood' => 'Oficinas', 'zip_code' => '88701000']],
]);

it('UC-CEDI-09 · salvar sem mexer, na ficha ou em Editar cliente, não grava nada do endereço', function (array $hoje) {
    $id = ($this->cliente)($hoje + DA_CARGA);
    $so = fn () => array_intersect_key((array) ($this->ler)($id), array_flip(['address_line_1', 'neighborhood', 'zip_code', 'rua', 'numero', 'bairro', 'cep']));
    $antes = $so();
    $t = $this->get("/contacts/{$id}/edit")->json('props.contact');
    $this->put("/contacts/{$id}", ($this->dados)(['address_line_1' => $t['address_line_1'], 'neighborhood' => $t['neighborhood'], 'zip_code' => $t['zip_code']]))->assertSessionHasNoErrors()->assertSessionHas('status', __('contact.updated_success'));
    foreach (['address_line_1' => $t['address_line_1'], 'numero' => '77', 'neighborhood' => 'Oficinas', 'zip_code' => '88701-000'] as $campo => $v) {
        $this->patchJson("/cliente/{$id}/endereco", [$campo => $v])->assertOk();
    }
    expect($so())->toBe($antes);
})->with('formatos');

it('UC-CEDI-09 · o campo apagado na ficha não volta da carga, e os outros ficam', function (array $hoje, string $campo, string $some) {
    $id = ($this->cliente)($hoje + DA_CARGA);
    $antes = enderecoQueVale($this, $id);
    $r = $this->patchJson("/cliente/{$id}/endereco", [$campo => ''])->assertOk();
    expect($r->json("contact.{$campo}"))->toBeNull();
    // O número é da rua: apagada a rua, ele sai junto.
    expect(enderecoQueVale($this, $id))->toBe(array_replace($antes, [$some => ''], $some === 'rua' ? ['numero' => ''] : []));
})->with('formatos')->with([['address_line_1', 'rua'], ['numero', 'numero'], ['neighborhood', 'bairro'], ['zip_code', 'cep']]);

it('UC-CEDI-09 · o campo apagado em Editar cliente não volta da carga, e os outros ficam', function (array $hoje, string $campo, string $some) {
    $id = ($this->cliente)($hoje + DA_CARGA);
    $antes = enderecoQueVale($this, $id);
    $t = $this->get("/contacts/{$id}/edit")->json('props.contact');
    $this->put("/contacts/{$id}", ($this->dados)([$campo => ''] + ['address_line_1' => $t['address_line_1'], 'neighborhood' => $t['neighborhood'], 'zip_code' => $t['zip_code']]))->assertSessionHasNoErrors();
    expect(enderecoQueVale($this, $id))->toBe(array_replace($antes, [$some => ''], $some === 'rua' ? ['numero' => ''] : []));
})->with('formatos')->with([['address_line_1', 'rua'], ['neighborhood', 'bairro'], ['zip_code', 'cep']]);

it('UC-CEDI-09 · trocado um campo, vale o novo, e apagado depois o antigo não volta', function (string $campo, string $novo, string $chave, string $vale) {
    $id = ($this->cliente)(DA_CARGA);
    $this->patchJson("/cliente/{$id}/endereco", [$campo => $novo])->assertOk();
    expect(enderecoQueVale($this, $id))->toBe(array_replace(VALE_A_CARGA, [$chave => $vale]));
    $this->patchJson("/cliente/{$id}/endereco", [$campo => null])->assertOk();
    expect(enderecoQueVale($this, $id))->toBe(array_replace(VALE_A_CARGA, [$chave => '']));
})->with([['numero', '78', 'numero', '78'], ['neighborhood', 'Humaita', 'bairro', 'Humaita'], ['zip_code', '88702-000', 'cep', '88702000']]);

it('UC-CEDI-09 · trocada a rua, o número, o bairro e o CEP da rua antiga saem da tela e da nota, nas duas telas', function () {
    $so = ['rua' => 'Av. Nova, 500', 'numero' => '', 'bairro' => '', 'cep' => ''];

    $ficha = ($this->cliente)(DA_CARGA);
    $r = $this->patchJson("/cliente/{$ficha}/endereco", ['address_line_1' => 'Av. Nova, 500'])->assertOk();
    expect($r->json('contact'))->toMatchArray(['address_line_1' => 'Av. Nova, 500', 'numero' => null, 'neighborhood' => null, 'zip_code' => null])
        ->and(enderecoQueVale($this, $ficha))->toBe($so);
    // O que a pessoa escreve para a rua nova vale, mesmo igual ao antigo.
    foreach (['numero' => '77', 'neighborhood' => 'Oficinas', 'zip_code' => '88801-000'] as $campo => $v) {
        $this->patchJson("/cliente/{$ficha}/endereco", [$campo => $v])->assertOk();
    }
    expect(enderecoQueVale($this, $ficha))->toBe(['rua' => 'Av. Nova, 500', 'numero' => '77', 'bairro' => 'Oficinas', 'cep' => '88801000']);

    $edicao = ($this->cliente)(DA_CARGA);
    $this->put("/contacts/{$edicao}", ($this->dados)(['address_line_1' => 'Av. Nova, 500', 'neighborhood' => 'Oficinas', 'zip_code' => '88701-000', 'city' => 'Criciuma']))->assertSessionHasNoErrors()
        ->assertSessionHas('status', __('contact.updated_success').' Confira o endereço na ficha: o bairro, o CEP e o número ficaram em branco.');
    expect(enderecoQueVale($this, $edicao))->toBe($so);
});

it('UC-CEDI-09 · a consulta do CNPJ ou do CEP grava o endereço que trouxe, e cliente sem a carga não perde nada ao trocar a rua', function () {
    $id = ($this->cliente)(DA_CARGA);
    $this->patchJson("/cliente/{$id}/endereco", ['address_line_1' => 'Rua Nova', 'neighborhood' => 'Oficinas', 'zip_code' => '88701-000', 'city' => 'Tubarao'])->assertOk();
    expect(enderecoQueVale($this, $id))->toBe(['rua' => 'Rua Nova', 'numero' => '', 'bairro' => 'Oficinas', 'cep' => '88701000']);

    $comum = ($this->cliente)(['address_line_1' => 'Rua D', 'numero' => '5', 'neighborhood' => 'Vila Nova', 'zip_code' => '88701-000']);
    $this->patchJson("/cliente/{$comum}/endereco", ['address_line_1' => 'Rua E'])->assertOk();
    $this->put("/contacts/{$comum}", ($this->dados)(['address_line_1' => 'Rua F', 'neighborhood' => 'Vila Nova', 'zip_code' => '88701-000']))->assertSessionHas('status', __('contact.updated_success'));
    expect(enderecoQueVale($this, $comum))->toBe(['rua' => 'Rua F', 'numero' => '5', 'bairro' => 'Vila Nova', 'cep' => '88701000']);
});

it('UC-CIDX-57 · o botão da recusa leva à aba Endereço com o campo que falta, e campo desconhecido não passa', function () {
    config(['mwart.cliente_index.enabled' => true]); // como na produção: a ficha é a gaveta
    $id = ($this->cliente)([]);
    $this->get("/contacts/{$id}?tab=endereco&campo=bairro")->assertRedirect("/cliente?contact_id={$id}&tab=endereco&campo=bairro");
    $this->get("/contacts/{$id}?tab=endereco&campo=outro")->assertRedirect("/cliente?contact_id={$id}&tab=endereco");
    $this->get("/contacts/{$id}")->assertRedirect("/cliente?contact_id={$id}&tab=identificacao");
});
