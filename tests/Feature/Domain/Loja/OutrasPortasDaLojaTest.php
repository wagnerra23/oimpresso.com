<?php

declare(strict_types=1);
// Cobre UC-VLOJ-776, 777 e 778 (as portas que ainda gravavam na loja que a pessoa não tem: despesa, integração, pedido, estoque e venda).

use App\Services\Loja\LojaDoUsuario;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Chave `conferir_loja_ao_gravar`. Em cada porta, a mesma pessoa, que só tem a loja A, mexe em algo da loja B.
 *
 * CONFERÊNCIA: o retrato da loja B (lançamentos, linhas, pagamentos, saldo, turnos e remessas) antes e depois. Ligada, os dois retratos são
 * iguais; desligada, mudam: prova de que o pedido do teste é um que grava, e de que sem a chave nada mudou.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    if (! file_exists(storage_path('oauth-public.key'))) {
        \Illuminate\Support\Facades\Artisan::call('passport:keys', ['--force' => true]);
    }
    $this->travelTo(now()->setTime(14, 0));
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->a = EstoqueFixture::locationId($this->biz, '-POR-A-'.uniqid());
    $this->b = EstoqueFixture::locationId($this->biz, '-POR-B-'.uniqid());
    DB::table('business_locations')->where('id', $this->b)->update(['name' => 'Loja B '.uniqid()]);
    $this->papel = ['sell.create', 'sell.view', 'direct_sell.view', 'direct_sell.access', 'sell.update', 'sell.delete', 'direct_sell.delete', 'sell.payments', 'access_shipping', 'access_sell_return',
        'expense.add', 'expense.edit', 'expense.delete', 'all_expense.access', 'purchase.create', 'purchase.update', 'purchase.delete', 'purchase.view', 'purchase_order.delete', 'purchase_requisition.delete',
        'product.opening_stock', 'quotation.update', 'quotation.view_all', 'draft.view_all', 'stock_report.view', 'view_cash_register', 'close_cash_register'];
    $this->daA = Lojas::daLoja($this->usuarioComPermissoes($this->papel, $this->empresa), [$this->a]);
    $this->dona = $this->usuarioComPermissoes([...$this->papel, 'access_all_locations'], $this->empresa);
    $this->cliente = Lojas::contato($this->biz, (int) $this->dona->id, 'customer');
    $this->fornecedor = Lojas::contato($this->biz, (int) $this->dona->id, 'supplier');
    $this->peca = EstoqueFixture::singleProduct($this->biz);
    foreach ([$this->a, $this->b] as $loja) {
        Lojas::abastecer($this->peca, 0, $loja, 20);
    }
    $this->ligar = fn (bool $sim = true) => app(RegrasDaLoja::class)->definir($this->biz, 'conferir_loja_ao_gravar', $sim);
    $this->ajax = ['X-Requested-With' => 'XMLHttpRequest'];
    $this->lancar = fn (string $tipo, int $loja, array $mais = []): int => (int) DB::table('transactions')->insertGetId($mais + ['business_id' => $this->biz, 'location_id' => $loja, 'type' => $tipo, 'status' => 'final',
        'payment_status' => 'due', 'ref_no' => 'POR-'.uniqid(), 'transaction_date' => now()->subDay(), 'final_total' => 40, 'total_before_tax' => 40, 'contact_id' => $this->fornecedor, 'created_by' => $this->dona->id,
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $this->linha = fn (int $t, array $mais = []): int => (int) DB::table('purchase_lines')->insertGetId($mais + ['transaction_id' => $t, 'product_id' => $this->peca->productId, 'variation_id' => $this->peca->variationId(),
        'quantity' => 4, 'purchase_price' => 10, 'purchase_price_inc_tax' => 10, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $this->vender = function (int $loja, array $mais = []): int {
        Lojas::entrar($this, $this->dona);
        $antes = (int) DB::table('transactions')->max('id');
        $this->post('/pos', Lojas::venda($this->peca, 0, $loja, $this->cliente, 2, $mais));

        return (int) DB::table('transactions')->where('id', '>', $antes)->where('type', 'sell')->value('id');
    };
    /** Tudo o que a loja tem gravado. */
    $this->retrato = function (int $loja): string {
        $limpo = fn ($linhas) => $linhas->map(fn ($l) => array_diff_key((array) $l, ['updated_at' => 1]))->all();
        $ids = DB::table('transactions')->where('location_id', $loja)->pluck('id');

        return (string) json_encode([
            $limpo(DB::table('transactions')->where('location_id', $loja)->orderBy('id')->get()), $limpo(DB::table('purchase_lines')->whereIn('transaction_id', $ids)->orderBy('id')->get()),
            $limpo(DB::table('transaction_payments')->whereIn('transaction_id', $ids)->orderBy('id')->get()), EstoqueFixture::currentStock($this->peca, 0, $loja),
            DB::table('cash_registers')->where('location_id', $loja)->count(), DB::table('consignacao_remessas')->where('location_id', $loja)->count(),
        ]);
    };
    /** Prepara o que a porta precisa na loja `$l` e devolve o pedido, para fazer depois. */
    $this->porta = function (string $qual, int $l): callable {
        $data = now()->format('d/m/Y H:i');
        $despesa = ['location_id' => $l, 'final_total' => '30,00', 'transaction_date' => $data, 'ref_no' => ''];
        $api = function (string $metodo, string $rota, array $corpo) {
            session()->flush(); // a integração não tem sessão
            Passport::actingAs($this->daA, [], 'api');
            $r = $this->json($metodo, '/connector/api/'.$rota, $corpo);
            auth()->shouldUse('web'); // o Passport trocou a guarda padrão

            return $r;
        };
        switch ($qual) {
            case 'despesa nova': return fn () => $this->post('/expenses', $despesa + ['payment' => [['method' => 'cash', 'amount' => '30,00', 'paid_on' => $data, 'note' => '']]]);
            case 'despesa nova na janela': return fn () => $this->post('/expenses', $despesa + ['payment' => [['method' => 'cash', 'amount' => '30,00', 'paid_on' => $data, 'note' => '']]], $this->ajax);
            case 'despesa mudada':
                $id = ($this->lancar)('expense', $l, ['payment_status' => 'paid']);

                return fn () => $this->put("/expenses/{$id}", ['final_total' => '4,00', 'transaction_date' => $data]);
            case 'despesa excluída':
                $id = ($this->lancar)('expense', $l);

                return fn () => $this->delete("/expenses/{$id}", [], $this->ajax);
            case 'despesa nova pela integração': return fn () => $api('POST', 'expense', ['final_total' => 30, 'transaction_date' => now()->format('Y-m-d H:i:s')] + $despesa);
            case 'despesa mudada pela integração':
                $id = ($this->lancar)('expense', $l);

                return fn () => $api('PUT', "expense/{$id}", ['final_total' => 4]);
            case 'entrega pela integração':
                $id = ($this->vender)($l);

                return fn () => $api('POST', 'update-shipping-status', ['id' => $id, 'shipping_status' => 'delivered', 'delivered_to' => 'Fulana Fictícia']);
            case 'devolução pela integração':
                $id = ($this->vender)($l);
                $linha = (int) DB::table('transaction_sell_lines')->where('transaction_id', $id)->value('id');

                return fn () => $api('POST', 'sell-return', ['transaction_id' => $id, 'discount_type' => 'fixed', 'discount_amount' => 0,
                    'products' => [['sell_line_id' => $linha, 'quantity' => 1, 'unit_price_inc_tax' => 20]]]);
            case 'turno': return fn () => $this->post('/cash-register', ['amount' => '100,00', 'location_id' => $l]);
            case 'turno pela integração': return fn () => $api('POST', 'cash-register', ['location_id' => $l, 'initial_amount' => 100, 'status' => 'open']);
            case 'pedido de compra excluído':
                $id = ($this->lancar)('purchase_order', $l, ['status' => 'ordered']);

                return fn () => $this->delete("/purchase-order/{$id}", [], $this->ajax);
            case 'requisição excluída':
                $id = ($this->lancar)('purchase_requisition', $l, ['status' => 'ordered']);

                return fn () => $this->delete("/purchase-requisition/{$id}", [], $this->ajax);
            case 'devolução de compra excluída':
                $id = ($this->lancar)('purchase_return', $l);
                ($this->linha)($id, ['quantity' => 0, 'quantity_returned' => 3]);

                return fn () => $this->delete("/purchase-return/{$id}", [], $this->ajax);
            case 'devolução de compra mudada':
                $id = ($this->lancar)('purchase_return', $l);
                $linha = ($this->linha)($id, ['quantity' => 0, 'quantity_returned' => 3]);

                return fn () => $this->post('/purchase-return/update', ['purchase_return_id' => $id, 'contact_id' => $this->fornecedor, 'transaction_date' => $data, 'ref_no' => 'MUDEI', 'tax_id' => null,
                    'products' => [['purchase_line_id' => $linha, 'product_id' => $this->peca->productId, 'variation_id' => $this->peca->variationId(), 'quantity' => '2', 'unit_price' => '10,00', 'enable_stock' => 1]]]);
            case 'ajuste excluído':
                $id = ($this->lancar)('stock_adjustment', $l, ['adjustment_type' => 'normal']);
                DB::table('stock_adjustment_lines')->insert(['transaction_id' => $id, 'product_id' => $this->peca->productId, 'variation_id' => $this->peca->variationId(), 'quantity' => 2, 'unit_price' => 10, 'created_at' => now(), 'updated_at' => now()]);

                return fn () => $this->delete("/stock-adjustments/{$id}", [], $this->ajax);
            case 'peça vencida descartada':
                $linha = (int) DB::table('purchase_lines as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')->where('t.location_id', $l)->value('p.id');

                return fn () => $this->get("/stock-adjustments/remove-expired-stock/{$linha}", $this->ajax);
            case 'validade do lote':
                $linha = (int) DB::table('purchase_lines as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')->where('t.location_id', $l)->value('p.id');

                return fn () => $this->post('/reports/stock-expiry-update', ['purchase_line_id' => $linha, 'exp_date' => now()->addYear()->format('d/m/Y')], $this->ajax);
            case 'estoque inicial por planilha':
                $sku = DB::table('variations')->where('id', $this->peca->variationId())->value('sub_sku');
                $nome = DB::table('business_locations')->where('id', $l)->value('name');

                return fn () => $this->withSession(['financial_year' => ['start' => now()->startOfYear()->toDateString()]])->post('/import-opening-stock/store', ['products_csv' => UploadedFile::fake()->createWithContent('e.csv', "sku,local,qtd,custo,lote,validade\n{$sku},{$nome},5,12.5,,\n")]);
            case 'orçamento vira venda':
                $id = ($this->vender)($l, ['status' => 'quotation', 'payment' => []]);

                return fn () => $this->get("/sells/convert-to-draft/{$id}");
            case 'orçamento vira proforma':
                $id = ($this->vender)($l, ['status' => 'quotation', 'payment' => []]);

                return fn () => $this->get("/sells/convert-to-proforma/{$id}");
            case 'orçamento copiado':
                $id = ($this->vender)($l, ['status' => 'quotation', 'payment' => []]);

                return fn () => $this->get("/sells/copy-quotation/{$id}", $this->ajax);
            case 'venda copiada':
                $id = ($this->vender)($l);

                return fn () => $this->get("/sells/duplicate/{$id}");
            case 'comissão dividida':
                $id = ($this->vender)($l);

                return fn () => $this->patchJson("/sells/{$id}/commission-split", ['commission_split' => ['mecanico_id' => $this->daA->id, 'mecanico_pct' => 60, 'balcao_id' => $this->dona->id, 'balcao_pct' => 40]]);
            case 'assinatura parada':
                $id = ($this->vender)($l);
                DB::table('transactions')->where('id', $id)->update(['is_recurring' => 1]);

                return fn () => $this->get("/toggle-subscription/{$id}", $this->ajax);
            case 'vale da devolução':
                $venda = ($this->vender)($l);
                $id = ($this->lancar)('sell_return', $l, ['return_parent_id' => $venda, 'contact_id' => $this->cliente]);

                return fn () => $this->postJson("/sell-return/{$id}/vale-troca");
        }
        throw new InvalidArgumentException($qual);
    };
});

const VLOJ_PORTAS = ['despesa nova', 'despesa nova na janela', 'despesa mudada', 'despesa excluída', 'despesa nova pela integração', 'despesa mudada pela integração', 'entrega pela integração', 'devolução pela integração',
    'turno', 'turno pela integração', 'pedido de compra excluído', 'requisição excluída', 'devolução de compra excluída', 'devolução de compra mudada', 'ajuste excluído', 'peça vencida descartada', 'validade do lote',
    'estoque inicial por planilha', 'orçamento vira venda', 'orçamento vira proforma', 'orçamento copiado', 'venda copiada', 'comissão dividida', 'assinatura parada', 'vale da devolução'];

it('UC-VLOJ-776 · chave ligada: quem só tem a loja A não muda nada da loja B, e na A segue', function (string $qual) {
    foreach ([$this->b, $this->a] as $loja) {
        $pedido = ($this->porta)($qual, $loja);
        ($this->ligar)();
        Lojas::entrar($this, $this->daA);
        $antes = ($this->retrato)($loja);
        $r = $pedido();
        if ($loja === $this->b) {
            expect(($this->retrato)($loja))->toBe($antes)->and($r->status())->toBeLessThan(500);
            // A recusa diz o motivo: no corpo, no aviso da sessão ou na página do 403.
            $texto = $r->getContent().json_encode([session('status'), session('errors')?->all(), session('notification')], JSON_UNESCAPED_UNICODE).($r->exception?->getMessage() ?? '');
            expect(str_contains(json_decode('"'.str_replace(['"', "\n"], ['\"', ' '], $texto).'"') ?? $texto, 'não tem permissão para gravar nesta loja') || str_contains($texto, 'para gravar nesta loja'))->toBeTrue(mb_substr($texto, 0, 600));
        } else {
            expect(($this->retrato)($loja))->not->toBe($antes, mb_substr((string) $r->getContent(), 0, 600));
        }
    }
})->with(VLOJ_PORTAS);

it('UC-VLOJ-777 · chave desligada: grava na loja B como antes', function (string $qual) {
    $pedido = ($this->porta)($qual, $this->b);
    Lojas::entrar($this, $this->daA);
    $antes = ($this->retrato)($this->b);
    $r = $pedido();
    expect(($this->retrato)($this->b))->not->toBe($antes, mb_substr((string) $r->getContent().json_encode(session('status')), 0, 600));
})->with(VLOJ_PORTAS);

it('UC-VLOJ-778 · a despesa da loja A não muda para a loja B, e loja de outra empresa não entra nem com a chave desligada', function () {
    $id = ($this->lancar)('expense', $this->a);
    $mudar = fn (int $loja) => $this->put("/expenses/{$id}", ['location_id' => $loja, 'final_total' => '40,00', 'transaction_date' => now()->format('d/m/Y H:i')]);
    $onde = fn () => (int) DB::table('transactions')->where('id', $id)->value('location_id');
    ($this->ligar)();
    Lojas::entrar($this, $this->daA);
    $mudar($this->b)->assertSessionHas('status.msg', LojaDoUsuario::MENSAGEM);
    expect($onde())->toBe($this->a);
    ($this->ligar)(false);
    $vizinha = EstoqueFixture::locationId((int) $this->seededSupportClientTenant()->id, '-POR-V');
    $mudar($vizinha);
    expect($onde())->toBe($this->a);
    $mudar($this->b);
    expect($onde())->toBe($this->b);
});
