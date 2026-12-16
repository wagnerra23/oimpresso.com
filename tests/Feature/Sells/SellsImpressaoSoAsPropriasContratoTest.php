<?php

declare(strict_types=1);
// Cobre UC-SIDX-14 (Index.casos.md): imprimir, baixar PDF, link público e duplicar seguem a regra da lista.

use App\Transaction;
use App\Utils\TransactionUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\EstoqueFixture;

/**
 * `/sells/{id}/print` conferia só a empresa, e os PDFs nem isso: trocando o número, quem só vê as
 * próprias vendas lia o recibo de outro vendedor. Cada recusa tem o controle do lado aceito.
 * Tenant 98, adversário 99 (ADR 0358), transação revertida.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('transactions')) {
        $this->markTestSkipped('Schema UltimatePOS + Spatie exigem MySQL (ADR 0358).');
    }

    $this->biz = $this->seededTenant();
    $outraEmpresa = $this->seededSupportClientTenant();

    $this->vendedor = $this->usuarioComPermissoes(['view_own_sell_only', 'sell.create', 'print_invoice'], $this->biz);
    $this->comissionado = $this->usuarioComPermissoes(['view_commission_agent_sell', 'sell.create'], $this->biz);
    $this->gerente = $this->usuarioComPermissoes(['direct_sell.view', 'sell.create', 'print_invoice'], $this->biz);
    $this->caixa = $this->usuarioComPermissoes(['sell.create'], $this->biz);

    $this->vender = function (int $bizId, int $criador, array $extra = []): Transaction {
        $contato = DB::table('contacts')->insertGetId([
            'business_id' => $bizId, 'type' => 'customer', 'name' => 'ISP-' . uniqid(), 'mobile' => '00000000000',
            'contact_id' => 'ISP-' . uniqid(), 'created_by' => $criador, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Transaction::create($extra + [
            'business_id' => $bizId, 'location_id' => EstoqueFixture::locationId($bizId, 'ISP'),
            'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'contact_id' => $contato,
            'invoice_no' => 'ISP-' . uniqid(), 'transaction_date' => now(),
            'final_total' => 100, 'total_before_tax' => 100, 'tax_amount' => 0, 'discount_amount' => 0,
            'created_by' => $criador,
        ]);
    };

    $bizId = (int) $this->biz->id;
    $this->minha = ($this->vender)($bizId, (int) $this->vendedor->id, ['commission_agent' => $this->comissionado->id]);
    $this->alheia = ($this->vender)($bizId, (int) $this->gerente->id);
    $this->deFora = ($this->vender)((int) $outraEmpresa->id, (int) $outraEmpresa->owner_id);

    $this->como = function ($user) {
        app('auth')->forgetGuards();

        return $this->actingAs($user)->withSession([
            'user.business_id' => $this->biz->id, 'user.id' => $user->id,
            'business' => ['enabled_modules' => [], 'ref_no_prefixes' => []] + $this->biz->toArray(),
        ]);
    };
    $this->imprimir = fn ($user, Transaction $v) => ($this->como)($user)
        ->getJson("/sells/{$v->id}/print", ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
    $this->sai = function ($user, Transaction $v): void {
        $r = ($this->imprimir)($user, $v)->assertJsonPath('success', 1);
        expect((string) $r->json('receipt.html_content'))->toContain($v->invoice_no);
    };
    $this->naoSai = function ($user, Transaction $v): void {
        $r = ($this->imprimir)($user, $v)->assertJsonPath('success', 0)->assertJsonMissingPath('receipt');
        expect($r->getContent())->not->toContain($v->invoice_no);
    };
});

it('UC-SIDX-14 · o recibo sai para a própria venda e não para a de outro vendedor', function () {
    ($this->sai)($this->vendedor, $this->minha);
    ($this->naoSai)($this->vendedor, $this->alheia);
});

it('UC-SIDX-14 · o comissionado imprime a comissão dele e a que ele mesmo lançou, não a dos outros', function () {
    $lancadaPorEle = ($this->vender)((int) $this->biz->id, (int) $this->comissionado->id, ['commission_agent' => $this->gerente->id]);

    ($this->sai)($this->comissionado, $this->minha);
    ($this->sai)($this->comissionado, $lancadaPorEle);
    ($this->naoSai)($this->comissionado, $this->alheia);
});

it('UC-SIDX-14 · caixa de POS e direct_sell.view imprimem qualquer venda da empresa, como antes', function () {
    foreach ([$this->caixa, $this->gerente] as $user) {
        ($this->sai)($user, $this->minha);
        ($this->sai)($user, $this->alheia);
    }
});

it('UC-SIDX-14 [T0] · venda de outra empresa não imprime para ninguém', function () {
    foreach ([$this->vendedor, $this->comissionado, $this->gerente, $this->caixa] as $user) {
        ($this->naoSai)($user, $this->deFora);
    }
});

it('UC-SIDX-14 · o reparo segue a permissão da lista de reparos', function () {
    $novo = fn (array $p) => $this->usuarioComPermissoes(['view_own_sell_only', ...$p], $this->biz);
    [$veTodos, $veOsDele] = [$novo(['repair.view']), $novo(['repair.view_own'])];
    $reparo = fn (array $x = []) => ($this->vender)((int) $this->biz->id, (int) $this->gerente->id, ['sub_type' => 'repair'] + $x);
    [$dele, $deOutro] = [$reparo(['res_waiter_id' => $veOsDele->id]), $reparo()];

    ($this->sai)($veTodos, $deOutro);
    ($this->naoSai)($veTodos, $this->alheia);
    ($this->sai)($veOsDele, $dele);
    ($this->naoSai)($veOsDele, $deOutro);
    ($this->naoSai)($this->vendedor, $deOutro);
});

it('UC-SIDX-14 [T0] · os PDFs recusam a venda de outro vendedor e a de outra empresa', function () {
    config(['constants.enable_download_pdf' => true]);
    // 418 = passou da busca e chegou ao gerador (o mPDF escreve direto na saída, fora do alcance do teste).
    $this->partialMock(TransactionUtil::class, fn ($m) => $m
        ->shouldReceive('getPdfContentsForGivenTransaction')->andThrow(new HttpException(418)));

    foreach (['/download-sells/%d/pdf', '/download-quotation/%d/pdf', '/download-packing-list/%d/pdf'] as $rota) {
        $pedir = fn ($user, Transaction $v) => ($this->como)($user)->get(sprintf($rota, $v->id))->status();

        expect($pedir($this->vendedor, $this->minha))->toBe(418, "própria {$rota}");
        expect($pedir($this->vendedor, $this->alheia))->toBe(404, "alheia {$rota}");
        expect($pedir($this->gerente, $this->alheia))->toBe(418, "gerente {$rota}");
        expect($pedir($this->gerente, $this->deFora))->toBe(404, "outra empresa {$rota}");
    }
});

it('UC-SIDX-14 · o link público só sai para quem vê a venda', function () {
    $pedir = fn (Transaction $v) => ($this->como)($this->vendedor)
        ->get("/sells/invoice-url/{$v->id}", ['X-Requested-With' => 'XMLHttpRequest'])->status();

    expect($pedir($this->minha))->toBe(200);
    expect($pedir($this->alheia))->toBe(404);
    expect(DB::table('transactions')->where('id', $this->alheia->id)->value('invoice_token'))->toBeNull();
});

it('UC-SIDX-14 · duplicar a venda de outro vendedor não grava cópia; a própria grava', function () {
    $copias = fn (Transaction $v) => DB::table('transactions')->where('duplicated_from_id', $v->id)->count();

    ($this->como)($this->vendedor)->get("/sells/duplicate/{$this->alheia->id}")->assertNotFound();
    expect($copias($this->alheia))->toBe(0);

    ($this->como)($this->vendedor)->get("/sells/duplicate/{$this->minha->id}")->assertRedirect();
    expect($copias($this->minha))->toBe(1);
});
