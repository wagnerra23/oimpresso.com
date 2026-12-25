<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;

/**
 * Pontos de fidelidade: 1 ponto por real, validade de 12 meses. O vencimento roda todo dia (`pos:updateRewardPoints`).
 *
 * CONTA À MÃO
 *   UC-15  Ana: 100 pontos de 13 meses atrás + 50 de hoje = 150 → vencem 100, sobram 50 (hoje, amanhã e depois)
 *          Bia: 100 antigos, já usou 30 = 70 → vencem 70, sobra 0 · ganha 40 → 40, e continuam 40 no dia seguinte
 *          depois de 13 meses os 40 vencem: 140 − 30 usados − 70 já vencidos = 40 → 0
 *          Cida: 100 antigos e saldo já em 20 (acerto manual) → vence o que tem, fica 0, nunca −80
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    $this->loja = new ClienteDaLojaFixture($this);
    DB::table('business')->whereIn('id', [$this->loja->biz, $this->loja->vizinha->id])->update([
        'enable_rp' => 1, 'amount_for_unit_rp' => 1, 'min_order_total_for_rp' => 1, 'max_rp_per_order' => null, 'rp_expiry_period' => 12, 'rp_expiry_type' => 'month',
    ]);
    $this->ganhou = function (int $cliente, int $pontos, Carbon $quando, ?int $biz = null) {
        DB::table('transactions')->insert(['business_id' => $biz ?? $this->loja->biz, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid',
            'contact_id' => $cliente, 'transaction_date' => $quando, 'final_total' => $pontos, 'total_before_tax' => $pontos, 'rp_earned' => $pontos,
            'created_by' => $this->loja->gerente->id, 'created_at' => now(), 'updated_at' => now()]);
    };
    $this->pontos = fn (int $cliente) => array_map('intval', (array) DB::table('contacts')->where('id', $cliente)->first(['total_rp', 'total_rp_expired']));
    $this->rodarODia = fn () => $this->artisan('pos:updateRewardPoints')->assertSuccessful();
});

afterEach(fn () => Carbon::setTestNow());

it('UC-VLOJ-15 · [T0] ponto vencido sai uma vez só, conta o que já foi usado e nunca deixa saldo negativo', function () {
    $antigo = now()->subMonths(13);
    $ana = $this->loja->cliente('Ana Fictícia', ['total_rp' => 150]);
    ($this->ganhou)($ana, 100, $antigo);
    ($this->ganhou)($ana, 50, now());
    $bia = $this->loja->cliente('Bia Fictícia', ['total_rp' => 70, 'total_rp_used' => 30]);
    ($this->ganhou)($bia, 100, $antigo);
    $cida = $this->loja->cliente('Cida Fictícia', ['total_rp' => 20]);
    ($this->ganhou)($cida, 100, $antigo);
    // Vizinha sem validade configurada: ponto velho dela não vence.
    DB::table('business')->where('id', $this->loja->vizinha->id)->update(['rp_expiry_period' => null]);
    $alheia = $this->loja->cliente('Da Vizinha', ['total_rp' => 100], (int) $this->loja->vizinha->id);
    ($this->ganhou)($alheia, 100, $antigo, (int) $this->loja->vizinha->id);

    foreach ([0, 1, 1] as $dia) {
        Carbon::setTestNow(now()->addDays($dia));
        ($this->rodarODia)();
        expect(($this->pontos)($ana))->toBe(['total_rp' => 50, 'total_rp_expired' => 100])
            ->and(($this->pontos)($bia))->toBe(['total_rp' => 0, 'total_rp_expired' => 70])
            ->and(($this->pontos)($cida)['total_rp'])->toBe(0)
            ->and(($this->pontos)($alheia))->toBe(['total_rp' => 100, 'total_rp_expired' => 0]);
    }

    // Quem perdeu ponto e comprou de novo fica com os pontos novos até a validade deles.
    foreach ([$bia, $cida] as $cliente) {
        ($this->ganhou)($cliente, 40, now());
        DB::table('contacts')->where('id', $cliente)->increment('total_rp', 40);
        ($this->rodarODia)();
        expect(($this->pontos)($cliente)['total_rp'])->toBe(40);
    }
    Carbon::setTestNow(now()->addMonths(13));
    ($this->rodarODia)();
    expect(($this->pontos)($bia))->toBe(['total_rp' => 0, 'total_rp_expired' => 110])->and(($this->pontos)($cida)['total_rp'])->toBe(0);
});

it('UC-VLOJ-16 · a venda soma os pontos, e a devolução tira os da peça devolvida', function () {
    // Sem validade: com ela, a devolução ainda não estorna (relatado, ver UC-VLOJ-16 nos casos).
    DB::table('business')->where('id', $this->loja->biz)->update(['rp_expiry_period' => null]);
    $this->loja->como($this->loja->vendedora);
    $cliente = $this->loja->cliente('Dora Fictícia');

    $fica = $this->loja->vender($cliente, 30, ['cash' => 30]);
    $volta = $this->loja->vender($cliente, 100, ['cash' => 100]);
    expect($fica)->toBeGreaterThan(0)->and(($this->pontos)($cliente)['total_rp'])->toBe(130);

    $this->loja->devolver($volta)->assertOk();
    expect(($this->pontos)($cliente)['total_rp'])->toBe(30)
        // Segundo caminho: o saldo é a soma do que cada venda ainda dá de pontos.
        ->and((int) DB::table('transactions')->where('contact_id', $cliente)->where('type', 'sell')->sum('rp_earned'))->toBe(30);
});
