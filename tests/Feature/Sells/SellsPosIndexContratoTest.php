<?php

// @covers-us US-SELL-064

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * Contrato da Lista de POS (`GET /pos` → `SellPosController@index`, dados de
 * `GET /sells-list-json?is_direct_sale=0` → `SellController@inertiaList`).
 *
 * UCs: resources/js/Pages/Sells/Pos/Index.casos.md (UC-POS-01..05 aqui; 06..08 no E2E).
 * Os casos saem do charter (R1..R6) e do legado `sale_pos/index`, não do `.tsx`.
 *
 * Tenants: 98 (canônico, ADR 0358) × 99 (adversário, criado se faltar). Nunca biz=4.
 *
 * ISOLAMENTO DO DADO: a lane MySQL persiste dados de outros testes no tenant 98. Toda venda
 * daqui nasce com o prefixo `$this->prefixo` no `invoice_no` e toda consulta filtra por ele
 * (`q=`), então os totais esperados são só os desta fixture.
 *
 * REGRA MESTRE valor: nenhum cálculo muda neste trabalho. Os valores esperados saem à mão:
 *   tenant 98 · POS (is_direct_sale=0)
 *     A  100.00 paid     · pagamento 100.00
 *     B  200.00 partial  · pagamento  50.00
 *     C  300.00 due      · sem pagamento
 *   tenant 98 · venda direta (is_direct_sale=1)  D 1000.00 (NÃO entra na Lista de POS)
 *   tenant 99 · POS  X 5000.00 (NUNCA aparece no 98)
 *   ⇒ Lista de POS: 3 vendas · total 600.00 · pago 150.00 · em aberto 450.00
 *
 * Não roda local (proibicoes.md: Pest só no CT 100 / CI). Lane: sells-pest.yml (MySQL).
 */
uses(DatabaseTransactions::class);

function sposUsuario(int $bizId, array $permissoes): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => 'SPOS Lista',
        'username' => 'spos_' . uniqid(),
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

function sposLogin(object $test, User $user): void
{
    $test->actingAs($user);
    session(['user.business_id' => (int) $user->business_id, 'user.id' => $user->id]);
}

function sposVenda(object $test, int $bizId, string $sufixo, float $total, string $status, int $isDirectSale = 0, array $extra = []): int
{
    return DB::table('transactions')->insertGetId(array_merge([
        'business_id' => $bizId,
        'created_by' => $test->user->id,
        'type' => 'sell',
        'status' => 'final',
        'is_direct_sale' => $isDirectSale,
        'payment_status' => $status,
        'invoice_no' => $test->prefixo . $sufixo,
        'transaction_date' => now()->format('Y-m-d') . ' 15:00:00',
        'total_before_tax' => $total,
        'final_total' => $total,
        'created_at' => now(),
        'updated_at' => now(),
    ], $extra));
}

function sposPagamento(int $vendaId, int $bizId, int $userId, float $valor): void
{
    DB::table('transaction_payments')->insert([
        'transaction_id' => $vendaId,
        'business_id' => $bizId,
        'amount' => $valor,
        'method' => 'cash',
        'is_return' => 0,
        'paid_on' => now(),
        'created_by' => $userId,
        'payment_ref_no' => 'SPOS-' . uniqid(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/** Lista JSON pelo mesmo caminho que a Page usa. */
function sposLista(object $test, array $query = [])
{
    return $test->withHeaders(['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])
        ->get('/sells-list-json?' . http_build_query(array_merge(['q' => $test->prefixo], $query)));
}

function sposInertiaVersion(): string
{
    $manifest = public_path('build-inertia/manifest.json');

    return file_exists($manifest) ? md5_file($manifest) : '1';
}

/** GET /pos como o cliente Inertia manda (X-Inertia E X-Requested-With — §5 2026-09-08). */
function sposPagina(object $test)
{
    return $test->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => sposInertiaVersion(),
        'X-Requested-With' => 'XMLHttpRequest',
    ])->get('/pos');
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: requer schema MySQL UltimatePOS (ADR 0101).');
    }
    foreach (['transactions', 'transaction_payments', 'business', 'users'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema UltimatePOS ausente ({$t}) — roda na lane MySQL / CT 100.");
        }
    }

    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBizId = (int) $this->seededSupportClientTenant()->id;
    expect($this->outroBizId)->not->toBe($this->bizId);

    $this->prefixo = 'SPOS' . strtoupper(substr(uniqid(), -6)) . '-';
    // Papel de balcão: vê e abre POS, sem excluir. `access_all_locations` = sem restrição de local.
    $this->user = sposUsuario($this->bizId, ['sell.view', 'sell.create', 'access_all_locations']);
    $uid = $this->user->id;

    $this->a = sposVenda($this, $this->bizId, 'A', 100.00, 'paid');
    sposPagamento($this->a, $this->bizId, $uid, 100.00);
    $this->b = sposVenda($this, $this->bizId, 'B', 200.00, 'partial');
    sposPagamento($this->b, $this->bizId, $uid, 50.00);
    $this->c = sposVenda($this, $this->bizId, 'C', 300.00, 'due');
    $this->d = sposVenda($this, $this->bizId, 'D', 1000.00, 'due', 1);
    $this->x = sposVenda($this, $this->outroBizId, 'X', 5000.00, 'due');

    sposLogin($this, $this->user);
});

it('UC-POS-01 [V0][T0] a Lista de POS traz só as vendas de POS do business, com o rodapé do servidor', function () {
    // Anti-vácuo: a venda direta e a do outro business EXISTEM com o mesmo prefixo.
    expect((int) DB::table('transactions')->where('id', $this->d)->value('is_direct_sale'))->toBe(1);
    expect((int) DB::table('transactions')->where('id', $this->x)->value('business_id'))->toBe($this->outroBizId);

    $json = sposLista($this, ['is_direct_sale' => 0])->assertOk()->json();

    $ids = array_map(fn ($r) => (int) $r['id'], $json['data']);
    sort($ids);
    $esperado = [$this->a, $this->b, $this->c];
    sort($esperado);
    expect($ids)->toBe($esperado);

    expect((int) $json['totals']['count'])->toBe(3);
    expect(round((float) $json['totals']['sum_final_total'], 2))->toBe(600.0);
    expect(round((float) $json['totals']['sum_total_paid'], 2))->toBe(150.0);
    expect(round((float) $json['totals']['sum_due'], 2))->toBe(450.0);
});

it('UC-POS-01 (controle) sem is_direct_sale a lista geral segue igual — a venda direta volta', function () {
    $gerente = sposUsuario($this->bizId, ['direct_sell.view']);
    sposLogin($this, $gerente);

    $json = sposLista($this)->assertOk()->json();

    expect((int) $json['totals']['count'])->toBe(4);
    expect(round((float) $json['totals']['sum_final_total'], 2))->toBe(1600.0);
});

it('UC-POS-02 [V0] filtro Vencido deixa só a vencida e o rodapé recalcula', function () {
    $vencida = sposVenda($this, $this->bizId, 'V', 80.00, 'due', 0, [
        'transaction_date' => now()->subDays(60)->format('Y-m-d') . ' 10:00:00',
        'pay_term_number' => 30,
        'pay_term_type' => 'days',
    ]);
    // A "C" (due, sem prazo) não está vencida. Dá um prazo que ainda não venceu pra provar o corte.
    DB::table('transactions')->where('id', $this->c)->update(['pay_term_number' => 30, 'pay_term_type' => 'days']);

    $json = sposLista($this, ['is_direct_sale' => 0, 'payment_status' => 'overdue'])->assertOk()->json();

    expect(array_map(fn ($r) => (int) $r['id'], $json['data']))->toBe([$vencida]);
    expect($json['data'][0]['is_overdue'])->toBeTrue();
    expect((int) $json['totals']['count'])->toBe(1);
    expect(round((float) $json['totals']['sum_final_total'], 2))->toBe(80.0);
    expect(round((float) $json['totals']['sum_due'], 2))->toBe(80.0);
});

it('UC-POS-03 venda quitada chega sem saldo devedor', function () {
    $json = sposLista($this, ['is_direct_sale' => 0])->assertOk()->json();

    $quitada = collect($json['data'])->firstWhere('id', $this->a);
    $parcial = collect($json['data'])->firstWhere('id', $this->b);
    expect($quitada)->not->toBeNull();
    expect($parcial)->not->toBeNull();

    // A Page só oferece "Adicionar pagamento" com final_total - total_paid > 0.
    expect(round((float) $quitada['final_total'] - (float) $quitada['total_paid'], 2))->toBe(0.0);
    expect(round((float) $parcial['final_total'] - (float) $parcial['total_paid'], 2))->toBe(150.0);
});

it('UC-POS-04 papel sem sell.delete abre a tela com Excluir desabilitado', function () {
    $response = sposPagina($this);
    $response->assertStatus(200);
    $page = json_decode($response->getContent(), true);

    expect($page['component'] ?? null)->toBe('Sells/Pos/Index');
    expect($page['props']['permissions']['delete'])->toBeFalse();
    expect($page['props']['permissions']['create'])->toBeTrue();

    $comExclusao = sposUsuario($this->bizId, ['sell.view', 'sell.delete']);
    sposLogin($this, $comExclusao);
    $page2 = json_decode(sposPagina($this)->assertStatus(200)->getContent(), true);
    expect($page2['props']['permissions']['delete'])->toBeTrue();
});

it('UC-POS-04 (gate) sem sell.view nem sell.create a tela e a lista são negadas', function () {
    $semPermissao = sposUsuario($this->bizId, ['access_all_locations']);
    sposLogin($this, $semPermissao);

    sposPagina($this)->assertStatus(403);
    sposLista($this, ['is_direct_sale' => 0])->assertStatus(403);
});

it('UC-POS-04 (gate) sell.view abre a Lista de POS mas não a lista geral', function () {
    sposLista($this, ['is_direct_sale' => 0])->assertOk();
    sposLista($this)->assertStatus(403);
});

it('UC-POS-05 período Hoje deixa só as vendas do dia', function () {
    $ontem = sposVenda($this, $this->bizId, 'O', 40.00, 'paid', 0, [
        'transaction_date' => now()->subDay()->format('Y-m-d') . ' 15:00:00',
    ]);
    $hoje = now()->format('Y-m-d');

    $json = sposLista($this, [
        'is_direct_sale' => 0,
        'date_from' => $hoje,
        'date_to' => $hoje . ' 23:59:59',
    ])->assertOk()->json();

    $ids = array_map(fn ($r) => (int) $r['id'], $json['data']);
    expect(in_array($ontem, $ids, true))->toBeFalse();
    expect(in_array($this->a, $ids, true))->toBeTrue();
    expect((int) $json['totals']['count'])->toBe(3);
});

/** A lista antiga pelo mesmo filtro: o DataTables de `SellController@index`, como a Blade pede. */
function sposAntiga(object $test, array $query = []): array
{
    return $test->withHeaders(['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])->get('/sells?' . http_build_query([
        'is_direct_sale' => 0, 'draw' => 1, 'start' => 0, 'length' => 500, 'search' => ['value' => $test->prefixo, 'regex' => 'false'],
        'columns' => [['data' => 'invoice_no', 'name' => 'invoice_no', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']]],
    ] + $query))->assertOk()->json('data');
}

/** O valor cru que a Blade soma no rodapé (`data-orig-value`). */
function sposValor(string $html): float
{
    return preg_match('/data-orig-value="(-?[\d.]+)"/', $html, $m) === 1 ? (float) $m[1] : 0.0;
}

/** Sessão completa, como o SetSessionData monta: a lista antiga formata valor e data com ela. */
function sposSessao(object $test): void
{
    session([
        'business.date_format' => 'd/m/Y', 'business.time_format' => 24, 'business.enabled_modules' => ['types_of_service', 'tables', 'service_staff'],
        'currency' => ['id' => 1, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
    ]);
}

function sposTipoDeServico(int $biz, string $nome): int
{
    return (int) DB::table('types_of_services')->insertGetId(['business_id' => $biz, 'name' => $nome, 'created_at' => now(), 'updated_at' => now()]);
}

it('UC-POS-09 [T0] cada filtro da lista antiga deixa só as vendas certas', function () {
    $loc = [\Tests\Support\EstoqueFixture::locationId($this->bizId), \Tests\Support\EstoqueFixture::locationId($this->bizId, '-SPOS2')];
    $cliente = (int) DB::table('contacts')->insertGetId(['business_id' => $this->bizId, 'type' => 'customer', 'name' => 'SPOS Cliente', 'mobile' => '48999990000', 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    $outro = sposUsuario($this->bizId, []);
    $servico = sposTipoDeServico($this->bizId, 'SPOS Entrega');
    DB::table('transactions')->where('id', $this->a)->update(['location_id' => $loc[0], 'contact_id' => $cliente, 'types_of_service_id' => $servico]);
    DB::table('transactions')->where('id', $this->b)->update(['location_id' => $loc[1], 'created_by' => $outro->id, 'commission_agent' => $outro->id, 'res_waiter_id' => $outro->id]);
    DB::table('transactions')->where('id', $this->c)->update(['location_id' => $loc[1], 'shipping_status' => 'packed', 'is_recurring' => 1]);

    $ids = function (array $filtro): array {
        $r = array_map(fn ($l) => (int) $l['id'], sposLista($this, ['is_direct_sale' => 0] + $filtro)->assertOk()->json('data'));
        sort($r);

        return $r;
    };
    expect($ids(['location_id' => $loc[1]]))->toBe([$this->b, $this->c])
        ->and($ids(['customer_id' => $cliente]))->toBe([$this->a])
        ->and($ids(['created_by' => $outro->id]))->toBe([$this->b])
        ->and($ids(['sales_cmsn_agnt' => $outro->id]))->toBe([$this->b])
        ->and($ids(['service_staffs' => $outro->id]))->toBe([$this->b])
        ->and($ids(['shipping_status' => 'packed']))->toBe([$this->c])
        ->and($ids(['types_of_service_id' => $servico]))->toBe([$this->a])
        ->and($ids(['only_subscriptions' => 1]))->toBe([$this->c])
        ->and($ids(['location_id' => $loc[1], 'payment_status' => 'due']))->toBe([$this->c])
        ->and($ids([]))->toBe([$this->a, $this->b, $this->c]);

    // Só na Lista do POS: a lista geral continua sem estes filtros.
    sposLogin($this, sposUsuario($this->bizId, ['direct_sell.view']));
    expect((int) sposLista($this, ['created_by' => $outro->id])->json('totals.count'))->toBe(4);
});

it('UC-POS-09 [T0] quem só pode ver venda de uma situação não vê as outras, como na lista antiga', function (array $permissoes, array $esperadas) {
    DB::table('transactions')->where('id', $this->b)->update(['pay_term_number' => 5, 'pay_term_type' => 'days', 'transaction_date' => now()->subDays(20)]);
    \Tests\Support\EstoqueFixture::locationId($this->bizId);
    DB::table('transactions')->whereIn('id', [$this->a, $this->b, $this->c])->update(['location_id' => \Tests\Support\EstoqueFixture::locationId($this->bizId)]);
    sposLogin($this, sposUsuario($this->bizId, ['sell.view', 'access_all_locations', ...$permissoes]));
    sposSessao($this);
    $faturas = array_map(fn (string $s): string => $this->prefixo . $s, $esperadas);

    expect(array_column(sposLista($this, ['is_direct_sale' => 0])->json('data'), 'invoice_no'))->toEqualCanonicalizing($faturas);
    expect(array_column(sposAntiga($this), 'invoice_no_text'))->toEqualCanonicalizing($faturas);
})->with([
    'só pagas' => [['view_paid_sells_only'], ['A']],
    'pagas e devidas' => [['view_paid_sells_only', 'view_due_sells_only'], ['A', 'C']],
    'só vencidas' => [['view_overdue_sells_only'], ['B']],
    'devidas e vencidas' => [['view_due_sells_only', 'view_overdue_sells_only'], ['B', 'C']],
]);

/*
 * Conta à mão. Além de A (100, paga em dinheiro), B (200, pagou 50 em dinheiro) e C (300, sem pagamento):
 *   V  80,00 devida, prazo de 30 dias, venda de 60 dias atrás → vencida
 *   P  50,00, pagou 20 (10 dinheiro + 10 cartão), prazo de 30 dias, 60 dias atrás → parcial vencida
 *   A teve devolução de 40,00 e já voltaram 15,00 → 25,00 a acertar
 *   Bonificação 999,00 não conta em nada
 *   Total 100 + 200 + 300 + 80 + 50 = 730,00 · pago 100 + 50 + 20 = 170,00 · em aberto 560,00
 */
it('UC-POS-10 [V0] totais e contagens batem com a lista antiga e com a conta à mão', function () {
    sposSessao($this);
    $loc = \Tests\Support\EstoqueFixture::locationId($this->bizId);
    $velha = ['transaction_date' => now()->subDays(60)->format('Y-m-d') . ' 10:00:00', 'pay_term_number' => 30, 'pay_term_type' => 'days'];
    sposVenda($this, $this->bizId, 'V', 80.00, 'due', 0, $velha);
    $p = sposVenda($this, $this->bizId, 'P', 50.00, 'partial', 0, $velha);
    sposPagamento($p, $this->bizId, $this->user->id, 10.00);
    sposPagamento($p, $this->bizId, $this->user->id, 10.00);
    DB::table('transaction_payments')->where('transaction_id', $p)->latest('id')->limit(1)->update(['method' => 'card']);
    sposVenda($this, $this->bizId, 'BONIF', 999.00, 'due', 0, ['sub_type' => \App\Transaction::SUB_TYPE_BONIFICACAO]);
    $devolucao = sposVenda($this, $this->bizId, 'DEV', 40.00, 'partial', 0, ['type' => 'sell_return', 'return_parent_id' => $this->a]);
    sposPagamento($devolucao, $this->bizId, $this->user->id, 15.00);
    $servico = sposTipoDeServico($this->bizId, 'SPOS Entrega');
    DB::table('transactions')->where('business_id', $this->bizId)->where('invoice_no', 'like', $this->prefixo . '%')->update(['location_id' => $loc]);
    DB::table('transactions')->whereIn('id', [$this->a, $this->b])->update(['types_of_service_id' => $servico]);

    $t = sposLista($this, ['is_direct_sale' => 0])->assertOk()->json('totals');
    expect([$t['sum_final_total'], $t['sum_total_paid'], $t['sum_due'], $t['devolucao_a_acertar']])->toEqual([730.0, 170.0, 560.0, 25.0]);
    $contagem = fn (string $qual): array => array_column($t[$qual], 'qtd', 'chave');
    expect($contagem('por_situacao'))->toEqual(['paid' => 1, 'partial' => 1, 'due' => 1, 'overdue' => 1, 'partial-overdue' => 1])
        ->and($contagem('por_forma'))->toEqual(['cash' => 2, 'varias' => 1])
        ->and($contagem('por_servico'))->toEqual([$servico => 2]);

    // A lista antiga, no mesmo filtro, com o que o JS dela soma e conta no rodapé.
    $antiga = collect(sposAntiga($this));
    expect($antiga)->toHaveCount(5);
    $soma = fn (string $coluna): float => round($antiga->sum(fn ($l) => sposValor((string) $l[$coluna])), 2);
    expect([$soma('final_total'), $soma('total_paid'), $soma('total_remaining'), $soma('return_due')])->toEqual([730.0, 170.0, 560.0, 25.0]);
    $situacoes = $antiga->countBy(fn ($l) => preg_match('/data-orig-value="([a-z-]+)"/', (string) $l['payment_status'], $m) === 1 ? $m[1] : '?')->all();
    expect($situacoes)->toEqual($contagem('por_situacao'));
});

it('UC-POS-11 [T0] a linha traz contato, forma, tipo de serviço, mesa, atendente e observações da própria empresa', function () {
    $cliente = (int) DB::table('contacts')->insertGetId(['business_id' => $this->bizId, 'type' => 'customer', 'name' => 'SPOS Cliente', 'mobile' => '48999990000', 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    $mesa = (int) DB::table('res_tables')->insertGetId(['business_id' => $this->bizId, 'location_id' => \Tests\Support\EstoqueFixture::locationId($this->bizId), 'name' => 'Mesa 4', 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('transactions')->where('id', $this->a)->update([
        'contact_id' => $cliente, 'res_table_id' => $mesa, 'res_waiter_id' => $this->user->id, 'types_of_service_id' => sposTipoDeServico($this->bizId, 'SPOS Entrega'),
        'service_custom_field_1' => 'Placa ABC', 'additional_notes' => 'Frágil', 'staff_note' => 'Conferir', 'shipping_details' => 'Van', 'document' => '1_nota.pdf', 'is_recurring' => 1,
    ]);
    // Vínculo apontando para cadastro de outra empresa não mostra o nome dela.
    DB::table('transactions')->where('id', $this->b)->update(['types_of_service_id' => sposTipoDeServico($this->outroBizId, 'SEGREDO')]);

    $linhas = collect(sposLista($this, ['is_direct_sale' => 0])->json('data'))->keyBy('id');
    expect(\Illuminate\Support\Arr::except($linhas[$this->a]['pos'], 'documento'))->toEqual([
        'contato' => '48999990000', 'forma' => __('lang_v1.cash'), 'devolucao_a_acertar' => null, 'tipo_servico' => 'SPOS Entrega', 'campo_servico' => 'Placa ABC', 'mesa' => 'Mesa 4',
        'garcom' => 'SPOS Lista', 'nota_venda' => 'Frágil', 'nota_equipe' => 'Conferir', 'entrega' => 'Van', 'marcas' => ['Assinatura'],
    ]);
    expect($linhas[$this->a]['pos']['documento'])->toEndWith('/uploads/documents/1_nota.pdf');
    expect($linhas[$this->b]['pos']['tipo_servico'])->toBeNull()->and($linhas[$this->c]['pos']['forma'])->toBeNull();
});

it('UC-POS-12 [T0] a busca do filtro Cliente e o link da fatura são só da própria empresa', function () {
    $marca = 'SPOS' . uniqid();
    foreach ([$this->bizId => 'Meu', $this->outroBizId => 'Alheio'] as $biz => $nome) {
        DB::table('contacts')->insert(['business_id' => $biz, 'type' => 'customer', 'name' => "{$marca} {$nome}", 'contact_status' => 'active', 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    }
    $ajax = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
    expect($this->withHeaders($ajax)->get('/sells/pos-clientes?q=' . $marca)->assertOk()->json('clientes.*.nome'))->toBe(["{$marca} Meu"]);

    $url = $this->withHeaders($ajax)->get('/sells/invoice-url/' . $this->a)->assertOk()->json('url');
    expect($url)->toContain((string) DB::table('transactions')->where('id', $this->a)->value('invoice_token'));
    $this->withHeaders($ajax)->get('/sells/invoice-url/' . $this->x)->assertNotFound();

    sposLogin($this, sposUsuario($this->bizId, ['access_all_locations']));
    $this->withHeaders($ajax)->get('/sells/pos-clientes?q=' . $marca)->assertStatus(403);
});

it('UC-POS-13 a tela recebe os filtros da empresa, as colunas dos módulos ligados e as permissões da tela antiga', function () {
    $meu = sposTipoDeServico($this->bizId, 'SPOS Meu serviço');
    $alheio = sposTipoDeServico($this->outroBizId, 'SPOS Serviço alheio');
    session(['business.enabled_modules' => ['types_of_service'], 'business.sales_cmsn_agnt' => 'user']);
    $props = json_decode(sposPagina($this)->assertOk()->getContent(), true)['props'];
    $ids = fn (string $lista): array => array_column($props['filtros'][$lista], 'id');

    expect($ids('tipos_servico'))->toContain((string) $meu)->not->toContain((string) $alheio);
    expect($ids('vendedores'))->toContain((string) $this->user->id)->not->toContain('');
    expect($ids('comissionados'))->toContain((string) $this->user->id);
    expect([$props['colunas']['tipo_servico'], $props['colunas']['mesa'], $props['colunas']['garcom'], $props['hoje']])->toBe([true, false, false, now()->format('Y-m-d')]);
    expect(\Illuminate\Support\Arr::only($props['permissions'], ['list', 'editPayment', 'shipping', 'return', 'export']))
        ->toEqual(['list' => true, 'editPayment' => false, 'shipping' => false, 'return' => false, 'export' => false]);

    sposLogin($this, sposUsuario($this->bizId, ['sell.create', 'edit_pos_payment', 'access_shipping', 'access_sell_return', 'view_export_buttons']));
    session(['business.enabled_modules' => []]);
    $props = json_decode(sposPagina($this)->assertOk()->getContent(), true)['props'];
    expect(\Illuminate\Support\Arr::only($props['permissions'], ['list', 'editPayment', 'shipping', 'return', 'export']))
        ->toEqual(['list' => false, 'editPayment' => true, 'shipping' => true, 'return' => true, 'export' => true]);
    expect($props['filtros']['tipos_servico'])->toBe([]);
});
