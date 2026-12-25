<?php

declare(strict_types=1);
// Cobre UC-VLOJ-510 a UC-VLOJ-514 (o total comprado no período define o nível, e o nível multiplica os pontos).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;

/**
 * CONTA À MÃO. 1 ponto a cada 2,00. Níveis: Prata a partir de 500,00 (1,5×), Ouro a partir de 1.000,00 (2×). Período: 12 meses.
 *   sem compra: 100,00 → 50 pontos (100 ÷ 2 × 1)
 *   com 500,00 comprados: 101,00 → 75 (101 ÷ 2 × 1,5 = 75,75, só a parte inteira)
 *   a compra que faz subir conta na próxima: quem tem 500 e compra 500 ganha 375 (1,5×), e a seguinte já é 2×
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    $this->loja = new ClienteDaLojaFixture($this);
    DB::table('business')->whereIn('id', [$this->loja->biz, $this->loja->vizinha->id])->update(['common_settings' => null, 'enable_rp' => 1, 'amount_for_unit_rp' => 2,
        'min_order_total_for_rp' => 1, 'max_rp_per_order' => null, 'rp_expiry_period' => null]);
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->loja->biz, 'fidelidade_por_nivel', true);
    $this->dona = $this->usuarioComPermissoes(['business_settings.access', 'customer.view'], $this->loja->empresa);
    $this->niveis = function (array $niveis) {
        $this->loja->como($this->dona);
        $r = $this->postJson('/loja/fidelidade', ['niveis' => array_map(fn ($n) => ['nome' => $n[0], 'minimo' => $n[1], 'multiplicador' => $n[2]], $niveis)]);
        $this->loja->como($this->loja->vendedora);

        return $r;
    };
    ($this->niveis)([['Prata', 500, 1.5], ['Ouro', 1000, 2]])->assertOk();
    $this->comprou = fn (int $cliente, float $valor, $quando, ?int $biz = null) => DB::table('transactions')->insertGetId(['business_id' => $biz ?? $this->loja->biz, 'type' => 'sell', 'status' => 'final',
        'payment_status' => 'paid', 'contact_id' => $cliente, 'transaction_date' => $quando, 'final_total' => $valor, 'total_before_tax' => $valor, 'created_by' => $this->loja->gerente->id, 'created_at' => now(), 'updated_at' => now()]);
    $this->pontos = fn (int $cliente) => (int) DB::table('contacts')->where('id', $cliente)->value('total_rp');
    $this->comprar = function (int $cliente, float $valor): int {
        $venda = $this->loja->vender($cliente, $valor, ['cash' => $valor]);
        expect($venda)->toBeGreaterThan(0);

        return $venda;
    };
});

it('UC-VLOJ-510 · o nível multiplica os pontos da venda, e a compra que faz subir conta na próxima', function () {
    $ana = $this->loja->cliente('Ana Fictícia');
    ($this->comprar)($ana, 100);
    expect(($this->pontos)($ana))->toBe(50); // ainda sem nível

    $bia = $this->loja->cliente('Bia Fictícia');
    ($this->comprou)($bia, 500, now()->subMonths(2));
    ($this->comprar)($bia, 101);
    expect(($this->pontos)($bia))->toBe(75);
    ($this->comprar)($bia, 399); // tinha 601: ainda Prata → 399 ÷ 2 × 1,5 = 299,25
    expect(($this->pontos)($bia))->toBe(75 + 299);
    ($this->comprar)($bia, 10); // agora com 1.000: Ouro → 10
    expect(($this->pontos)($bia))->toBe(75 + 299 + 10)
        // Segundo caminho: o saldo é a soma do que cada venda guardou.
        ->and((int) DB::table('transactions')->where('contact_id', $bia)->sum('rp_earned'))->toBe(384)
        ->and(DB::table('loja_nivel_da_venda')->where('contact_id', $bia)->orderBy('transaction_id')->pluck('nome')->all())->toBe(['Prata', 'Prata', 'Ouro']);
});

it('UC-VLOJ-511 · só conta o período, e o que foi devolvido não conta', function () {
    $cida = $this->loja->cliente('Cida Fictícia');
    ($this->comprou)($cida, 5000, now()->subMonths(13)); // fora dos 12 meses
    ($this->comprar)($cida, 100);
    expect(($this->pontos)($cida))->toBe(50);
    $this->regras->definir($this->loja->biz, 'fidelidade_por_nivel', 24); // período de 24 meses: agora conta
    ($this->comprar)($cida, 100);
    expect(($this->pontos)($cida))->toBe(150);

    $this->regras->definir($this->loja->biz, 'fidelidade_por_nivel', true);
    $duda = $this->loja->cliente('Duda Fictícia');
    $grande = ($this->comprar)($duda, 600); // 300 pontos
    $this->loja->devolver($grande)->assertOk(); // devolveu: 0 ponto e 0 comprado
    ($this->comprar)($duda, 100);
    expect(($this->pontos)($duda))->toBe(50);
});

it('UC-VLOJ-512 · devolver tira os pontos com o nível daquela venda, mesmo que a cliente tenha subido ou a loja desligado', function () {
    $eva = $this->loja->cliente('Eva Fictícia');
    ($this->comprou)($eva, 500, now()->subMonth());
    $venda = ($this->comprar)($eva, 600); // Prata: 450
    ($this->comprar)($eva, 100);          // Ouro: 100
    expect(($this->pontos)($eva))->toBe(550);
    $this->regras->definir($this->loja->biz, 'fidelidade_por_nivel', false);
    $this->loja->devolver($venda)->assertOk();
    expect(($this->pontos)($eva))->toBe(100);
});

it('UC-VLOJ-513 · a tela mostra o nível de cada cliente e quanto falta, e os níveis fazem sentido', function () {
    $fabi = $this->loja->cliente('Fabi Fictícia Nivel');
    ($this->comprou)($fabi, 820.5, now()->subMonth());
    $this->loja->como($this->dona);
    $this->get('/loja/fidelidade?q=Fabi')->assertInertia(fn ($p) => $p->component('Loja/Fidelidade/Index')->has('clientes', 1)->where('clientes.0.nivel', 'Prata')->where('clientes.0.proximo', 'Ouro')
        ->where('clientes.0.falta', 179.5)->where('meses', 12)->where('podeMudar', true)->where('por_nivel.Prata', fn ($n) => $n >= 1));
    ($this->niveis)([['Prata', 500, 1.5], ['Ouro', 500, 2]])->assertStatus(422);
    ($this->niveis)([['Prata', 500, 2], ['Ouro', 1000, 1.5]])->assertStatus(422)->assertJsonPath('message', 'Ouro pede mais compra que Prata e dá menos pontos.');
    ($this->niveis)([['Prata', 500, 0.5]])->assertStatus(422);
    $this->postJson('/loja/fidelidade', ['niveis' => []])->assertForbidden(); // a vendedora não muda
    expect(DB::table('loja_niveis')->where('business_id', $this->loja->biz)->count())->toBe(2);
});

it('UC-VLOJ-514 · [T0] desligada os pontos são os de sempre e a tela responde 404; compra e nível da vizinha não entram', function () {
    $gil = $this->loja->cliente('Gil Fictício');
    ($this->comprou)($gil, 900, now()->subMonth(), (int) $this->loja->vizinha->id); // venda lançada na vizinha com o mesmo número
    ($this->comprar)($gil, 100);
    expect(($this->pontos)($gil))->toBe(50);
    ($this->comprou)($gil, 900, now()->subMonth());
    $this->regras->definir($this->loja->biz, 'fidelidade_por_nivel', false);
    ($this->comprar)($gil, 100);
    expect(($this->pontos)($gil))->toBe(100)->and(DB::table('loja_nivel_da_venda')->where('contact_id', $gil)->count())->toBe(1);
    $this->loja->como($this->dona);
    $this->get('/loja/fidelidade')->assertNotFound();

    $this->regras->definir((int) $this->loja->vizinha->id, 'fidelidade_por_nivel', true);
    $this->loja->como($this->usuarioComPermissoes(['customer.view'], $this->loja->vizinha));
    $this->get('/loja/fidelidade?q=Gil')->assertInertia(fn ($p) => $p->where('niveis', [])->has('clientes', 0));
});
