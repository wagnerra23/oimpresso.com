<?php

declare(strict_types=1);

use App\Utils\ProductUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Repair\Entities\JobSheet;
use Modules\Repair\Services\VendaDaOs;
use Modules\Repair\Tests\Support\JobSheetFixtures as Fx;
use Tests\Support\EstoqueFixture;
use Tests\Support\WithSeededTenant;

/**
 * A venda da OS de reparo soma as peças e baixa o estoque (decisão [W] 2026-12-21).
 *
 * Valores esperados são CONTA À MÃO sobre a fixture (peça a 20,00), nunca o retorno do próprio
 * serviço. O preço ainda é conferido por um segundo caminho, o `ProductUtil::filterProduct`, que é o
 * que a tela de venda usa em "Adicionar fatura".
 *
 * @see resources/js/Pages/Repair/JobSheet/AddParts.casos.md
 */
uses(Tests\TestCase::class, WithSeededTenant::class);

beforeEach(function () {
    if (($motivo = Fx::motivoDeSkip()) !== null || ! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped($motivo ?? 'Schema de estoque ausente.');
    }
    DB::beginTransaction();
    $this->biz = (int) $this->seededTenant()->id;
    $this->user = Fx::usuario($this->biz);
    Fx::sessao($this->biz, (int) $this->user->id);
    session(['business.enabled_modules' => []]); // o login real sempre põe; `isModuleEnabled` lê sem guarda
    $this->actingAs($this->user);
    $this->local = EstoqueFixture::locationId($this->biz, 'VDO');
    $this->contato = Fx::cliente($this->biz, (int) $this->user->id);
    $this->aberto = Fx::status($this->biz, 'Aberto VDO');
    $this->pronto = Fx::status($this->biz, 'Entregue VDO');
    DB::table('repair_statuses')->where('id', $this->pronto)->update(['is_completed_status' => 1]);
    $this->peca = EstoqueFixture::singleProduct($this->biz);
    $this->variacao = (int) $this->peca->variations[0]['variation_id'];
    EstoqueFixture::setStock($this->peca, 0, $this->local, 10);
});

afterEach(function () {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

function vdoOs(object $t, mixed $parts, float $servico = 150.0, array $extra = []): JobSheet
{
    $id = Fx::os($t->biz, $t->contato, $t->aberto, (int) $t->user->id, $extra + [
        'location_id' => $t->local, 'estimated_cost' => $servico, 'parts' => json_encode($parts),
    ]);

    return JobSheet::query()->findOrFail($id);
}

function vdoIr(object $t, JobSheet $os, string $para): void
{
    JobSheet::query()->findOrFail($os->id)->update(['status_id' => $t->{$para}]);
}

function vdoVendas(JobSheet $os): \Illuminate\Support\Collection
{
    return DB::table('transactions')->where('repair_job_sheet_id', $os->id)->orderBy('id')->get();
}

it('UC-JSP-08: a venda da OS soma serviço e peças e baixa o estoque', function () {
    $os = vdoOs($this, [(string) $this->variacao => ['quantity' => 3]]);

    vdoIr($this, $os, 'pronto');

    $venda = vdoVendas($os)->sole();
    expect((float) $venda->final_total)->toBe(210.0)                  // 150 + 3 × 20
        ->and((float) $venda->total_before_tax)->toBe(60.0)           // peças
        ->and($venda->additional_expense_key_1)->toBe(VendaDaOs::ROTULO_SERVICO)
        ->and((float) $venda->additional_expense_value_1)->toBe(150.0);

    $linha = DB::table('transaction_sell_lines')->where('transaction_id', $venda->id)->get()->sole();
    expect((int) $linha->variation_id)->toBe($this->variacao)
        ->and((float) $linha->quantity)->toBe(3.0)
        ->and((float) $linha->unit_price_inc_tax)->toBe(20.0);
    expect(EstoqueFixture::currentStock($this->peca, 0, $this->local))->toBe(7.0); // 10 − 3

    // Segundo caminho do preço: a busca da tela de venda.
    $sku = (string) DB::table('variations')->where('id', $this->variacao)->value('sub_sku');
    $daTela = app(ProductUtil::class)->filterProduct($this->biz, $sku, null, null, null, [], ['sub_sku'], false, 'exact')
        ->firstWhere('variation_id', $this->variacao);
    expect((float) $linha->unit_price_inc_tax)->toBe((float) $daTela->selling_price);
});

it('UC-JSP-08: OS sem peça continua com o valor de antes e sem linha', function () {
    $os = vdoOs($this, null);

    vdoIr($this, $os, 'pronto');

    $venda = vdoVendas($os)->sole();
    expect((float) $venda->final_total)->toBe(150.0)
        ->and((float) $venda->total_before_tax)->toBe(150.0)
        ->and($venda->additional_expense_key_1)->toBeNull();
    expect(DB::table('transaction_sell_lines')->where('transaction_id', $venda->id)->count())->toBe(0);
    expect(EstoqueFixture::currentStock($this->peca, 0, $this->local))->toBe(10.0);
});

it('UC-JSP-08: a lista que a tela React grava cobra a peça certa, com quantidade em vírgula também', function () {
    $outra = EstoqueFixture::singleProduct($this->biz);
    EstoqueFixture::setStock($outra, 0, $this->local, 10);
    $variacaoOutra = (int) $outra->variations[0]['variation_id'];
    $os = vdoOs($this, [
        ['variation_id' => $this->variacao, 'quantity' => 1],
        ['variation_id' => $variacaoOutra, 'quantity' => '2,50'],
    ]);

    expect($os->quantidadesDasPecas())->toBe([$this->variacao => 1.0, $variacaoOutra => 2.5]);
    vdoIr($this, $os, 'pronto');

    expect((float) vdoVendas($os)->sole()->final_total)->toBe(220.0); // 150 + 20 + 2,5 × 20
    expect(EstoqueFixture::currentStock($this->peca, 0, $this->local))->toBe(9.0)
        ->and(EstoqueFixture::currentStock($outra, 0, $this->local))->toBe(7.5);
});

it('UC-JSP-08: o grupo de preço do cliente vale para a peça da OS', function () {
    $grupo = (int) DB::table('selling_price_groups')->insertGetId([
        'name' => 'Grupo VDO', 'business_id' => $this->biz, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('variation_group_prices')->insert([
        'variation_id' => $this->variacao, 'price_group_id' => $grupo, 'price_inc_tax' => 15, 'price_type' => 'fixed',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $grupoCliente = (int) DB::table('customer_groups')->insertGetId([
        'business_id' => $this->biz, 'name' => 'Clientes VDO', 'amount' => 0, 'selling_price_group_id' => $grupo,
        'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('contacts')->where('id', $this->contato)->update(['customer_group_id' => $grupoCliente]);

    vdoIr($this, $os = vdoOs($this, [(string) $this->variacao => ['quantity' => 2]]), 'pronto');

    expect((float) vdoVendas($os)->sole()->final_total)->toBe(180.0); // 150 + 2 × 15
});

it('UC-JSP-08: garantia baixa a peça sem cobrar por ela', function () {
    if (! Schema::hasColumn('repair_job_sheets', 'retrabalho_tipo')) {
        $this->markTestSkipped('Migração da OS de garantia não aplicada.');
    }
    $os = vdoOs($this, [(string) $this->variacao => ['quantity' => 2]], 0, ['retrabalho_tipo' => 'garantia']);

    vdoIr($this, $os, 'pronto');

    expect((float) vdoVendas($os)->sole()->final_total)->toBe(0.0);
    expect(EstoqueFixture::currentStock($this->peca, 0, $this->local))->toBe(8.0);
});

it('UC-JSP-09: reabrir devolve as peças, e concluir de novo baixa uma vez só', function () {
    $os = vdoOs($this, [(string) $this->variacao => ['quantity' => 3]]);

    vdoIr($this, $os, 'pronto');
    vdoIr($this, $os, 'pronto'); // repetir o mesmo status não baixa de novo
    expect(EstoqueFixture::currentStock($this->peca, 0, $this->local))->toBe(7.0);

    vdoIr($this, $os, 'aberto');
    expect(EstoqueFixture::currentStock($this->peca, 0, $this->local))->toBe(10.0);
    $venda = vdoVendas($os)->sole();
    expect($venda->status)->toBe('cancelled')->and($venda->cancelled_at)->not->toBeNull();

    vdoIr($this, $os, 'pronto');
    expect(EstoqueFixture::currentStock($this->peca, 0, $this->local))->toBe(7.0);
    $vendas = vdoVendas($os);
    expect($vendas)->toHaveCount(2)
        ->and($vendas->whereNull('cancelled_at')->count())->toBe(1);

    if (Schema::hasTable('fin_titulos')) {
        // Só a venda ativa deve ficar em aberto; antes, reabrir deixava o título antigo cobrando também.
        expect(DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'venda')
            ->whereIn('origem_id', $vendas->pluck('id'))->where('status', 'aberto')->count())->toBe(1);
    }
});

it('UC-JSP-09: venda com dinheiro recebido fica de pé quando a OS reabre', function () {
    $os = vdoOs($this, [(string) $this->variacao => ['quantity' => 3]]);
    vdoIr($this, $os, 'pronto');
    $venda = vdoVendas($os)->sole();
    DB::table('transaction_payments')->insert([
        'transaction_id' => $venda->id, 'business_id' => $this->biz, 'amount' => 50, 'method' => 'cash', 'is_return' => 0,
        'created_by' => $this->user->id, 'paid_on' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    vdoIr($this, $os, 'aberto');
    vdoIr($this, $os, 'pronto');

    expect(vdoVendas($os)->sole()->cancelled_at)->toBeNull();
    expect(EstoqueFixture::currentStock($this->peca, 0, $this->local))->toBe(7.0);
});

it('UC-JSP-10: falta de saldo não impede a cobrança, e reabrir volta ao saldo de antes', function () {
    EstoqueFixture::setStock($this->peca, 0, $this->local, 1);
    $os = vdoOs($this, [(string) $this->variacao => ['quantity' => 3]]);

    vdoIr($this, $os, 'pronto');
    expect((float) vdoVendas($os)->sole()->final_total)->toBe(210.0);
    expect(EstoqueFixture::currentStock($this->peca, 0, $this->local))->toBe(-2.0);

    vdoIr($this, $os, 'aberto');
    expect(EstoqueFixture::currentStock($this->peca, 0, $this->local))->toBe(1.0);
});

it('UC-JSP-05: peça de outra empresa não é cobrada, não baixa e não aparece na OS', function () {
    $vizinho = (int) $this->seededSupportClientTenant()->id;
    $alheia = EstoqueFixture::singleProduct($vizinho);
    $localVizinho = EstoqueFixture::locationId($vizinho, 'VDO');
    EstoqueFixture::setStock($alheia, 0, $localVizinho, 10);
    $variacaoAlheia = (int) $alheia->variations[0]['variation_id'];

    $os = vdoOs($this, [(string) $variacaoAlheia => ['quantity' => 4]]);
    expect($os->getPartsUsed())->toBe([]);
    vdoIr($this, $os, 'pronto');

    $venda = vdoVendas($os)->sole();
    expect((float) $venda->final_total)->toBe(150.0);
    expect(DB::table('transaction_sell_lines')->where('transaction_id', $venda->id)->count())->toBe(0);
    expect(EstoqueFixture::totalStock($alheia))->toBe(10.0);
});
