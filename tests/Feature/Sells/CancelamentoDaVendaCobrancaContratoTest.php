<?php
// @covers-us US-SELL-077

declare(strict_types=1);

use App\Domain\Fsm\SideEffects\CancelarVendaCascade;
use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Jobs\CancelarCobrancasDaVendaJob;

/**
 * UC-VCAN-17/18 · venda cancelada → as cobranças abertas dela são canceladas no banco.
 *
 * Âncora: resources/js/Pages/Sells/Show.casos.md (UC-VCAN-17, UC-VCAN-18); decisão [W] 2026-12-11
 * "o boleto cai junto com a venda". Auditoria: memory/sessions/2026-12-11-auditoria-integridade-
 * pontes-entre-modulos.md, lacuna 1.
 *
 * O banco é dublado no contrato (PaymentGatewayContract): o teste prova QUAIS cobranças o job manda
 * cancelar e o que fica gravado, não o HTTP do driver (que tem teste próprio por banco).
 *
 * Tenant 98 × 99 (ADR 0358). NUNCA biz=4. Tudo dentro da transação desfeita.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema MySQL do UltimatePOS.');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->user = $this->usuarioComPermissoes(['sell.view'], $this->seededTenant());

    $this->venda = fn (int $biz) => DB::table('transactions')->insertGetId(['business_id' => $biz, 'type' => 'sell',
        'status' => 'final', 'payment_status' => 'due', 'contact_id' => 1, 'invoice_no' => 'VCC-'.uniqid(), 'transaction_date' => now(),
        'total_before_tax' => '100.00', 'final_total' => '100.00', 'created_by' => $this->user->id,
        'created_at' => now(), 'updated_at' => now()]);
    $this->titulo = fn (int $biz, int $vendaId) => DB::table('fin_titulos')->insertGetId([
        'business_id' => $biz, 'numero' => 'VCC-'.substr(uniqid(), -8), 'tipo' => 'receber', 'status' => 'aberto',
        'valor_total' => 100, 'valor_aberto' => 100, 'moeda' => 'BRL', 'emissao' => now()->toDateString(),
        'vencimento' => now()->addDays(30)->toDateString(), 'competencia_mes' => now()->format('Y-m'),
        'origem' => 'venda', 'origem_id' => $vendaId, 'parcela_numero' => 1, 'parcela_total' => 1,
        'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    $this->cobranca = fn (int $biz, string $tipo, int $origem, string $status = 'emitida', ?string $ext = 'EXT') => DB::table('cobrancas')->insertGetId([
        'business_id' => $biz, 'tipo' => 'boleto', 'status' => $status, 'valor_centavos' => 10000,
        'vencimento' => now()->toDateString(), 'contact_id' => 1, 'descricao' => 'Venda cancelada',
        'idempotency_key' => uniqid('vcc', true), 'origem_type' => $tipo, 'origem_id' => $origem,
        'gateway_external_id' => $ext === null ? null : $ext.'-'.uniqid(), 'created_at' => now(), 'updated_at' => now()]);
    $this->status = fn (int $id) => DB::table('cobrancas')->where('id', $id)->value('status');

    // Banco dublado: grava `cancelada` como o PaymentGatewayService real faz depois do driver.
    $this->banco = function (array $falhaEm = []) {
        $chamadas = new ArrayObject();
        $dublê = Mockery::mock(PaymentGatewayContract::class);
        $dublê->shouldReceive('cancelar')->andReturnUsing(function ($c) use ($chamadas, $falhaEm) {
            $chamadas[] = (int) $c->id;
            if (in_array((int) $c->id, $falhaEm, true)) {
                throw new RuntimeException('banco fora do ar');
            }
            $c->update(['status' => 'cancelada']);
        });

        return [$dublê, $chamadas];
    };
});

it('UC-VCAN-17 cancelar a venda despacha o cancelamento das cobranças depois do commit', function () {
    Bus::fake();
    $tx = ($this->venda)($this->b98);

    app(CancelarVendaCascade::class)->execute(Transaction::findOrFail($tx), ['motivo' => 'Cliente desistiu da compra']);

    expect(DB::table('transactions')->where('id', $tx)->value('status'))->toBe('cancelled');
    Bus::assertDispatched(CancelarCobrancasDaVendaJob::class, fn (CancelarCobrancasDaVendaJob $j) => $j->businessId === $this->b98
        && $j->transactionId === $tx && $j->afterCommit === true);
});

it('UC-VCAN-17 o job cancela as abertas da venda e do título dela, e não toca a paga', function () {
    $tx = ($this->venda)($this->b98);
    $titulo = ($this->titulo)($this->b98, $tx);
    $daVenda = ($this->cobranca)($this->b98, 'sale', $tx);
    $doTitulo = ($this->cobranca)($this->b98, 'fin_titulo', $titulo, 'vencida');
    $paga = ($this->cobranca)($this->b98, 'sale', $tx, 'paga');
    $outraVenda = ($this->cobranca)($this->b98, 'sale', ($this->venda)($this->b98));
    [$banco, $chamadas] = ($this->banco)();

    (new CancelarCobrancasDaVendaJob($this->b98, $tx, 'cliente desistiu'))->handle($banco);

    expect($chamadas->getArrayCopy())->toBe([$daVenda, $doTitulo])
        ->and(($this->status)($daVenda))->toBe('cancelada')
        ->and(($this->status)($doTitulo))->toBe('cancelada')
        ->and(($this->status)($paga))->toBe('paga')
        ->and(($this->status)($outraVenda))->toBe('emitida');
});

it('UC-VCAN-17 cobrança que nunca chegou ao banco fica cancelada sem chamar o banco', function () {
    $tx = ($this->venda)($this->b98);
    $semBanco = ($this->cobranca)($this->b98, 'sale', $tx, 'pending', null);
    [$banco, $chamadas] = ($this->banco)();

    (new CancelarCobrancasDaVendaJob($this->b98, $tx, 'x'))->handle($banco);

    expect($chamadas->getArrayCopy())->toBe([])
        ->and(($this->status)($semBanco))->toBe('cancelada');
});

it('UC-VCAN-17 banco fora do ar: segue com as outras, relança, e o alerta sai uma vez por venda', function () {
    $tx = ($this->venda)($this->b98);
    $falha = ($this->cobranca)($this->b98, 'sale', $tx);
    $ok = ($this->cobranca)($this->b98, 'sale', $tx);
    [$banco] = ($this->banco)([$falha]);
    $job = new CancelarCobrancasDaVendaJob($this->b98, $tx, 'x');

    expect(fn () => $job->handle($banco))->toThrow(RuntimeException::class);
    expect(($this->status)($falha))->toBe('emitida')
        ->and(($this->status)($ok))->toBe('cancelada')
        ->and($job->abertas()->pluck('id')->all())->toBe([$falha]);

    $job->failed(new RuntimeException('banco fora do ar'));
    $job->failed(new RuntimeException('segunda tentativa recusada'));
    $alertas = DB::table('mcp_alertas_eventos')->where('tipo', CancelarCobrancasDaVendaJob::TIPO_ALERTA)
        ->where('chave_idempotencia', CancelarCobrancasDaVendaJob::TIPO_ALERTA.":{$this->b98}:{$tx}")->get();
    expect($alertas)->toHaveCount(1)
        ->and((int) $alertas[0]->business_id)->toBe($this->b98)
        ->and($alertas[0]->descricao)->toContain('segunda tentativa recusada');
});

it('UC-VCAN-18 [T0] cobrança da 99 com o mesmo id de venda e de título não é tocada', function () {
    $tx = ($this->venda)($this->b98);
    $titulo = ($this->titulo)($this->b98, $tx);
    $nossa = ($this->cobranca)($this->b98, 'sale', $tx);
    $alheiaVenda = ($this->cobranca)($this->b99, 'sale', $tx);
    $alheiaTitulo = ($this->cobranca)($this->b99, 'fin_titulo', $titulo);
    [$banco, $chamadas] = ($this->banco)();

    (new CancelarCobrancasDaVendaJob($this->b98, $tx, 'x'))->handle($banco);

    expect($chamadas->getArrayCopy())->toBe([$nossa])
        ->and(($this->status)($alheiaVenda))->toBe('emitida')
        ->and(($this->status)($alheiaTitulo))->toBe('emitida');
});
