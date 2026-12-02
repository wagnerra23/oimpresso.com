<?php

// @covers-us US-SELL-066

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Contrato do registro de devolução (`GET /sell-return/add/{venda}` → `SellReturnController@add`,
 * ramo Inertia → `SellReturn/Add`; grava por `POST /sell-return` → `store()`, INTACTO).
 * Thread 03 de venda-menu, PR 2 de 2.
 *
 * UCs: resources/js/Pages/SellReturn/Add.casos.md (UC-SRADD-01..09).
 * Tenants: 98 (canônico, ADR 0358) × 99 (adversário). Nunca biz=4.
 *
 * REGRA MESTRE (valor + estoque) — conta à mão, independente do código:
 *
 *   tenant 98 · produto P · local L · saldo inicial 10
 *   venda A e venda B (gêmeas): 1 linha, 3 un × 1.234,50 · desconto da venda 10% · sem imposto
 *   devolver 2 un de cada venda:
 *     subtotal = 2 × 1.234,50          = 2.469,00
 *     desconto = 10% × 2.469,00        =   246,90
 *     imposto  = 0
 *     total    = 2.469,00 − 246,90     = 2.222,10
 *   estoque P em L: 10 → 12 (devolução de A, payload da Blade) → 14 (devolução de B, payload da Page)
 *   cada devolução: quantity_returned 2 · payment_status due · 0 pagamentos lançados
 *
 * Caminho A da dupla prova = UC-SRADD-05: o MESMO store() recebe o payload que o form Blade
 * monta (expressões de sell_return/add.blade.php, copiadas aqui) e o payload que a Page monta
 * (os textos que o servidor entrega à Page + a quantidade digitada). As duas gravações têm de
 * ser iguais entre si E iguais à conta acima.
 *
 * Não roda local (proibicoes.md: Pest só no CT 100 / CI). Lane: sells-pest.yml (MySQL).
 */
uses(DatabaseTransactions::class);

function sraddVersao(): string
{
    $manifest = public_path('build-inertia/manifest.json');

    return file_exists($manifest) ? md5_file($manifest) : '1';
}

/** Headers que o cliente Inertia manda de verdade (X-Inertia E X-Requested-With). */
function sraddHeaders(array $extra = []): array
{
    return array_merge([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => sraddVersao(),
        'X-Requested-With' => 'XMLHttpRequest',
    ], $extra);
}

function sraddUsuario(int $bizId, array $permissoes): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => 'SRADD Devolucao',
        'username' => 'sradd_' . uniqid(),
        'password' => bcrypt('ci'),
        'business_id' => $bizId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $user = User::findOrFail($id);
    foreach ($permissoes as $p) {
        Permission::findOrCreate($p, 'web');
        $user->givePermissionTo($p);
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

/** Sessão que o SetSessionData montaria em produção para uma empresa pt-BR. */
function sraddSessao(User $user): array
{
    return [
        'user' => ['id' => $user->id, 'business_id' => (int) $user->business_id],
        'business' => [
            'id' => (int) $user->business_id,
            'date_format' => 'd/m/Y',
            'time_format' => 24,
            'currency_precision' => 2,
            'quantity_precision' => 2,
        ],
        'currency' => ['thousand_separator' => '.', 'decimal_separator' => ',', 'symbol' => 'R$', 'code' => 'BRL'],
    ];
}

/** A venda deferida que a Page recebe (partial reload da prop `venda`). */
function sraddVenda(object $test, int $vendaId): array
{
    $res = $test->withHeaders(sraddHeaders([
        'X-Inertia-Partial-Data' => 'venda',
        'X-Inertia-Partial-Component' => 'SellReturn/Add',
    ]))->get("/sell-return/add/{$vendaId}");
    $res->assertStatus(200);
    $page = json_decode($res->getContent(), true);

    expect($page['component'] ?? null)->toBe('SellReturn/Add');
    expect(array_key_exists('venda', $page['props']))->toBeTrue();

    return $page['props']['venda'];
}

/**
 * Payload do form Blade (sell_return/add.blade.php + public/js/sell_return.js, serialize()),
 * com as expressões das diretivas daquela view. Cópia declarada: se a Blade mudar, isto muda.
 */
function sraddPayloadBlade(int $vendaId, int $sellLineId, float $preco, string $quantidadeDigitada): array
{
    $num = fn ($v) => number_format((float) $v, 2, ',', '.'); // @num_format com sessão pt-BR

    return [
        'transaction_id' => $vendaId,
        'invoice_no' => '',
        'transaction_date' => \Carbon::createFromTimestamp(strtotime('now'))->format('d/m/Y H:i'),
        'products' => [[
            'quantity' => $quantidadeDigitada,
            'unit_price_inc_tax' => $num($preco),
            'sell_line_id' => $sellLineId,
        ]],
        'discount_type' => 'percentage',
        'discount_amount' => $num(10),
        'tax_id' => '',
        'tax_amount' => '0',
    ];
}

/** Payload da Page (Add.tsx → salvar()): os textos da prop `venda` + a quantidade digitada. */
function sraddPayloadPage(array $venda, string $quantidadeDigitada): array
{
    $produtos = [];
    foreach ($venda['linhas'] as $l) {
        $produtos[] = [
            'quantity' => $quantidadeDigitada,
            'unit_price_inc_tax' => $l['preco_unitario_txt'],
            'sell_line_id' => $l['sell_line_id'],
        ];
    }

    return [
        'transaction_id' => $venda['id'],
        'invoice_no' => $venda['numero_devolucao_txt'],
        'transaction_date' => $venda['data_devolucao_txt'],
        'products' => $produtos,
        'discount_type' => $venda['desconto_tipo'],
        'discount_amount' => $venda['desconto_valor_txt'],
        'tax_id' => $venda['tax_id'] === null ? '' : (string) $venda['tax_id'],
        'tax_amount' => '0,00',
    ];
}

/** Retrato da devolução gravada para uma venda. */
function sraddRetrato(int $vendaId, int $sellLineId): array
{
    $dev = DB::table('transactions')->where('type', 'sell_return')->where('return_parent_id', $vendaId)->first();

    return [
        'existe' => $dev !== null,
        'final_total' => $dev ? round((float) $dev->final_total, 2) : null,
        'total_before_tax' => $dev ? round((float) $dev->total_before_tax, 2) : null,
        'tax_amount' => $dev ? round((float) $dev->tax_amount, 2) : null,
        'discount_type' => $dev->discount_type ?? null,
        'discount_amount' => $dev ? round((float) $dev->discount_amount, 2) : null,
        'payment_status' => $dev->payment_status ?? null,
        'pagamentos' => $dev ? DB::table('transaction_payments')->where('transaction_id', $dev->id)->count() : null,
        'quantity_returned' => round((float) DB::table('transaction_sell_lines')->where('id', $sellLineId)->value('quantity_returned'), 4),
    ];
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente — roda na lane MySQL / CT 100.');
    }
    foreach (['transactions', 'transaction_sell_lines', 'transaction_payments', 'users'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema UltimatePOS ausente ({$t}) — roda na lane MySQL / CT 100.");
        }
    }

    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBizId = (int) $this->seededSupportClientTenant()->id; // cria o 99 se faltar
    // PRÉ-CONDIÇÃO: os dois papéis são empresas DISTINTAS (senão o [T0] é tautológico).
    expect($this->outroBizId)->not->toBe($this->bizId);

    $this->loc = EstoqueFixture::locationId($this->bizId);
    $this->produto = EstoqueFixture::singleProduct($this->bizId);
    EstoqueFixture::setStock($this->produto, 0, $this->loc, 10.0);

    $gemea = function () {
        $v = EstoqueFixture::saleWithLine($this->produto, 0, $this->loc, 3.0, 1234.50);
        DB::table('transactions')->where('id', $v['transaction_id'])
            ->update(['discount_type' => 'percentage', 'discount_amount' => 10, 'invoice_no' => 'SRADD-' . uniqid()]);

        return $v;
    };
    $this->vendaA = $gemea();
    $this->vendaB = $gemea();

    $this->usuario = sraddUsuario($this->bizId, ['access_sell_return', 'access_all_locations']);
    $this->actingAs($this->usuario)->withSession(sraddSessao($this->usuario));
});

it('UC-SRADD-01 a visita Inertia recebe SellReturn/Add com a venda de origem e as linhas', function () {
    $res = $this->withHeaders(sraddHeaders())->get("/sell-return/add/{$this->vendaA['transaction_id']}");
    $res->assertStatus(200);
    $page = json_decode($res->getContent(), true);

    expect($page['component'] ?? null)->toBe('SellReturn/Add');
    // A venda vem deferida: não está na carga inicial.
    expect(array_key_exists('venda', $page['props']))->toBeFalse();

    $venda = sraddVenda($this, $this->vendaA['transaction_id']);
    expect((int) $venda['id'])->toBe($this->vendaA['transaction_id']);
    expect($venda['numero'])->toStartWith('SRADD-');
    expect($venda['devolucao'])->toBeNull();
    expect(count($venda['linhas']))->toBe(1);
    expect((int) $venda['linhas'][0]['sell_line_id'])->toBe($this->vendaA['sell_line_id']);
});

it('UC-SRADD-02 [T0] venda de outro business: 404 na tela e nada gravado pelo POST', function () {
    $locOutro = EstoqueFixture::locationId($this->outroBizId);
    $produtoOutro = EstoqueFixture::singleProduct($this->outroBizId);
    EstoqueFixture::setStock($produtoOutro, 0, $locOutro, 7.0);
    $vendaOutro = EstoqueFixture::saleWithLine($produtoOutro, 0, $locOutro, 3.0, 50.0);

    // PRÉ-CONDIÇÃO ANTI-VÁCUO: a venda alheia existe, no outro business.
    expect((int) DB::table('transactions')->where('id', $vendaOutro['transaction_id'])->value('business_id'))->toBe($this->outroBizId);

    $this->withHeaders(sraddHeaders())->get("/sell-return/add/{$vendaOutro['transaction_id']}")->assertStatus(404);

    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->post('/sell-return', sraddPayloadBlade($vendaOutro['transaction_id'], $vendaOutro['sell_line_id'], 50.0, '1'))
        ->assertJson(['success' => 0]);

    expect(DB::table('transactions')->where('type', 'sell_return')->where('return_parent_id', $vendaOutro['transaction_id'])->exists())->toBeFalse();
    expect(EstoqueFixture::currentStock($produtoOutro, 0, $locOutro))->toBe(7.0);
});

it('UC-SRADD-03 sem permissão de devolução a tela devolve 403', function () {
    $semPermissao = sraddUsuario($this->bizId, ['access_all_locations']);
    $this->actingAs($semPermissao)->withSession(sraddSessao($semPermissao));

    $this->withHeaders(sraddHeaders())->get("/sell-return/add/{$this->vendaA['transaction_id']}")->assertStatus(403);
});

it('UC-SRADD-04 [E0] o teto da linha é a quantidade vendida e o excesso é recusado', function () {
    $venda = sraddVenda($this, $this->vendaA['transaction_id']);
    expect((float) $venda['linhas'][0]['quantidade_vendida'])->toBe(3.0);
    expect($venda['linhas'][0]['quantidade_vendida_txt'])->toBe('3,00');

    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->post('/sell-return', sraddPayloadPage($venda, '5'))
        ->assertJson(['success' => 0]);

    expect(sraddRetrato($this->vendaA['transaction_id'], $this->vendaA['sell_line_id'])['existe'])->toBeFalse();
    expect(EstoqueFixture::currentStock($this->produto, 0, $this->loc))->toBe(10.0);
});

/*
 * P-039 — a segunda devolução da mesma venda desconta a primeira. Medição antes de consertar.
 *
 * O campo "Devolver" da tela é ACUMULADO: a devolução da venda é uma só (store() faz update
 * dela) e cada linha guarda o total já devolvido. Reabrir traz o que já voltou preenchido; o
 * teto continua sendo a vendida, então o que ainda pode voltar é vendida − já devolvida.
 *
 *   venda A: 3 un × 1.234,50, desconto 10% · estoque 10
 *   1ª devolução, 2 un:  total 2.222,10 · estoque 12
 *   2ª devolução, acumulado 3 (volta mais 1):
 *     subtotal 3 × 1.234,50 = 3.703,50 · desconto 370,35 · total 3.333,15 · estoque 13 (não 15)
 *   3ª tentativa, acumulado 4: recusada · total e estoque não mudam
 * Caminho B: a venda B devolve as 3 de uma vez e tem de gravar o mesmo total e a mesma linha.
 */
it('UC-SRADD-07 [V0][E0] a segunda devolução da mesma venda desconta a primeira', function () {
    $post = fn (array $payload) => $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->post('/sell-return', $payload);
    $estoque = fn () => EstoqueFixture::currentStock($this->produto, 0, $this->loc);
    $a = $this->vendaA['transaction_id'];
    $devolucoesDeA = fn () => DB::table('transactions')->where('type', 'sell_return')->where('return_parent_id', $a)->count();

    expect($estoque())->toBe(10.0);

    $post(sraddPayloadPage(sraddVenda($this, $a), '2'))->assertJson(['success' => 1]);
    expect($estoque())->toBe(12.0);

    // Reabrir: a devolução existe e a linha traz as 2 já devolvidas; o teto segue 3.
    $reaberta = sraddVenda($this, $a);
    expect($reaberta['devolucao'])->not->toBeNull();
    expect($reaberta['linhas'][0]['quantidade_devolvida_txt'])->toBe('2,00');
    expect((float) $reaberta['linhas'][0]['quantidade_vendida'])->toBe(3.0);

    $post(sraddPayloadPage($reaberta, '3'))->assertJson(['success' => 1]);
    expect($estoque())->toBe(13.0);
    expect($devolucoesDeA())->toBe(1);
    $depois = sraddRetrato($a, $this->vendaA['sell_line_id']);
    expect($depois['final_total'])->toBe(3333.15);
    expect($depois['quantity_returned'])->toBe(3.0);

    // Acima da vendida: recusado, nada muda.
    $post(sraddPayloadPage(sraddVenda($this, $a), '4'))->assertJson(['success' => 0]);
    expect($estoque())->toBe(13.0);
    expect(sraddRetrato($a, $this->vendaA['sell_line_id']))->toBe($depois);

    // Caminho B: as 3 de uma vez gravam o mesmo da devolução em duas vezes.
    $post(sraddPayloadPage(sraddVenda($this, $this->vendaB['transaction_id']), '3'))->assertJson(['success' => 1]);
    expect($estoque())->toBe(16.0);
    expect(sraddRetrato($this->vendaB['transaction_id'], $this->vendaB['sell_line_id']))->toBe($depois);
});

it('UC-SRADD-05 [V0][E0] o payload da tela e o da Blade gravam o mesmo valor e o mesmo estoque', function () {
    // ANTES — medido, não assumido.
    expect(EstoqueFixture::currentStock($this->produto, 0, $this->loc))->toBe(10.0);
    expect(sraddRetrato($this->vendaA['transaction_id'], $this->vendaA['sell_line_id'])['existe'])->toBeFalse();
    expect(sraddRetrato($this->vendaB['transaction_id'], $this->vendaB['sell_line_id'])['existe'])->toBeFalse();

    $post = fn (array $payload) => $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->post('/sell-return', $payload);

    // Venda A pelo form Blade.
    $post(sraddPayloadBlade($this->vendaA['transaction_id'], $this->vendaA['sell_line_id'], 1234.50, '2'))
        ->assertJson(['success' => 1]);
    expect(EstoqueFixture::currentStock($this->produto, 0, $this->loc))->toBe(12.0);

    // Venda B pela tela React.
    $vendaB = sraddVenda($this, $this->vendaB['transaction_id']);
    $post(sraddPayloadPage($vendaB, '2'))->assertJson(['success' => 1]);
    expect(EstoqueFixture::currentStock($this->produto, 0, $this->loc))->toBe(14.0);

    $blade = sraddRetrato($this->vendaA['transaction_id'], $this->vendaA['sell_line_id']);
    $page = sraddRetrato($this->vendaB['transaction_id'], $this->vendaB['sell_line_id']);

    $esperado = [
        'existe' => true,
        'final_total' => 2222.10,
        'total_before_tax' => 2469.00,
        'tax_amount' => 0.0,
        'discount_type' => 'percentage',
        'discount_amount' => 10.0,
        'payment_status' => 'due',
        'pagamentos' => 0,
        'quantity_returned' => 2.0,
    ];
    expect($blade)->toBe($esperado);
    expect($page)->toBe($esperado);
});

it('UC-SRADD-06 [V0] a tela recebe os campos como texto no formato da empresa', function () {
    $venda = sraddVenda($this, $this->vendaA['transaction_id']);
    $linha = $venda['linhas'][0];

    expect($linha['preco_unitario_txt'])->toBe('1.234,50');
    expect($linha['quantidade_devolvida_txt'])->toBe('0,00');
    expect($venda['desconto_tipo'])->toBe('percentage');
    expect($venda['desconto_valor_txt'])->toBe('10,00');
    expect($venda['tax_id'])->toBeNull();
    expect(preg_match('#^\d{2}/\d{2}/\d{4} \d{2}:\d{2}$#', $venda['data_devolucao_txt']))->toBe(1);
});

/*
 * P-038 — "Devolver tudo": a tela põe a vendida em cada linha (o campo é acumulado) e o
 * servidor grava a devolução da venda inteira, descontando o que já tinha voltado.
 *
 *   venda C: linha 1 = 3 un × 1.234,50 (produto P) · linha 2 = 2 un × 50,00 (produto Q)
 *            desconto 10% · estoque P 10 · Q 10
 *   antes: 1 un da linha 1 já devolvida → total 1.234,50 − 123,45 = 1.111,05 · P 11
 *   Devolver tudo (3 e 2):
 *     subtotal 3.703,50 + 100,00 = 3.803,50 · desconto 380,35 · total 3.423,15
 *     volta agora = 3.423,15 − 1.111,05 = 2.312,10 = (2 × 1.234,50 + 2 × 50,00) × 0,9
 *     estoque P 11 → 13 · Q 10 → 12 · uma devolução só
 * Caminho B: a venda gêmea D devolve tudo de uma vez pelo payload da Blade — mesmo total e
 * mesma situação; estoque P 13 → 16, Q 12 → 14.
 */
function sraddVendaDuasLinhas(object $t, \Tests\Support\EstoqueProduto $q): array
{
    $v = EstoqueFixture::saleWithLine($t->produto, 0, $t->loc, 3.0, 1234.50);
    $l2 = (int) DB::table('transaction_sell_lines')->insertGetId([
        'transaction_id' => $v['transaction_id'],
        'product_id' => $q->productId,
        'variation_id' => $q->variations[0]['variation_id'],
        'quantity' => 2,
        'quantity_returned' => 0,
        'unit_price' => 50,
        'unit_price_inc_tax' => 50,
        'item_tax' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('transactions')->where('id', $v['transaction_id'])
        ->update(['discount_type' => 'percentage', 'discount_amount' => 10, 'invoice_no' => 'SRADD-' . uniqid()]);

    return ['id' => $v['transaction_id'], 'l1' => $v['sell_line_id'], 'l2' => $l2];
}

/** Payload da Page depois de "Devolver tudo": cada linha com a sua `quantidade_vendida_txt`. */
function sraddPayloadDevolverTudo(array $venda): array
{
    $payload = sraddPayloadPage($venda, '0');
    foreach ($venda['linhas'] as $i => $l) {
        $payload['products'][$i]['quantity'] = $l['quantidade_vendida_txt'];
    }

    return $payload;
}

it('UC-SRADD-08 [V0][E0] devolver tudo devolve a venda inteira descontando o que já voltou', function () {
    $q = EstoqueFixture::singleProduct($this->bizId);
    EstoqueFixture::setStock($q, 0, $this->loc, 10.0);
    $c = sraddVendaDuasLinhas($this, $q);
    $d = sraddVendaDuasLinhas($this, $q);
    $post = fn (array $payload) => $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->post('/sell-return', $payload);
    $estoque = fn ($p) => EstoqueFixture::currentStock($p, 0, $this->loc);
    $devolucao = fn (int $venda) => DB::table('transactions')->where('type', 'sell_return')->where('return_parent_id', $venda);

    // Antes: 1 un da linha 1 já devolvida.
    $primeira = sraddPayloadPage(sraddVenda($this, $c['id']), '0');
    $primeira['products'][0]['quantity'] = '1';
    $post($primeira)->assertJson(['success' => 1]);
    expect(round((float) $devolucao($c['id'])->value('final_total'), 2))->toBe(1111.05);
    expect($estoque($this->produto))->toBe(11.0);

    // A tela reaberta: as quantidades que "Devolver tudo" põe são as vendidas.
    $reaberta = sraddVenda($this, $c['id']);
    expect(array_column($reaberta['linhas'], 'quantidade_vendida_txt'))->toBe(['3,00', '2,00']);
    expect(array_column($reaberta['linhas'], 'quantidade_devolvida_txt'))->toBe(['1,00', '0,00']);

    $post(sraddPayloadDevolverTudo($reaberta))->assertJson(['success' => 1]);
    $totalC = round((float) $devolucao($c['id'])->value('final_total'), 2);
    expect($totalC)->toBe(3423.15);
    expect(round($totalC - 1111.05, 2))->toBe(2312.10);
    expect($devolucao($c['id'])->count())->toBe(1);
    expect($estoque($this->produto))->toBe(13.0);
    expect($estoque($q))->toBe(12.0);
    expect(DB::table('transaction_sell_lines')->whereIn('id', [$c['l1'], $c['l2']])->orderBy('id')->pluck('quantity_returned')->map(fn ($x) => (float) $x)->all())
        ->toBe([3.0, 2.0]);

    // Caminho B: a gêmea D devolve tudo de uma vez pelo payload da Blade.
    $blade = sraddPayloadBlade($d['id'], $d['l1'], 1234.50, '3');
    $blade['products'][] = ['quantity' => '2', 'unit_price_inc_tax' => '50,00', 'sell_line_id' => $d['l2']];
    $post($blade)->assertJson(['success' => 1]);
    expect(round((float) $devolucao($d['id'])->value('final_total'), 2))->toBe($totalC);
    expect($devolucao($d['id'])->value('payment_status'))->toBe($devolucao($c['id'])->value('payment_status'));
    expect($estoque($this->produto))->toBe(16.0);
    expect($estoque($q))->toBe(14.0);
});

/*
 * UC-SRADD-09 — prévia financeira (#10249): antes de salvar, a tela mostra quanto a devolução
 * abate do título a receber da venda e quanto vira crédito do cliente. Conta à mão:
 *
 *   venda E: 3 un × 1.234,50 · desconto 10% → total 3.333,15 · em aberto 3.333,15 (título)
 *   devolver 2 un → total 2.222,10
 *     prévia: abate 2.222,10 · crédito 0,00
 *     depois de salvar: título em aberto 3.333,15 − 2.222,10 = 1.111,05
 *   venda F: igual, com 2.500,00 já recebidos → em aberto 833,15
 *     prévia: abate 833,15 · crédito 2.222,10 − 833,15 = 1.388,95
 *     depois de salvar: título em aberto 0,00 · a devolução segue "A pagar" por 2.222,10
 *
 * Dupla prova (REGRA MESTRE): (a) a prévia bate com a conta à mão; (b) a gravação de verdade
 * pelo store() produz no título exatamente o que a prévia disse. A prévia não grava nada.
 */
function sraddVendaComTitulo(object $t, ?float $recebido = null): array
{
    $v = EstoqueFixture::saleWithLine($t->produto, 0, $t->loc, 3.0, 1234.50);
    DB::table('transactions')->where('id', $v['transaction_id'])
        ->update(['discount_type' => 'percentage', 'discount_amount' => 10, 'invoice_no' => 'SRADD-' . uniqid()]);
    // Eloquent, para o TransactionObserver do Financeiro abrir o título da venda.
    $venda = \App\Transaction::findOrFail($v['transaction_id']);
    $venda->final_total = 3333.15;
    $venda->payment_status = 'due';
    $venda->save();
    if ($recebido !== null) {
        \App\TransactionPayment::create([
            'transaction_id' => $venda->id,
            'business_id' => $venda->business_id,
            'amount' => $recebido,
            'method' => 'cash',
            'paid_on' => now()->format('Y-m-d H:i:s'),
            'created_by' => $venda->created_by,
        ]);
        $venda->payment_status = 'partial';
        $venda->save();
    }

    return $v;
}

function sraddAbertoDoTitulo(int $vendaId): ?float
{
    $v = DB::table('fin_titulos')->where('origem', 'venda')->where('origem_id', $vendaId)->whereNull('parcela_numero')->value('valor_aberto');

    return $v === null ? null : round((float) $v, 2);
}

function sraddPrevia(object $t, array $payload): array
{
    $res = $t->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->post("/sell-return/previa-financeira/{$payload['transaction_id']}", [
            'products' => $payload['products'],
            'discount_type' => $payload['discount_type'],
            'discount_amount' => $payload['discount_amount'],
        ]);
    $res->assertStatus(200);

    return $res->json();
}

it('UC-SRADD-09 [V0] a prévia diz quanto abate do título da venda e quanto vira crédito, e a gravação confirma', function () {
    if (! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('Financeiro ausente — roda na lane MySQL.');
    }
    $post = fn (array $payload) => $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->post('/sell-return', $payload);

    // Venda E — tudo abate.
    $e = sraddVendaComTitulo($this);
    expect(sraddAbertoDoTitulo($e['transaction_id']))->toBe(3333.15); // anti-vácuo: o título existe
    $payloadE = sraddPayloadPage(sraddVenda($this, $e['transaction_id']), '2');
    $previaE = sraddPrevia($this, $payloadE);
    expect($previaE['total'])->toEqual(2222.10);
    expect($previaE['devido_ao_cliente'])->toEqual(2222.10);
    expect($previaE['financeiro'])->toEqual([
        'tem_titulo' => true, 'em_aberto_na_venda' => 3333.15, 'ja_abatido' => 0, 'abate' => 2222.10, 'credito' => 0,
    ]);
    // A prévia não grava nada.
    expect(sraddAbertoDoTitulo($e['transaction_id']))->toBe(3333.15);
    expect(DB::table('transactions')->where('type', 'sell_return')->where('return_parent_id', $e['transaction_id'])->exists())->toBeFalse();

    $post($payloadE)->assertJson(['success' => 1]);
    expect(sraddAbertoDoTitulo($e['transaction_id']))->toBe(round(3333.15 - (float) $previaE['financeiro']['abate'], 2));
    expect(sraddAbertoDoTitulo($e['transaction_id']))->toBe(1111.05);

    // Venda F — abate só o aberto; a sobra é crédito.
    $f = sraddVendaComTitulo($this, 2500.00);
    expect(sraddAbertoDoTitulo($f['transaction_id']))->toBe(833.15);
    $payloadF = sraddPayloadPage(sraddVenda($this, $f['transaction_id']), '2');
    $previaF = sraddPrevia($this, $payloadF);
    expect($previaF['financeiro']['abate'])->toEqual(833.15);
    expect($previaF['financeiro']['credito'])->toEqual(1388.95);
    expect(round((float) $previaF['financeiro']['abate'] + (float) $previaF['financeiro']['credito'], 2))->toEqual($previaF['total']);

    $post($payloadF)->assertJson(['success' => 1]);
    expect(sraddAbertoDoTitulo($f['transaction_id']))->toBe(0.0);
    $devF = DB::table('transactions')->where('type', 'sell_return')->where('return_parent_id', $f['transaction_id'])->first();
    expect(round((float) $devF->final_total, 2))->toBe(2222.10);
    expect($devF->payment_status)->toBe('due');

    // Reabrir a venda E: a prévia reconhece o que já foi abatido e não conta duas vezes.
    $previaE2 = sraddPrevia($this, sraddPayloadPage(sraddVenda($this, $e['transaction_id']), '2'));
    expect($previaE2['financeiro'])->toEqual([
        'tem_titulo' => true, 'em_aberto_na_venda' => 3333.15, 'ja_abatido' => 2222.10, 'abate' => 2222.10, 'credito' => 0,
    ]);
});

it('UC-SRADD-09 [T0] prévia de venda de outra empresa é 404, e sem permissão é 403', function () {
    $locOutro = EstoqueFixture::locationId($this->outroBizId);
    $produtoOutro = EstoqueFixture::singleProduct($this->outroBizId);
    $vendaOutro = EstoqueFixture::saleWithLine($produtoOutro, 0, $locOutro, 3.0, 50.0);
    expect((int) DB::table('transactions')->where('id', $vendaOutro['transaction_id'])->value('business_id'))->toBe($this->outroBizId);

    $corpo = ['products' => [['quantity' => '1', 'unit_price_inc_tax' => '50,00']], 'discount_type' => '', 'discount_amount' => '0'];
    $previa = fn (int $venda) => $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->post("/sell-return/previa-financeira/{$venda}", $corpo);

    $previa($vendaOutro['transaction_id'])->assertStatus(404);
    // Controle: a mesma chamada na venda do próprio tenant responde.
    $previa($this->vendaA['transaction_id'])->assertStatus(200);

    $semPermissao = sraddUsuario($this->bizId, ['access_all_locations']);
    $this->actingAs($semPermissao)->withSession(sraddSessao($semPermissao));
    $previa($this->vendaA['transaction_id'])->assertStatus(403);
});

it('UC-SRADD-13 [T0] a tela sabe se a venda tem nota: só a NF-e autorizada da MESMA empresa conta', function () {
    if (! Schema::hasTable('nfe_emissoes')) {
        $this->markTestSkipped('nfe_emissoes ausente — roda na lane MySQL / CT 100.');
    }
    $a = $this->vendaA['transaction_id'];
    $b = $this->vendaB['transaction_id'];
    $emissao = fn (int $biz, int $venda, string $status, int $numero, string $modelo = '55') => DB::table('nfe_emissoes')->insert([
        'business_id' => $biz, 'transaction_id' => $venda, 'modelo' => $modelo, 'serie' => '913',
        'numero' => $numero, 'status' => $status, 'valor_total' => 1, 'emitido_em' => now(),
        'created_at' => now(), 'updated_at' => now(),
    ]);

    // Sem emissão nenhuma: venda sem nota.
    expect(sraddVenda($this, $a)['nota'])->toBeNull();

    // Emissão rejeitada não é nota; emissão de OUTRA empresa com o mesmo transaction_id também não.
    $emissao($this->bizId, $a, 'rejeitada', 9_131_001);
    $emissao($this->outroBizId, $a, 'autorizada', 9_131_002);
    // PRÉ-CONDIÇÃO ANTI-VÁCUO: a emissão alheia autorizada existe para esta venda.
    expect(DB::table('nfe_emissoes')->where('transaction_id', $a)->where('business_id', $this->outroBizId)->where('status', 'autorizada')->exists())->toBeTrue();
    expect(sraddVenda($this, $a)['nota'])->toBeNull();

    // Controle positivo: a emissão da venda (única por empresa+venda — nfe_emissoes_biz_tx_unique)
    // passa a autorizada e vira a nota da venda; NFC-e pelo modelo 65.
    DB::table('nfe_emissoes')->where('business_id', $this->bizId)->where('transaction_id', $a)
        ->update(['status' => 'autorizada', 'numero' => 9_131_003]);
    expect(sraddVenda($this, $a)['nota'])->toBe(['numero' => '9131003', 'tipo' => 'NF-e']);
    $emissao($this->bizId, $b, 'autorizada', 9_131_004, '65');
    expect(sraddVenda($this, $b)['nota'])->toBe(['numero' => '9131004', 'tipo' => 'NFC-e']);
});

// ─── Onda 0 do roteiro "Devolução V3.2 em produção" (2026-12-02) ──────────────────────────────

function sraddPostJson(object $t, array $payload)
{
    return $t->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->post('/sell-return', $payload);
}

it('UC-SRADD-14 [V0] o preço e o imposto da devolução vêm da venda, não do request', function () {
    // O request manda o preço 99.999,00 e um imposto qualquer; a venda vale 1.234,50 sem imposto.
    $payload = sraddPayloadBlade($this->vendaA['transaction_id'], $this->vendaA['sell_line_id'], 99999.0, '2');
    $payload['tax_id'] = '1';

    sraddPostJson($this, $payload)->assertJson(['success' => 1]);

    // Caminho 1: à mão. 2 × 1.234,50 = 2.469,00; −10% = 2.222,10; sem imposto.
    expect(round(2 * 1234.50, 2))->toBe(2469.0)
        ->and(round(2469.0 * 0.9, 2))->toBe(2222.1);

    // Caminho 2: o banco.
    $r = sraddRetrato($this->vendaA['transaction_id'], $this->vendaA['sell_line_id']);
    expect($r['total_before_tax'])->toBe(2469.0);
    expect($r['final_total'])->toBe(2222.1);
    expect($r['tax_amount'])->toBe(0.0);
});

it('UC-SRADD-15 [V0][E0] linha de outra venda é recusada e nada é gravado', function () {
    // A linha da venda B no POST da venda A: antes pulava a trava de lastro e entrava no total.
    $payload = sraddPayloadBlade($this->vendaA['transaction_id'], $this->vendaB['sell_line_id'], 1234.50, '1');

    $res = sraddPostJson($this, $payload);

    $res->assertJson(['success' => 0]);
    expect((string) $res->json('msg'))->toContain('não pertence a esta venda');
    expect(sraddRetrato($this->vendaA['transaction_id'], $this->vendaA['sell_line_id'])['existe'])->toBeFalse();
    expect(EstoqueFixture::currentStock($this->produto, 0, $this->loc))->toBe(10.0);
});

it('UC-SRADD-15 [V0] desconto negativo ou acima de 100% é recusado', function () {
    $negativo = sraddPayloadBlade($this->vendaA['transaction_id'], $this->vendaA['sell_line_id'], 1234.50, '1');
    $negativo['discount_type'] = 'fixed';
    $negativo['discount_amount'] = '-500,00';
    sraddPostJson($this, $negativo)->assertJson(['success' => 0]);

    $acima = sraddPayloadBlade($this->vendaA['transaction_id'], $this->vendaA['sell_line_id'], 1234.50, '1');
    $acima['discount_amount'] = '150,00';
    sraddPostJson($this, $acima)->assertJson(['success' => 0]);

    expect(sraddRetrato($this->vendaA['transaction_id'], $this->vendaA['sell_line_id'])['existe'])->toBeFalse();
});

it('UC-SRADD-16 [E0] com NF-e de devolução valendo, a devolução não diminui nem é excluída', function () {
    if (! Schema::hasTable('nfe_emissoes')) {
        $this->markTestSkipped('nfe_emissoes ausente — roda na lane MySQL / CT 100.');
    }
    $venda = $this->vendaA['transaction_id'];
    $linha = $this->vendaA['sell_line_id'];

    // Devolve 2 (estoque 10 → 12) e dá à venda uma NF-e autorizada com uma NF-e de devolução dela.
    sraddPostJson($this, sraddPayloadBlade($venda, $linha, 1234.50, '2'))->assertJson(['success' => 1]);
    expect(EstoqueFixture::currentStock($this->produto, 0, $this->loc))->toBe(12.0);
    $origem = DB::table('nfe_emissoes')->insertGetId([
        'business_id' => $this->bizId, 'transaction_id' => $venda, 'modelo' => '55', 'serie' => '914',
        'numero' => 9_141_001, 'status' => 'autorizada', 'valor_total' => 1, 'emitido_em' => now(),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('nfe_emissoes')->insert([
        'business_id' => $this->bizId, 'transaction_id' => null, 'modelo' => '55', 'serie' => '914',
        'numero' => 9_141_002, 'status' => 'autorizada', 'valor_total' => 1, 'emitido_em' => now(),
        'metadata' => json_encode(['devolucao' => ['origem_id' => $origem, 'itens' => [1 => 2]]]),
        'created_at' => now(), 'updated_at' => now(),
    ]);

    // Reduzir de 2 para 1: recusado, nada muda.
    $res = sraddPostJson($this, sraddPayloadBlade($venda, $linha, 1234.50, '1'));
    $res->assertJson(['success' => 0]);
    expect((string) $res->json('msg'))->toContain('não pode diminuir');
    expect(sraddRetrato($venda, $linha)['quantity_returned'])->toBe(2.0);
    expect(EstoqueFixture::currentStock($this->produto, 0, $this->loc))->toBe(12.0);

    // Excluir: recusado, a devolução e o estoque ficam.
    $devolucao = (int) DB::table('transactions')->where('type', 'sell_return')->where('return_parent_id', $venda)->value('id');
    $del = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->delete("/sell-return/{$devolucao}");
    $del->assertJson(['success' => 0]);
    expect(DB::table('transactions')->where('id', $devolucao)->exists())->toBeTrue();
    expect(EstoqueFixture::currentStock($this->produto, 0, $this->loc))->toBe(12.0);

    // Controle: aumentar continua permitido (2 → 3).
    sraddPostJson($this, sraddPayloadBlade($venda, $linha, 1234.50, '3'))->assertJson(['success' => 1]);
    expect(EstoqueFixture::currentStock($this->produto, 0, $this->loc))->toBe(13.0);
});
