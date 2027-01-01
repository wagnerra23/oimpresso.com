<?php

declare(strict_types=1);

// @covers-us US-NFE-002 — o que a volta nas telas achou: pedido do cliente na venda, avisos da prévia, mês do painel.
// Contrato: resources/js/Pages/Fiscal/Nfe.casos.md (UC-FNFE-144 a 146).

use App\Business;
use App\Transaction;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\Venda\AvisosAntesDeEmitir;
use Modules\NfeBrasil\Services\Venda\PedidoDoCliente;
use Modules\NfeBrasil\Support\ClienteDaNfe;
use Modules\NfeBrasil\Support\RecusaDaNota;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Empresa fictícia 98. A venda passa pelas rotas de produção (POST e PUT /pos). Nada é emitido. */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: a venda vem do schema real.');
    }
    $this->withoutVite();
    $this->biz = (int) $this->seededTenant()->id;
    $this->loc = EstoqueFixture::locationId($this->biz);
    DB::table('business')->where('id', $this->biz)->update(['common_settings' => json_encode(['outra_chave' => 'fica'])]);
    $this->cliente = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'created_by' => EstoqueFixture::userId($this->biz), 'type' => 'customer',
        'name' => 'Cliente de Teste', 'address_line_1' => 'Rua A', 'neighborhood' => 'Centro', 'is_default' => 0, 'tax_number' => '529.982.247-25', 'state' => 'SC', 'city' => 'Tubarao', 'city_code' => '4218707', // pii-allowlist (documento fictício)
        'created_at' => now(), 'updated_at' => now()]);
    $user = User::where('business_id', $this->biz)->orderBy('id')->firstOrFail();
    $this->actingAs($user);
    $empresa = Business::findOrFail($this->biz);
    $empresa->date_format = 'd/m/Y';
    $empresa->time_format = 24;
    session(['user.business_id' => $this->biz, 'user.id' => $user->id, 'business.id' => $this->biz, 'business' => $empresa,
        'currency' => ['id' => 1, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ',']]);
    foreach (['sell.create', 'sell.update', 'direct_sell.access', 'direct_sell.update', 'access_all_locations', 'fiscal.access', 'fiscal.sped.export'] as $nome) {
        $user->givePermissionTo(Permission::findOrCreate($nome, 'web'));
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->user = $user;
});

/** @return array{0:int,1:array<string,mixed>} o orçamento gravado e o que a tela mandou */
function vndVenda(object $t, array $extra = []): array
{
    $p = EstoqueFixture::singleProduct($t->biz);
    EstoqueFixture::setStock($p, 0, $t->loc, 30);
    $dados = $extra + ['location_id' => $t->loc, 'contact_id' => $t->cliente, 'transaction_date' => now()->format('d/m/Y H:i'), 'status' => 'quotation',
        'invoice_no' => '', 'pay_term_number' => '', 'pay_term_type' => 'days', 'tax_rate_id' => null, 'discount_type' => 'fixed', 'discount_amount' => 0,
        'products' => [['product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => '2,0000', 'unit_price' => '5,0000', 'unit_price_inc_tax' => '5,0000',
            'item_tax' => 0, 'tax_id' => null, 'line_discount_type' => 'percentage', 'line_discount_amount' => '0,0000', 'enable_stock' => 1, 'product_type' => 'single']],
        'payment' => [['amount' => 0, 'method' => 'cash', 'paid_on' => '', 'account_id' => null, 'note' => '']], 'rp_redeemed' => 0, 'rp_redeemed_amount' => '0.00',
        'sale_note' => '', 'additional_notes' => '', 'staff_note' => '', 'is_recurring' => 0, 'shipping_charges' => 0, 'is_direct_sale' => 1, 'final_total' => 10];
    $r = $t->post('/pos', $dados);
    $id = (int) DB::table('transaction_sell_lines')->where('product_id', $p->productId)->value('transaction_id');
    expect($id)->toBeGreaterThan(0, 'a venda não gravou: ' . $r->status());
    $dados['products'][0]['transaction_sell_lines_id'] = (int) DB::table('transaction_sell_lines')->where('transaction_id', $id)->value('id');

    return [$id, $dados];
}

it('UC-FNFE-144 · o pedido do cliente digitado na venda é gravado, volta na edição e chega ao campo que a nota lê', function () {
    FuncoesDoFiscal::definir($this->biz, ['pedido']);
    [$id, $dados] = vndVenda($this, ['pedido_do_cliente' => '  PC-2026/<b>001</b>  ']);
    expect(DB::table('transactions')->where('id', $id)->value('ref_no'))->toBe('PC-2026/001')
        ->and(PedidoDoCliente::daVenda(Transaction::findOrFail($id)))->toBe('PC-2026/001');

    // Quem não manda o campo (outra tela, o aplicativo) não apaga; quem manda troca; vazio limpa.
    $this->put("/pos/{$id}", array_diff_key($dados, ['pedido_do_cliente' => 1]));
    expect(DB::table('transactions')->where('id', $id)->value('ref_no'))->toBe('PC-2026/001');
    $this->put("/pos/{$id}", ['pedido_do_cliente' => '12345678901234567890'] + $dados);
    $gravada = DB::table('transactions')->where('id', $id)->first();
    expect($gravada->ref_no)->toBe('123456789012345')->and((float) $gravada->final_total)->toBe(10.0);
    $this->put("/pos/{$id}", ['pedido_do_cliente' => ''] + $dados);
    expect(DB::table('transactions')->where('id', $id)->value('ref_no'))->toBe('');
});

it('UC-FNFE-144 · com outra coluna escolhida grava nela, e com a função desligada a venda não muda e a tela não mostra o campo', function () {
    FuncoesDoFiscal::definir($this->biz, ['pedido'], ['pedido_campo' => 'custom_field_2']);
    [$id] = vndVenda($this, ['pedido_do_cliente' => 'PC-7']);
    $v = DB::table('transactions')->where('id', $id)->first();
    expect($v->custom_field_2)->toBe('PC-7')->and($v->ref_no)->toBe('');
    $this->get('/sells/create')->assertOk()->assertInertia(fn ($p) => $p->component('Sells/Create')->where('pedidoDoCliente', true)->etc());

    FuncoesDoFiscal::definir($this->biz, []);
    [$id] = vndVenda($this, ['pedido_do_cliente' => 'PC-8']);
    $v = DB::table('transactions')->where('id', $id)->first();
    expect($v->ref_no)->toBe('')->and($v->custom_field_2)->toBeNull()->and(PedidoDoCliente::daVenda($v))->toBeNull();
    $this->get('/sells/create')->assertOk()->assertInertia(fn ($p) => $p->component('Sells/Create')->where('pedidoDoCliente', false)->etc());
    expect(PedidoDoCliente::paraGravar($this->biz + 1, ['pedido_do_cliente' => 'X']))->toBe([])
        ->and(PedidoDoCliente::paraGravar($this->biz, ['pedido_do_cliente' => ['x']]))->toBe([]);
});

it('UC-FNFE-145 · a prévia diz que falta o CPF ou CNPJ do cliente, e o estado por extenso não pede troca', function () {
    [$id] = vndVenda($this);
    $avisos = fn () => implode(' ', AvisosAntesDeEmitir::de(Transaction::findOrFail($id)));
    $mudar = fn (array $c) => DB::table('contacts')->where('id', $this->cliente)->update($c);
    expect($avisos())->not->toContain('CPF')->not->toContain('sigla');

    $mudar(['state' => 'Paraná']);
    expect($avisos())->not->toContain('troque por')->toContain('em PR'); // a nota lê PR: a cidade de SC é que não bate
    $mudar(['state' => 'SC', 'tax_number' => null, 'cpf_cnpj' => null]);
    // Sem documento a NF-e não sai: é recusa, e não aviso. No cliente genérico do balcão a saída é escolher o cliente.
    $recusa = function (string $modelo) use ($id): ?string {
        try {
            ClienteDaNfe::exigir(Transaction::findOrFail($id), $modelo);
        } catch (RuntimeException $e) {
            return RecusaDaNota::de($e, Transaction::findOrFail($id))['message'];
        }

        return null;
    };
    expect($avisos())->not->toContain('CPF')->and($recusa('55'))->toContain('sem CPF ou CNPJ')->and($recusa('65'))->toBeNull();
    $mudar(['is_default' => 1]);
    expect($recusa('55'))->toContain('Escolha o cliente na venda ou use a NFC-e');
    $mudar(['is_default' => 0, 'tax_number' => '529.982.247-25', 'zip_code' => '880']); // pii-allowlist (documento fictício)
    expect($recusa('55'))->toContain('CEP do cliente está incompleto');
    $mudar(['zip_code' => null]);
    expect($recusa('55'))->toBeNull();
});

it('UC-FNFE-146 · o painel diz o mês que contou, e o SPED não chama de entregue o que ninguém registrou', function () {
    $this->travelTo(now()->startOfMonth()->addDays(9)->setTime(10, 0));
    $painel = app(Modules\Fiscal\Http\Controllers\CockpitController::class);
    $contar = new ReflectionMethod($painel, 'computeKpis');
    expect($contar->invoke($painel, ['cert' => null, 'dfeCount' => 0])['mes'])->toBe(now()->format('Y-m'));

    $this->get('/fiscal/sped')->assertOk()->assertInertia(fn ($p) => $p->component('Fiscal/Sped')
        ->where('periodos', fn ($linhas) => collect($linhas)->pluck('status')->all() === ['aberto', 'pronto', 'fechado', 'fechado', 'fechado'])
        ->where('notice', fn (string $t) => ! preg_match('/MVP|PR #|Wave/', $t))->etc());
});
