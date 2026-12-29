<?php

declare(strict_types=1);

use App\Services\Estoque\ConsultasDeEstoque;
use App\Services\Loja\Remanejamento;
use App\Services\Loja\SaldoDoCanal;
use App\Services\Sells\CancelamentoDaVenda;
use App\Services\Suprimentos\LocalForaDaVenda;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Utils\ProductUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Compras\Services\CurvaAbcReposicao;
use Modules\Compras\Services\NecessidadeDeCompra;
use Modules\Compras\Services\RequisicaoEstoqueMinimoService;
use Tests\Support\EstoqueFixture;
use Tests\Support\FabricacaoFixture as F;
use Tests\Support\PainelDeSuprimentos as Painel;
use Tests\Support\SuprimentosFixture as S;

/**
 * O depósito de defeito: o que está nele não se vende, não se repõe e não vai para a loja (US-ESTOQUE-020, UC-SUPRI-80 a 84).
 * Empresa 98, vizinha 99 (ADR 0358). As vendas entram pelas rotas que as telas usam.
 *
 * @covers-us US-ESTOQUE-020
 */
uses(DatabaseTransactions::class);

const LNV_PODE = ['purchase.view', 'purchase.create', 'purchase.update', 'business_settings.access', 'sell.create', 'sell.update', 'sell.view', 'sell.delete',
    'direct_sell.access', 'direct_sell.view', 'direct_sell.update', 'direct_sell.delete', 'quotation.update'];

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    Http::fake();
    Queue::fake();
    $this->quem = S::entrar($this, LNV_PODE);
    $this->loja = S::local();
    $this->defeito = S::local();
    $this->cliente = (int) DB::table('contacts')->insertGetId(['business_id' => S::BIZ, 'type' => 'customer', 'name' => 'Cliente fictício', 'mobile' => '48900000000',
        'contact_id' => 'LNV-'.uniqid(), 'created_by' => $this->quem->id, 'created_at' => now(), 'updated_at' => now()]);
    // A blusa do caso: 8 na loja; 1 voltou com defeito e está no depósito.
    $this->blusa = S::produtoComSaldo($this->loja, 8);
    S::lote($this->blusa, $this->defeito, 1);
    EstoqueFixture::setStock($this->blusa, 0, $this->defeito, 1);
});

function lnvMarcar(object $t): void
{
    Painel::ligar(LocalForaDaVenda::REGRA);
    Painel::agir($t, 'deposito/nao-vendem', $t->defeito, 'marcar')->assertOk();
}

function lnvMarcas(int $local): int
{
    return DB::table(LocalForaDaVenda::TABELA)->where('location_id', $local)->count();
}

/** O que a rotina das 6h30 pediria agora para a blusa, por local; desfaz no fim. @return array<int, float> */
function lnvRequisicao(object $t): array
{
    request()->setLaravelSession(session()->driver()); // a rotina é chamada fora de uma tela
    DB::beginTransaction();
    $rotina = app(RequisicaoEstoqueMinimoService::class);
    $rotina->definir(S::BIZ, true);
    $rotina->gerar(S::BIZ);
    $pediu = DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', S::BIZ)->where('t.type', 'purchase_requisition')
        ->where('l.variation_id', $t->blusa->variationId())->orderBy('t.location_id')->pluck('l.quantity', 't.location_id')->map(fn ($q) => (float) $q)->all();
    DB::rollBack();

    return $pediu;
}

/** O que o plano manda comprar da blusa, por local. @return array<int, float> */
function lnvPlano(object $t): array
{
    $falta = [];
    foreach (Painel::linhas($t, 'planejamento/plano') as $id => $l) {
        [$local, $variacao] = array_map('intval', explode('-', (string) $id));
        if ($variacao === $t->blusa->variationId()) {
            $falta[$local] = (float) $l['falta'];
        }
    }
    ksort($falta);

    return $falta;
}

/** Venda ou orçamento novo pela tela. Devolve o id, ou 0 se foi recusado. */
function lnvVender(object $t, int $local, int $qtd = 1, string $situacao = 'final'): int
{
    $antes = (int) DB::table('transactions')->max('id');
    $t->post('/pos', ['location_id' => $local, 'contact_id' => $t->cliente, 'transaction_date' => now()->format('d/m/Y H:i'), 'status' => $situacao, 'invoice_scheme_id' => null, 'invoice_no' => '',
        'pay_term_number' => '', 'pay_term_type' => 'days', 'tax_rate_id' => null,
        'products' => [['product_id' => $t->blusa->productId, 'variation_id' => $t->blusa->variationId(), 'quantity' => $qtd, 'unit_price' => 20, 'unit_price_inc_tax' => 20, 'item_tax' => 0,
            'tax_id' => null, 'line_discount_type' => 'fixed', 'line_discount_amount' => 0, 'enable_stock' => 1, 'product_type' => 'single']],
        'payment' => [['amount' => 20 * $qtd, 'method' => 'cash', 'paid_on' => '', 'account_id' => null, 'note' => '']], 'discount_type' => 'fixed', 'discount_amount' => 0, 'rp_redeemed' => 0,
        'rp_redeemed_amount' => '0.00', 'is_direct_sale' => 1, 'is_recurring' => 0, 'commission_agent' => null, 'sale_note' => '', 'staff_note' => '', 'shipping_details' => '', 'shipping_address' => '',
        'shipping_charges' => 0, 'shipping_status' => '', 'delivered_to' => '', 'final_total' => 20 * $qtd]);

    return (int) DB::table('transactions')->where('business_id', S::BIZ)->whereIn('type', ['sell', 'sales_order'])->where('id', '>', $antes)->value('id');
}

/** Venda (já baixada) ou orçamento que existia antes da marca. @return array{id: int, item: int} */
function lnvAntiga(object $t, int $local, float $qtd, string $situacao = 'final'): array
{
    $id = (int) DB::table('transactions')->insertGetId(['business_id' => S::BIZ, 'location_id' => $local, 'contact_id' => $t->cliente, 'type' => 'sell', 'status' => $situacao,
        'sub_status' => $situacao === 'draft' ? 'quotation' : null, 'is_quotation' => $situacao === 'draft' ? 1 : 0, 'is_direct_sale' => 1, 'payment_status' => 'due', 'invoice_no' => 'LNV-'.substr(uniqid(), -8),
        'transaction_date' => now()->startOfMinute(), 'discount_type' => 'fixed', 'discount_amount' => 0, 'shipping_charges' => 0, 'total_before_tax' => $qtd * 20, 'final_total' => $qtd * 20,
        'created_by' => $t->quem->id, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $item = (int) DB::table('transaction_sell_lines')->insertGetId(['transaction_id' => $id, 'product_id' => $t->blusa->productId, 'variation_id' => $t->blusa->variationId(), 'quantity' => $qtd, 'quantity_returned' => 0,
        'unit_price_before_discount' => 20, 'unit_price' => 20, 'unit_price_inc_tax' => 20, 'item_tax' => 0, 'line_discount_type' => 'fixed', 'line_discount_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
    if ($situacao === 'final') {
        $lote = (int) DB::table('purchase_lines as l')->join('transactions as c', 'c.id', '=', 'l.transaction_id')->where('c.location_id', $local)->where('l.variation_id', $t->blusa->variationId())->orderByDesc('l.id')->value('l.id');
        DB::table('transaction_sell_lines_purchase_lines')->insert(['sell_line_id' => $item, 'purchase_line_id' => $lote, 'quantity' => $qtd, 'qty_returned' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('purchase_lines')->where('id', $lote)->increment('quantity_sold', $qtd);
        DB::table('variation_location_details')->where('variation_id', $t->blusa->variationId())->where('location_id', $local)->decrement('qty_available', $qtd);
    }

    return ['id' => $id, 'item' => $item];
}

/** Salva pela tela Editar venda; devolve 1 (salvou) ou 0 (recusou). */
function lnvEditar(object $t, array $v, float $qtd, ?int $local = null, ?string $situacao = null): int
{
    $venda = DB::table('transactions')->where('id', $v['id'])->first();
    $pt = fn ($n) => number_format((float) $n, 4, ',', '');
    $t->put("/pos/{$v['id']}", ['transaction_date' => (string) $venda->transaction_date, 'contact_id' => $t->cliente, 'location_id' => $local ?? (int) $venda->location_id, 'status' => $situacao ?? $venda->status,
        'discount_type' => 'fixed', 'discount_amount' => $pt(0), 'tax_rate_id' => null, 'shipping_charges' => $pt(0), 'calcular_total_no_servidor' => 1,
        'products' => [['transaction_sell_lines_id' => $v['item'], 'product_id' => $t->blusa->productId, 'variation_id' => $t->blusa->variationId(), 'quantity' => $pt($qtd), 'unit_price' => $pt(20),
            'unit_price_inc_tax' => $pt(20), 'item_tax' => $pt(0), 'tax_id' => null, 'line_discount_amount' => $pt(0), 'line_discount_type' => 'fixed']]]);

    return (int) data_get(session('status'), 'success', 0);
}

it('UC-SUPRI-80 · 8 na loja e 1 com defeito no depósito, mínimo 10: compra 2 para a loja e 0 para o depósito, não 9', function () {
    F::alerta($this->blusa, 10);
    Painel::ligar('plano_de_compra_e_producao');
    $antes = [$this->loja => 2.0, $this->defeito => 9.0];
    $valor = fn () => (float) app(ConsultasDeEstoque::class)->situacao(S::BIZ, [$this->loja, $this->defeito])->where('variation_id', $this->blusa->variationId())->sum('valor');
    $naNecessidade = fn () => collect(app(NecessidadeDeCompra::class)->listar(S::BIZ))->where('variation_id', $this->blusa->variationId())->pluck('necessidade', 'location_id')->map(fn ($q) => (float) $q)->sortKeys()->all();
    $noAlerta = fn () => app(ProductUtil::class)->getProductAlert(S::BIZ)->where('p.id', $this->blusa->productId)->get()->count();

    // Regra desligada, e depois ligada sem nenhum local marcado: tudo como sempre foi.
    expect(lnvRequisicao($this))->toBe($antes)->and(lnvPlano($this))->toBe($antes)->and($naNecessidade())->toBe($antes)->and($valor())->toBe(90.0);
    Painel::ligar(LocalForaDaVenda::REGRA);
    expect(lnvRequisicao($this))->toBe($antes)->and(lnvPlano($this))->toBe($antes);
    expect($noAlerta())->toBe(2);

    lnvMarcar($this);

    // Dois caminhos independentes: a rotina das 6h30 e o plano. 10 − 8 = 2 na loja; nada no depósito.
    expect(lnvRequisicao($this))->toBe([$this->loja => 2.0])->and(lnvPlano($this))->toBe([$this->loja => 2.0])->and($naNecessidade())->toBe([$this->loja => 2.0])
        ->and($noAlerta())->toBe(1);
    Painel::agir($this, 'planejamento/plano', "{$this->defeito}-{$this->blusa->variationId()}", 'comprar', ['quantidade' => 9])->assertStatus(422);
    // A peça segue no saldo e no valor: 8 × 10 + 1 × 10.
    expect($valor())->toBe(90.0)->and(S::saldo($this->blusa, $this->defeito))->toBe(1.0);

    // Desligar a regra devolve tudo ao que era, sem apagar a marca.
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, LocalForaDaVenda::REGRA, null);
    expect(lnvRequisicao($this))->toBe($antes)->and(lnvMarcas($this->defeito))->toBe(1);
});

it('UC-SUPRI-80 · curva ABC: o bloqueado dentro do depósito que não vende não é descontado duas vezes', function () {
    lnvVender($this, $this->loja);
    $vid = $this->blusa->variationId();
    EstoqueFixture::guardarEm(S::BIZ, $this->loja, $vid, 2);
    EstoqueFixture::guardarEm(S::BIZ, $this->defeito, $vid, 1);
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'enderecos_do_estoque', true);
    $item = fn () => collect(app(CurvaAbcReposicao::class)->calcular(S::BIZ, today(), today(), 30)['itens'])->firstWhere('variation_id', $vid);

    // Vende 1 por dia, para 30 dias. Todos os locais: 7 + 1 no saldo, 2 + 1 bloqueados, sobram 5: 30 − 5 = 25.
    expect($item())->toMatchArray(['estoque' => 8.0, 'sugestao' => 25.0]);

    lnvMarcar($this);
    // Só a loja: 7 no saldo, 2 bloqueados, sobram 5: 25 de novo. Descontar também o do depósito daria 26.
    expect($item())->toMatchArray(['estoque' => 7.0, 'sugestao' => 25.0]);
});

it('UC-SUPRI-81 · venda nova, orçamento novo e orçamento que vira venda são recusados no servidor, com o motivo, sem mexer no estoque', function () {
    $orcamento = lnvAntiga($this, $this->defeito, 1, 'draft');
    lnvMarcar($this);

    expect(lnvVender($this, $this->defeito))->toBe(0)->and((string) data_get(session('status'), 'msg'))->toContain('não vende')
        ->and(lnvVender($this, $this->defeito, 1, 'draft'))->toBe(0)->and((string) data_get(session('status'), 'msg'))->toContain('não vende');
    $this->get("/sells/convert-to-draft/{$orcamento['id']}")->assertStatus(302);
    expect((string) data_get(session('status'), 'msg'))->toContain('não vende')->and(DB::table('transactions')->where('id', $orcamento['id'])->value('status'))->toBe('draft')
        ->and(lnvEditar($this, $orcamento, 1, null, 'final'))->toBe(0)->and(DB::table('transactions')->where('id', $orcamento['id'])->value('status'))->toBe('draft')
        ->and(S::saldo($this->blusa, $this->defeito))->toBe(1.0);

    // Da loja vende como sempre; trocar a venda dela para o depósito é recusado.
    $venda = lnvVender($this, $this->loja, 2);
    expect($venda)->toBeGreaterThan(0, 'não gravou: '.json_encode(session('status'), JSON_UNESCAPED_UNICODE))->and(S::saldo($this->blusa, $this->loja))->toBe(6.0);
    // A que ainda não foi paga pode ser editada; a paga já é recusada por outro motivo.
    $aberta = lnvAntiga($this, $this->loja, 2);
    $item = $aberta['item'];
    expect(lnvEditar($this, $aberta, 3, $this->defeito))->toBe(0)->and((string) data_get(session('status'), 'msg'))->toContain('não vende')
        ->and((float) DB::table('transaction_sell_lines')->where('id', $item)->value('quantity'))->toBe(2.0)->and(S::saldo($this->blusa, $this->defeito))->toBe(1.0);
});

it('UC-SUPRI-81 · com a regra desligada, ou depois de "voltar a vender", o depósito vende como antes', function () {
    lnvMarcar($this);
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, LocalForaDaVenda::REGRA, null);
    expect(lnvVender($this, $this->defeito))->toBeGreaterThan(0)->and(S::saldo($this->blusa, $this->defeito))->toBe(0.0);

    EstoqueFixture::setStock($this->blusa, 0, $this->defeito, 1);
    S::lote($this->blusa, $this->defeito, 1);
    Painel::ligar(LocalForaDaVenda::REGRA);
    expect(lnvVender($this, $this->defeito))->toBe(0);
    Painel::agir($this, 'deposito/nao-vendem', $this->defeito, 'voltar')->assertOk();
    expect(lnvVender($this, $this->defeito))->toBeGreaterThan(0);
});

it('UC-SUPRI-82 · a venda que já existia salva igual, diminui e cancela uma vez só; levar mais é recusado', function () {
    S::lote($this->blusa, $this->defeito, 5);
    EstoqueFixture::setStock($this->blusa, 0, $this->defeito, 6);
    $v = lnvAntiga($this, $this->defeito, 3);
    expect(S::saldo($this->blusa, $this->defeito))->toBe(3.0);
    lnvMarcar($this);

    expect(lnvEditar($this, $v, 3))->toBe(1)->and(S::saldo($this->blusa, $this->defeito))->toBe(3.0);
    expect(lnvEditar($this, $v, 4))->toBe(0)->and((string) data_get(session('status'), 'msg'))->toContain('não vende')
        ->and((float) DB::table('transaction_sell_lines')->where('id', $v['item'])->value('quantity'))->toBe(3.0)->and(S::saldo($this->blusa, $this->defeito))->toBe(3.0);
    expect(lnvEditar($this, $v, 2))->toBe(1)->and(S::saldo($this->blusa, $this->defeito))->toBe(4.0);

    // 6 que havia − 2 vendidas = 4; cancelar devolve as 2.
    app(CancelamentoDaVenda::class)->aplicar(S::BIZ, $v['id'], 'cliente desistiu');
    expect(S::saldo($this->blusa, $this->defeito))->toBe(6.0);
    try {
        app(CancelamentoDaVenda::class)->aplicar(S::BIZ, $v['id'], 'de novo');
    } catch (\Throwable) {
        // recusar a segunda vez também serve; o que importa é o saldo
    }
    expect(S::saldo($this->blusa, $this->defeito))->toBe(6.0);
});

it('UC-SUPRI-83 · a peça com defeito não é sobra para a loja nem saldo do canal, e o depósito continua recebendo', function () {
    Painel::ligar('reposicao_entre_filiais', 'limites_por_filial');
    DB::table('estoque_limites')->insert(['business_id' => S::BIZ, 'location_id' => $this->loja, 'variation_id' => $this->blusa->variationId(), 'minimo' => 10, 'ponto' => 10, 'maximo' => 10,
        'created_by' => $this->quem->id, 'created_at' => now(), 'updated_at' => now()]);
    $id = "{$this->defeito}-{$this->loja}-{$this->blusa->variationId()}";
    expect(Painel::linhas($this, 'planejamento/entre-filiais')[$id])->toMatchArray(['falta' => 2, 'quantidade' => 1]);

    // Entre lojas: a loja zerada que vendeu receberia a peça do depósito.
    $zerada = S::local();
    F::venda($this->blusa, $zerada, 1, now()->subDays(3));
    $lojas = [$this->defeito => 'Depósito', $zerada => 'Loja 2'];
    expect(app(Remanejamento::class)->sugerir(S::BIZ, $lojas, 30))->toHaveCount(1)
        ->and(app(SaldoDoCanal::class)->paraEnviar(S::BIZ, 'woocommerce', $this->defeito, $this->blusa->variationId(), 1.0))->toBe(1.0);

    lnvMarcar($this);

    expect(Painel::linhas($this, 'planejamento/entre-filiais'))->not->toHaveKey($id)
        ->and(app(Remanejamento::class)->sugerir(S::BIZ, $lojas, 30))->toBe([])
        ->and(app(SaldoDoCanal::class)->paraEnviar(S::BIZ, 'woocommerce', $this->defeito, $this->blusa->variationId(), 1.0))->toBe(0.0);
    Painel::agir($this, 'planejamento/entre-filiais', $id, 'transferir', ['quantidade' => 1])->assertStatus(422);

    // Mandar mais uma peça com defeito para lá, e dar baixa por ajuste, seguem livres.
    $this->post('/stock-transfers', S::transferencia($this->loja, $this->defeito, $this->blusa, '1'))->assertRedirect();
    expect([S::saldo($this->blusa, $this->loja), S::saldo($this->blusa, $this->defeito)])->toBe([7.0, 2.0]);
    $this->post('/stock-adjustments', S::ajuste($this->defeito, $this->blusa, '1'))->assertRedirect();
    expect(S::saldo($this->blusa, $this->defeito))->toBe(1.0);
});

it('UC-SUPRI-84 · marcar: só com a regra ligada, a permissão e o local da pessoa; repetir não duplica; o último local que vende não pode', function () {
    Painel::agir($this, 'deposito/nao-vendem', $this->defeito, 'marcar')->assertNotFound();
    Painel::ligar(LocalForaDaVenda::REGRA);

    $vizinho = S::local(S::VIZINHA);
    Painel::agir($this, 'deposito/nao-vendem', $vizinho, 'marcar')->assertStatus(422);
    expect(lnvMarcas($vizinho))->toBe(0)->and(array_keys(Painel::linhas($this, 'deposito/nao-vendem')))->not->toContain($vizinho);

    S::entrar($this, ['purchase.view', 'purchase.update']);
    Painel::agir($this, 'deposito/nao-vendem', $this->defeito, 'marcar')->assertForbidden();
    S::entrar($this, LNV_PODE, [$this->loja]);
    Painel::agir($this, 'deposito/nao-vendem', $this->defeito, 'marcar')->assertStatus(422);
    expect(lnvMarcas($this->defeito))->toBe(0);

    S::entrar($this, LNV_PODE);
    Painel::agir($this, 'deposito/nao-vendem', $this->defeito, 'marcar')->assertOk();
    Painel::agir($this, 'deposito/nao-vendem', $this->defeito, 'marcar')->assertOk();
    expect(lnvMarcas($this->defeito))->toBe(1)->and(Painel::linhas($this, 'deposito/nao-vendem')[$this->defeito]['situacao'][0])->toBe('Não vende');

    // A marca de uma empresa não vale na outra, mesmo com a regra ligada lá.
    app(RegrasDeSuprimentos::class)->definir(S::VIZINHA, LocalForaDaVenda::REGRA, true);
    expect(app(LocalForaDaVenda::class)->locais(S::VIZINHA))->toBe([])->and(app(LocalForaDaVenda::class)->recusa(S::VIZINHA, $this->defeito))->toBeNull();

    // Só a loja continua vendendo: ela não pode ser marcada.
    DB::table('business_locations')->where('business_id', S::BIZ)->whereNotIn('id', [$this->loja, $this->defeito])->update(['is_active' => 0]);
    Painel::agir($this, 'deposito/nao-vendem', $this->loja, 'marcar')->assertStatus(422);
    expect(lnvMarcas($this->loja))->toBe(0);
});
