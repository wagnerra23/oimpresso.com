<?php

declare(strict_types=1);

use App\Domain\Fsm\Models\StockReservation;
use App\Services\Estoque\PecaReservada;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Repair\Entities\JobSheet;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Peça reservada na venda (US-SELL-088): avisar e deixar vender (padrão) ou recusar, conforme a empresa escolhe.
 *
 * CONTA À MÃO (peça de 20,00): a filial tem 10 e outra OS reservou 3. Disponível 10 − 3 = 7.
 *   vender 8, padrão     grava, saldo 2, com aviso na tela
 *   vender 8, bloqueio   recusa, saldo 10
 *   vender 7, bloqueio   grava, saldo 3 (as três reservadas)
 * Segundo caminho em cada passo: a soma livre dos lotes de compra.
 *
 * @covers-us US-SELL-088
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    Queue::fake();
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->loja = EstoqueFixture::locationId($this->biz, '-RES-a-'.uniqid());
    $this->outraLoja = EstoqueFixture::locationId($this->biz, '-RES-b-'.uniqid());
    $this->peca = EstoqueFixture::variableProduct($this->biz, 1);
    $this->var = (int) $this->peca->variations[0]['variation_id'];
    Lojas::abastecer($this->peca, 0, $this->loja, 10);
    $this->gente = Lojas::daLoja($this->usuarioComPermissoes(['sell.create', 'sell.view', 'sell.update', 'direct_sell.view', 'direct_sell.access', 'direct_sell.update', 'sell.payments'], $this->empresa), [$this->loja, $this->outraLoja]);
    $this->cliente = Lojas::contato($this->biz, (int) $this->gente->id, 'customer');

    $this->configurar = function (?string $bloqueia): void {
        $pos = (array) json_decode((string) DB::table('business')->where('id', $this->biz)->value('pos_settings'), true);
        unset($pos[PecaReservada::CHAVE]);
        $pos['allow_overselling'] = 1; // com venda sem estoque ligada, só a reserva pode recusar
        DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode($bloqueia === null ? $pos : $pos + [PecaReservada::CHAVE => $bloqueia])]);
        Lojas::entrar($this, $this->gente);
    };
    $this->reservar = fn (float $q, int $dono, ?string $tipo, array $muda = []): int => (int) DB::table('stock_reservations')->insertGetId(array_merge([
        'business_id' => $this->biz, 'transaction_id' => $dono, 'subject_type' => $tipo, 'product_id' => $this->peca->productId, 'variation_id' => $this->var,
        'location_id' => $this->loja, 'qty_reserved' => $q, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
    ], $muda));
    $this->tipoOs = (string) StockReservation::tipoDoSujeito(new JobSheet);
    $this->os = function (): int {
        $base = ['business_id' => $this->biz, 'created_at' => now(), 'updated_at' => now()];
        $status = (int) DB::table('repair_statuses')->insertGetId($base + ['name' => 'RES '.uniqid(), 'is_completed_status' => 0]);

        return (int) DB::table('repair_job_sheets')->insertGetId($base + ['contact_id' => $this->cliente, 'location_id' => $this->loja, 'job_sheet_no' => 'RES-'.uniqid(),
            'service_type' => 'carry_in', 'serial_no' => 'S1', 'status_id' => $status, 'created_by' => $this->gente->id]);
    };
    // Venda paga não muda de valor (TravaDaVenda): a edição só chega na reserva com a venda ainda a receber.
    $this->semPagar = ['payment' => [['method' => 'cash', 'amount' => 0, 'paid_on' => '', 'account_id' => null, 'note' => '']]];
    $this->vender = function (float $q, array $extra = []): ?int {
        $antes = (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell')->max('id');
        $this->post('/pos', Lojas::venda($this->peca, 0, $this->loja, $this->cliente, $q, $extra));

        return session('status.success') === 1 ? (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell')->where('id', '>', $antes)->value('id') : null;
    };
    $this->editar = function (int $venda, float $q): bool {
        $corpo = Lojas::venda($this->peca, 0, $this->loja, $this->cliente, $q, $this->semPagar);
        $corpo['products'][0]['transaction_sell_lines_id'] = (int) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->value('id');
        $this->put("/pos/{$venda}", $corpo);

        return session('status.success') === 1;
    };
    $this->consultar = fn (array $extra = []) => $this->getJson('/sells/pecas-reservadas?'.http_build_query($extra + ['location_id' => $this->loja, 'variacoes' => [$this->var]]));
    $this->saldo = function (float $esperado, string $quando): void {
        expect(EstoqueFixture::currentStock($this->peca, 0, $this->loja))->toBe($esperado, "{$quando}: saldo");
        $lotes = (float) DB::table('purchase_lines as x')->join('transactions as t', 't.id', '=', 'x.transaction_id')->where('t.location_id', $this->loja)->where('x.variation_id', $this->var)
            ->selectRaw('COALESCE(SUM(x.quantity - x.quantity_sold - x.quantity_adjusted - x.quantity_returned), 0) as livre')->value('livre');
        expect($lotes)->toBe($esperado, "{$quando}: lotes");
    };
});

it('UC-SRES-01 · no padrão a tela recebe "7 disponíveis, 3 reservadas" e a venda acima do disponível grava', function () {
    ($this->configurar)(null);
    ($this->reservar)(3, ($this->os)(), $this->tipoOs);

    ($this->consultar)()->assertOk()
        ->assertJsonPath("pecas.{$this->var}.texto", '7 disponíveis, 3 reservadas')
        ->assertJsonPath("pecas.{$this->var}.limite", 7);
    expect(($this->consultar)()->json("pecas.{$this->var}.aviso"))->toContain('reservada')->not->toContain('não grava');

    expect(($this->vender)(8))->not->toBeNull((string) json_encode(session('status')));
    ($this->saldo)(2.0, 'padrão deixou vender');
});

it('UC-SRES-02 · com o bloqueio, vender 8 é recusado no servidor e nada muda; vender 7 passa', function () {
    ($this->configurar)('1');
    ($this->reservar)(3, ($this->os)(), $this->tipoOs);
    $vendas = DB::table('transactions')->where('business_id', $this->biz)->count();

    expect(($this->consultar)()->json("pecas.{$this->var}.aviso"))->toContain('não grava');
    expect(($this->vender)(8))->toBeNull()
        ->and((string) session('status.msg'))->toContain('reservada')->toContain('é 3');
    ($this->saldo)(10.0, 'recusada');
    expect(DB::table('transactions')->where('business_id', $this->biz)->count())->toBe($vendas);

    expect(($this->vender)(7))->not->toBeNull((string) json_encode(session('status')));
    ($this->saldo)(3.0, 'as três reservadas ficaram');
});

it('UC-SRES-03 · com o bloqueio, a edição que aumenta além do disponível é recusada; salvar sem aumentar passa', function () {
    ($this->configurar)('1');
    $venda = ($this->vender)(5, $this->semPagar);
    expect($venda)->not->toBeNull((string) json_encode(session('status')));
    ($this->reservar)(3, ($this->os)(), $this->tipoOs); // saldo 5, livre 2

    expect(($this->editar)($venda, 8))->toBeFalse()->and((string) session('status.msg'))->toContain('reservada');
    ($this->saldo)(5.0, 'edição recusada');
    expect((float) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->value('quantity'))->toBe(5.0);

    expect(($this->editar)($venda, 5))->toBeTrue((string) json_encode(session('status')));
    ($this->saldo)(5.0, 'salvar sem mexer');
    expect(($this->editar)($venda, 7))->toBeTrue((string) json_encode(session('status')));
    ($this->saldo)(3.0, 'aumentou até o disponível');

    // Na edição, o que a venda já levou volta para a conta: saldo 3 + 7 dela − 3 reservadas = 7.
    expect(($this->consultar)(['venda_id' => $venda])->json("pecas.{$this->var}.limite"))->toEqual(7);
});

it('UC-SRES-04 · com o bloqueio, o orçamento que vira venda também é recusado e continua orçamento', function () {
    ($this->configurar)('1');
    $rascunho = ($this->vender)(8, ['status' => 'draft', 'payment' => []]);
    expect($rascunho)->not->toBeNull((string) json_encode(session('status')));
    $reserva = ($this->reservar)(3, ($this->os)(), $this->tipoOs);

    $this->get("/sells/convert-to-draft/{$rascunho}")->assertRedirect(); // a rota tem esse nome e converte em venda
    expect((string) session('status.msg'))->toContain('reservada')
        ->and(DB::table('transactions')->where('id', $rascunho)->value('status'))->toBe('draft');
    ($this->saldo)(10.0, 'orçamento não virou venda');

    DB::table('stock_reservations')->where('id', $reserva)->update(['status' => 'released']);
    $this->get("/sells/convert-to-draft/{$rascunho}")->assertRedirect();
    expect(DB::table('transactions')->where('id', $rascunho)->value('status'))->toBe('final');
    ($this->saldo)(2.0, 'reserva liberada, vira venda');
});

it('UC-SRES-05 · a reserva da OS que está sendo faturada não conta; a de outra OS continua contando', function () {
    ($this->configurar)('1');
    $os = ($this->os)();
    ($this->reservar)(3, $os, $this->tipoOs);

    expect((array) ($this->consultar)(['os_id' => $os])->assertOk()->json('pecas'))->toBe([]);
    ($this->consultar)(['os_id' => ($this->os)()])->assertJsonPath("pecas.{$this->var}.reservado", 3);
    expect(($this->vender)(10, ['repair_job_sheet_id' => $os]))->not->toBeNull((string) json_encode(session('status')));
    ($this->saldo)(0.0, 'a OS levou a reserva dela');
});

it('UC-SRES-06 · a reserva da própria venda não conta, e a OS de mesmo número não se confunde com ela', function () {
    ($this->configurar)('1');
    $rascunho = ($this->vender)(8, ['status' => 'draft', 'payment' => []]);
    ($this->reservar)(8, $rascunho, null);
    expect((array) ($this->consultar)(['venda_id' => $rascunho])->json('pecas'))->toBe([]);

    ($this->reservar)(3, $rascunho, $this->tipoOs); // OS com o mesmo número da venda
    ($this->consultar)(['venda_id' => $rascunho])->assertJsonPath("pecas.{$this->var}.reservado", 3);
    expect(($this->editar)($rascunho, 8))->toBeFalse();
    ($this->saldo)(10.0, 'recusada pela OS de mesmo número');
});

it('UC-SRES-07 · reserva de outra empresa, de outra filial ou já encerrada não conta', function (string $caso) {
    ($this->configurar)('1');
    $muda = match ($caso) {
        'outra empresa' => ['business_id' => (int) $this->seededSupportClientTenant()->id],
        'outra filial' => ['location_id' => $this->outraLoja],
        'encerrada' => ['status' => 'released'],
    };
    ($this->reservar)(3, ($this->os)(), $this->tipoOs, $muda);

    expect((array) ($this->consultar)()->assertOk()->json('pecas'))->toBe([]);
    expect(($this->vender)(10))->not->toBeNull((string) json_encode(session('status')));
    ($this->saldo)(0.0, $caso);
})->with(['outra empresa', 'outra filial', 'encerrada']);

it('UC-SRES-08 · sem reserva nada muda, com ou sem o bloqueio: a venda sem estoque segue a regra dela', function (?string $bloqueia) {
    ($this->configurar)($bloqueia);
    expect((array) ($this->consultar)()->assertOk()->json('pecas'))->toBe([]);
    expect(($this->vender)(12))->not->toBeNull((string) json_encode(session('status')));
    expect(EstoqueFixture::currentStock($this->peca, 0, $this->loja))->toBe(-2.0);
})->with(['padrão' => [null], 'bloqueio' => ['1']]);

it('UC-SRES-09 · a consulta não responde sobre filial que a pessoa não acessa, nem sobre a peça de outra empresa, nem a quem não vende', function () {
    ($this->configurar)(null);
    ($this->reservar)(3, ($this->os)(), $this->tipoOs);

    Lojas::entrar($this, Lojas::daLoja($this->usuarioComPermissoes(['sell.create'], $this->empresa), [$this->outraLoja]));
    expect((array) ($this->consultar)()->assertOk()->json('pecas'))->toBe([]);

    Lojas::entrar($this, $this->usuarioComPermissoes(['sell.create', 'access_all_locations'], $this->seededSupportClientTenant()));
    expect((array) ($this->consultar)()->assertOk()->json('pecas'))->toBe([]);

    Lojas::entrar($this, $this->usuarioComPermissoes(['product.view'], $this->empresa));
    ($this->consultar)()->assertForbidden();
});

it('UC-SRES-10 · a linha do PDV clássico mostra a conta quando há reserva e fica como hoje quando não há', function () {
    ($this->configurar)(null);
    $linha = fn (): string => (string) $this->get("/sells/pos/get_product_row/{$this->var}/{$this->loja}?product_row=0", ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('html_content');
    expect($linha())->toContain('product_row')->not->toContain('peca-reservada');

    ($this->reservar)(3, ($this->os)(), $this->tipoOs);
    expect($linha())->toContain('7 disponíveis, 3 reservadas')->toContain('data-limite="7"');
});
