<?php

declare(strict_types=1);
// Cobre UC-VLOJ-363 a UC-VLOJ-367 (compra da funcionária: desconto, limite e desconto na folha).

use App\Services\Loja\CompraDaFuncionaria;
use App\Services\Loja\RegrasDaLoja;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/**
 * CONTA À MÃO: blusa de 100,00 com 30% dela = 70,00. Limite de 150,00: duas (140,00) cabem, a terceira (210,00) não.
 * Folha: salário 3.000,00 − "Compras na loja" 140,00 = 2.860,00. Virou definitiva: as duas vendas ficam pagas.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $mu = Mockery::mock(ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    app()->instance(ModuleUtil::class, $mu);
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
    DB::table('business')->whereIn('id', [$this->biz, $this->vizinha])->update(['common_settings' => null]);
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'compra_da_funcionaria', true);
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    $this->gerente = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'user.update', 'essentials.create_payroll', 'essentials.update_payroll', 'essentials.view_all_payroll'], $empresa);
    $this->ana = $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $empresa);
    CaixaDaLoja::entrar($this, $this->gerente);
    $this->blusa = CaixaDaLoja::peca($this->biz, ['P'], 100.0, [$this->loja => 10.0]);
    $this->v = (int) $this->blusa->variations[0]['variation_id'];
    $this->definir = fn (array $m = []) => $this->postJson('/loja/compra-da-funcionaria/regras', $m + ['user_id' => $this->ana->id, 'desconto_pct' => 30, 'limite' => 150]);
    $this->comprar = fn (float $qtd = 1, string $forma = 'folha', ?string $chave = null) => $this->postJson('/loja/compra-da-funcionaria', ['user_id' => $this->ana->id, 'location_id' => $this->loja, 'forma' => $forma,
        'chave' => $chave ?? uniqid('cf-'), 'itens' => [['variation_id' => $this->v, 'quantidade' => $qtd]]]);
    $this->contato = fn () => (int) DB::table('loja_funcionarias')->where('user_id', $this->ana->id)->value('contact_id');
    $this->saldo = fn () => EstoqueFixture::currentStock($this->blusa, 0, $this->loja);
    $this->item = fn (float $desconto, array $m = []) => $m + ['essentials_duration' => '1', 'essentials_duration_unit' => 'Month', 'essentials_amount_per_unit_duration' => '3000',
        'allowance_names' => [], 'allowance_amounts' => [], 'allowance_types' => [], 'allowance_percent' => [], 'deduction_names' => ['Compras na loja'], 'deduction_amounts' => [(string) $desconto],
        'deduction_types' => ['fixed'], 'deduction_percent' => ['0'], 'final_total' => (string) (3000 - $desconto), 'staff_note' => ''];
});

it('UC-VLOJ-363 · a compra sai com o desconto dela, que não soma com a promoção; só gerente define; desligada não existe', function () {
    ($this->comprar)()->assertStatus(422)->assertJsonPath('message', 'Esta pessoa ainda não tem desconto e limite de funcionária.');
    ($this->definir)()->assertOk();
    $nome = urlencode((string) DB::table('products')->where('id', $this->blusa->productId)->value('name'));
    $achar = fn () => (float) $this->getJson("/loja/compra-da-funcionaria/pecas?user_id={$this->ana->id}&local={$this->loja}&q={$nome}")->assertOk()->json('pecas.0.preco');
    expect($achar())->toBe(70.0);
    $r = ($this->comprar)(1, 'pix')->assertOk();
    $t = DB::table('transactions')->where('id', $r->json('venda_id'))->first();
    expect([(float) $t->final_total, $t->payment_status, (int) $t->contact_id])->toBe([70.0, 'paid', ($this->contato)()])->and(($this->saldo)())->toBe(9.0);

    // Promoção de 40%: 60,00 é menor que os 70,00 dela; vale 60,00, e não 42,00.
    $this->regras->definir($this->biz, 'promocao_no_caixa', true);
    CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 40, [], [$this->v]);
    expect($achar())->toBe(60.0);

    CaixaDaLoja::entrar($this, $this->ana);
    ($this->definir)(['desconto_pct' => 90])->assertForbidden();
    $this->regras->definir($this->biz, 'compra_da_funcionaria', false);
    ($this->comprar)()->assertNotFound();
});

it('UC-VLOJ-364 · na folha respeita o limite, e o clique duplo não compra duas vezes', function () {
    ($this->definir)()->assertOk();
    $primeira = ($this->comprar)(1, 'folha', 'chave-1')->assertOk()->json('venda_id');
    expect(($this->comprar)(1, 'folha', 'chave-1')->assertOk()->json('venda_id'))->toBe($primeira);
    ($this->comprar)()->assertOk();
    expect((string) ($this->comprar)()->assertStatus(422)->json('message'))->toContain('limite R$ 150,00, já deve R$ 140,00 e esta compra é de R$ 70,00');
    ($this->comprar)(1, 'pix')->assertOk(); // à vista não usa o limite
    expect((string) ($this->comprar)(50, 'pix')->assertStatus(422)->json('message'))->toContain('a loja só tem 7');
    // 10 − 2 na folha − 1 no Pix = 7.
    expect(($this->saldo)())->toBe(7.0)->and((float) DB::table('transactions')->where('contact_id', ($this->contato)())->where('payment_status', 'due')->sum('final_total'))->toBe(140.0);
});

it('UC-VLOJ-365 · a folha do mês já vem com a linha "Compras na loja"', function () {
    ($this->definir)()->assertOk();
    ($this->comprar)(2)->assertOk();
    $url = '/hrm/payroll/create?'.http_build_query(['month_year' => now()->format('m/Y'), 'employee_ids' => [$this->ana->id], 'primary_work_location' => $this->loja]);
    $this->get($url)->assertOk()->assertSee('Compras na loja')->assertSee('140');
    $this->regras->definir($this->biz, 'compra_da_funcionaria', false);
    $this->get($url)->assertOk()->assertDontSee('Compras na loja');
});

it('UC-VLOJ-366 · folha definitiva quita as compras sem virar dinheiro no caixa; voltar a rascunho desfaz', function () {
    ($this->definir)()->assertOk();
    $a = (int) ($this->comprar)()->json('venda_id');
    $b = (int) ($this->comprar)()->json('venda_id');
    $this->post('/hrm/payroll', ['transaction_date' => now()->startOfMonth()->toDateString(), 'payroll_group_name' => 'Folha VLOJ', 'payroll_group_status' => 'draft',
        'payrolls' => [$this->ana->id => ($this->item)(100, ['expense_for' => $this->ana->id])]])->assertRedirect();
    $folha = DB::table('transactions')->where('type', 'payroll')->where('expense_for', $this->ana->id)->latest('id')->first();
    $grupo = (int) DB::table('essentials_payroll_group_transactions')->where('transaction_id', $folha->id)->value('payroll_group_id');
    $situacoes = fn () => DB::table('transactions')->whereIn('id', [$a, $b])->orderBy('id')->pluck('payment_status')->all();
    expect((float) $folha->final_total)->toBe(2900.0)->and($situacoes())->toBe(['due', 'due']); // rascunho não quita

    $gravar = fn (string $status, float $desconto) => $this->post('/hrm/update-payroll-group', ['transaction_date' => now()->startOfMonth()->toDateString(), 'payroll_group_id' => $grupo, 'payroll_group_name' => 'Folha VLOJ',
        'payroll_group_status' => $status, 'payrolls' => [$this->ana->id => ($this->item)($desconto, ['transaction_id' => $folha->id])]]);
    // 100,00: quita a primeira (70,00) e 30,00 da segunda.
    $gravar('final', 100);
    expect($situacoes())->toBe(['paid', 'partial']);
    $gravar('final', 140);
    $gravar('final', 140); // de novo não muda nada
    expect($situacoes())->toBe(['paid', 'paid'])->and((float) DB::table('transaction_payments')->whereIn('transaction_id', [$a, $b])->sum('amount'))->toBe(140.0)
        ->and(DB::table('transaction_payments')->whereIn('transaction_id', [$a, $b])->distinct()->pluck('method')->all())->toBe(['folha']);
    $titulos = DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'venda')->whereIn('origem_id', [$a, $b]);
    expect((float) (clone $titulos)->sum('valor_aberto'))->toBe(0.0);
    $baixas = DB::table('fin_titulo_baixas')->whereIn('titulo_id', (clone $titulos)->pluck('id'))->pluck('id');
    expect(DB::table('fin_caixa_movimentos')->where('business_id', $this->biz)->whereIn('origem_id', $baixas)->where('origem_tipo', 'titulo_baixa')->count())->toBe(0);
    $gravar('draft', 140);
    expect($situacoes())->toBe(['due', 'due']);
});

it('UC-VLOJ-367 · [T0] a empresa vizinha não compra, não define e não vê', function () {
    ($this->definir)()->assertOk();
    $this->regras->definir($this->vizinha, 'compra_da_funcionaria', true);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'user.update'], $this->seededSupportClientTenant()));
    ($this->definir)()->assertStatus(422)->assertJsonPath('message', 'Funcionária não encontrada.');
    ($this->comprar)()->assertStatus(422); // a loja não é dela
    $props = $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => file_exists(public_path('build-inertia/manifest.json')) ? md5_file(public_path('build-inertia/manifest.json')) : '1'])->get('/loja/compra-da-funcionaria')->assertOk()->json('props');
    expect($props['funcionarias'])->toBe([]);
});

it('UC-VLOJ-536 · duas folhas em rascunho não descontam a mesma compra duas vezes', function () {
    // CONTA À MÃO: deve 140,00. A primeira folha leva 100,00; a segunda só pode sugerir 40,00; com a primeira inteira, zero.
    ($this->definir)()->assertOk();
    ($this->comprar)(2)->assertOk();
    $url = '/hrm/payroll/create?'.http_build_query(['month_year' => now()->startOfMonth()->addMonth()->format('m/Y'), 'employee_ids' => [$this->ana->id], 'primary_work_location' => $this->loja]);
    $sugere = fn (): float => app(CompraDaFuncionaria::class)->naFolha($this->biz, (int) $this->ana->id, now()->endOfMonth()->toDateString());
    expect($sugere())->toBe(140.0);
    $lancar = fn (float $desconto) => $this->post('/hrm/payroll', ['transaction_date' => now()->startOfMonth()->toDateString(), 'payroll_group_name' => 'Folha '.uniqid(), 'payroll_group_status' => 'draft',
        'payrolls' => [$this->ana->id => ($this->item)($desconto, ['expense_for' => $this->ana->id])]])->assertRedirect();
    $lancar(100);
    expect($sugere())->toBe(40.0);
    $this->get($url)->assertOk()->assertSee('Compras na loja');
    $lancar(40);
    expect($sugere())->toBe(0.0);
    $this->get($url)->assertOk()->assertDontSee('Compras na loja');
    // Folha excluída solta o que tinha lançado.
    $primeira = (int) DB::table('transactions')->where('type', 'payroll')->where('expense_for', $this->ana->id)->min('id');
    DB::table('essentials_payroll_group_transactions')->where('transaction_id', $primeira)->delete();
    DB::table('transactions')->where('id', $primeira)->delete();
    expect($sugere())->toBe(100.0);
});

it('UC-VLOJ-537 · a folha não finaliza descontando mais do que ela ainda deve, e diz por quê', function () {
    ($this->definir)()->assertOk();
    $venda = (int) ($this->comprar)(2)->json('venda_id');
    $folha = function (float $desconto) {
        $this->post('/hrm/payroll', ['transaction_date' => now()->startOfMonth()->toDateString(), 'payroll_group_name' => 'Folha VLOJ', 'payroll_group_status' => 'draft',
            'payrolls' => [$this->ana->id => ($this->item)($desconto, ['expense_for' => $this->ana->id])]])->assertRedirect();
        $id = (int) DB::table('transactions')->where('type', 'payroll')->where('expense_for', $this->ana->id)->max('id');

        return [$id, (int) DB::table('essentials_payroll_group_transactions')->where('transaction_id', $id)->value('payroll_group_id')];
    };
    $finalizar = function (array $f, float $desconto) {
        $this->post('/hrm/update-payroll-group', ['transaction_date' => now()->startOfMonth()->toDateString(), 'payroll_group_id' => $f[1], 'payroll_group_name' => 'Folha VLOJ', 'payroll_group_status' => 'final',
            'payrolls' => [$this->ana->id => ($this->item)($desconto, ['transaction_id' => $f[0]])]]);

        return [session('status.success'), (string) session('status.msg'), DB::table('essentials_payroll_groups')->where('id', $f[1])->value('status')];
    };
    $pago = fn () => (float) DB::table('transaction_payments')->where('transaction_id', $venda)->sum('amount');
    [$a, $b] = [$folha(140), $folha(140)]; // a pessoa digitou o desconto inteiro nas duas
    expect($finalizar($a, 140)[0])->toBeTrue()->and($pago())->toBe(140.0);
    [$deu, $motivo, $situacao] = $finalizar($b, 140);
    expect($deu)->toBeFalse()->and($motivo)->toContain('desconta R$ 140,00')->toContain('deve R$ 0,00')->and($situacao)->toBe('draft')->and($pago())->toBe(140.0)
        ->and((float) DB::table('transactions')->where('id', $b[0])->value('final_total'))->toBe(2860.0);
    // Salvar de novo a que já quitou não é dívida menor: o que ela quitou é dela.
    expect($finalizar($a, 140)[0])->toBeTrue()->and($finalizar($a, 100)[0])->toBeTrue()->and($pago())->toBe(100.0);
    // Sobraram 40,00: a segunda folha acertada passa.
    expect($finalizar($b, 40)[0])->toBeTrue()->and($pago())->toBe(140.0)->and(DB::table('transactions')->where('id', $venda)->value('payment_status'))->toBe('paid');
});
