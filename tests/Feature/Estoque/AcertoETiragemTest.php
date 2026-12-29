<?php

declare(strict_types=1);

use App\Services\Estoque\AcertoETiragem;
use App\Services\Estoque\ReservaDoInsumoDaOrdem;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Manufacturing\Services\OrdemEmRascunho;
use Tests\Support\EstoqueFixture;
use Tests\Support\FabricacaoFixture as F;
use Tests\Support\PainelDeSuprimentos as Painel;
use Tests\Support\SuprimentosFixture as S;

/**
 * Perda do acerto separada da perda da tiragem (UC-SUPRI-143 a 145). 10.000 impressos, 4 por folha: 2.500 folhas + 200 de acerto
 * + 3% de tiragem (75) = 2.775 previstas; 2.900 usadas; 125 a mais × 0,7603 = 95,04.
 *
 * @covers-us US-ESTOQUE-041
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    $this->quem = S::entrar($this, ['manufacturing.access_production', 'manufacturing.access_recipe', 'view_purchase_price', 'superadmin']);
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'andamento_da_ordem', true);
    $this->local = S::local();
    $this->pronto = EstoqueFixture::singleProduct(S::BIZ);
    $this->papel = F::custo(S::produtoComSaldo($this->local, 10000, 0.7603), 0.7603);
    F::receita($this->pronto, [$this->papel->variationId() => 0.25]);
    request()->setLaravelSession(app('session.store')); // o número da ordem lê a sessão
    $this->ordem = (int) app(OrdemEmRascunho::class)->criar(S::BIZ, $this->local, $this->pronto->variationId(), 10000, 'teste', $this->quem->id)->id;
});

function acertoPrever(object $t, float $acerto = 200, float $pct = 3): int
{
    Painel::gravar($t, 'fabricacao/acerto', ['ordem' => $t->ordem, 'material' => $t->papel->variationId(), 'acerto' => $acerto, 'pct' => $pct])->assertOk();

    return (int) DB::table('mfg_acertos')->where('transaction_id', $t->ordem)->value('id');
}

function acertoConsumo(int $ordem): float
{
    return (float) DB::table('transaction_sell_lines as l')->join('transactions as c', 'c.id', '=', 'l.transaction_id')->where('c.mfg_parent_production_purchase_id', $ordem)->sum('l.quantity');
}

function acertoCusto(int $ordem): float
{
    return round((float) DB::table('transactions')->where('id', $ordem)->value('final_total'), 2);
}

/** Salva a ordem pelo formulário, como a tela antiga manda. */
function acertoSalvar(object $t, string $pecas, string $folhas, array $extra = []): void
{
    $linha = (string) DB::table('transaction_sell_lines as l')->join('transactions as c', 'c.id', '=', 'l.transaction_id')->where('c.mfg_parent_production_purchase_id', $t->ordem)->value('l.id');
    $t->put("/manufacturing/production/{$t->ordem}", array_merge(['transaction_date' => now()->format('d/m/Y H:i'), 'location_id' => $t->local, 'final_total' => '1', 'variation_id' => $t->pronto->variationId(), 'quantity' => $pecas, 'ingredients' => [$linha => ['quantity' => $folhas]]], $extra));
}

it('UC-SUPRI-143 · previsto 2.775, usado 2.900, e os 125 a mais custam 95,04 na ordem', function () {
    Painel::ligar(AcertoETiragem::REGRA, ReservaDoInsumoDaOrdem::REGRA);
    expect([acertoConsumo($this->ordem), acertoCusto($this->ordem)])->toBe([2500.0, 1900.75]);

    $id = acertoPrever($this);
    expect([acertoConsumo($this->ordem), acertoCusto($this->ordem)])->toBe([2775.0, 2109.83]);
    $l = Painel::linhas($this, 'fabricacao/acerto')[(string) $id];
    expect($l)->toMatchArray(['base' => 2500, 'acerto' => 200, 'tiragem' => 75, 'previsto' => 2775, 'usado' => null])->and($l['situacao'][0])->toBe('Sem apontar');

    Painel::agir($this, 'fabricacao/acerto', $id, 'apontar', ['acerto' => 290, 'tiragem' => 110])->assertOk();
    Painel::agir($this, 'fabricacao/acerto', $id, 'apontar', ['acerto' => 290, 'tiragem' => 110])->assertOk(); // clique duplo não soma
    $l = Painel::linhas($this, 'fabricacao/acerto')[(string) $id];
    expect($l)->toMatchArray(['usado' => 2900, 'diferenca' => 125, 'custo_acerto' => 220.49, 'custo_tiragem' => 83.63, 'custo' => 95.04])->and($l['situacao'][0])->toBe('Gastou mais');
    // Segundo caminho para os 95,04: quanto o custo da ordem subiu.
    expect([acertoConsumo($this->ordem), acertoCusto($this->ordem)])->toBe([2900.0, 2204.87])->and(round(2204.87 - 2109.83, 2))->toBe(95.04)
        ->and((float) DB::table('stock_reservations')->where('transaction_id', $this->ordem)->where('status', 'active')->sum('qty_reserved'))->toBe(2900.0)
        ->and(S::saldo($this->papel, $this->local))->toBe(10000.0); // apontar não baixa; finalizar baixa

    expect(F::terminar($this, $this->ordem, 10000))->toMatchArray(['success' => true])
        ->and([S::saldo($this->papel, $this->local), acertoCusto($this->ordem)])->toBe([7100.0, 2204.87])
        ->and(Painel::linhas($this, 'fabricacao/acerto')[(string) $id]['acoes'])->toBe([]);
    Painel::agir($this, 'fabricacao/acerto', $id, 'apontar', ['acerto' => 1, 'tiragem' => 1])->assertStatus(422);
    expect(S::saldo($this->papel, $this->local))->toBe(7100.0);
});

it('UC-SUPRI-144 · mudar a tiragem da ordem refaz a rodagem e não o acerto', function () {
    Painel::ligar(AcertoETiragem::REGRA);
    acertoPrever($this);
    acertoSalvar($this, '10000', '2775'); // salvar sem mudar
    expect(acertoConsumo($this->ordem))->toBe(2775.0);
    acertoSalvar($this, '12000', '3330'); // a tela escala tudo: 2.775 × 1,2
    expect(acertoConsumo($this->ordem))->toBe(3290.0); // 3.000 + 200 + 90
    // Quantidade digitada vale como está, e o registro acompanha.
    acertoSalvar($this, '12000', '3400');
    $p = DB::table('mfg_acertos')->where('transaction_id', $this->ordem)->first();
    expect(acertoConsumo($this->ordem))->toBe(3400.0)->and(round($p->base + $p->acerto + $p->tiragem, 4))->toBe(3400.0)->and((float) $p->acerto)->toBe(200.0);
});

it('UC-SUPRI-144 · terminar uma parte reparte as perdas, e tirar volta à quantidade sem perda', function () {
    Painel::ligar(AcertoETiragem::REGRA);
    $id = acertoPrever($this);
    expect(F::terminar($this, $this->ordem, 4000))->toMatchArray(['success' => true]);
    $soma = fn (string $campo) => (float) DB::table('mfg_acertos')->where('business_id', S::BIZ)->where('variation_id', $this->papel->variationId())->sum($campo);
    expect(DB::table('mfg_acertos')->where('variation_id', $this->papel->variationId())->count())->toBe(2)
        ->and([$soma('base'), $soma('acerto'), $soma('tiragem')])->toBe([2500.0, 200.0, 75.0])
        ->and([acertoConsumo($this->ordem), S::saldo($this->papel, $this->local)])->toBe([1665.0, 8890.0]); // 2.775 × 0,6 e 10.000 − 1.110
    Painel::agir($this, 'fabricacao/acerto', $id, 'tirar')->assertOk();
    expect(acertoConsumo($this->ordem))->toBe(1500.0);
    Painel::agir($this, 'fabricacao/acerto', $id, 'tirar')->assertStatus(422);
    expect(acertoConsumo($this->ordem))->toBe(1500.0);
});

it('UC-SUPRI-144 · prever duas vezes não soma, e folha não se perde pela metade', function () {
    Painel::ligar(AcertoETiragem::REGRA);
    DB::table('units')->where('id', $this->papel->unitId)->update(['allow_decimal' => 0]);
    $id = acertoPrever($this, 200, 3.01); // 75,25
    expect(acertoConsumo($this->ordem))->toBe(2776.0);
    Painel::gravar($this, 'fabricacao/acerto', ['ordem' => $this->ordem, 'material' => $this->papel->variationId(), 'acerto' => 200, 'pct' => 3])->assertStatus(422);
    Painel::agir($this, 'fabricacao/acerto', $id, 'mudar', ['acerto' => 200, 'pct' => 3])->assertOk();
    expect(acertoConsumo($this->ordem))->toBe(2775.0)->and(DB::table('mfg_acertos')->where('transaction_id', $this->ordem)->count())->toBe(1);
});

it('UC-SUPRI-145 · desligada nada muda; outra empresa e quem não acessa a fabricação são recusados na rota', function () {
    $this->get('/suprimentos/fabricacao/acerto')->assertNotFound();
    acertoSalvar($this, '12000', '3000');
    expect(acertoConsumo($this->ordem))->toBe(3000.0)->and(DB::table('mfg_acertos')->where('transaction_id', $this->ordem)->count())->toBe(0);

    Painel::ligar(AcertoETiragem::REGRA);
    $id = acertoPrever($this);
    $vizinha = (int) DB::table('transactions')->insertGetId(['business_id' => S::VIZINHA, 'location_id' => S::local(S::VIZINHA), 'type' => 'production_purchase', 'status' => 'pending', 'mfg_is_final' => 0, 'payment_status' => 'due',
        'transaction_date' => now(), 'final_total' => 0, 'created_by' => EstoqueFixture::userId(S::VIZINHA), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    Painel::gravar($this, 'fabricacao/acerto', ['ordem' => $vizinha, 'material' => $this->papel->variationId(), 'acerto' => 1, 'pct' => 1])->assertStatus(422);
    $deLa = (int) DB::table('mfg_acertos')->insertGetId(['business_id' => S::VIZINHA, 'transaction_id' => $vizinha, 'variation_id' => $this->papel->variationId(), 'pecas' => 1, 'base' => 1, 'acerto' => 1, 'tiragem_pct' => 0, 'tiragem' => 0]);
    Painel::agir($this, 'fabricacao/acerto', $deLa, 'tirar')->assertStatus(422);
    expect(DB::table('mfg_acertos')->where('id', $deLa)->exists())->toBeTrue()->and(Painel::linhas($this, 'fabricacao/acerto'))->not->toHaveKey((string) $deLa);

    S::entrar($this, ['purchase.view']);
    $this->get('/suprimentos/fabricacao/acerto')->assertNotFound();
    Painel::agir($this, 'fabricacao/acerto', $id, 'tirar')->assertNotFound();
    expect(DB::table('mfg_acertos')->where('id', $id)->exists())->toBeTrue();
});
