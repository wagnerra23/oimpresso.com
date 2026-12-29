<?php

declare(strict_types=1);

use App\Services\Estoque\CompromissosDoEstoque;
use App\Services\Estoque\ReservaDoInsumoDaOrdem;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Compras\Services\NecessidadeDeCompra;
use Modules\Manufacturing\Services\OrdemEmRascunho;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;
use Tests\Support\FabricacaoFixture as F;
use Tests\Support\PainelDeSuprimentos as Painel;
use Tests\Support\SuprimentosFixture as S;

/**
 * A ordem em rascunho guarda o insumo dela (UC-SUPRI-120 a 123). Saldo 100, ordem A pede 70 e a B pede 50: a A leva 70, a B só
 * enxerga 30 e faltam 20 para comprar.
 *
 * @covers-us US-ESTOQUE-030
 */
uses(DatabaseTransactions::class);

const RIO_AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    $this->quem = S::entrar($this, ['manufacturing.access_production', 'manufacturing.access_recipe', 'superadmin']);
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'andamento_da_ordem', true);
    $this->local = S::local();
    $this->pronto = EstoqueFixture::singleProduct(S::BIZ);
    $this->chapa = F::custo(S::produtoComSaldo($this->local, 100, 8), 8);
    F::receita($this->pronto, [$this->chapa->variationId() => 10]); // 10 kg por peça
});

/** Ordem em rascunho de N peças, 10 kg cada uma. */
function rioOrdem(object $t, float $pecas): int
{
    request()->setLaravelSession(app('session.store')); // o número da ordem lê a sessão

    return (int) app(OrdemEmRascunho::class)->criar(S::BIZ, $t->local, $t->pronto->variationId(), $pecas, 'teste', $t->quem->id)->id;
}

/** Soma das reservas da ordem numa situação. */
function rioReserva(int $ordem, string $situacao = 'active'): float
{
    return (float) DB::table('stock_reservations')->where('business_id', S::BIZ)->where('transaction_id', $ordem)->where('status', $situacao)->sum('qty_reserved');
}

/** Quanto resta nos lotes: o segundo caminho do saldo. */
function rioLote(EstoqueProduto $p): float
{
    return (float) DB::table('purchase_lines')->where('variation_id', $p->variationId())->sum(DB::raw('quantity - quantity_sold - quantity_adjusted - quantity_returned - mfg_quantity_used'));
}

/** O que o comprador vê faltar deste produto. */
function rioComprar(object $t): float
{
    return (float) (collect(app(NecessidadeDeCompra::class)->listar(S::BIZ))->firstWhere('variation_id', $t->chapa->variationId())['necessidade'] ?? 0);
}

function rioPrometido(object $t): float
{
    return (float) app(CompromissosDoEstoque::class)->prometido(S::BIZ, [$t->local])->get()->where('variation_id', $t->chapa->variationId())->sum('qtd');
}

/** Corpo do formulário da ordem. */
function rioFormulario(object $t, string $pecas, string $kg, string $chave, array $extra = []): array
{
    return array_merge(['transaction_date' => now()->format('d/m/Y H:i'), 'location_id' => $t->local, 'final_total' => '1', 'variation_id' => $t->pronto->variationId(), 'quantity' => $pecas, 'ingredients' => [$chave => ['quantity' => $kg]]], $extra);
}

it('UC-SUPRI-120 · a segunda ordem só enxerga o que sobrou da primeira, e a falta chega ao comprador', function () {
    Painel::ligar(ReservaDoInsumoDaOrdem::REGRA);
    [$a, $b] = [rioOrdem($this, 7), rioOrdem($this, 5)];

    expect([rioReserva($a), rioReserva($b)])->toBe([70.0, 50.0])
        ->and([S::saldo($this->chapa, $this->local), rioLote($this->chapa)])->toBe([100.0, 100.0]); // reservar não baixa
    $l = Painel::linhas($this, 'fabricacao/reservas');
    $v = $this->chapa->variationId();
    expect($l["{$a}-{$v}"])->toMatchArray(['precisa' => 70, 'reservado' => 70, 'falta' => 0])
        ->and($l["{$b}-{$v}"])->toMatchArray(['precisa' => 50, 'reservado' => 50, 'falta' => 20]); // 50 − (100 − 70)
    // Dois caminhos para a mesma falta: a fila das ordens e a necessidade do comprador (120 − 100).
    expect(rioComprar($this))->toBe(20.0)
        ->and(rioPrometido($this))->toBe(120.0); // cada ordem conta uma vez, não pela reserva e de novo pela linha
    // A B não gasta o que é da A, nem inteira nem pela metade maior que 30.
    expect(F::terminar($this, $b, 5))->toMatchArray(['success' => false])
        ->and(F::terminar($this, $b, 4))->toMatchArray(['success' => false])
        ->and([S::saldo($this->chapa, $this->local), S::saldo($this->pronto, $this->local), rioReserva($b)])->toBe([100.0, 0.0, 50.0]);
    // 3 peças usam os 30 livres: a reserva da B encolhe para o que falta.
    expect(F::terminar($this, $b, 3))->toMatchArray(['success' => true])
        ->and([S::saldo($this->chapa, $this->local), rioLote($this->chapa), rioReserva($b), rioReserva($a)])->toBe([70.0, 70.0, 20.0, 70.0]);
});

it('UC-SUPRI-121 · finalizar consome a reserva uma vez, e excluir solta', function () {
    Painel::ligar(ReservaDoInsumoDaOrdem::REGRA);
    [$a, $b] = [rioOrdem($this, 7), rioOrdem($this, 5)];
    expect(F::terminar($this, $a, 7))->toMatchArray(['success' => true]);
    expect([rioReserva($a), rioReserva($a, 'consumed'), S::saldo($this->chapa, $this->local), rioLote($this->chapa)])->toBe([0.0, 70.0, 30.0, 30.0]);
    // Repetir não consome de novo.
    F::terminar($this, $a, 7);
    app(ReservaDoInsumoDaOrdem::class)->acertar(S::BIZ, $a);
    expect([rioReserva($a, 'consumed'), S::saldo($this->chapa, $this->local)])->toBe([70.0, 30.0]);

    $this->delete("/manufacturing/production/{$b}", [], RIO_AJAX)->assertJson(['success' => true]);
    $this->delete("/manufacturing/production/{$b}", [], RIO_AJAX);
    expect([rioReserva($b), rioReserva($b, 'released'), S::saldo($this->chapa, $this->local), rioComprar($this)])->toBe([0.0, 50.0, 30.0, 0.0]);
});

it('UC-SUPRI-121 · excluir a primeira ordem deixa a segunda usar tudo', function () {
    Painel::ligar(ReservaDoInsumoDaOrdem::REGRA);
    [$a, $b] = [rioOrdem($this, 7), rioOrdem($this, 5)];
    $this->delete("/manufacturing/production/{$a}", [], RIO_AJAX)->assertJson(['success' => true]);
    expect(F::terminar($this, $b, 5))->toMatchArray(['success' => true])
        ->and([S::saldo($this->chapa, $this->local), rioLote($this->chapa)])->toBe([50.0, 50.0]);
});

it('UC-SUPRI-122 · criar, editar e finalizar pela tela acertam a reserva, e o aumento vai para o fim da fila', function () {
    Painel::ligar(ReservaDoInsumoDaOrdem::REGRA);
    $ingrediente = (string) DB::table('mfg_recipe_ingredients')->where('variation_id', $this->chapa->variationId())->value('id');
    $this->post('/manufacturing/production', rioFormulario($this, '7', '70', $ingrediente));
    $a = (int) DB::table('transactions')->where('type', 'production_purchase')->where('location_id', $this->local)->max('id');
    $b = rioOrdem($this, 3);
    expect([rioReserva($a), rioReserva($b)])->toBe([70.0, 30.0]);

    $linha = fn () => (string) DB::table('transaction_sell_lines as l')->join('transactions as c', 'c.id', '=', 'l.transaction_id')->where('c.mfg_parent_production_purchase_id', $a)->value('l.id');
    $this->put("/manufacturing/production/{$a}", rioFormulario($this, '7', '70', $linha()));
    expect(rioReserva($a))->toBe(70.0)->and(DB::table('stock_reservations')->where('transaction_id', $a)->count())->toBe(1); // salvar sem mudar não duplica
    $this->put("/manufacturing/production/{$a}", rioFormulario($this, '8', '80', $linha()));
    $falta = collect(app(ReservaDoInsumoDaOrdem::class)->situacao(S::BIZ))->pluck('falta', 'ordem');
    expect(rioReserva($a))->toBe(80.0)->and([$falta[$a], $falta[$b]])->toBe([10.0, 0.0]); // a B, que já esperava, não perde os 30 dela

    // Ordem que nasceria finalizada também não leva o que está guardado.
    $this->post('/manufacturing/production', rioFormulario($this, '4', '40', $ingrediente, ['finalize' => 1]));
    expect(S::saldo($this->chapa, $this->local))->toBe(100.0)->and(S::saldo($this->pronto, $this->local))->toBe(0.0);
    // De volta a 70, finaliza pela tela e a reserva vira consumida.
    $this->put("/manufacturing/production/{$a}", rioFormulario($this, '7', '70', $linha(), ['finalize' => 1]));
    expect([S::saldo($this->chapa, $this->local), rioLote($this->chapa), rioReserva($a), rioReserva($b)])->toBe([30.0, 30.0, 0.0, 30.0]);
});

it('UC-SUPRI-122 · o que está guardado para uma venda também não é da ordem', function () {
    Painel::ligar(ReservaDoInsumoDaOrdem::REGRA);
    DB::table('stock_reservations')->insert(['business_id' => S::BIZ, 'transaction_id' => 0, 'product_id' => $this->chapa->productId, 'variation_id' => $this->chapa->variationId(), 'location_id' => $this->local,
        'qty_reserved' => 60, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    $a = rioOrdem($this, 5);
    expect(F::terminar($this, $a, 5))->toMatchArray(['success' => false])->and(S::saldo($this->chapa, $this->local))->toBe(100.0)
        ->and(F::terminar($this, $a, 4))->toMatchArray(['success' => true])->and(S::saldo($this->chapa, $this->local))->toBe(60.0);
});

it('UC-SUPRI-123 · desligada, nada é reservado e a segunda ordem gasta como sempre', function () {
    [$a, $b] = [rioOrdem($this, 7), rioOrdem($this, 5)];
    expect(DB::table('stock_reservations')->whereIn('transaction_id', [$a, $b])->count())->toBe(0)
        ->and(rioPrometido($this))->toBe(120.0)->and(rioComprar($this))->toBe(0.0)
        ->and(F::terminar($this, $b, 5))->toMatchArray(['success' => true])
        ->and([S::saldo($this->chapa, $this->local), rioLote($this->chapa)])->toBe([50.0, 50.0]);
    $this->get('/suprimentos/fabricacao/reservas')->assertNotFound();
});

it('UC-SUPRI-123 · ligar depois reserva por ordem escolhida, e desligar solta tudo', function () {
    $a = rioOrdem($this, 7);
    Painel::ligar(ReservaDoInsumoDaOrdem::REGRA);
    $id = "{$a}-{$this->chapa->variationId()}";
    expect(Painel::linhas($this, 'fabricacao/reservas')[$id])->toMatchArray(['reservado' => 0, 'acoes' => ['reservar']]);
    Painel::agir($this, 'fabricacao/reservas', $id, 'reservar')->assertOk();
    Painel::agir($this, 'fabricacao/reservas', $id, 'reservar')->assertOk();
    expect(rioReserva($a))->toBe(70.0);
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, ReservaDoInsumoDaOrdem::REGRA, null);
    expect([rioReserva($a), rioReserva($a, 'released')])->toBe([0.0, 70.0]);
});

it('UC-SUPRI-123 · outra empresa não solta nem reserva, e sem a permissão o endereço não existe', function () {
    Painel::ligar(ReservaDoInsumoDaOrdem::REGRA);
    $a = rioOrdem($this, 7);
    app(ReservaDoInsumoDaOrdem::class)->acertar(S::VIZINHA, $a);
    app(ReservaDoInsumoDaOrdem::class)->soltar(S::VIZINHA, $a);
    expect(rioReserva($a))->toBe(70.0)->and(app(ReservaDoInsumoDaOrdem::class)->situacao(S::VIZINHA, null, $a))->toBe([]);
    $vizinha = (int) DB::table('transactions')->insertGetId(['business_id' => S::VIZINHA, 'location_id' => S::local(S::VIZINHA), 'type' => 'production_purchase', 'status' => 'pending', 'mfg_is_final' => 0, 'payment_status' => 'due',
        'transaction_date' => now(), 'final_total' => 0, 'created_by' => EstoqueFixture::userId(S::VIZINHA), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    Painel::agir($this, 'fabricacao/reservas', $vizinha, 'reservar')->assertStatus(422);

    S::entrar($this, ['purchase.view']);
    $this->get('/suprimentos/fabricacao/reservas')->assertNotFound();
    Painel::agir($this, 'fabricacao/reservas', $a, 'reservar')->assertNotFound();
});
