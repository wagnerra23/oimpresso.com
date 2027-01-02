<?php

declare(strict_types=1);

// @covers-us US-USER-004

use App\Contact;
use App\Services\Acesso\CamposSensiveis;
use App\Services\Acesso\RegrasDaEmpresa;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(DatabaseTransactions::class);

/** UC-SEGU-38 — a empresa esconde documento, limite de crédito e salário de uma função. */
const CE_CPF = '529.982.247-25'; // pii-allowlist (documento fictício)

beforeEach(function () {
    if (! Schema::hasTable('acesso_regras') || ! Schema::hasColumn('contacts', 'cpf_cnpj')) {
        $this->markTestSkipped('Schema MySQL com as tabelas de acesso ausente — rode com DB_CONNECTION=mysql.');
    }
    Cache::flush();
    $this->seededTenant();
    $this->seededSupportClientTenant();
    $this->withoutVite();
    $permissoes = ['customer.view', 'customer.create', 'customer.update', 'supplier.view', 'supplier.update', 'access_all_locations', 'user.view', 'user.update'];
    foreach ($permissoes as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $papel = fn (string $nome) => Role::create(['name' => $nome.uniqid().'#98', 'business_id' => 98, 'guard_name' => 'web'])->syncPermissions($permissoes);
    $this->balcao = $papel('Balcao');
    $this->financeiro = $papel('Financeiro');
    $this->pessoa = User::factory()->create(['business_id' => 98, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user', 'username' => 'ce'.uniqid()]);
    $this->pessoa->assignRole($this->balcao);
    $this->cliente = Contact::create(['business_id' => 98, 'type' => 'customer', 'name' => 'Cliente Ficticio', 'mobile' => '48900000000', 'contact_id' => 'CE'.uniqid(), 'created_by' => $this->pessoa->id]);
    DB::table('contacts')->where('id', $this->cliente->id)->update(['cpf_cnpj' => '52998224725', 'tax_number' => CE_CPF, 'credit_limit' => 1500.5]);
    $this->esconde = fn (array $x) => app(RegrasDaEmpresa::class)->salvar(98, ['campos_escondidos' => $x]);
    $this->entra = function (?User $u = null) {
        $u ??= $this->pessoa;

        return $this->actingAs($u->fresh())->withSession(['user' => ['id' => $u->id, 'business_id' => 98], 'business' => DB::table('business')->where('id', 98)->first() ? (array) DB::table('business')->where('id', 98)->first() : [], 'currency' => ['symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ',', 'code' => 'BRL'], 'financial_year' => ['start' => '2026-01-01', 'end' => '2026-12-31']]);
    };
    $this->gravado = fn () => (array) DB::table('contacts')->where('id', $this->cliente->id)->first(['cpf_cnpj', 'tax_number', 'credit_limit', 'name']);
});

it('UC-SEGU-38 · a tela de editar não leva o documento nem o limite, na primeira abertura e na troca de tela', function () {
    $url = "/contacts/{$this->cliente->id}/edit";
    $antes = ($this->entra)()->get($url)->assertOk()->getContent();
    expect($antes)->toContain('52998224725');

    ($this->esconde)(['documento' => [$this->balcao->id], 'limite' => [$this->balcao->id]]);
    $html = ($this->entra)()->get($url)->assertOk()->getContent();
    expect($html)->not->toContain('52998224725')->not->toContain(CE_CPF)->not->toContain('1500.5')
        ->and($html)->toContain('Cliente Ficticio')->toContain('campos_escondidos');

    ($this->esconde)(['documento' => [], 'limite' => []]);
    expect(($this->entra)()->get($url)->getContent())->toContain('52998224725');
});

it('UC-SEGU-38 · quem não vê não troca: salvar o cadastro mantém documento e limite; campo vazio aceita', function () {
    ($this->esconde)(['documento' => [$this->balcao->id], 'limite' => [$this->balcao->id]]);
    ($this->entra)()->putJson("/contacts/{$this->cliente->id}", ['type' => 'customer', 'name' => 'Nome Novo', 'first_name' => 'Nome Novo', 'mobile' => '48900000000', 'cpf_cnpj' => '', 'tax_number' => CamposSensiveis::MARCA, 'credit_limit' => CamposSensiveis::MARCA]);
    expect(($this->gravado)())->toMatchArray(['cpf_cnpj' => '52998224725', 'tax_number' => CE_CPF, 'credit_limit' => '1500.5000']);
    expect(($this->gravado)()['name'])->toBe('Nome Novo');

    ($this->entra)()->patchJson("/cliente/{$this->cliente->id}/comercial", ['credit_limit' => 9]);
    expect(($this->gravado)()['credit_limit'])->toBe('1500.5000');
    DB::table('contacts')->where('id', $this->cliente->id)->update(['credit_limit' => null]);
    ($this->entra)()->patchJson("/cliente/{$this->cliente->id}/comercial", ['credit_limit' => 9])->assertOk();
    expect(($this->gravado)()['credit_limit'])->toBe('9.0000');
});

it('UC-SEGU-38 · o marcador nunca é gravado num cadastro que não dá para conferir', function () {
    ($this->esconde)(['documento' => [$this->balcao->id]]);
    ($this->entra)()->postJson('/contacts', ['type' => 'customer', 'name' => 'Outro', 'mobile' => '48900000001', 'cpf_cnpj' => CamposSensiveis::MARCA])->assertStatus(422);
    expect(DB::table('contacts')->where('business_id', 98)->where('cpf_cnpj', CamposSensiveis::MARCA)->exists())->toBeFalse();
});

it('UC-SEGU-38 · administrador e quem tem outra função que vê o campo veem; salário só some para a função marcada', function () {
    ($this->esconde)(['documento' => [$this->balcao->id], 'salario' => [$this->balcao->id, $this->financeiro->id]]);
    $campos = app(CamposSensiveis::class);
    expect($campos->de($this->pessoa->fresh(), 98))->toBe(['documento', 'salario']);
    $this->pessoa->assignRole($this->financeiro);
    expect($campos->de($this->pessoa->fresh(), 98))->toBe(['salario']);
    $admin = User::factory()->create(['business_id' => 98, 'username' => 'cea'.uniqid(), 'user_type' => 'user']);
    $admin->assignRole(Role::firstOrCreate(['name' => 'Admin#98', 'guard_name' => 'web'], ['business_id' => 98]));
    expect($campos->de($admin->fresh(), 98))->toBe([]);
});

it('UC-SEGU-38 · consulta e planilha saem sem o campo; o documento da empresa, o número da nota e o impresso ficam', function () {
    ($this->esconde)(['documento' => [$this->balcao->id], 'limite' => [$this->balcao->id]]);
    DB::table('business')->where('id', 98)->update(['tax_number_1' => '11.222.333/0001-81']); // pii-allowlist (documento fictício)
    Route::middleware('web')->group(function () {
        Route::get('_ce/json', fn () => response()->json(['rows' => [['cliente_documento' => '52998224725', 'documento' => '000123', 'total' => 10.0, 'vazio' => (object) [], 'lista' => [],
            'limite_credito' => 80.5, 'obs' => 'CPF '.CE_CPF, 'cnpj_titular' => '11222333000181', 'tem_cpf' => true]]], 200, [], JSON_PRESERVE_ZERO_FRACTION));
        Route::get('_ce/planilha', fn () => response()->streamDownload(function () {
            echo "\xEF\xBB\xBFNome;CPF/CNPJ;Limite de crédito;Total\nAna;52998224725;80,50;\"1.000,00\"\n";
        }, 'clientes.csv', ['Content-Type' => 'text/csv']));
        Route::get('_ce/print/recibo', fn () => response('<p>'.CE_CPF.'</p>'));
    });
    $r = ($this->entra)()->get('/_ce/json')->assertOk();
    $linha = $r->json('rows.0');
    expect($linha['cliente_documento'])->toBe(CamposSensiveis::MARCA)->and($linha['documento'])->toBe('000123')->and($linha['limite_credito'])->toBeNull()
        ->and($linha['obs'])->toBe('CPF '.CamposSensiveis::MARCA)->and($linha['cnpj_titular'])->toBe('11222333000181')->and($linha['tem_cpf'])->toBeTrue()
        ->and($r->getContent())->toContain('"total":10.0')->toContain('"vazio":{}')->toContain('"lista":[]');
    $csv = ($this->entra)()->get('/_ce/planilha')->streamedContent();
    expect($csv)->not->toContain('52998224725')->not->toContain('80,50')->toContain('Ana')->toContain('1.000,00')->toStartWith("\xEF\xBB\xBF");
    expect(($this->entra)()->get('/_ce/print/recibo')->getContent())->toContain(CE_CPF);
});

it('UC-SEGU-38 · vale para toda rota da API da empresa e do aplicativo', function () {
    $sem = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => preg_match('#^(connector/api|api/app)/#', $r->uri()) === 1 && in_array('auth:api', $r->gatherMiddleware(), true)
        && ! in_array(App\Http\Middleware\EscondeCampos::class, $r->gatherMiddleware(), true))->map->uri()->values()->all();
    expect($sem)->toBe([]);
});

it('UC-SEGU-38 · o histórico do cliente diz que o limite mudou sem dizer de quanto para quanto', function () {
    $nota = fn () => activity('crm.contact')->performedOn(Contact::find($this->cliente->id))->event('updated')->withProperties(['old' => ['credit_limit' => '777.0000'], 'attributes' => ['credit_limit' => '888.0000']])->log('updated');
    $nota();
    DB::table('activity_log')->where('subject_id', $this->cliente->id)->update(['business_id' => 98]);
    expect(($this->entra)()->getJson("/cliente/{$this->cliente->id}/auditoria")->assertOk()->getContent())->toContain('888');
    ($this->esconde)(['limite' => [$this->balcao->id]]);
    $r = ($this->entra)()->getJson("/cliente/{$this->cliente->id}/auditoria")->assertOk()->getContent();
    expect($r)->not->toContain('888')->not->toContain('777')->toContain('credit_limit');
});

it('UC-SEGU-38 · a consulta de clientes da venda segue a regra: não traz o documento nem acha por ele, com ou sem pontos', function (string $gravado) {
    Permission::findOrCreate('sell.create', 'web');
    $this->balcao->givePermissionTo('sell.create');
    DB::table('contacts')->where('id', $this->cliente->id)->update(['cpf_cnpj' => $gravado, 'city' => 'Cidade Ficticia']);
    $busca = fn (string $q) => collect(json_decode(($this->entra)()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->getJson('/contacts/customers?'.http_build_query(['q' => $q, 'documento' => 1]))->assertOk()->getContent(), true));
    $achou = fn (string $q) => $busca($q)->firstWhere('id', $this->cliente->id);
    expect($achou('Cliente Ficticio')['cpf_cnpj'])->toBe($gravado)->and($achou('529982'))->not->toBeNull();

    ($this->esconde)(['documento' => [$this->balcao->id]]);
    expect($achou('Cliente Ficticio'))->not->toBeNull()->not->toHaveKey('cpf_cnpj')
        ->and($achou('529982'))->toBeNull()->and($achou(CE_CPF))->toBeNull()
        ->and($achou('Cidade Ficticia'))->not->toBeNull();
})->with(['só dígitos' => ['52998224725'], 'com pontos' => [CE_CPF]]);

it('UC-SEGU-38 · só o administrador muda a regra, e só com função da própria empresa', function () {
    $admin = User::factory()->create(['business_id' => 98, 'username' => 'ceb'.uniqid(), 'user_type' => 'user', 'status' => 'active', 'allow_login' => 1]);
    $admin->assignRole(Role::firstOrCreate(['name' => 'Admin#98', 'guard_name' => 'web'], ['business_id' => 98]));
    $deFora = Role::create(['name' => 'Fora'.uniqid().'#99', 'business_id' => 99, 'guard_name' => 'web']);
    ($this->entra)($admin)->putJson('/seguranca/regras', ['campos_escondidos' => ['documento' => [$deFora->id]]])->assertStatus(422);
    ($this->entra)($admin)->putJson('/seguranca/regras', ['campos_escondidos' => ['documento' => [$this->balcao->id]]])->assertOk();
    expect(app(RegrasDaEmpresa::class)->de(98)['campos_escondidos'])->toBe(['documento' => [$this->balcao->id]]);
    ($this->entra)()->putJson('/seguranca/regras', ['campos_escondidos' => []])->assertForbidden();
});

it('a chave de outro acesso segue no pedido depois da conferência dos campos', function () {
    \Illuminate\Support\Facades\Route::middleware('web')->get('/_campos/chave', fn (\Illuminate\Http\Request $r) => response((string) $r->bearerToken()));

    $this->withHeaders(['Authorization' => 'Bearer chave-da-planilha'])->get('/_campos/chave')->assertOk()->assertSee('chave-da-planilha');
});
