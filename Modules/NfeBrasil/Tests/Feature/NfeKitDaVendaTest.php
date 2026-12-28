<?php

// @covers-us US-NFE-002

declare(strict_types=1);

use App\Transaction;
use App\Utils\TransactionUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Fiscal\Services\NotaDetalheService;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\DevolucaoService;
use Modules\NfeBrasil\Services\MotorTributarioService;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\SeparacaoNotasDaVenda;
use Modules\NfeBrasil\Services\Tributacao\ProdutoFiscalContext;
use Modules\NfeBrasil\Services\Tributacao\TributoCalculado;
use Modules\NfeBrasil\Support\ArquivoFiscal;
use Tests\Support\EstoqueFixture;

/**
 * R-NFE-051 · a nota da venda com kit (`products.type = combo`) leva só o kit.
 *
 * A venda guarda a linha do kit e, para o estoque, uma linha por componente (`children_type = combo`)
 * com o preço do kit rateado (`TransactionUtil::__makeLinesForComboProduct`). O componente não é
 * cobrado de novo: é o mesmo dinheiro da linha do kit. Aqui a venda é gravada pela função real
 * (`createOrUpdateSellLines`), não por INSERT na linha do componente.
 *
 * REGRA MESTRE de valor — CONTA À MÃO (independente do código):
 *   kit 1 × 100,00 = 2 A (cadastro 50,00) + 1 B (cadastro 25,00); componentes 125,00 → rateio 100/125
 *   linhas gravadas: kit 100,00 · A 2 × 40,00 = 80,00 · B 1 × 20,00 = 20,00 (somam 200,00)
 *   nota certa:  vProd 100,00 · vDesc 0,00 · vNF 100,00 · 1 item · ICMS 18% = 18,00
 *   nota errada: vProd 200,00 · vDesc 100,00 · vNF 100,00 · 3 itens
 *
 * Nada vai à SEFAZ: o NfeService espião guarda o `dadosNfe`. MySQL · empresa fictícia 98 (ADR 0358);
 * fora do MySQL pula — leia assertions, não "0 failed".
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

/** NfeService que não vai à SEFAZ, com motor de alíquota fixa (ICMS 18%). */
function nkvEspiao(ArrayObject $cap): NfeService
{
    $motor = new class extends MotorTributarioService {
        public function __construct() {}

        public function calcular(ProdutoFiscalContext $produto, int $businessId, string $ufOrigem, string $ufDestino): TributoCalculado
        {
            return new TributoCalculado(
                cfop: '5102', csosn: null, cst: '00',
                aliquota_icms: 0.18, aliquota_pis: 0.0, aliquota_cofins: 0.0, aliquota_ipi: 0.0,
                valor_icms: round($produto->valor * 0.18, 2), valor_pis: 0.0, valor_cofins: 0.0, valor_ipi: 0.0,
                nivel_usado: 2, regra_id: null,
            );
        }
    };

    return new class($cap, $motor) extends NfeService {
        public function __construct(private ArrayObject $cap, MotorTributarioService $motor)
        {
            parent::__construct(\Mockery::mock(CertificadoService::class), null, $motor);
        }

        public function emitir(int $businessId, array $dadosNfe): NfeEmissao
        {
            $this->cap['dados'] = $dadosNfe;

            return new NfeEmissao(['business_id' => $businessId, 'status' => 'enviando']);
        }
    };
}

/** @return array<string,mixed> o `dadosNfe` que iria à SEFAZ */
function nkvNota(int $tx, string $modelo = '55', bool $separada = false): array
{
    $cap = new ArrayObject();
    nkvEspiao($cap)->emitirParaTransaction(Transaction::findOrFail($tx), $modelo, $separada);

    return $cap['dados'];
}

function nkvNatureza(int $biz, int $produto, string $natureza): void
{
    DB::table('nfe_naturezas_produto')->insert([
        'business_id' => $biz, 'product_id' => $produto, 'natureza' => $natureza,
        'codigo_servico' => $natureza === 'servico' ? '24.01' : null, 'fonte' => 'teste',
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Linhas gravadas da venda, na ordem em que o emissor as lê. */
function nkvGravadas(int $tx): \Illuminate\Support\Collection
{
    return DB::table('transaction_sell_lines as l')->join('variations as v', 'v.id', '=', 'l.variation_id')
        ->where('l.transaction_id', $tx)->orderBy('l.id')
        ->get(['l.id', 'l.quantity', 'l.unit_price_inc_tax', 'l.children_type', 'l.parent_sell_line_id', 'v.sub_sku']);
}

/** Nota 55 autorizada da venda, com o XML que traz as linhas dadas como itens. */
function nkvNotaEmitida(object $t, int $tx, iterable $linhas): NfeEmissao
{
    $dets = '';
    $n = 0;
    foreach ($linhas as $l) {
        $n++;
        $dets .= sprintf(
            '<det nItem="%d"><prod><cProd>%s</cProd><xProd>ITEM %d</xProd><uCom>UN</uCom><qCom>%.4f</qCom><vProd>%.2f</vProd></prod></det>',
            $n, $l->sub_sku, $n, (float) $l->quantity, (float) $l->quantity * (float) $l->unit_price_inc_tax,
        );
    }
    $caminho = 'nfe-brasil/nkv/' . uniqid() . '.xml';
    Storage::disk(ArquivoFiscal::DISCO)->put($caminho, '<?xml version="1.0" encoding="UTF-8"?><NFe xmlns="http://www.portalfiscal.inf.br/nfe"><infNFe>' . $dets . '</infNFe></NFe>');

    return NfeEmissao::create([
        'business_id' => $t->biz, 'transaction_id' => $tx, 'modelo' => '55', 'serie' => '951',
        'numero' => random_int(1000, 999999), 'chave_44' => str_pad((string) random_int(1, PHP_INT_MAX), 44, '0', STR_PAD_LEFT),
        'status' => 'autorizada', 'xml_path' => $caminho, 'valor_total' => 100, 'emitido_em' => now()->subDay(),
    ]);
}

/** Devolve a venda inteira (kit e componentes, como UC-EST-21 grava) e pede o plano da NF-e de devolução. */
function nkvPlanoDaDevolucao(object $t, int $tx): array
{
    DB::table('transaction_sell_lines')->where('transaction_id', $tx)->update(['quantity_returned' => DB::raw('quantity')]);
    $retorno = (int) DB::table('transactions')->insertGetId([
        'business_id' => $t->biz, 'location_id' => $t->loc, 'type' => 'sell_return', 'status' => 'final',
        'payment_status' => 'due', 'return_parent_id' => $tx, 'transaction_date' => now(), 'final_total' => 100,
        'total_before_tax' => 100, 'created_by' => EstoqueFixture::userId($t->biz), 'essentials_duration' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return app(DevolucaoService::class)->planoDaDevolucaoDeVenda($t->biz, $retorno);
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('nfe_naturezas_produto') || ! Schema::hasTable('nfe_emissoes')) {
        $this->markTestSkipped('MySQL com as tabelas do NfeBrasil.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->loc = EstoqueFixture::locationId($this->biz);
    session(['business.id' => $this->biz, 'user.business_id' => $this->biz, 'business.enabled_modules' => []]);
    Storage::fake(ArquivoFiscal::DISCO);

    DB::table('nfe_business_configs')->updateOrInsert(
        ['business_id' => $this->biz],
        ['tributacao_default' => json_encode(['ncm_default' => '49111090', 'cfop' => '5102']), 'updated_at' => now()],
    );

    $this->a = EstoqueFixture::singleProduct($this->biz, false);
    $this->b = EstoqueFixture::singleProduct($this->biz, false);
    $this->solto = EstoqueFixture::singleProduct($this->biz, false);
    $this->kit = EstoqueFixture::singleProduct($this->biz, false);
    DB::table('products')->where('id', $this->kit->productId)->update(['type' => 'combo']);
    DB::table('variations')->where('id', $this->a->variationId())->update(['sell_price_inc_tax' => 50]);
    DB::table('variations')->where('id', $this->b->variationId())->update(['sell_price_inc_tax' => 25]);

    $this->linha = fn (object $p, float $qtd, float $preco, array $extra = []) => $extra + [
        'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => $qtd,
        'unit_price' => $preco, 'unit_price_inc_tax' => $preco, 'item_tax' => 0, 'tax_id' => null,
        'line_discount_type' => 'fixed', 'line_discount_amount' => 0,
    ];
    // A linha do kit como o balcão a manda: a quantidade do componente já multiplicada pelos kits.
    $this->linhaKit = fn (float $kits = 1) => ($this->linha)($this->kit, $kits, 100.0, ['product_type' => 'combo', 'combo' => [
        ['product_id' => $this->a->productId, 'variation_id' => $this->a->variationId(), 'quantity' => 2 * $kits],
        ['product_id' => $this->b->productId, 'variation_id' => $this->b->variationId(), 'quantity' => 1 * $kits],
    ]]);
    $this->venda = function (array $produtos, float $final, float $frete = 0.0): int {
        $tx = (int) DB::table('transactions')->insertGetId([
            'business_id' => $this->biz, 'location_id' => $this->loc, 'type' => 'sell', 'status' => 'final',
            'payment_status' => 'due', 'transaction_date' => now(), 'invoice_no' => 'NKV-' . uniqid(),
            'total_before_tax' => $final, 'final_total' => $final, 'shipping_charges' => $frete,
            'created_by' => EstoqueFixture::userId($this->biz), 'essentials_duration' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        app(TransactionUtil::class)->createOrUpdateSellLines(Transaction::findOrFail($tx), $produtos, $this->loc, false, null, [], false);

        return $tx;
    };
});

afterEach(fn () => \Mockery::close());

it('R-NFE-051 · controle: a venda grava o kit e os componentes com o mesmo dinheiro', function () {
    $l = nkvGravadas(($this->venda)([($this->linhaKit)()], 100.0));

    expect($l->pluck('children_type')->all())->toBe(['', 'combo', 'combo'])
        ->and($l->map(fn ($r) => (float) $r->quantity * (float) $r->unit_price_inc_tax)->all())->toBe([100.0, 80.0, 20.0]);
});

it('R-NFE-051 · a nota da venda com kit leva só o kit, com o total da venda e sem desconto inventado', function (string $modelo) {
    $d = nkvNota(($this->venda)([($this->linhaKit)()], 100.0), $modelo);

    expect(array_column($d['dets'], 'product_id'))->toBe([$this->kit->productId])
        ->and($d['total']['v_prod'])->toBe(100.0)
        ->and($d['total']['v_desc'])->toBe(0.0)
        ->and($d['total']['v_icms'])->toBe(18.0)
        ->and($d['total']['v_nf'])->toBe(100.0)
        ->and($d['valor_total'])->toBe(100.0);
})->with(['NF-e' => ['55'], 'NFC-e' => ['65']]);

it('R-NFE-051 · 2 kits + produto avulso + desconto + frete: só o desconto de verdade vira vDesc', function () {
    // 2 × 100,00 + 30,00 = 230,00; desconto 10,00; frete 15,00 → 235,00
    $d = nkvNota(($this->venda)([($this->linhaKit)(2), ($this->linha)($this->solto, 1, 30.0)], 235.0, 15.0));

    expect(array_column($d['dets'], 'product_id'))->toBe([$this->kit->productId, $this->solto->productId])
        ->and([$d['total']['v_prod'], $d['total']['v_desc'], $d['total']['v_frete'], $d['total']['v_nf']])->toBe([230.0, 10.0, 15.0, 235.0])
        // Segundo caminho: a soma dos itens fecha o total da venda, no centavo.
        ->and((int) round(array_sum(array_map(fn ($i) => $i['vprod'] - $i['vdesc'] + $i['vfrete'] + $i['voutro'], $d['dets'])) * 100))->toBe(23500);
});

it('R-NFE-051 · adicional de restaurante (modifier) não é kit: continua na nota', function () {
    $tx = ($this->venda)([($this->linha)($this->solto, 1, 30.0)], 35.0);
    DB::table('transaction_sell_lines')->insert([
        'transaction_id' => $tx, 'product_id' => $this->a->productId, 'variation_id' => $this->a->variationId(),
        'quantity' => 1, 'quantity_returned' => 0, 'unit_price' => 5, 'unit_price_inc_tax' => 5, 'item_tax' => 0,
        'parent_sell_line_id' => nkvGravadas($tx)->first()->id, 'children_type' => 'modifier',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $d = nkvNota($tx, '65');

    expect(array_column($d['dets'], 'vprod'))->toBe([30.0, 5.0])
        ->and([$d['total']['v_desc'], $d['total']['v_nf']])->toBe([0.0, 35.0]);
});

it('R-NFE-051 · venda separada: o componente não puxa o rateio da NF-e nem da NFS-e', function () {
    // Kit 100,00 + instalação 100,00 = 200,00, sem desconto. Com o kit em dobro saía 133,33 / 66,67.
    nkvNatureza($this->biz, $this->solto->productId, 'servico');
    $tx = ($this->venda)([($this->linhaKit)(), ($this->linha)($this->solto, 1, 100.0)], 200.0);
    $s = app(SeparacaoNotasDaVenda::class)->separar($this->biz, $tx);

    expect([$s['mercadoria']['total'], $s['mercadoria']['desconto']])->toBe([100.0, 0.0])
        ->and([$s['servico']['total'], $s['servico']['desconto']])->toBe([100.0, 0.0])
        ->and(count(nkvNota($tx, '55', true)['dets']))->toBe(1);
});

it('R-NFE-051 · kit com serviço dentro continua recusado, e natureza a decidir continua bloqueando', function () {
    $tx = ($this->venda)([($this->linhaKit)()], 100.0);
    nkvNatureza($this->biz, $this->b->productId, 'servico');
    expect(fn () => nkvNota($tx))->toThrow(RuntimeException::class, 'emita NFS-e');

    nkvNatureza($this->biz, $this->a->productId, 'pendente');
    expect(app(SeparacaoNotasDaVenda::class)->separar($this->biz, $tx)['pendentes'])->toBe([$this->a->productId]);
});

it('R-NFE-051 · nota antiga, emitida com os componentes, continua abrindo e devolvendo', function () {
    $tx = ($this->venda)([($this->linhaKit)()], 100.0);
    $nota = nkvNotaEmitida($this, $tx, nkvGravadas($tx));

    expect(array_column(app(NotaDetalheService::class)->detalhe($nota)['itens'], 'valor'))->toBe([100.0, 80.0, 20.0])
        ->and(nkvPlanoDaDevolucao($this, $tx))->toBe(['origem_id' => (int) $nota->id, 'itens' => [1 => 1.0, 2 => 2.0, 3 => 1.0]]);
});

it('R-NFE-051 · nota nova, só com o kit, devolve o kit', function () {
    $tx = ($this->venda)([($this->linhaKit)()], 100.0);
    $nota = nkvNotaEmitida($this, $tx, nkvGravadas($tx)->take(1));

    expect(array_column(app(NotaDetalheService::class)->detalhe($nota)['itens'], 'valor'))->toBe([100.0])
        ->and(nkvPlanoDaDevolucao($this, $tx))->toBe(['origem_id' => (int) $nota->id, 'itens' => [1 => 1.0]]);
});

it('R-NFE-051 · nota que não bate com a venda continua recusada, nova ou antiga', function (int $itens) {
    $tx = ($this->venda)([($this->linhaKit)()], 100.0);
    $linhas = nkvGravadas($tx)->take($itens);
    $linhas->last()->sub_sku = 'OUTRO';
    nkvNotaEmitida($this, $tx, $linhas);

    expect(fn () => nkvPlanoDaDevolucao($this, $tx))->toThrow(RuntimeException::class, 'não é a linha');
})->with(['nova' => [1], 'antiga' => [3]]);

it('R-NFE-051 · nota ainda sem XML mostra os itens que a emissão usaria', function () {
    $tx = ($this->venda)([($this->linhaKit)()], 100.0);
    $nota = NfeEmissao::create([
        'business_id' => $this->biz, 'transaction_id' => $tx, 'modelo' => '55', 'serie' => '951',
        'numero' => random_int(1000, 999999), 'status' => 'pendente', 'valor_total' => 100, 'emitido_em' => now(),
    ]);
    $d = app(NotaDetalheService::class)->detalhe($nota);

    expect($d['itensOrigem'])->toBe('venda')->and(array_column($d['itens'], 'valor'))->toEqual([100.0]);
});
