<?php

declare(strict_types=1);
// Cobre UC-EMP-30 (Configuracoes/Empresa/Index.casos.md).

use App\Business;
use App\Utils\TransactionUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;

/**
 * UC-EMP-30 — salvar as configurações da empresa não pode quebrar a sessão de quem salvou.
 *
 * O formulário manda número como texto. O salvar punha na sessão o model recém-preenchido, com o texto, e o Carbon 3
 * recusa texto em addDays(): a edição da venda respondia 500 até novo login. São duas defesas, cada uma com o seu teste:
 * a sessão recebe a linha relida do banco, e quem lê o prazo aceita o texto das sessões já gravadas.
 * Tenant de teste 98 (ADR 0358).
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }

    $this->business = $this->seededTenant();
    $this->user = $this->usuarioComPermissoes(
        ['business_settings.access', 'direct_sell.update', 'purchase.view', 'purchase.delete', 'access_all_locations'],
        $this->business,
    );
    $this->actingAs($this->user);
});

/** Sessão como o SetSessionData monta: `business` é o MODELO. $campos simula o que o salvar antigo deixava nele. */
function sesEmpEntrar(object $teste, array $campos = []): void
{
    $empresa = Business::findOrFail($teste->business->id);
    foreach ($campos as $campo => $valor) {
        $empresa->{$campo} = $valor;
    }
    session([
        'user' => ['id' => $teste->user->id, 'business_id' => $empresa->id],
        'business' => $empresa,
        'currency' => ['id' => 1, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
    ]);
}

function sesEmpVenda(object $teste, int $diasAtras = 0): int
{
    $biz = (int) $teste->business->id;
    $venda = EstoqueFixture::saleWithLine(EstoqueFixture::singleProduct($biz), 0, EstoqueFixture::locationId($biz), 2.0, 50.0)['transaction_id'];
    DB::table('transactions')->where('id', $venda)->update([
        'transaction_date' => now()->subDays($diasAtras),
        'contact_id' => DB::table('contacts')->where('business_id', $biz)->orderBy('id')->value('id'),
    ]);

    return $venda;
}

function sesEmpEditar(object $teste, int $venda)
{
    return $teste->get("/sells/{$venda}/edit", [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
    ]);
}

test('UC-EMP-30 salvar as configurações e, na mesma sessão, abrir a edição de uma venda responde 200', function () {
    sesEmpEntrar($this);
    $venda = sesEmpVenda($this);
    sesEmpEditar($this, $venda)->assertOk(); // antes de salvar já abria: o que muda é só o salvar

    $this->post('/business/update', [
        'name' => $this->business->name, 'currency_id' => $this->business->currency_id, 'time_zone' => 'America/Sao_Paulo',
        'fy_start_month' => '1', 'accounting_method' => 'fifo', 'date_format' => 'd/m/Y', 'time_format' => '24', 'custom_labels' => [],
        'transaction_edit_days' => '45', 'stock_expiry_alert_days' => '20', 'enable_product_expiry' => '1',
        'on_product_expiry' => 'stop_selling', 'stop_selling_before' => '5', 'rp_expiry_period' => '6', 'rp_expiry_type' => 'month',
    ])->assertSessionHas('status.success', 1);

    // A sessão é a linha do banco, com os mesmos tipos em todas as colunas.
    expect(session('business.transaction_edit_days'))->toBe(45)
        ->and(session('business.stop_selling_before'))->toBe(5)
        ->and(session('business.rp_expiry_period'))->toBe(6)
        ->and(session('business')->getAttributes())->toBe(Business::findOrFail($this->business->id)->getAttributes());

    $r = sesEmpEditar($this, $venda);
    $r->assertOk();
    expect($r->json('component'))->toBe('Sells/Edit');
});

test('UC-EMP-30 sessão já gravada com o prazo em texto abre a venda no prazo e recusa a vencida', function () {
    sesEmpEntrar($this, ['transaction_edit_days' => '30']);
    expect(session('business.transaction_edit_days'))->toBe('30');

    sesEmpEditar($this, sesEmpVenda($this, 29))->assertOk();
    sesEmpEditar($this, sesEmpVenda($this, 32))->assertStatus(422);
});

test('UC-EMP-30 lista de transferências com o prazo em texto: excluir aparece só dentro do prazo', function () {
    sesEmpEntrar($this, ['transaction_edit_days' => '30']);
    $biz = (int) $this->business->id;
    $transferir = function (int $diasAtras) use ($biz): int {
        $base = ['business_id' => $biz, 'status' => 'final', 'payment_status' => 'paid', 'transaction_date' => now()->subDays($diasAtras),
            'total_before_tax' => 10, 'final_total' => 10, 'created_by' => $this->user->id, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()];
        $saida = (int) DB::table('transactions')->insertGetId($base + ['type' => 'sell_transfer', 'location_id' => EstoqueFixture::locationId($biz), 'ref_no' => 'SES'.uniqid()]);
        DB::table('transactions')->insert(['type' => 'purchase_transfer', 'status' => 'received', 'transfer_parent_id' => $saida, 'location_id' => EstoqueFixture::locationId($biz, '-SES')] + $base);

        return $saida;
    };
    $nova = $transferir(1);
    $velha = $transferir(40);

    $r = $this->get('/stock-transfers', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
    $acao = collect($r->json('data'))->pluck('action', 'DT_RowId');

    expect($acao)->toHaveKeys([$nova, $velha]);
    expect($acao[$nova])->toContain('delete_stock_transfer');
    expect($acao[$velha])->not->toContain('delete_stock_transfer');
});

test('UC-EMP-30 validade dos pontos em texto dá a mesma resposta que em número', function (string $tipo, int $mesesAtras) {
    $responder = function (int|string $prazo) use ($tipo, $mesesAtras): bool {
        sesEmpEntrar($this, ['rp_expiry_period' => $prazo, 'rp_expiry_type' => $tipo]);

        return app(TransactionUtil::class)->isRewardExpired(now()->subMonths($mesesAtras)->toDateString(), $this->business->id);
    };

    expect($responder('2'))->toBe($responder(2));
})->with([['month', 1], ['month', 4], ['year', 1], ['year', 30]]);
