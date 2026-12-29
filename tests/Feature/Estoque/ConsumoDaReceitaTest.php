<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;
use Tests\Support\FabricacaoFixture as F;
use Tests\Support\PainelDeSuprimentos as Painel;
use Tests\Support\SuprimentosFixture as S;

/**
 * Para onde foi a carne (UC-SUPRI-163 a 166): o que saiu entre duas contagens contra o que as fichas e as ordens pediam.
 *
 *   20 + 30 − 8 = 42 saíram · 180 pratos × 0,2 = 36 · perda lançada 2 · sem explicação 4 kg × 40 = 160
 *
 * As linhas são gravadas direto, com data, fora do código testado. Contrato: resources/js/Pages/Suprimentos/Painel.casos.md.
 *
 * @covers-us US-ESTOQUE-051
 */
uses(DatabaseTransactions::class);

const CONSUMO = 'custos/consumo';
const CONSUMO_PERMISSOES = ['stock_report.view', 'product.update', 'view_purchase_price'];

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    S::entrar($this, CONSUMO_PERMISSOES);
    $this->local = S::local();
    $this->carne = F::custo(EstoqueFixture::singleProduct(S::BIZ), 40);
    $this->prato = EstoqueFixture::singleProduct(S::BIZ, false);
});

function consumoDocumento(EstoqueProduto $p, int $local, string $tipo, string $status, int $diasAtras): int
{
    $quando = now()->subDays($diasAtras);

    return (int) DB::table('transactions')->insertGetId(['business_id' => $p->businessId, 'location_id' => $local, 'type' => $tipo, 'status' => $status, 'payment_status' => 'paid', 'transaction_date' => $quando, 'final_total' => 0,
        'total_before_tax' => 0, 'created_by' => EstoqueFixture::userId($p->businessId), 'essentials_duration' => 0, 'created_at' => $quando, 'updated_at' => $quando]);
}

/** Uma linha de venda. @param array<string, mixed> $extra */
function consumoLinha(int $venda, EstoqueProduto $p, float $q, array $extra = []): int
{
    return (int) DB::table('transaction_sell_lines')->insertGetId($extra + ['transaction_id' => $venda, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => $q, 'unit_price' => 1, 'unit_price_inc_tax' => 1,
        'item_tax' => 0, 'children_type' => '', 'created_at' => now(), 'updated_at' => now()]);
}

/** Venda do prato como o sistema grava: a linha do prato e, embaixo, a do insumo da ficha. Devolve a linha do prato. */
function consumoPrato(object $t, float $pratos, float $porPrato, int $diasAtras = 5): int
{
    $venda = consumoDocumento($t->prato, $t->local, 'sell', 'final', $diasAtras);
    $linha = consumoLinha($venda, $t->prato, $pratos);
    if ($porPrato > 0) {
        consumoLinha($venda, $t->carne, $pratos * $porPrato, ['parent_sell_line_id' => $linha, 'children_type' => 'combo']);
    }

    return $linha;
}

function consumoPerda(EstoqueProduto $p, int $local, float $q, int $diasAtras = 4): int
{
    $a = consumoDocumento($p, $local, 'stock_adjustment', 'received', $diasAtras);
    DB::table('stock_adjustment_lines')->insert(['transaction_id' => $a, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => $q, 'unit_price' => 40, 'created_at' => now(), 'updated_at' => now()]);

    return $a;
}

/** Contagem já fechada: o que se contou e o que o sistema dizia naquela hora. */
function consumoContagem(EstoqueProduto $p, int $local, float $contado, float $sistema, int $diasAtras, array $extra = []): void
{
    $quando = now()->subDays($diasAtras);
    $quem = EstoqueFixture::userId($p->businessId);
    $c = (int) DB::table('estoque_contagens')->insertGetId($extra + ['business_id' => $p->businessId, 'location_id' => $local, 'status' => 'fechada', 'aberta_por' => $quem, 'aberta_em' => $quando, 'created_at' => $quando, 'updated_at' => $quando]);
    DB::table('estoque_contagem_itens')->insert(['business_id' => $p->businessId, 'contagem_id' => $c, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'qtd_contada' => $contado, 'saldo_no_momento' => $sistema,
        'contado_por' => $quem, 'contado_em' => $quando, 'created_at' => $quando, 'updated_at' => $quando]);
}

/** @return array<string, mixed> a linha da carne na tela */
function consumoCarne(object $t, string $periodo = ''): array
{
    return Painel::linhas($t, CONSUMO.$periodo)["{$t->local}-{$t->carne->variationId()}"];
}

/** O caso inteiro da carne: contagem de 20, compra de 30, 180 pratos, perda de 2 e contagem de 8. */
function consumoCaso(object $t): void
{
    consumoContagem($t->carne, $t->local, 20, 20, 10);
    S::lote($t->carne, $t->local, 30, 40, [], 9);
    consumoPrato($t, 180, 0.2);
    consumoPerda($t->carne, $t->local, 2);
    consumoContagem($t->carne, $t->local, 8, 12, 1); // o sistema dizia 20 + 30 − 36 − 2 = 12
}

it('UC-SUPRI-163 · a conta da carne fecha: 42 saíram, 36 pela ficha, 2 de perda, faltam 4 kg no valor de 160', function () {
    Painel::ligar('consumo_da_receita');
    consumoCaso($this);
    $l = consumoCarne($this);
    expect(array_map(fn ($k) => (float) $l[$k], ['abertura', 'entrou', 'fechamento', 'saiu', 'ficha', 'ordens', 'perda', 'sem_explicacao', 'valor']))->toBe([20.0, 30.0, 8.0, 42.0, 36.0, 0.0, 2.0, 4.0, 160.0])
        ->and($l['situacao'])->toBe(['Falta explicar', 'destructive']);
    // Outro caminho: o que o sistema dizia no fechamento menos o que se contou.
    expect(12.0 - 8.0)->toBe((float) $l['sem_explicacao']);
    $n = array_column(Painel::pagina($this, CONSUMO)['numeros'], 'valor', 'rotulo');
    expect((float) $n['Valor sem explicação'])->toBe(160.0)->and($n['Produtos com falta'])->toBe(1);
});

it('UC-SUPRI-163 · entraram 5, usou 3, devolveu 1: falta 1', function () {
    Painel::ligar('consumo_da_receita');
    $peca = F::custo(EstoqueFixture::singleProduct(S::BIZ), 200);
    consumoContagem($peca, $this->local, 0, 0, 10);
    S::lote($peca, $this->local, 5, 200, [], 9);
    F::venda($peca, $this->local, 3, now()->subDays(5));
    consumoPerda($peca, $this->local, 1);
    consumoContagem($peca, $this->local, 0, 1, 1);
    $l = Painel::linhas($this, CONSUMO)["{$this->local}-{$peca->variationId()}"];
    expect(array_map(fn ($k) => (float) $l[$k], ['saiu', 'ficha', 'perda', 'sem_explicacao', 'valor']))->toBe([5.0, 3.0, 1.0, 1.0, 200.0]);
});

it('UC-SUPRI-163 · o ajuste que a contagem gerou não vira perda, e o insumo da ordem entra na coluna dele', function () {
    Painel::ligar('consumo_da_receita');
    // Contou 18 onde o sistema dizia 20; a aprovação baixou 2. Isso não explica nada do que veio depois.
    $ajuste = consumoPerda($this->carne, $this->local, 2, 9);
    consumoContagem($this->carne, $this->local, 18, 20, 10, ['status' => 'ajustada', 'ajustada_em' => now()->subDays(9), 'ajuste_transaction_id' => $ajuste]);
    $ordem = consumoDocumento($this->carne, $this->local, 'production_sell', 'final', 6);
    consumoLinha($ordem, $this->carne, 10);
    consumoContagem($this->carne, $this->local, 7, 8, 1);
    $l = consumoCarne($this);
    expect(array_map(fn ($k) => (float) $l[$k], ['saiu', 'ordens', 'perda', 'sem_explicacao']))->toBe([11.0, 10.0, 0.0, 1.0]);
});

it('UC-SUPRI-164 · sem as duas contagens avisa e não acusa falta', function () {
    Painel::ligar('consumo_da_receita');
    consumoPrato($this, 180, 0.2);
    expect(consumoCarne($this))->toMatchArray(['situacao' => ['Faltam contagens', 'warning'], 'sem_explicacao' => null, 'valor' => null]);
    consumoContagem($this->carne, $this->local, 20, 20, 10);
    consumoContagem($this->carne, $this->local, 1, 1, 1, ['status' => 'cancelada']);
    expect(consumoCarne($this)['situacao'][0])->toBe('Faltam contagens');
});

it('UC-SUPRI-164 · prato vendido sem ficha segura a acusação; marcar que não leva insumo libera, uma vez só, e dá para voltar', function () {
    Painel::ligar('consumo_da_receita');
    consumoCaso($this);
    $this->prato = EstoqueFixture::singleProduct(S::BIZ, false);
    consumoPrato($this, 7, 0);
    $id = "ficha-{$this->local}-{$this->prato->variationId()}";
    $linhas = Painel::linhas($this, CONSUMO);
    expect($linhas[$id])->toMatchArray(['situacao' => ['Sem ficha', 'warning'], 'acoes' => ['dispensar']])
        ->and(consumoCarne($this))->toMatchArray(['situacao' => ['Falta ficha de prato', 'warning'], 'sem_explicacao' => null, 'valor' => null]);

    Painel::agir($this, CONSUMO, $id, 'dispensar')->assertOk();
    Painel::agir($this, CONSUMO, $id, 'dispensar')->assertOk();
    expect(DB::table('estoque_sem_insumo')->where('business_id', S::BIZ)->where('variation_id', $this->prato->variationId())->count())->toBe(1)
        ->and((float) consumoCarne($this)['sem_explicacao'])->toBe(4.0)->and(Painel::linhas($this, CONSUMO)[$id]['situacao'][0])->toBe('Não leva insumo');
    Painel::agir($this, CONSUMO, $id, 'pedir_ficha')->assertOk();
    expect(consumoCarne($this)['sem_explicacao'])->toBeNull();
});

it('UC-SUPRI-164 · lançamento com data trocada pede conferência em vez de acusar', function () {
    Painel::ligar('consumo_da_receita');
    consumoContagem($this->carne, $this->local, 20, 20, 10);
    S::lote($this->carne, $this->local, 30, 40, [], 12); // entrou no saldo depois da contagem, mas com data de antes
    consumoContagem($this->carne, $this->local, 45, 50, 1);
    expect(consumoCarne($this))->toMatchArray(['situacao' => ['Confira as datas', 'warning'], 'sem_explicacao' => null]);
});

it('UC-SUPRI-165 · o insumo do adicional conta como ficha; o adicional sem insumo aparece como sem ficha', function () {
    Painel::ligar('consumo_da_receita');
    consumoContagem($this->carne, $this->local, 10, 10, 10);
    $prato = consumoPrato($this, 10, 0.2); // 2 kg
    $venda = (int) DB::table('transaction_sell_lines')->where('id', $prato)->value('transaction_id');
    $adicional = EstoqueFixture::singleProduct(S::BIZ, false);
    DB::table('products')->where('id', $adicional->productId)->update(['type' => 'modifier']);
    $linha = consumoLinha($venda, $adicional, 5, ['parent_sell_line_id' => $prato, 'children_type' => 'modifier']);
    consumoContagem($this->carne, $this->local, 7, 8, 1);
    // Hoje o adicional não baixa insumo: o relatório diz isso, e não acusa.
    expect(Painel::linhas($this, CONSUMO)["ficha-{$this->local}-{$adicional->variationId()}"]['situacao'][0])->toBe('Sem ficha')->and(consumoCarne($this)['sem_explicacao'])->toBeNull();

    // Quando ele passa a baixar, a linha do insumo fica embaixo da linha do adicional: 5 × 0,2 = 1 kg.
    consumoLinha($venda, $this->carne, 1, ['parent_sell_line_id' => $linha, 'children_type' => 'combo']);
    DB::table('estoque_contagem_itens')->where('variation_id', $this->carne->variationId())->where('qtd_contada', 7)->update(['saldo_no_momento' => 7]);
    $l = consumoCarne($this);
    expect([(float) $l['ficha'], (float) $l['sem_explicacao'], $l['situacao'][0]])->toBe([3.0, 0.0, 'Bate'])
        ->and(Painel::linhas($this, CONSUMO))->not->toHaveKey("ficha-{$this->local}-{$adicional->variationId()}");
});

it('UC-SUPRI-166 · o período escolhido manda; data que não existe volta para os últimos 30 dias', function () {
    Painel::ligar('consumo_da_receita');
    consumoCaso($this);
    $dia = fn (int $atras) => now()->subDays($atras)->toDateString();
    // Só a contagem de abertura cai no período.
    expect(consumoCarne($this, "?de={$dia(10)}&ate={$dia(3)}")['situacao'][0])->toBe('Faltam contagens');
    $p = Painel::pagina($this, CONSUMO.'?de=2026-02-31&ate[]=x');
    expect(array_column($p['filtros'], 'valor', 'chave'))->toBe(['de' => $dia(30), 'ate' => $dia(0)]);
});

it('UC-SUPRI-166 · desligada não existe; outra empresa, outra filial e quem não tem permissão ficam de fora na rota', function () {
    consumoCaso($this);
    $this->get('/suprimentos/'.CONSUMO)->assertNotFound();

    Painel::ligar('consumo_da_receita');
    $alheio = F::custo(EstoqueFixture::singleProduct(S::VIZINHA), 40);
    $longe = S::local(S::VIZINHA);
    consumoContagem($alheio, $longe, 20, 20, 10);
    consumoContagem($alheio, $longe, 8, 20, 1);
    $pratoAlheio = EstoqueFixture::singleProduct(S::VIZINHA, false);
    expect(Painel::linhas($this, CONSUMO))->not->toHaveKey("{$longe}-{$alheio->variationId()}");
    Painel::agir($this, CONSUMO, "ficha-{$longe}-{$pratoAlheio->variationId()}", 'dispensar')->assertStatus(422);
    expect(DB::table('estoque_sem_insumo')->where('variation_id', $pratoAlheio->variationId())->exists())->toBeFalse();

    S::entrar($this, CONSUMO_PERMISSOES, [S::local()]);
    expect(Painel::linhas($this, CONSUMO))->not->toHaveKey("{$this->local}-{$this->carne->variationId()}");

    // Vê sem o custo, e não muda nada.
    S::entrar($this, ['stock_report.view']);
    expect(consumoCarne($this))->not->toHaveKey('valor')->and(array_column(Painel::pagina($this, CONSUMO)['numeros'], 'rotulo'))->not->toContain('Valor sem explicação');
    Painel::agir($this, CONSUMO, "ficha-{$this->local}-{$this->prato->variationId()}", 'dispensar')->assertForbidden();
    S::entrar($this, ['product.update']);
    $this->get('/suprimentos/'.CONSUMO)->assertNotFound();
});
