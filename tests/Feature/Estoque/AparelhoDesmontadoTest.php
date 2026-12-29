<?php

declare(strict_types=1);

use App\Services\Suprimentos\DesmontagemDeAparelho;
use App\Services\Suprimentos\MovimentoInterno;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Repair\Tests\Support\JobSheetFixtures as Fx;
use Tests\Support\EstoqueFixture;
use Tests\Support\FabricacaoFixture;
use Tests\Support\PainelDeSuprimentos as Painel;
use Tests\Support\SuprimentosFixture as S;

/**
 * Aparelho da empresa desmontado para tirar peças (US-ESTOQUE-061).
 *
 * Conta à mão: aparelho de 300 = tela 180 + placa 80 + bateria 40. O estoque vale 300 antes e depois.
 *
 * @covers-us US-ESTOQUE-061
 */
uses(DatabaseTransactions::class);

const APD = 'assistencia/desmontar-aparelho';
const APD_TECNICO = ['job_sheet.edit', 'purchase.create', 'purchase.delete', 'view_purchase_price'];

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    $this->tecnico = S::entrar($this, APD_TECNICO);
    $this->local = S::local();
    $this->aparelho = S::produtoComSaldo($this->local, 1, 300);
    [$this->tela, $this->placa, $this->bateria] = [EstoqueFixture::singleProduct(S::BIZ), EstoqueFixture::singleProduct(S::BIZ), EstoqueFixture::singleProduct(S::BIZ)];
});

/** O pedido do caso. `null` no valor = divide o que sobrar. */
function apdPedido(object $t, ?float $tela = 180, ?float $placa = 80, ?float $bateria = null, array $extra = []): array
{
    $peca = fn ($p, $valor) => ['produto' => $p->variationId(), 'quantidade' => 1, 'divide' => $valor === null, 'valor' => $valor ?? 0];

    return $extra + ['produto' => $t->aparelho->variationId(), 'local' => $t->local, 'pecas' => [$peca($t->tela, $tela), $peca($t->placa, $placa), $peca($t->bateria, $bateria)], 'fecha' => false, 'descarte' => 0];
}

function apdUltima(): object
{
    return DB::table('assistencia_desmontagens')->where('business_id', S::BIZ)->orderByDesc('id')->first();
}

/** Saldo do aparelho, da tela, da placa e da bateria. */
function apdSaldos(object $t): array
{
    return array_map(fn ($p) => S::saldo($p, $t->local), [$t->aparelho, $t->tela, $t->placa, $t->bateria]);
}

it('UC-SUPRI-183 · o aparelho de 300 vira tela 180, placa 80 e bateria 40, só depois que outra pessoa aprova', function () {
    Painel::ligar('desmontar_aparelho');
    Painel::gravar($this, APD, apdPedido($this))->assertOk();
    Painel::gravar($this, APD, apdPedido($this))->assertStatus(422); // clique repetido
    $id = apdUltima()->id;
    expect(apdSaldos($this))->toBe([1.0, 0.0, 0.0, 0.0]);
    Painel::agir($this, APD, $id, 'aprovar')->assertStatus(422); // quem pediu não aprova

    S::entrar($this, APD_TECNICO);
    Painel::agir($this, APD, $id, 'aprovar')->assertOk();
    Painel::agir($this, APD, $id, 'aprovar')->assertStatus(422);
    expect(apdSaldos($this))->toBe([0.0, 1.0, 1.0, 1.0])
        ->and(DB::table('assistencia_desmontagem_itens')->where('desmontagem_id', $id)->orderBy('id')->pluck('valor')->map(fn ($v) => (float) $v)->all())->toBe([180.0, 80.0, 40.0])
        ->and(FabricacaoFixture::valorEmEstoque(S::BIZ, $this->local))->toBe(300.0) // segundo caminho: os lotes
        ->and([(float) apdUltima()->custo, (float) apdUltima()->descarte])->toBe([300.0, 0.0]);

    // Desfazer volta uma vez só, ao mesmo lote.
    Painel::agir($this, APD, $id, 'desfazer')->assertOk();
    Painel::agir($this, APD, $id, 'desfazer')->assertStatus(422);
    expect(apdSaldos($this))->toBe([1.0, 0.0, 0.0, 0.0])->and(FabricacaoFixture::valorEmEstoque(S::BIZ, $this->local))->toBe(300.0)
        ->and((float) DB::table('purchase_lines')->where('variation_id', $this->aparelho->variationId())->sum('quantity_adjusted'))->toBe(0.0);
});

it('UC-SUPRI-184 · a soma não passa do custo, o que sobra é o jogado fora, e o centavo que não divide não some', function () {
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'desmontar_aparelho', 1); // quem pede também aprova
    Painel::gravar($this, APD, apdPedido($this, 180, 80, 41))->assertStatus(422);
    Painel::gravar($this, APD, apdPedido($this, 180, 80, 30, ['fecha' => true, 'descarte' => 5]))->assertStatus(422); // faltam 5
    expect(apdSaldos($this))->toBe([1.0, 0.0, 0.0, 0.0])->and(DB::table('assistencia_desmontagens')->where('business_id', S::BIZ)->where('variation_id', $this->aparelho->variationId())->count())->toBe(0);

    Painel::gravar($this, APD, apdPedido($this, 180, 80, 10))->assertOk();
    expect((float) apdUltima()->descarte)->toBe(30.0)->and(FabricacaoFixture::valorEmEstoque(S::BIZ, $this->local))->toBe(270.0); // 300 − 30 no lixo

    // 100,00 em três partes iguais: 33,34 + 33,33 + 33,33. Com 10,00 jogados fora: 30,00 cada.
    expect(DesmontagemDeAparelho::dividir(10000, [null, null, null], [1, 1, 1], null))->toBe(['valores' => [3334, 3333, 3333], 'descarte' => 0])
        ->and(DesmontagemDeAparelho::dividir(10000, [null, null, null], [0, 0, 0], 1000))->toBe(['valores' => [3000, 3000, 3000], 'descarte' => 1000]);
    // 40,00 em 3 unidades: 2 × 13,3333 + 1 × 13,3334 = 40,0000.
    expect(DesmontagemDeAparelho::emLinhas(4000, 3))->toBe([['quantidade' => 2.0, 'custo' => 13.3333], ['quantidade' => 1.0, 'custo' => 13.3334]]);
});

it('UC-SUPRI-185 · peça que já saiu impede desfazer, o ajuste não se exclui por fora e aparelho de cliente não é doador', function () {
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'desmontar_aparelho', 1);
    $cliente = Fx::cliente(S::BIZ, (int) $this->tecnico->id);
    Fx::os(S::BIZ, $cliente, Fx::status(S::BIZ, 'Aberto APD'), (int) $this->tecnico->id, ['serial_no' => 'DO-CLIENTE']);
    Painel::gravar($this, APD, apdPedido($this, extra: ['numero' => 'DO-CLIENTE']))->assertStatus(422);
    $semSaldo = EstoqueFixture::singleProduct(S::BIZ);
    Painel::gravar($this, APD, apdPedido($this, extra: ['produto' => $semSaldo->variationId()]))->assertStatus(422);

    Painel::gravar($this, APD, apdPedido($this))->assertOk();
    $x = apdUltima();
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->delete("/stock-adjustments/{$x->saida_id}");
    $this->flushHeaders();
    expect(DB::table('transactions')->where('id', $x->saida_id)->exists())->toBeTrue()->and(S::saldo($this->aparelho, $this->local))->toBe(0.0);

    app(MovimentoInterno::class)->sair(S::BIZ, $this->local, [['variation_id' => $this->tela->variationId(), 'quantidade' => 1]], 'usada', (int) $this->tecnico->id);
    Painel::agir($this, APD, $x->id, 'desfazer')->assertStatus(422);
    expect(apdSaldos($this))->toBe([0.0, 0.0, 1.0, 1.0])->and(apdUltima()->status)->toBe('feita');
});

it('UC-SUPRI-185 · desligado não existe; outra empresa e quem não pode aprovar são recusados na rota', function () {
    Painel::gravar($this, APD, apdPedido($this))->assertNotFound();
    Painel::ligar('desmontar_aparelho');
    $vizinho = EstoqueFixture::singleProduct(S::VIZINHA);
    Painel::gravar($this, APD, apdPedido($this, extra: ['produto' => $vizinho->variationId()]))->assertStatus(422);
    $dela = (int) DB::table('assistencia_desmontagens')->insertGetId(['business_id' => S::VIZINHA, 'variation_id' => $vizinho->variationId(), 'location_id' => S::local(S::VIZINHA), 'status' => 'espera', 'created_at' => now(), 'updated_at' => now()]);
    Painel::agir($this, APD, $dela, 'aprovar')->assertStatus(422);
    expect(DB::table('assistencia_desmontagens')->where('id', $dela)->value('status'))->toBe('espera')->and(Painel::linhas($this, APD))->not->toHaveKey($dela);

    Painel::gravar($this, APD, apdPedido($this))->assertOk();
    $id = apdUltima()->id;
    S::entrar($this, ['job_sheet.edit']); // técnico: pede, não aprova
    Painel::agir($this, APD, $id, 'aprovar')->assertNotFound();
    S::entrar($this, ['purchase.view', 'purchase.create']);
    Painel::agir($this, APD, $id, 'aprovar')->assertNotFound();
    S::entrar($this, APD_TECNICO);
    Painel::agir($this, APD, $id, 'recusar', ['motivo' => 'ainda vende inteiro'])->assertOk();
    Painel::agir($this, APD, $id, 'aprovar')->assertStatus(422);
    expect(apdSaldos($this))->toBe([1.0, 0.0, 0.0, 0.0]);
});
