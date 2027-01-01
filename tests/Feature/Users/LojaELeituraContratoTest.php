<?php
// @covers-us US-USER-004

declare(strict_types=1);

use App\Services\Acesso\RegrasDaEmpresa;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\TokenPassport;

/**
 * As regras "Cada um só na sua loja" e "Valores só para quem tem a permissão" nas listas, nas somas e na API.
 * Empresa de teste 98 x cliente fictício 99 (ADR 0358). Cada caso confere antes que, desligada, nada muda.
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('users', 'is_cmmsn_agnt') || ! Schema::hasTable('acesso_regras')) {
        $this->markTestSkipped('Schema MySQL com as tabelas de acesso ausente — rode com DB_CONNECTION=mysql.');
    }
    Cache::flush();
    $this->seededTenant();
    $this->seededSupportClientTenant();
    DB::table('business')->where('id', 98)->update(['is_active' => 1]);
    $this->regras = app(RegrasDaEmpresa::class);
    $this->withoutVite();
    [$this->minha, $this->outra] = [lelLoja(), lelLoja()];
});

function lelLoja(): int
{
    $esquema = DB::table('invoice_schemes')->insertGetId(['business_id' => 98, 'name' => 'Esq '.uniqid(), 'scheme_type' => 'blank']);
    $modelo = DB::table('invoice_layouts')->insertGetId(['business_id' => 98, 'name' => 'Lay '.uniqid()]);
    $id = (int) DB::table('business_locations')->insertGetId(['business_id' => 98, 'name' => 'Loja '.uniqid(), 'country' => 'Brasil', 'state' => 'SC', 'city' => 'Tubarão',
        'zip_code' => '88700000', 'invoice_scheme_id' => $esquema, 'invoice_layout_id' => $modelo, 'is_active' => 1]);
    Permission::findOrCreate('location.'.$id, 'web');

    return $id;
}

/** @param  array<int, string>  $permissoes */
function lelPessoa(array $permissoes, ?int $loja = null): User
{
    $u = User::factory()->create(['business_id' => 98, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user', 'first_name' => 'Pessoa', 'last_name' => 'De Teste',
        'email' => 'lel'.uniqid().'@exemplo.test', 'username' => 'lel'.uniqid(), 'password' => Hash::make('Senha-atual-1')]);
    foreach ($permissoes as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $u->assignRole(Role::create(['name' => 'Lel'.uniqid().'#98', 'business_id' => 98, 'guard_name' => 'web'])->syncPermissions($permissoes));
    $u->givePermissionTo(Permission::findOrCreate($loja === null ? 'access_all_locations' : 'location.'.$loja, 'web'));

    return User::findOrFail($u->id);
}

function lelContato(User $dono, string $tipo = 'customer', string $nome = ''): int
{
    return (int) DB::table('contacts')->insertGetId(['business_id' => 98, 'type' => $tipo, 'name' => $nome ?: 'Contato '.uniqid(), 'mobile' => '48900000000', 'contact_id' => 'L'.uniqid(),
        'created_by' => $dono->id, 'contact_status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
}

function lelLancamento(int $loja, int $contato, User $quem, string $tipo = 'sell', float $valor = 100): int
{
    $id = (int) DB::table('transactions')->insertGetId(['business_id' => 98, 'location_id' => $loja, 'type' => $tipo, 'status' => $tipo === 'purchase' ? 'ordered' : 'final', 'payment_status' => 'partial',
        'contact_id' => $contato, 'invoice_no' => 'L'.uniqid(), 'transaction_date' => now(), 'final_total' => $valor, 'total_before_tax' => $valor, 'is_direct_sale' => 1,
        'commission_agent' => $quem->id, 'created_by' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('transaction_payments')->insert(['transaction_id' => $id, 'business_id' => 98, 'amount' => 10, 'method' => 'cash', 'paid_on' => now(), 'created_by' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);

    return $id;
}

function lelEntrar($teste, User $u): void
{
    app()->forgetScopedInstances();
    $teste->actingAs($u);
    session(['user.business_id' => 98, 'user.id' => $u->id, 'user' => ['id' => $u->id, 'business_id' => 98], 'business.id' => 98]);
}

it('UC-SEGU-34 as listas e as somas mostram só a loja da pessoa', function () {
    $quem = lelPessoa(['sell.view', 'direct_sell.view', 'customer.view', 'sell.payments', 'purchase.payments', 'sales_representative.view'], $this->minha);
    $cliente = lelContato($quem);
    $aqui = lelLancamento($this->minha, $cliente, $quem);
    $la = lelLancamento($this->outra, $cliente, $quem, valor: 900);

    $ler = function () use ($quem, $cliente, $aqui, $la): array {
        lelEntrar($this, $quem);
        $lista = $this->getJson('/sells-list-json?per_page=100')->assertOk()->getContent();
        $ficha = collect($this->getJson("/cliente/{$cliente}/sales-json")->assertOk()->json('data'))->pluck('id');
        $kpi = app(\App\Services\Sells\SellsCockpitAggregator::class);
        $soma = $this->get('/reports/sales-representative-total-sell?created_by='.$quem->id, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('total_sell_exc_tax');
        $props = $this->get('/payments/v2', ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())]);

        return [
            'lista' => str_contains($lista, '"id":'.$la.','), 'a minha' => str_contains($lista, '"id":'.$aqui.','),
            'ficha' => $ficha->contains($la), 'historico' => $this->getJson("/sells/{$la}/audit")->getStatusCode(),
            'pagamentos' => str_contains((string) $props->getContent(), '"transaction_id":'.$la), 'meu pagamento' => str_contains((string) $props->getContent(), '"transaction_id":'.$aqui),
            'vendedor' => (float) $soma, 'hoje' => $kpi->buildCoworkAggregates(98)['faturadoHojeTotal'],
        ];
    };

    $antes = $ler();
    expect($antes)->toMatchArray(['lista' => true, 'a minha' => true, 'ficha' => true, 'historico' => 200, 'pagamentos' => true, 'meu pagamento' => true, 'vendedor' => 1000.0]);

    $this->regras->salvar(98, ['conferir_loja' => true]);
    $depois = $ler();
    expect($depois)->toMatchArray(['lista' => false, 'a minha' => true, 'ficha' => false, 'historico' => 403, 'pagamentos' => false, 'meu pagamento' => true, 'vendedor' => 100.0, 'hoje' => 100.0]);

    // Quem alcança todas as lojas continua vendo tudo.
    lelEntrar($this, lelPessoa(['sell.view', 'direct_sell.view']));
    expect($this->getJson('/sells-list-json?per_page=100')->getContent())->toContain('"id":'.$la.',');
});

it('UC-SEGU-34 o lançamento que vem no corpo do pedido também é conferido', function () {
    $quem = lelPessoa(['purchase.update', 'purchase.update_status', 'purchase.view'], $this->minha);
    $fornecedor = lelContato($quem, 'supplier');
    [$aqui, $la] = [lelLancamento($this->minha, $fornecedor, $quem, 'purchase'), lelLancamento($this->outra, $fornecedor, $quem, 'purchase')];
    $this->regras->salvar(98, ['conferir_loja' => true]);
    lelEntrar($this, $quem);

    foreach ([$la, $la.'x', ' '.$la] as $numero) {
        $this->postJson('/purchases/update-status', ['purchase_id' => $numero, 'status' => 'pending'])->assertForbidden();
    }
    expect(DB::table('transactions')->where('id', $la)->value('status'))->toBe('ordered');
    expect($this->postJson('/purchases/update-status', ['purchase_id' => $aqui, 'status' => 'pending'])->getStatusCode())->not->toBe(403);
});

it('UC-SEGU-34 na API a venda, a despesa, o caixa e o lucro seguem a loja da pessoa', function () {
    $quem = lelPessoa(['sell.view', 'direct_sell.view', 'all_expense.access', 'view_cash_register', 'profit_loss_report.view', 'access_shipping'], $this->minha);
    $cliente = lelContato($quem);
    [$aqui, $la] = [lelLancamento($this->minha, $cliente, $quem), lelLancamento($this->outra, $cliente, $quem)];
    [$despesa, $despesaLa] = [lelLancamento($this->minha, $cliente, $quem, 'expense'), lelLancamento($this->outra, $cliente, $quem, 'expense')];
    $caixa = fn (int $loja) => (int) DB::table('cash_registers')->insertGetId(['business_id' => 98, 'location_id' => $loja, 'user_id' => $quem->id, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
    [$meuCaixa, $outroCaixa] = [$caixa($this->minha), $caixa($this->outra)];
    $token = TokenPassport::emitir($quem);
    $pedir = fn (string $onde, string $metodo = 'GET', array $campos = []) => TokenPassport::json($this, $token, $metodo, '/connector/api/'.$onde, $campos);

    // Venda e despesa abertas pela API já são só da loja da pessoa com a regra desligada (UC-CONN-48); o caixa depende da regra.
    $pedir('sell/'.$la)->assertOk()->assertJsonCount(0, 'data');
    $pedir("sell/{$aqui},{$la}")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $aqui);
    $pedir('expense/'.$despesaLa)->assertOk()->assertJsonCount(0, 'data');
    $pedir('cash-register/'.$outroCaixa)->assertOk()->assertJsonCount(1, 'data');

    $this->regras->salvar(98, ['conferir_loja' => true]);
    $pedir('sell/'.$la)->assertForbidden();
    $pedir("sell/{$aqui},{$la}")->assertForbidden();
    $pedir('sell/'.$aqui)->assertOk()->assertJsonPath('data.0.id', $aqui);
    $pedir('update-shipping-status', 'POST', ['id' => $la, 'shipping_status' => 'delivered'])->assertForbidden();
    $pedir('expense/'.$despesaLa)->assertForbidden();
    $pedir('expense/'.$despesa)->assertOk()->assertJsonCount(1, 'data');
    $pedir('cash-register/'.$outroCaixa)->assertOk()->assertJsonCount(0, 'data');
    $pedir('cash-register/'.$meuCaixa)->assertOk()->assertJsonCount(1, 'data');
    $pedir('profit-loss-report?location_id='.$this->outra)->assertForbidden();
    $soma = fn () => (float) $pedir('profit-loss-report?start_date='.now()->toDateString().'&end_date='.now()->toDateString())->assertOk()->json('data.total_sell');
    expect($soma())->toBe(100.0);
});

it('UC-SEGU-35 só se libera a outra pessoa a loja que também se tem', function () {
    $autor = lelPessoa(['user.create', 'user.update', 'user.view'], $this->minha);
    $colega = lelPessoa(['user.view'], $this->minha);
    $salvar = function (array $lojas) use ($autor, $colega) {
        lelEntrar($this, $autor);

        return $this->putJson('/users/'.$colega->id, ['first_name' => 'Pessoa', 'email' => $colega->email, 'is_active' => 'active', 'allow_login' => 1, 'username' => $colega->username,
            'role' => $colega->roles->first()->id, 'location_permissions' => $lojas]);
    };
    $minha = 'location.'.$this->minha;
    $outra = 'location.'.$this->outra;

    $this->regras->salvar(98, ['conferir_loja' => true]);
    expect($salvar([$minha, $outra])->json('msg'))->toContain('também acessa');
    expect(User::findOrFail($colega->id)->can($outra))->toBeFalse();
    expect($salvar([(string) $this->outra])->json('msg'))->toContain('também acessa');
    expect((string) $salvar([$minha])->json('msg'))->not->toContain('também acessa');

    // A loja que o colega já tinha pode voltar igual no formulário.
    $colega->givePermissionTo($outra);
    expect((string) $salvar([$minha, $outra])->json('msg'))->not->toContain('também acessa');

    // Na API, o cadastro novo segue a mesma regra.
    $token = TokenPassport::emitir($autor);
    TokenPassport::json($this, $token, 'POST', '/connector/api/user-registration', ['first_name' => 'Nova', 'user_type' => 'user', 'allow_login' => 1, 'username' => 'nova'.uniqid(),
        'password' => 'Senha-nova-9', 'email' => 'nova'.uniqid().'@exemplo.test', 'role' => $colega->roles->first()->id, 'location_permissions' => [$this->outra]])->assertStatus(400);
});

it('UC-CONN-44 clientes, fornecedores e leads pela API pedem a mesma permissão da tela', function () {
    $dono = lelPessoa(['customer.view']);
    $semNada = lelPessoa(['sell.view']);
    $soOsDele = lelPessoa(['customer.view_own']);
    [$alheio, $dele, $fornecedor] = [lelContato($dono), lelContato($soOsDele), lelContato($soOsDele, 'supplier')];
    $passado = lelContato($dono);
    DB::table('user_contact_access')->insert(['user_id' => $soOsDele->id, 'contact_id' => $passado]);
    $ids = fn ($r) => collect($r->json('data'))->pluck('id')->map(fn ($i) => (int) $i)->all();
    $pedir = fn (User $u, string $onde) => TokenPassport::json($this, TokenPassport::emitir($u), 'GET', '/connector/api/'.$onde);

    $pedir($semNada, 'contactapi/'.$alheio)->assertOk();
    $pedir($semNada, 'new_contactapi?per_page=5')->assertOk();

    $this->regras->salvar(98, ['conferir_leituras' => true]);
    $pedir($semNada, 'contactapi/'.$alheio)->assertForbidden();
    $pedir($semNada, 'new_contactapi?per_page=5')->assertForbidden();
    $pedir($semNada, 'crm/leads')->assertForbidden();
    expect($ids($pedir($dono, "contactapi/{$alheio},{$dele}")->assertOk()))->toEqualCanonicalizing([$alheio, $dele]);

    foreach (["contactapi/{$alheio},{$dele},{$fornecedor},{$passado}", "new_contactapi?per_page=-1&contact_ids={$alheio},{$dele},{$fornecedor},{$passado}"] as $onde) {
        expect($ids($pedir($soOsDele, $onde)->assertOk()))->toEqualCanonicalizing([$dele, $passado]);
    }
});

it('UC-CONN-45 preço de custo pela API só para quem vê custo nas telas', function () {
    $sem = lelPessoa(['product.view']);
    $com = lelPessoa(['product.view', 'view_purchase_price']);
    $semProduto = lelPessoa(['sell.view']);
    $unidade = DB::table('units')->insertGetId(['business_id' => 98, 'actual_name' => 'Peça', 'short_name' => 'Pç', 'allow_decimal' => 0, 'created_by' => $com->id]);
    $produto = (int) DB::table('products')->insertGetId(['name' => 'Produto '.uniqid(), 'business_id' => 98, 'type' => 'single', 'unit_id' => $unidade, 'tax_type' => 'exclusive', 'sku' => 'L'.uniqid(), 'created_by' => $com->id, 'created_at' => now(), 'updated_at' => now()]);
    $grupo = DB::table('product_variations')->insertGetId(['name' => 'DUMMY', 'product_id' => $produto, 'is_dummy' => 1]);
    DB::table('variations')->insert(['name' => 'DUMMY', 'product_id' => $produto, 'sub_sku' => 'L'.uniqid(), 'product_variation_id' => $grupo, 'default_purchase_price' => 37.77, 'dpp_inc_tax' => 37.77, 'profit_percent' => 10, 'default_sell_price' => 55.55, 'sell_price_inc_tax' => 55.55]);
    $pedir = fn (User $u, string $onde) => TokenPassport::json($this, TokenPassport::emitir($u), 'GET', '/connector/api/'.$onde);
    $onde = ['product/'.$produto, 'new_product?product_ids='.$produto];

    foreach ($onde as $o) {
        expect($pedir($sem, $o)->assertOk()->getContent())->toContain('37.77');
    }
    $pedir($semProduto, 'new_product?product_ids='.$produto)->assertOk();

    $this->regras->salvar(98, ['conferir_leituras' => true]);
    foreach ($onde as $o) {
        expect($pedir($sem, $o)->assertOk()->getContent())->toContain('55.55')->not->toContain('37.77')->toContain('"default_purchase_price":null')
            ->and($pedir($com, $o)->assertOk()->getContent())->toContain('37.77');
        $pedir($semProduto, $o)->assertForbidden();
    }
});

it('UC-SPASSO-05 exigir o código encerra o acesso do aplicativo tirado só com a senha', function () {
    $papel = Role::firstOrCreate(['name' => 'Admin#98', 'guard_name' => 'web'], ['business_id' => 98]);
    $admin = lelPessoa([]);
    $admin->assignRole($papel);
    [$semCodigo, $comCodigo, $deFora] = [lelPessoa(['sell.view']), lelPessoa(['sell.view']), User::factory()->create(['business_id' => 99])];
    $aplicativo = TokenPassport::criarClient(null, ['personal_access_client' => 0, 'password_client' => 1]);
    $integracao = TokenPassport::criarClient(null);
    $acesso = function (User $u, int $client) {
        DB::table('oauth_access_tokens')->insert(['id' => $id = bin2hex(random_bytes(20)), 'user_id' => $u->id, 'client_id' => $client, 'revoked' => 0, 'created_at' => now()->subHour(), 'updated_at' => now(), 'expires_at' => now()->addDay()]);

        return $id;
    };
    $sai = [$acesso($semCodigo, $aplicativo)];
    $fica = [$acesso($semCodigo, $integracao), $acesso($deFora, $aplicativo)];
    // Quem já usava o código: o acesso tirado depois de ligar passou por ele.
    DB::table('acesso_contas')->insert(['user_id' => $comCodigo->id, 'business_id' => 98, 'fator_segredo' => 'x', 'fator_ligado_em' => now()->subDay(), 'updated_at' => now()]);
    $fica[] = $acesso($comCodigo, $aplicativo);

    lelEntrar($this, User::findOrFail($admin->id));
    $this->putJson('/seguranca/regras', ['senha_minimo' => 10])->assertOk();
    expect(DB::table('oauth_access_tokens')->whereIn('id', [...$sai, ...$fica])->where('revoked', 1)->count())->toBe(0);

    expect($this->putJson('/seguranca/regras', ['segundo_fator' => 'todos'])->assertOk()->json('msg'))->toContain('1 acesso do aplicativo foi encerrado');
    expect(DB::table('oauth_access_tokens')->whereIn('id', $sai)->where('revoked', 1)->count())->toBe(1)
        ->and(DB::table('oauth_access_tokens')->whereIn('id', $fica)->where('revoked', 1)->count())->toBe(0);
});

it('UC-SPASSO-06 arquivo enviado segue a mesma conferência das telas', function () {
    $quem = lelPessoa(['sell.view']);
    $nome = 'lel'.uniqid().'.pdf';
    $caminho = public_path('uploads/media/'.$nome);
    is_dir(dirname($caminho)) || mkdir(dirname($caminho), 0755, true);
    file_put_contents($caminho, "%PDF-1.4\nteste");
    try {
        DB::table('media')->insert(['business_id' => 98, 'file_name' => $nome, 'uploaded_by' => $quem->id, 'model_type' => \App\Transaction::class, 'model_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        lelEntrar($this, $quem);
        $this->get('/uploads/media/'.$nome)->assertOk();

        $this->regras->salvar(98, ['segundo_fator' => 'todos']);
        $this->get('/uploads/media/'.$nome)->assertRedirect(route('acesso.passo.ver'));
        $this->withSession(['acesso.confirmado' => $quem->id])->get('/uploads/media/'.$nome)->assertOk();

        DB::table('users')->where('id', $quem->id)->update(['status' => 'inactive']);
        lelEntrar($this, User::findOrFail($quem->id));
        $this->withSession(['acesso.confirmado' => $quem->id])->get('/uploads/media/'.$nome)->assertRedirect();

        // Foto de vitrine continua aberta para quem não entrou.
        DB::table('media')->where('file_name', $nome)->update(['model_type' => \App\Product::class]);
        app('auth')->forgetGuards();
        session()->flush();
        $this->get('/uploads/media/'.$nome)->assertOk();
    } finally {
        @unlink($caminho);
    }
});

it('UC-SEGU-28 trecho marcado como arquivado sem o arquivo aparece na conferência', function () {
    config(['acesso.testemunho_da_auditoria' => sys_get_temp_dir().'/selos-'.uniqid().'.ndjson']);
    $selo = app(\App\Services\Acesso\SeloDaAuditoria::class);
    DB::table('acesso_selos')->delete();
    DB::table('activity_log')->delete();
    $id = (int) DB::table('activity_log')->insertGetId(['log_name' => 'default', 'description' => 'conferir', 'business_id' => 98, 'properties' => '{"a":"ç"}', 'created_at' => now()->subYears(3), 'updated_at' => now()]);
    $selo->selar();
    DB::table('acesso_selos')->update(['created_at' => now()->subYears(3)]);
    DB::table('acesso_selos')->update(['arquivado_em' => now()]);
    DB::table('activity_log')->where('id', $id)->delete();
    expect($selo->conferir())->ok->toBeFalse()->problemas->{0}->achadas->toBe(0);
});

it('UC-SEGU-34 os totais do início e os pagamentos do cliente somam só a loja da pessoa', function () {
    $quem = lelPessoa(['dashboard.data', 'sell.view', 'customer.view'], $this->minha);
    $cliente = lelContato($quem);
    $aqui = lelLancamento($this->minha, $cliente, $quem);
    $la = lelLancamento($this->outra, $cliente, $quem, valor: 900);
    lelLancamento($this->outra, $cliente, $quem, 'purchase', 70);
    DB::table('transaction_payments')->whereIn('transaction_id', [$aqui, $la])->update(['payment_for' => $cliente]);
    DB::table('transaction_payments')->insert(['business_id' => 98, 'amount' => 33, 'method' => 'cash', 'paid_on' => now(), 'payment_for' => $cliente, 'created_by' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);
    $hoje = now()->toDateString();
    $ler = function (int|string $loja = '') use ($quem, $cliente, $hoje): array {
        lelEntrar($this, $quem);
        $t = $this->getJson("/home/get-totals?start={$hoje}&end={$hoje}&user_id={$quem->id}&location_id={$loja}", ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json();
        $p = $this->getJson("/cliente/{$cliente}/payments-json")->assertOk()->json('payments');

        return [(float) $t['total_sell'], (float) $t['invoice_due'], (float) $t['total_purchase'], collect($p)->pluck('amount')->map(fn ($v) => (float) $v)->sort()->values()->all()];
    };

    expect($ler())->toBe([1000.0, 980.0, 70.0, [10.0, 10.0, 33.0]]);
    $this->regras->salvar(98, ['conferir_loja' => true]);
    // 100 vendidos aqui, 10 recebidos. O adiantamento sem loja continua à vista.
    expect($ler())->toBe([100.0, 90.0, 0.0, [10.0, 33.0]])
        ->and(array_slice($ler($this->outra), 0, 3))->toBe([0.0, 0.0, 0.0]);

    lelEntrar($this, $quem);
    $antiga = (string) $this->get("/contacts/payments/{$cliente}", ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent();
    expect($antiga)->not->toContain((string) DB::table('transactions')->where('id', $la)->value('invoice_no'));

    // Quem não tem loja nenhuma não soma nada, em vez de somar tudo.
    $quem->revokePermissionTo('location.'.$this->minha);
    $quem = User::findOrFail($quem->id);
    lelEntrar($this, $quem);
    expect((float) $this->getJson("/home/get-totals?start={$hoje}&end={$hoje}&user_id={$quem->id}", ['X-Requested-With' => 'XMLHttpRequest'])->json('total_sell'))->toBe(0.0);
});

it('UC-SEGU-41 quem não tem tela de venda não lê rascunho, orçamento, papel da venda nem saldo do cliente pelo endereço', function () {
    $suporte = lelPessoa(['customer.view']);
    $dono = lelPessoa(['sell.view']);
    $cliente = lelContato($dono);
    $venda = lelLancamento($this->minha, $cliente, $dono);
    $rascunho = lelLancamento($this->minha, $cliente, $dono, valor: 777);
    DB::table('transactions')->where('id', $rascunho)->update(['status' => 'draft']);
    $abrir = function (User $quem) use ($cliente, $venda, $rascunho): array {
        lelEntrar($this, $quem);

        return collect(['/sells/draft-dt?is_quotation=0', '/sells/draft-dt?is_quotation=1', "/sells/{$venda}/print", "/sells/invoice-url/{$venda}", "/sells/{$rascunho}/orcamento.pdf",
            "/sells/{$venda}/transcript.pdf", "/sells/{$venda}/ordem-de-entrega.pdf", "/sell-return/print/{$venda}", "/download-quotation/{$rascunho}/pdf", "/download-packing-list/{$venda}/pdf", "/get-contact-due/{$cliente}"])
            ->mapWithKeys(fn (string $onde) => [preg_replace('/\d{2,}/', 'N', $onde) => $this->get($onde, ['X-Requested-With' => 'XMLHttpRequest'])->getStatusCode() === 403])->all();
    };

    // Desligada, nada muda: só o PDF que a configuração do servidor não liga segue recusado.
    expect(array_keys(array_filter($abrir($suporte))))->each->toStartWith('/download-');

    $this->regras->salvar(98, ['conferir_leituras' => true]);
    expect(array_filter($abrir($suporte), fn (bool $recusou) => ! $recusou))->toBe([]);

    // Cada lista pede a permissão da sua tela, e quem vende segue imprimindo.
    $deRascunho = $abrir(lelPessoa(['draft.view_own']));
    expect($deRascunho['/sells/draft-dt?is_quotation=0'])->toBeFalse()->and($deRascunho['/sells/draft-dt?is_quotation=1'])->toBeTrue();
    $vende = $abrir(lelPessoa(['sell.create', 'quotation.view_own']));
    expect($vende['/sells/draft-dt?is_quotation=1'])->toBeFalse()->and($vende['/sells/draft-dt?is_quotation=0'])->toBeTrue()
        ->and($vende['/sells/N/print'])->toBeFalse()->and($vende['/sells/invoice-url/N'])->toBeFalse()->and($vende['/get-contact-due/N'])->toBeFalse();
});

it('UC-SEGU-41 a ficha do cliente e a conversa abrem para o atendimento sem saldo, venda nem pagamento', function () {
    $suporte = lelPessoa(['customer.view']);
    $dono = lelPessoa(['sell.view']);
    $cliente = lelContato($dono);
    lelLancamento($this->minha, $cliente, $dono, valor: 7654.32);
    $lista = function (User $quem) use ($cliente): array {
        lelEntrar($this, $quem);
        $topo = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())];
        $props = $this->get("/cliente?contact_id={$cliente}&sort=valor_aberto", $topo + ['X-Inertia-Partial-Component' => 'Cliente/Index', 'X-Inertia-Partial-Data' => 'kpis,contatoDoLink,permissions'])->assertOk()->json('props');

        return ['linha' => array_intersect_key($props['contatoDoLink'], array_flip(['valor_aberto', 'valor_total', 'credito_a_favor', 'saldo_devedor'])),
            'total' => $props['kpis']['valor_total_aberto'], 'ver' => $props['permissions']['ver_valores'], 'nome' => $props['contatoDoLink']['name']];
    };
    $abas = ["/cliente/{$cliente}/sales-json", "/cliente/{$cliente}/payments-json", "/cliente/{$cliente}/rewards-json", "/cliente/{$cliente}/subscriptions-json",
        "/cliente/{$cliente}/mensalidades-json", "/cliente/{$cliente}/ia/score-risco", "/contacts/ledger?contact_id={$cliente}"];
    $painel = fn (): array => (fn () => $this->buildCustomerContextPayload(98, $cliente))->call(app(\Modules\Whatsapp\Http\Controllers\Admin\CaixaUnificadaController::class));

    $antes = $lista($suporte);
    expect((float) $antes['linha']['valor_total'])->toBe(7654.32)->and($antes['ver'])->toBeTrue()->and($painel()['ltv'])->toBe(7654.32);

    $this->regras->salvar(98, ['conferir_leituras' => true]);
    $depois = $lista($suporte);
    expect(array_filter($depois['linha'], fn ($v) => $v !== null))->toBe([])->and($depois['total'])->toBeNull()->and($depois['ver'])->toBeFalse()->and($depois['nome'])->toBe($antes['nome']);
    foreach ($abas as $aba) {
        $this->getJson($aba)->assertForbidden();
    }
    expect($painel())->toBe(['linked' => true, 'sells_count' => 1, 'ltv' => null, 'saldo_aberto' => null]);

    // Quem vende vê a mesma ficha de antes.
    $vende = $lista(lelPessoa(['customer.view', 'sell.view']));
    expect($vende['linha'])->toBe($antes['linha'])->and($vende['ver'])->toBeTrue()->and($painel()['ltv'])->toBe(7654.32);
    $this->getJson($abas[0])->assertOk();
});

it('UC-SEGU-41 no aplicativo e na API o atendimento recebe a ficha do cliente sem os valores', function () {
    $suporte = lelPessoa(['customer.view']);
    $cliente = lelContato($suporte);
    lelLancamento($this->minha, $cliente, $suporte, valor: 7654.32);
    DB::table('contacts')->where('id', $cliente)->update(['balance' => 7654.32]);
    $token = TokenPassport::emitir($suporte);
    $valores = function () use ($token, $cliente): array {
        $api = TokenPassport::json($this, $token, 'GET', "/connector/api/contactapi/{$cliente}")->assertOk()->json('data.0');
        $app = TokenPassport::json($this, $token, 'GET', "/api/app/pessoas/{$cliente}")->assertOk()->json();
        expect((int) $api['id'])->toBe($cliente)->and($app['id'])->toBe($cliente);

        return [(float) $api['total_invoice'], (float) $api['sell_due'], (float) $api['balance'], (float) $app['kpis']['saldo_aberto'], (float) $app['kpis']['ticket_medio'], (float) count($app['pedidos_recentes'])];
    };
    expect($valores())->toBe([7654.32, 7644.32, 7654.32, 7644.32, 7654.32, 1.0]);

    $this->regras->salvar(98, ['conferir_leituras' => true]);
    expect($valores())->toBe([0.0, 0.0, 0.0, 0.0, 0.0, 0.0]);
});
