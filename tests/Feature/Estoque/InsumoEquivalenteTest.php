<?php

declare(strict_types=1);

use App\Services\Estoque\AcertoETiragem;
use App\Services\Estoque\InsumoEquivalente;
use App\Services\Estoque\ReservaDoInsumoDaOrdem;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Manufacturing\Services\OrdemEmRascunho;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;
use Tests\Support\FabricacaoFixture as F;
use Tests\Support\PainelDeSuprimentos as Painel;
use Tests\Support\SuprimentosFixture as S;

/**
 * Papel reservado e troca por equivalente (UC-SUPRI-146 a 149). Saldo 8.000; a ordem A guarda 5.000 e a B pede 4.000: sobram
 * 3.000 e faltam 1.000. O outro papel tem 6.000.
 *
 * @covers-us US-ESTOQUE-042
 */
uses(DatabaseTransactions::class);

const EQUIVALENTE_ONDE = 'fabricacao/trocar-insumo';

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    $this->quem = S::entrar($this, ['manufacturing.access_production', 'manufacturing.access_recipe', 'product.view', 'product.update', 'view_purchase_price', 'superadmin']);
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'andamento_da_ordem', true);
    $this->local = S::local();
    $this->pronto = EstoqueFixture::singleProduct(S::BIZ);
    $this->papel = F::custo(S::produtoComSaldo($this->local, 8000, 1), 1);
    $this->outro = F::custo(S::produtoComSaldo($this->local, 6000, 1.5), 1.5);
    DB::table('products')->where('id', $this->outro->productId)->update(['unit_id' => $this->papel->unitId]);
    F::receita($this->pronto, [$this->papel->variationId() => 1]);
});

function eqOrdem(object $t, float $folhas): int
{
    request()->setLaravelSession(app('session.store')); // o número da ordem lê a sessão

    return (int) app(OrdemEmRascunho::class)->criar(S::BIZ, $t->local, $t->pronto->variationId(), $folhas, 'teste', $t->quem->id)->id;
}

/** Liga tudo, cadastra o par e abre as ordens A e B. @return array{0: int, 1: int, 2: string} A, B e a linha da troca */
function eqPreparar(object $t): array
{
    Painel::ligar(ReservaDoInsumoDaOrdem::REGRA, InsumoEquivalente::REGRA);
    Painel::gravar($t, 'fabricacao/equivalentes', ['produto' => $t->papel->variationId(), 'equivalente' => $t->outro->variationId()])->assertOk();
    [$a, $b] = [eqOrdem($t, 5000), eqOrdem($t, 4000)];

    return [$a, $b, "{$b}-{$t->papel->variationId()}-{$t->outro->variationId()}"];
}

function eqUsa(int $ordem, EstoqueProduto $p): float
{
    return (float) DB::table('transaction_sell_lines as l')->join('transactions as c', 'c.id', '=', 'l.transaction_id')->where('c.mfg_parent_production_purchase_id', $ordem)->where('l.variation_id', $p->variationId())->sum('l.quantity');
}

function eqReserva(int $ordem, EstoqueProduto $p): float
{
    return (float) DB::table('stock_reservations')->where('transaction_id', $ordem)->where('variation_id', $p->variationId())->where('status', 'active')->sum('qty_reserved');
}

function eqTrocar(object $t, string $linha, array $extra = []): Illuminate\Testing\TestResponse
{
    return Painel::agir($t, EQUIVALENTE_ONDE, $linha, 'usar', $extra + ['quanto' => 'tudo', 'aceite' => 'Cliente, por telefone']);
}

it('UC-SUPRI-146 · falta 1.000 para a segunda ordem, o equivalente aparece e nada é trocado sozinho', function () {
    [$a, $b, $linha] = eqPreparar($this);
    $l = Painel::linhas($this, EQUIVALENTE_ONDE);
    expect(array_keys($l))->toBe([$linha])
        ->and($l[$linha])->toMatchArray(['precisa' => 4000, 'falta' => 1000, 'livre' => 6000, 'diferenca' => 0.5]);
    expect([eqUsa($b, $this->papel), eqUsa($b, $this->outro), eqReserva($a, $this->papel), eqReserva($b, $this->papel)])->toBe([4000.0, 0.0, 5000.0, 4000.0])
        ->and(app(InsumoEquivalente::class)->aviso(S::BIZ, $b))->toContain('6.000 livre')
        ->and(app(InsumoEquivalente::class)->aviso(S::BIZ, $a))->toBe('');
});

it('UC-SUPRI-147 · escolhido o equivalente, a reserva passa para ele, uma vez só, e desfazer volta', function () {
    [$a, $b, $linha] = eqPreparar($this);
    eqTrocar($this, $linha, ['aceite' => ''])->assertStatus(422); // sem o sim do cliente não troca
    eqTrocar($this, $linha)->assertOk();
    eqTrocar($this, $linha)->assertStatus(422);
    expect([eqUsa($b, $this->papel), eqUsa($b, $this->outro)])->toBe([0.0, 4000.0])
        ->and([eqReserva($b, $this->papel), eqReserva($b, $this->outro), eqReserva($a, $this->papel)])->toBe([0.0, 4000.0, 5000.0])
        ->and((float) DB::table('transactions')->where('id', $b)->value('final_total'))->toBe(6000.0) // 4.000 × 1,50
        ->and(app(ReservaDoInsumoDaOrdem::class)->livre(S::BIZ, $this->local, [$this->papel->variationId(), $this->outro->variationId()]))->toBe([$this->papel->variationId() => 3000.0, $this->outro->variationId() => 2000.0])
        ->and([S::saldo($this->papel, $this->local), S::saldo($this->outro, $this->local)])->toBe([8000.0, 6000.0]);

    $troca = 't'.DB::table('mfg_trocas_insumo')->where('transaction_id', $b)->value('id');
    expect(Painel::linhas($this, EQUIVALENTE_ONDE)[$troca])->toMatchArray(['aceite' => 'Cliente, por telefone', 'acoes' => ['desfazer']]);
    Painel::agir($this, EQUIVALENTE_ONDE, $troca, 'desfazer')->assertOk();
    Painel::agir($this, EQUIVALENTE_ONDE, $troca, 'desfazer')->assertStatus(422);
    expect([eqUsa($b, $this->papel), eqUsa($b, $this->outro), eqReserva($b, $this->papel), eqReserva($b, $this->outro)])->toBe([4000.0, 0.0, 4000.0, 0.0])
        ->and((float) DB::table('transactions')->where('id', $b)->value('final_total'))->toBe(4000.0);
});

it('UC-SUPRI-147 · trocar só o que falta usa os dois papéis, e finalizar baixa de cada um', function () {
    [, $b, $linha] = eqPreparar($this);
    eqTrocar($this, $linha, ['quanto' => 'falta'])->assertOk();
    expect([eqUsa($b, $this->papel), eqUsa($b, $this->outro), eqReserva($b, $this->papel), eqReserva($b, $this->outro)])->toBe([3000.0, 1000.0, 3000.0, 1000.0]);
    expect(F::terminar($this, $b, 4000))->toMatchArray(['success' => true])
        ->and([S::saldo($this->papel, $this->local), S::saldo($this->outro, $this->local)])->toBe([5000.0, 5000.0]);
    $troca = 't'.DB::table('mfg_trocas_insumo')->where('transaction_id', $b)->value('id');
    Painel::agir($this, EQUIVALENTE_ONDE, $troca, 'desfazer')->assertStatus(422); // já baixou
    expect([S::saldo($this->papel, $this->local), S::saldo($this->outro, $this->local)])->toBe([5000.0, 5000.0]);
});

it('UC-SUPRI-148 · não troca por mais do que há livre, e o reservado para outra ordem não conta', function () {
    [, $b, $linha] = eqPreparar($this);
    eqTrocar($this, $linha, ['quantidade' => 6001])->assertStatus(422);
    // Outra ordem já guardou 5.000 do equivalente: sobram 1.000.
    DB::table('stock_reservations')->insert(['business_id' => S::BIZ, 'transaction_id' => 0, 'product_id' => $this->outro->productId, 'variation_id' => $this->outro->variationId(), 'location_id' => $this->local,
        'qty_reserved' => 5000, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    expect(Painel::linhas($this, EQUIVALENTE_ONDE)[$linha]['livre'])->toEqual(1000);
    eqTrocar($this, $linha)->assertStatus(422);
    expect(eqUsa($b, $this->papel))->toBe(4000.0)->and(DB::table('mfg_trocas_insumo')->where('transaction_id', $b)->count())->toBe(0);
    eqTrocar($this, $linha, ['quanto' => 'falta'])->assertOk();
    expect([eqUsa($b, $this->papel), eqUsa($b, $this->outro)])->toBe([3000.0, 1000.0]);
});

it('UC-SUPRI-148 · a perda de acerto e de tiragem vai junto com o papel escolhido', function () {
    [, $b, $linha] = eqPreparar($this);
    Painel::ligar(AcertoETiragem::REGRA);
    Painel::gravar($this, 'fabricacao/acerto', ['ordem' => $b, 'material' => $this->papel->variationId(), 'acerto' => 200, 'pct' => 5])->assertOk(); // 4.000 + 200 + 200
    eqTrocar($this, $linha, ['quanto' => 'falta'])->assertStatus(422);
    eqTrocar($this, $linha)->assertOk();
    $p = DB::table('mfg_acertos')->where('transaction_id', $b)->first();
    expect((int) $p->variation_id)->toBe($this->outro->variationId())->and((float) $p->base)->toBe(4000.0)
        ->and([eqUsa($b, $this->papel), eqUsa($b, $this->outro), eqReserva($b, $this->outro)])->toBe([0.0, 4400.0, 4400.0]);
});

it('UC-SUPRI-149 · desligada, sem a reserva, de outra empresa ou sem permissão, não há troca', function () {
    $this->get('/suprimentos/'.EQUIVALENTE_ONDE)->assertNotFound();
    Painel::ligar(InsumoEquivalente::REGRA); // sozinha, sem a reserva, continua fora
    $this->get('/suprimentos/'.EQUIVALENTE_ONDE)->assertNotFound();
    $solta = eqOrdem($this, 9000);
    expect(app(InsumoEquivalente::class)->aviso(S::BIZ, $solta))->toBe('')->and(eqUsa($solta, $this->papel))->toBe(9000.0);

    [, $b, $linha] = eqPreparar($this);
    // O par repetido, ao contrário ou com produto de outra empresa não entra.
    Painel::gravar($this, 'fabricacao/equivalentes', ['produto' => $this->outro->variationId(), 'equivalente' => $this->papel->variationId()])->assertStatus(422);
    $alheio = EstoqueFixture::singleProduct(S::VIZINHA);
    Painel::gravar($this, 'fabricacao/equivalentes', ['produto' => $this->papel->variationId(), 'equivalente' => $alheio->variationId()])->assertStatus(422);
    expect(DB::table('produtos_similares')->where('variation_a', $this->papel->variationId())->orWhere('variation_b', $this->papel->variationId())->count())->toBe(1);
    // Produto que ninguém ligou não serve, mesmo pedido direto na rota.
    $semPar = S::produtoComSaldo($this->local, 9000);
    eqTrocar($this, "{$b}-{$this->papel->variationId()}-{$semPar->variationId()}")->assertStatus(422);
    $vizinha = (int) DB::table('transactions')->insertGetId(['business_id' => S::VIZINHA, 'location_id' => S::local(S::VIZINHA), 'type' => 'production_purchase', 'status' => 'pending', 'mfg_is_final' => 0, 'payment_status' => 'due',
        'transaction_date' => now(), 'final_total' => 0, 'created_by' => EstoqueFixture::userId(S::VIZINHA), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    eqTrocar($this, "{$vizinha}-{$this->papel->variationId()}-{$this->outro->variationId()}")->assertStatus(422);

    S::entrar($this, ['product.view']);
    eqTrocar($this, $linha)->assertNotFound();
    Painel::gravar($this, 'fabricacao/equivalentes', ['produto' => $this->papel->variationId(), 'equivalente' => $semPar->variationId()])->assertForbidden();
    expect(eqUsa($b, $this->papel))->toBe(4000.0);
});
