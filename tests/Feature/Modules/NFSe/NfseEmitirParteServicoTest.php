<?php

declare(strict_types=1);

// @covers-us US-NFSE-009
// Contrato: resources/js/Pages/Nfse/Emitir.casos.md — UC-NFSEM-08.
// `/nfse/emitir?transaction_id=X&separada=1` (o link da OS da gráfica) prepara só a parte serviço da venda.
// REGRA MESTRE de valor: só leitura e sugestão na tela. Conta à mão: 650,00 de peça + 350,00 de instalação = 1.000,00;
// na nota vão 350,00. 2º caminho: a soma das linhas de serviço lida do banco. Nenhuma nfse_emissoes nasce.
//
// Sessão = 98 (fictício canônico, ADR 0358). Adversário = 99.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;

// `Tests\TestCase` vem do tests/Pest.php — repetir aqui derruba a lane.
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::getDriverName() !== 'mysql' || ! Schema::hasTable('nfse_emissoes') || ! Schema::hasTable('nfe_naturezas_produto')) {
        $this->markTestSkipped('Requer MySQL com nfse_emissoes e nfe_naturezas_produto (lane nfse-pest).');
    }
    $b98 = $this->seededTenant();
    $this->b98 = (int) $b98->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->emissor = $this->usuarioComPermissoes(['nfse.emit'], $b98);
    $this->sessao = ['user.business_id' => $this->b98, 'business.id' => $this->b98];

    /** @param list<array{0:string,1:float}> $linhas [natureza, preço] */
    $this->venda = function (int $biz, array $linhas): int {
        $dono = EstoqueFixture::userId($biz);
        $total = array_sum(array_column($linhas, 1));
        $cliente = DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => "Cliente da {$biz}", 'mobile' => '',
            'created_by' => $dono, 'created_at' => now(), 'updated_at' => now()]);
        $tx = (int) DB::table('transactions')->insertGetId(['business_id' => $biz, 'location_id' => EstoqueFixture::locationId($biz), 'type' => 'sell',
            'status' => 'final', 'payment_status' => 'due', 'transaction_date' => now(), 'invoice_no' => 'PS-'.uniqid(), 'contact_id' => $cliente,
            'total_before_tax' => $total, 'final_total' => $total, 'shipping_charges' => 0, 'created_by' => $dono, 'essentials_duration' => 0,
            'created_at' => now(), 'updated_at' => now()]);
        foreach ($linhas as [$natureza, $preco]) {
            $p = EstoqueFixture::singleProduct($biz, false);
            DB::table('transaction_sell_lines')->insert(['transaction_id' => $tx, 'product_id' => $p->productId,
                'variation_id' => $p->variations[0]['variation_id'], 'quantity' => 1, 'quantity_returned' => 0, 'unit_price' => $preco,
                'unit_price_inc_tax' => $preco, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('nfe_naturezas_produto')->insert(['business_id' => $biz, 'product_id' => $p->productId, 'natureza' => $natureza,
                'codigo_servico' => $natureza === 'servico' ? '24.01' : null, 'fonte' => 'teste', 'created_at' => now(), 'updated_at' => now()]);
        }

        return $tx;
    };
    $this->abrir = fn (string $query) => $this->actingAs($this->emissor)->withSession($this->sessao)->get('/nfse/emitir?'.$query)->assertOk();
});

it('UC-NFSEM-08 · com separada=1 a tela traz só a parte serviço; sem, segue a venda inteira', function () {
    $tx = ($this->venda)($this->b98, [['mercadoria', 650.0], ['servico', 350.0]]);
    $notas = DB::table('nfse_emissoes')->count();

    $servico = ($this->abrir)("transaction_id={$tx}&separada=1")->viewData('page')['props']['venda']['servico'];
    expect((float) $servico['total'])->toBe(350.0)
        ->and($servico['lc116'])->toBe('24.01')
        ->and($servico['descricao'])->toStartWith('Serviços da venda: ')
        ->and($servico)->not->toHaveKey('recusa');
    // 2º caminho: a linha de serviço, lida direto do banco.
    $doBanco = (float) DB::table('transaction_sell_lines as l')->join('nfe_naturezas_produto as n', 'n.product_id', '=', 'l.product_id')
        ->where('n.business_id', $this->b98)->where('n.natureza', 'servico')->where('l.transaction_id', $tx)->sum(DB::raw('l.quantity * l.unit_price_inc_tax'));
    expect($doBanco)->toBe(350.0);

    $inteira = ($this->abrir)("transaction_id={$tx}")->viewData('page')['props']['venda'];
    expect((float) $inteira['final_total'])->toBe(1000.0)->and($inteira)->not->toHaveKey('servico');
    expect(DB::table('nfse_emissoes')->count())->toBe($notas);
});

it('UC-NFSEM-08 · venda sem serviço traz a recusa e nenhum valor', function () {
    $tx = ($this->venda)($this->b98, [['mercadoria', 650.0]]);

    $servico = ($this->abrir)("transaction_id={$tx}&separada=1")->viewData('page')['props']['venda']['servico'];
    expect($servico['recusa'])->toContain('A venda não tem parte serviço')->and($servico)->not->toHaveKey('total');
});

it('UC-NFSEM-08 · [T0] a venda da 99 na URL não traz cliente nem valor; a da 98 traz', function () {
    $alheia = ($this->venda)($this->b99, [['servico', 350.0]]);
    $propria = ($this->venda)($this->b98, [['servico', 350.0]]);

    foreach (['&separada=1', ''] as $sufixo) {
        $r = ($this->abrir)("transaction_id={$alheia}{$sufixo}");
        expect($r->viewData('page')['props']['venda'])->toBeNull();
        $r->assertDontSee("Cliente da {$this->b99}");
        expect(($this->abrir)("transaction_id={$propria}{$sufixo}")->viewData('page')['props']['venda']['contact_nome'])->toBe("Cliente da {$this->b98}");
    }
});
