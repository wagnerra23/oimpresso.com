<?php

declare(strict_types=1);
// Cobre UC-VLOJ-372 a UC-VLOJ-375 (o caixa espera o banco confirmar o Pix).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\BancoDePix;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/** CONTA À MÃO: peça de 80,00 no Pix. Sem confirmação: nenhuma venda, saldo 5. Confirmada: uma venda de 80,00 paga, saldo 4, um recebimento. */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    Cache::flush();
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
    DB::table('business')->whereIn('id', [$this->biz, $this->vizinha])->update(['common_settings' => null]);
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'pix_confirmado_no_caixa', true);
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    $this->vendedora = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'direct_sell.access'], $empresa);
    $this->banco = BancoDePix::ligar($this->biz, (int) $this->vendedora->id);
    CaixaDaLoja::entrar($this, $this->vendedora);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P'], 80.0, [$this->loja => 5.0]);
    $this->vender = fn (array $mais = [], array $pagos = ['custom_pay_1' => 80]) => CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->peca, 0, 1, 80)], 80, $pagos, $mais);
    $this->cobrar = fn (float $v = 80) => $this->postJson('/loja/pix-no-caixa', ['valor' => $v, 'location_id' => $this->loja, 'contact_id' => $this->cliente]);
    $this->saldo = fn () => EstoqueFixture::currentStock($this->peca, 0, $this->loja);
    $this->cobranca = fn (int $id) => (int) DB::table('loja_pix_no_caixa')->where('id', $id)->value('cobranca_id');
});

it('UC-VLOJ-372 · sem o banco confirmar a venda não grava; confirmado, grava uma vez e o recebimento é um só', function () {
    expect(($this->vender)())->toBe(0)->and(CaixaDaLoja::recusa())->toContain('Falta o banco confirmar o Pix');
    $r = ($this->cobrar)()->assertOk();
    $id = (int) $r->json('id');
    expect($r->json('copia_cola'))->toContain('SIMULADO-8000')->and($this->banco->emitidas[0]->origemType)->toBe('avulsa');
    $this->getJson("/loja/pix-no-caixa/{$id}")->assertOk()->assertJsonPath('pago', false);
    expect(($this->vender)(['pix_confirmado' => $id]))->toBe(0)->and(($this->saldo)())->toBe(5.0);

    BancoDePix::avisar($this->biz, ($this->cobranca)($id));
    $this->getJson("/loja/pix-no-caixa/{$id}")->assertJsonPath('pago', true);
    $venda = ($this->vender)(['pix_confirmado' => $id]);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa());
    expect(DB::table('transactions')->where('id', $venda)->value('payment_status'))->toBe('paid')->and(($this->saldo)())->toBe(4.0)
        ->and(DB::table('transaction_payments')->where('transaction_id', $venda)->pluck('amount', 'method')->map(fn ($v) => (float) $v)->all())->toBe(['custom_pay_1' => 80.0]);
    // O mesmo Pix não paga outra venda, e o aviso repetido do banco não muda nada.
    expect(($this->vender)(['pix_confirmado' => $id]))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('já foi usado');
    expect(BancoDePix::avisar($this->biz, ($this->cobranca)($id)))->toBeFalse()->and((float) DB::table('transaction_payments')->where('transaction_id', $venda)->sum('amount'))->toBe(80.0);
});

it('UC-VLOJ-373 · quando o aviso não chega, o caixa pergunta ao banco; Pix menor que a venda não serve; outra forma passa direto', function () {
    $id = (int) ($this->cobrar)()->json('id');
    $this->banco->pagas[($this->cobranca)($id)] = true; // pago no banco, sem aviso
    $this->getJson("/loja/pix-no-caixa/{$id}")->assertJsonPath('pago', true);

    $menor = (int) ($this->cobrar)(50)->json('id');
    BancoDePix::avisar($this->biz, ($this->cobranca)($menor));
    expect(($this->vender)(['pix_confirmado' => $menor]))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('é de R$ 50,00 e a venda cobra R$ 80,00');
    expect(($this->vender)([], ['cash' => 80]))->toBeGreaterThan(0)->and(($this->vender)(['pix_confirmado' => $menor], ['cash' => 30, 'custom_pay_1' => 50]))->toBeGreaterThan(0, CaixaDaLoja::recusa());
});

it('UC-VLOJ-374 · Pix pago e sem venda aparece para usar; cancelado não aceita mais; só a gerente conclui sem confirmação', function () {
    $id = (int) ($this->cobrar)()->json('id');
    BancoDePix::avisar($this->biz, ($this->cobranca)($id));
    expect($this->getJson("/loja/pix-no-caixa/sobras?location_id={$this->loja}")->assertOk()->json('sobras.0.id'))->toBe($id);
    $this->postJson("/loja/pix-no-caixa/{$id}/cancelar")->assertStatus(422)->assertJsonPath('message', 'O cliente já pagou este Pix. Use-o nesta venda.');
    ($this->vender)(['pix_confirmado' => $id]);
    expect($this->getJson("/loja/pix-no-caixa/sobras?location_id={$this->loja}")->json('sobras'))->toBe([]);

    $outro = (int) ($this->cobrar)()->json('id');
    $this->postJson("/loja/pix-no-caixa/{$outro}/cancelar")->assertOk();
    expect(DB::table('cobrancas')->where('id', ($this->cobranca)($outro))->value('status'))->toBe('cancelada');

    expect(($this->vender)(['pix_sem_confirmacao' => 1]))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('Só a gerente');
    $gerente = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'sell.delete'], $this->seededTenant());
    CaixaDaLoja::entrar($this, $gerente);
    $venda = ($this->vender)(['pix_sem_confirmacao' => 1]);
    expect((string) DB::table('transactions')->where('id', $venda)->value('staff_note'))->toContain('Pix sem confirmação do banco, liberado por');
});

it('UC-VLOJ-375 · [T0] desligada ou sem conta de cobrança é como antes; a vizinha não usa o Pix da outra', function () {
    $id = (int) ($this->cobrar)()->json('id');
    BancoDePix::avisar($this->biz, ($this->cobranca)($id));
    $this->regras->definir($this->biz, 'pix_confirmado_no_caixa', false);
    ($this->cobrar)()->assertNotFound();
    expect(($this->vender)())->toBeGreaterThan(0);
    $this->regras->definir($this->biz, 'pix_confirmado_no_caixa', true);
    DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->update(['payment_gateway_credential_id' => null]);
    expect(($this->vender)())->toBeGreaterThan(0);

    $this->regras->definir($this->vizinha, 'pix_confirmado_no_caixa', true);
    $dela = $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $this->seededSupportClientTenant());
    CaixaDaLoja::entrar($this, $dela);
    $this->getJson("/loja/pix-no-caixa/{$id}")->assertNotFound(); // sem conta de cobrança
    BancoDePix::ligar($this->vizinha, (int) $dela->id);
    $this->getJson("/loja/pix-no-caixa/{$id}")->assertNotFound();
    $this->postJson("/loja/pix-no-caixa/{$id}/cancelar")->assertNotFound();
});
