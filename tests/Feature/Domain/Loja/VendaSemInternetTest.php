<?php

declare(strict_types=1);
// Cobre UC-VLOJ-368 a UC-VLOJ-371 e UC-VLOJ-813 (vender sem internet e enviar depois, sem duplicar).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/** CONTA À MÃO: 5 peças de 80,00. A venda de 2 (160,00) chega três vezes: uma venda, saldo 3. */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    config(['sells.offline.enabled' => false]); // só a chave da empresa liga
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
    DB::table('business')->whereIn('id', [$this->biz, $this->vizinha])->update(['common_settings' => null]);
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'venda_sem_internet', true);
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    $this->vendedora = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'direct_sell.access'], $empresa);
    CaixaDaLoja::entrar($this, $this->vendedora);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P'], 80.0, [$this->loja => 5.0]);
    $this->corpo = fn (float $qtd, float $desconto, array $mais) => $mais + ['location_id' => $this->loja, 'contact_id' => $this->cliente, 'transaction_date' => now()->format('d/m/Y H:i'), 'status' => 'final',
        'products' => [CaixaDaLoja::linha($this->peca, 0, $qtd, 80, $desconto)], 'discount_type' => 'percentage', 'discount_amount' => 0, 'tax_rate_id' => null, 'is_direct_sale' => 1, 'is_save_and_print' => 0,
        'payment' => [['method' => 'cash', 'amount' => $qtd * (80 - $desconto), 'paid_on' => '', 'account_id' => null, 'note' => '']], 'final_total' => $qtd * (80 - $desconto)];
    $this->vendas = fn () => DB::table('transactions')->where('contact_id', $this->cliente)->where('type', 'sell')->count();
    $this->saldo = fn () => EstoqueFixture::currentStock($this->peca, 0, $this->loja);
});

it('UC-VLOJ-368 · a empresa liga pela chave dela: o caixa sabe se há internet e recebe o token; desligada, 404 e a venda de sempre', function () {
    expect((string) $this->getJson('/loja/venda-sem-internet')->assertOk()->json('token'))->not->toBe('');
    $tela = $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => file_exists(public_path('build-inertia/manifest.json')) ? md5_file(public_path('build-inertia/manifest.json')) : '1']);
    expect($tela->get('/sells/create')->json('props.vendaSemInternet'))->toBeTrue();
    // As peças que o caixa guarda vêm da busca de sempre, sem termo.
    expect(array_column((array) json_decode((string) $this->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/products/list?location_id='.$this->loja)->getContent(), true), 'variation_id'))
        ->toContain($this->peca->variations[0]['variation_id']);

    $this->regras->definir($this->biz, 'venda_sem_internet', false);
    $this->getJson('/loja/venda-sem-internet')->assertNotFound();
    $this->post('/pos', ($this->corpo)(1, 0, ['envio_uuid' => (string) Str::uuid()]))->assertRedirect();
    expect(DB::table('vendas_offline_recebidas')->where('business_id', $this->biz)->count())->toBe(0)->and(($this->vendas)())->toBe(1);
});

it('UC-VLOJ-369 · a rede caiu depois de gravar: a fila reenvia a mesma venda e nada se repete', function () {
    $uuid = (string) Str::uuid();
    // Com internet: caminho normal, só com a chave anotada. A resposta se perdeu no caminho.
    $this->post('/pos', ($this->corpo)(2, 0, ['envio_uuid' => $uuid]))->assertRedirect();
    expect(($this->vendas)())->toBe(1)->and(($this->saldo)())->toBe(3.0);
    foreach ([1, 2] as $vez) {
        $r = $this->postJson('/pos', ($this->corpo)(2, 0, ['offline_uuid' => $uuid, 'offline_vendida_em' => now()->toIso8601String()]))->assertOk()->json();
        expect([$r['success'], $r['duplicada']])->toBe([1, true]);
    }
    expect(($this->vendas)())->toBe(1)->and(($this->saldo)())->toBe(3.0)
        ->and((float) DB::table('transactions')->where('contact_id', $this->cliente)->where('type', 'sell')->sum('final_total'))->toBe(160.0);
});

it('UC-VLOJ-370 · com internet o limite de desconto continua valendo; a venda sem internet entra e fica marcada para a gerente', function () {
    $this->regras->definir($this->biz, 'desconto_do_item_no_limite', true);
    DB::table('users')->where('id', $this->vendedora->id)->update(['max_sales_discount_percent' => 10]);
    CaixaDaLoja::entrar($this, $this->vendedora->fresh());
    $this->post('/pos', ($this->corpo)(1, 40, ['envio_uuid' => (string) Str::uuid()]));
    expect(($this->vendas)())->toBe(0);
    $id = (int) $this->postJson('/pos', ($this->corpo)(1, 40, ['offline_uuid' => (string) Str::uuid(), 'offline_vendida_em' => now()->toIso8601String()]))->assertOk()->json('transaction_id');
    expect((string) DB::table('transactions')->where('id', $id)->value('staff_note'))->toContain('Vendida sem internet.')->toContain('Desconto acima do seu limite de 10%');
    // Dentro do limite não marca nada.
    $id = (int) $this->postJson('/pos', ($this->corpo)(1, 0, ['offline_uuid' => (string) Str::uuid(), 'offline_vendida_em' => now()->toIso8601String()]))->json('transaction_id');
    expect((string) DB::table('transactions')->where('id', $id)->value('staff_note'))->toBe('');
});

it('UC-VLOJ-371 · [T0] a chave de uma empresa não liga a outra nem acha a venda dela', function () {
    $uuid = (string) Str::uuid();
    $this->post('/pos', ($this->corpo)(1, 0, ['envio_uuid' => $uuid]))->assertRedirect();
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $this->seededSupportClientTenant()));
    $this->getJson('/loja/venda-sem-internet')->assertNotFound();
    expect(App\Services\Sells\VendaOffline::jaRecebida($this->vizinha, $uuid))->toBeNull()->and(App\Services\Sells\VendaOffline::jaRecebida($this->biz, $uuid))->toBeInt();
});

it('UC-VLOJ-549 · empresa que só tem a venda sem internet do servidor segue como antes: sem tela nova e sem anotação', function () {
    $this->regras->definir($this->biz, 'venda_sem_internet', false);
    $this->regras->definir($this->biz, 'desconto_do_item_no_limite', true);
    config(['sells.offline.enabled' => true, 'sells.offline.business_ids' => []]);
    DB::table('users')->where('id', $this->vendedora->id)->update(['max_sales_discount_percent' => 10]);
    CaixaDaLoja::entrar($this, $this->vendedora->fresh());
    $tela = $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => file_exists(public_path('build-inertia/manifest.json')) ? md5_file(public_path('build-inertia/manifest.json')) : '1']);
    expect($tela->get('/sells/create')->json('props.vendaSemInternet'))->toBeFalse();
    $this->flushHeaders();

    // A venda da fila entra como sempre entrou, com o desconto que foi dado, e sem nada escrito nela.
    $id = (int) $this->postJson('/pos', ($this->corpo)(1, 40, ['offline_uuid' => (string) Str::uuid(), 'offline_vendida_em' => now()->toIso8601String()]))->assertOk()->json('transaction_id');
    expect($id)->toBeGreaterThan(0)->and((string) DB::table('transactions')->where('id', $id)->value('staff_note'))->toBe('');
    // A chave do envio com internet é da tela nova: não fica anotada.
    $this->post('/pos', ($this->corpo)(1, 0, ['envio_uuid' => (string) Str::uuid()]))->assertRedirect();
    expect(($this->vendas)())->toBe(2)->and(DB::table('vendas_offline_recebidas')->where('business_id', $this->biz)->count())->toBe(1);
});

it('UC-VLOJ-813 · a tela recebe a lista do que guardar para abrir sem internet: tudo o que ela carrega, e nada pela metade', function () {
    $m = tempnam(sys_get_temp_dir(), 'manifesto');
    $partes = ['resources/css/inertia.css' => ['file' => 'assets/i.css'], 'resources/js/app.tsx' => ['file' => 'assets/app.js', 'imports' => ['_comum'], 'assets' => ['assets/l.woff', 'assets/l.woff2'], 'dynamicImports' => ['outra']],
        'resources/js/Pages/Sells/Create.tsx' => ['file' => 'assets/venda.js', 'imports' => ['_comum', '_botao'], 'css' => ['assets/venda.css']],
        '_comum' => ['file' => 'assets/comum.js', 'imports' => ['resources/js/app.tsx']], '_botao' => ['file' => 'assets/botao.js'], 'outra' => ['file' => 'assets/outra.js']];
    file_put_contents($m, json_encode($partes));
    $lista = app(App\Services\Loja\ArquivosDaTela::class)->daVenda($m);
    sort($lista);
    expect($lista)->toBe(array_map(fn ($a) => '/build-inertia/assets/'.$a, ['app.js', 'botao.js', 'comum.js', 'i.css', 'l.woff2', 'venda.css', 'venda.js']));
    unset($partes['resources/js/Pages/Sells/Create.tsx']);
    file_put_contents($m, json_encode($partes));
    expect(app(App\Services\Loja\ArquivosDaTela::class)->daVenda($m))->toBe([])->and(app(App\Services\Loja\ArquivosDaTela::class)->daVenda('/nao/existe'))->toBe([]);
    unlink($m);

    // A conferência de sempre continua leve: a lista só vem quando a tela pede. Desligada, 404 nas duas.
    expect($this->getJson('/loja/venda-sem-internet')->assertOk()->json())->not->toHaveKey('arquivos')
        ->and($this->getJson('/loja/venda-sem-internet?arquivos=1')->assertOk()->json('arquivos'))->toBeArray();
    $this->regras->definir($this->biz, 'venda_sem_internet', false);
    $this->getJson('/loja/venda-sem-internet?arquivos=1')->assertNotFound();
});

it('UC-VLOJ-813 · a cópia guardada não leva CPF, custo nem ficha de cliente; quem não vende mais é avisado e não abre a tela', function () {
    // Dados inventados. O cliente padrão com a ficha cheia é o pior caso: a página de sempre recebe a linha inteira dele.
    $ficha = ['tax_number' => 'doc-ficticio-813', 'cpf_cnpj' => 'doc-ficticio-813', 'mobile' => '(00) 90000-1234', 'email' => 'ficha-vloj@example.test', 'address_line_1' => 'Rua Inventada VLOJ 77', 'credit_limit' => 4321.98];
    $ficha = array_intersect_key($ficha, array_flip(Illuminate\Support\Facades\Schema::getColumnListing('contacts')));
    DB::table('contacts')->where('id', $this->cliente)->update(['name' => 'Cliente Comum VLOJ']);
    DB::table('contacts')->where('business_id', $this->biz)->update(['is_default' => 0]);
    CaixaDaLoja::cliente($this->biz);
    $padrao = (int) DB::table('contacts')->where('business_id', $this->biz)->max('id');
    DB::table('contacts')->where('id', $padrao)->update(['mobile' => '(00) 95555-0001'] + $ficha + ['name' => 'Consumidor VLOJ', 'is_default' => 1]);
    DB::table('variations')->where('id', $this->peca->variations[0]['variation_id'])->update(['default_purchase_price' => 37.77, 'dpp_inc_tax' => 37.77]);
    $abrir = fn (array $cabecalho) => (string) $this->flushHeaders()->withHeaders($cabecalho)->get('/sells/create')->assertOk()->getContent();

    expect($abrir([]))->toContain('doc-ficticio-813'); // a página de sempre traz: é o que a cópia não pode guardar
    $copia = $abrir(['X-Copia-Da-Tela' => '1']);
    expect($copia)->toContain('Consumidor VLOJ')->not->toContain('Cliente Comum VLOJ')->not->toContain('37.77')->not->toContain('95555-0001');
    foreach ($ficha as $campo => $valor) {
        expect(str_contains($copia, str_replace('/', '\\/', (string) $valor)))->toBeFalse("a cópia leva {$campo}");
    }
    // As peças guardadas são as da busca do caixa: preço de venda e saldo, nunca o custo.
    $pecas = (string) $this->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/products/list?location_id='.$this->loja)->assertOk()->getContent();
    expect($pecas)->toContain($this->peca->sku ?? 'ESTFIXV')->not->toContain('37.77')->not->toContain('purchase_price')->not->toContain('dpp');

    expect($this->flushHeaders()->getJson('/loja/venda-sem-internet')->json('vende'))->toBeTrue();
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['sell.view'], $this->seededTenant()));
    expect($this->getJson('/loja/venda-sem-internet')->assertOk()->json('vende'))->toBeFalse();
    $this->get('/sells/create')->assertForbidden();
});

it('UC-VLOJ-813 · venda com internet na tela que abriu da cópia de ontem entra com a hora do servidor; a data escolhida fica', function () {
    $this->travelTo(now()->setTime(9, 5));
    $ontem = now()->subDay()->setTime(12, 24)->format('d/m/Y H:i');
    $datas = fn () => DB::table('transactions')->where('contact_id', $this->cliente)->where('type', 'sell')->orderBy('id')->pluck('transaction_date')->all();
    $vender = fn (array $mais) => $this->post('/pos', ($this->corpo)(1, 0, $mais + ['transaction_date' => $ontem]))->assertRedirect();
    $vender(['envio_uuid' => (string) Str::uuid(), 'data_automatica' => true]);
    $vender(['envio_uuid' => (string) Str::uuid(), 'data_automatica' => false]);
    $this->regras->definir($this->biz, 'venda_sem_internet', false);
    $vender(['envio_uuid' => (string) Str::uuid(), 'data_automatica' => true]); // sem a regra, a data da tela vale como sempre
    $daTela = now()->subDay()->setTime(12, 24)->format('Y-m-d H:i:00');
    expect($datas())->toBe([now()->format('Y-m-d H:i:s'), $daTela, $daTela]);
});

it('UC-VLOJ-813 · [T0] a conferência diz de quem é a sessão: a fila de uma pessoa não sai na sessão de outra', function () {
    $quem = fn () => $this->getJson('/loja/venda-sem-internet')->assertOk()->json();
    expect($quem())->toMatchArray(['empresa' => $this->biz, 'pessoa' => (int) $this->vendedora->id]);
    $outra = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'direct_sell.access'], $this->seededTenant());
    CaixaDaLoja::entrar($this, $outra);
    expect($quem())->toMatchArray(['empresa' => $this->biz, 'pessoa' => (int) $outra->id]);
});

it('UC-VLOJ-813 · na primeira página de uma sessão nova a tela já sabe a empresa: sem isso nada fica guardado e a fila iria para "empresa 0"', function () {
    // "Lembrar de mim" ou endereço salvo: a pessoa entra direto na venda, com a sessão ainda vazia.
    $this->flushSession();
    $this->actingAs($this->vendedora);
    $versao = file_exists(public_path('build-inertia/manifest.json')) ? md5_file(public_path('build-inertia/manifest.json')) : '1';
    $pagina = $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => $versao])->get('/sells/create')->assertOk();
    expect($pagina->json('props.business.id'))->toBe($this->biz)
        ->and($pagina->json('props.business.name'))->toBe(DB::table('business')->where('id', $this->biz)->value('name'))
        ->and($pagina->json('props.auth.user.id'))->toBe((int) $this->vendedora->id);
});
