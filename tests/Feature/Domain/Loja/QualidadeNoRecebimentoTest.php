<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Compras\Services\QualidadeDaCompra;
use Tests\Support\CenarioDeColecao as Colecao;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Qualidade no recebimento por amostra (chave `qualidade_no_recebimento`), pelas rotas de /loja/qualidade.
 *
 * CONTA À MÃO (amostra de 10%, peça a 10,00): chegam 20 M e 15 P
 *   M: olhar 2, 1 com defeito, lote reprovado → 20 saem do estoque     P: olhar 2, 1 com defeito, só o defeito → sai 1, ficam 14
 *   devolução ao fornecedor: (20 + 1) × 10,00 = 210,00
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->loja = EstoqueFixture::locationId($this->biz, '-QUA-'.uniqid());
    $this->estoquista = $this->usuarioComPermissoes(['access_all_locations', 'purchase.create', 'purchase.update', 'purchase.view', 'sell.create', 'direct_sell.access'], $this->empresa);
    app(RegrasDaLoja::class)->definir($this->biz, 'qualidade_no_recebimento', 10);
    Lojas::entrar($this, $this->estoquista);
    $this->peca = Colecao::peca($this->biz, 'Polo QUA '.uniqid(), null, ['M', 'P']);
    [$m, $p] = array_column($this->peca->variations, 'variation_id');
    $linha = fn (int $v, int $q) => ['product_id' => $this->peca->productId, 'variation_id' => $v, 'quantity' => (string) $q, 'pp_without_discount' => '10', 'discount_percent' => '0', 'item_tax' => '0', 'tax_id' => '', 'purchase_price' => '10', 'purchase_price_inc_tax' => '10', 'purchase_line_tax_id' => ''];
    $this->post('/purchases', Lojas::compra($this->peca, 0, $this->loja, Lojas::contato($this->biz, (int) $this->estoquista->id, 'supplier'), 1, ['purchases' => [$linha($m, 20), $linha($p, 15)], 'total_before_tax' => '350', 'final_total' => '350']))->assertSessionHas('status.success', 1);
    $this->compra = (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'purchase')->max('id');
    [$this->lm, $this->lp] = DB::table('purchase_lines')->where('transaction_id', $this->compra)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    $this->r = fn (int $linha, float $amostra, float $defeitos, bool $lote = false, ?string $motivo = 'costura aberta') => ['id' => $linha, 'amostra' => $amostra, 'defeitos' => $defeitos, 'lote' => $lote, 'motivo' => $motivo];
    $this->registrar = fn (array ...$linhas) => $this->postJson("/loja/qualidade/{$this->compra}", ['linhas' => $linhas]);
    $this->saldo = fn (int $i) => EstoqueFixture::currentStock($this->peca, $i, $this->loja);
    $this->aberta = fn () => Colecao::props($this, "/loja/qualidade?compra={$this->compra}", 'Loja/Qualidade/Index')['aberta'];
});

it('UC-VLOJ-335 · a amostra diz quantas olhar; lote reprovado sai inteiro do estoque e só os defeitos saem quando o lote passa', function () {
    expect(array_map(fn ($c) => QualidadeDaCompra::amostra(...$c), [[20.0, 10.0], [15.0, 10.0], [3.0, 10.0], [7.0, 100.0], [1.0, 1.0]]))->toBe([2, 2, 1, 7, 1]);
    expect(array_column(($this->aberta)()['linhas'], 'olhar'))->toBe([2, 2]);

    $r = ($this->registrar)(($this->r)($this->lm, 2, 1, true), ($this->r)($this->lp, 2, 1))->assertOk();
    expect([($this->saldo)(0), ($this->saldo)(1)])->toBe([0.0, 14.0])
        ->and((float) DB::table('transactions')->where('id', $r->json('devolucao_id'))->value('final_total'))->toBe(210.0);
    // Segundo caminho: aprovado + reprovado das inspeções é o que chegou (35), e o saldo é o aprovado.
    $i = DB::table('compras_inspecoes')->where('transaction_id', $this->compra)->get();
    expect([(float) $i->sum('quantidade_aprovada'), (float) $i->sum('quantidade_reprovada'), (float) $i->sum('amostra'), (float) $i->sum('defeitos_na_amostra')])->toBe([14.0, 21.0, 4.0, 2.0]);
    $feitas = array_column(($this->aberta)()['linhas'], 'feita');
    expect([$feitas[0]['resultado'], $feitas[1]['resultado']])->toBe(['reprovado', 'parcial']);
    ($this->registrar)(($this->r)($this->lp, 2, 0))->assertStatus(422); // cada linha uma vez
});

it('UC-VLOJ-336 · sem defeito nada sai; conta que não faz sentido é recusada e nada muda', function () {
    foreach ([($this->r)($this->lm, 0, 0), ($this->r)($this->lm, 21, 0), ($this->r)($this->lm, 2, 3), ($this->r)($this->lm, 2, 0, true), ($this->r)($this->lm, 2, 1, false, null)] as $ruim) {
        ($this->registrar)(($this->r)($this->lp, 2, 0), $ruim)->assertStatus(422);
    }
    expect(DB::table('compras_inspecoes')->where('transaction_id', $this->compra)->count())->toBe(0);
    ($this->registrar)(($this->r)($this->lm, 2, 0, false, null))->assertOk()->assertJson(['devolucao_id' => null]);
    expect(($this->saldo)(0))->toBe(20.0);
});

it('UC-VLOJ-337 · peça já vendida não volta: o lote reprovado tira só o que ainda está na loja', function () {
    $this->post('/pos', Lojas::venda($this->peca, 0, $this->loja, Lojas::contato($this->biz, (int) $this->estoquista->id, 'customer'), 5));
    ($this->registrar)(($this->r)($this->lm, 2, 2, true))->assertOk();
    $i = DB::table('compras_inspecoes')->where('purchase_line_id', $this->lm)->first();
    expect([($this->saldo)(0), (float) $i->quantidade_aprovada, (float) $i->quantidade_reprovada])->toBe([0.0, 5.0, 15.0]);
});

it('UC-VLOJ-338 · só com a chave, a permissão e nas lojas da pessoa; a vizinha não confere compra daqui', function () {
    $outra = EstoqueFixture::locationId($this->biz, '-QUA-OUTRA');
    Lojas::entrar($this, Lojas::daLoja($this->usuarioComPermissoes(['purchase.update'], $this->empresa), [$outra]));
    expect(($this->aberta)())->toBeNull();
    ($this->registrar)(($this->r)($this->lm, 2, 0))->assertNotFound();

    $vizinha = $this->seededSupportClientTenant();
    app(RegrasDaLoja::class)->definir((int) $vizinha->id, 'qualidade_no_recebimento', 10);
    Lojas::entrar($this, $this->usuarioComPermissoes(['access_all_locations', 'purchase.update'], $vizinha));
    expect(($this->aberta)())->toBeNull();
    ($this->registrar)(($this->r)($this->lm, 2, 1, true))->assertNotFound();
    expect(($this->saldo)(0))->toBe(20.0);

    Lojas::entrar($this, $this->usuarioComPermissoes(['purchase.view'], $this->empresa));
    $this->get('/loja/qualidade')->assertForbidden();
    app(RegrasDaLoja::class)->definir($this->biz, 'qualidade_no_recebimento', null);
    Lojas::entrar($this, $this->estoquista);
    $this->get('/loja/qualidade')->assertNotFound();
});
