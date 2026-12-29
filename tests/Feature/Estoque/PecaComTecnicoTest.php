<?php

declare(strict_types=1);

use App\Services\Suprimentos\MercadoriaPresa;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Repair\Entities\JobSheet;
use Modules\Repair\Services\VendaDaOs;
use Modules\Repair\Tests\Support\JobSheetFixtures as Fx;
use Tests\Support\EstoqueFixture;
use Tests\Support\FabricacaoFixture;
use Tests\Support\PainelDeSuprimentos as Painel;
use Tests\Support\SuprimentosFixture as S;

/**
 * As peças entregues ao técnico externo (US-ESTOQUE-062).
 *
 * Conta à mão: entrega 5, ele aplica 3 e devolve 1; falta 1 de 200.
 *
 * @covers-us US-ESTOQUE-062
 */
uses(DatabaseTransactions::class);

const PCT = 'assistencia/com-tecnico';
const PCT_PERMISSOES = ['purchase.view', 'purchase.create', 'purchase.update', 'purchase.delete', 'view_purchase_price'];

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    $this->quem = S::entrar($this, PCT_PERMISSOES);
    $this->local = S::local();
    $this->tecnico = S::fornecedor();
    $this->peca = S::produtoComSaldo($this->local, 5, 200);
    DB::table('variations')->where('id', $this->peca->variationId())->update(['default_purchase_price' => 200]);
});

function pctEntrega(object $t, float $qtd = 5, array $extra = []): array
{
    return $extra + ['tecnico' => $t->tecnico, 'produto' => $t->peca->variationId(), 'local' => $t->local, 'quantidade' => $qtd, 'saiu' => now()->toDateString(), 'volta_ate' => now()->addDays(7)->toDateString()];
}

function pctUltima(): int
{
    return (int) DB::table('estoque_com_terceiros')->where('business_id', S::BIZ)->max('id');
}

function pctLivre(object $t): float
{
    return app(MercadoriaPresa::class)->livre(S::BIZ, $t->local, $t->peca->variationId());
}

it('UC-SUPRI-186 · das 5 peças ele aplicou 3 e devolveu 1: falta explicar 1, de 200, que vira perda com motivo', function () {
    Painel::ligar('peca_com_tecnico');
    Painel::gravar($this, PCT, pctEntrega($this))->assertOk();
    $id = pctUltima();
    expect([S::saldo($this->peca, $this->local), pctLivre($this)])->toBe([5.0, 0.0]);
    Painel::gravar($this, PCT, pctEntrega($this, 1))->assertStatus(422); // nada livre

    Painel::agir($this, PCT, $id, 'aplicou', ['quantidade' => 3])->assertOk();
    Painel::agir($this, PCT, $id, 'aplicou', ['quantidade' => 3])->assertStatus(422);
    Painel::agir($this, PCT, $id, 'voltou', ['quantidade' => 1])->assertOk();
    Painel::agir($this, PCT, $id, 'voltou', ['quantidade' => 1])->assertStatus(422); // clique repetido, ainda faltando 1
    expect(Painel::linhas($this, PCT)[$id])->toMatchArray(['quantidade' => 5, 'aplicada' => 3, 'voltou' => 1, 'falta' => 1, 'valor' => 200])
        ->and([S::saldo($this->peca, $this->local), pctLivre($this)])->toBe([2.0, 1.0]);

    Painel::agir($this, PCT, $id, 'explicar', ['explicacao' => 'ficou no carro'])->assertOk();
    expect((float) Painel::linhas($this, PCT)[$id]['falta'])->toBe(1.0);
    Painel::agir($this, PCT, $id, 'perdeu', ['quantidade' => 1])->assertStatus(422); // sem motivo
    Painel::agir($this, PCT, $id, 'perdeu', ['quantidade' => 1, 'motivo' => 'sumiu'])->assertOk();
    $linha = Painel::linhas($this, PCT)[$id];
    expect($linha)->toMatchArray(['falta' => 0, 'perdida' => 1, 'situacao' => ['Contas fechadas', 'neutral']])
        ->and([S::saldo($this->peca, $this->local), pctLivre($this)])->toBe([1.0, 1.0])
        ->and(FabricacaoFixture::valorEmEstoque(S::BIZ, $this->local))->toBe(200.0) // segundo caminho: 1 no lote × 200
        ->and(DB::table('assistencia_tecnico_movimentos')->where('remessa_id', $id)->orderBy('id')->pluck('valor', 'tipo')->map(fn ($v) => $v === null ? null : (float) $v)->all())->toBe(['aplicou' => 600.0, 'voltou' => null, 'perdeu' => 200.0]);

    // Desfazer a perda devolve ao saldo e ao lote, e a peça consta de novo com o técnico.
    $ajuste = DB::table('assistencia_tecnico_movimentos')->where('remessa_id', $id)->where('tipo', 'perdeu')->value('ajuste_id');
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->delete("/stock-adjustments/{$ajuste}");
    $this->flushHeaders();
    expect(DB::table('transactions')->where('id', $ajuste)->exists())->toBeTrue();
    Painel::agir($this, PCT, $id, 'desfazer')->assertOk();
    expect((float) Painel::linhas($this, PCT)[$id]['falta'])->toBe(1.0)->and([S::saldo($this->peca, $this->local), pctLivre($this)])->toBe([2.0, 1.0])
        ->and(FabricacaoFixture::valorEmEstoque(S::BIZ, $this->local))->toBe(400.0);
});

it('UC-SUPRI-187 · a peça aplicada numa OS sai uma vez só, pela venda da OS, e não passa do que a OS usa', function () {
    if (($motivo = Fx::motivoDeSkip()) !== null) {
        $this->markTestSkipped($motivo);
    }
    Painel::ligar('peca_com_tecnico');
    Painel::gravar($this, PCT, pctEntrega($this))->assertOk();
    $id = pctUltima();
    $os = JobSheet::query()->findOrFail(Fx::os(S::BIZ, Fx::cliente(S::BIZ, (int) $this->quem->id), Fx::status(S::BIZ, 'Aberto PCT'), (int) $this->quem->id,
        ['location_id' => $this->local, 'estimated_cost' => 60, 'parts' => json_encode([(string) $this->peca->variationId() => ['quantity' => 2]])]));
    Painel::agir($this, PCT, $id, 'aplicou', ['quantidade' => 3, 'os' => $os->job_sheet_no])->assertStatus(422);
    Painel::agir($this, PCT, $id, 'aplicou', ['quantidade' => 1, 'os' => 'NAO-EXISTE'])->assertStatus(422);
    Painel::agir($this, PCT, $id, 'aplicou', ['quantidade' => 2, 'os' => $os->job_sheet_no])->assertOk();
    Painel::agir($this, PCT, $id, 'aplicou', ['quantidade' => 1, 'os' => $os->job_sheet_no])->assertStatus(422); // a OS já fechou as 2 dela
    expect([S::saldo($this->peca, $this->local), pctLivre($this)])->toBe([5.0, 2.0]);

    app(VendaDaOs::class)->criar($os);
    expect([S::saldo($this->peca, $this->local), pctLivre($this)])->toBe([3.0, 0.0])
        ->and(FabricacaoFixture::valorEmEstoque(S::BIZ, $this->local))->toBe(600.0); // 3 × 200
    Painel::agir($this, PCT, $id, 'desfazer')->assertStatus(422); // a venda da OS já levou
});

it('UC-SUPRI-188 · mostra quem está atrasado; desligado nada muda; outra empresa e sem permissão são recusados na rota', function () {
    Painel::gravar($this, PCT, pctEntrega($this))->assertNotFound();
    Painel::ligar('peca_com_tecnico');
    Painel::gravar($this, PCT, ['volta_ate' => null] + pctEntrega($this))->assertStatus(422); // prazo é obrigatório
    Painel::gravar($this, PCT, pctEntrega($this, 2, ['saiu' => now()->subDays(10)->toDateString(), 'volta_ate' => now()->subDay()->toDateString()]))->assertOk();
    $id = pctUltima();
    expect(Painel::linhas($this, PCT)[$id]['situacao'])->toBe(['Atrasado', 'destructive']);

    $outroTecnico = S::fornecedor(S::VIZINHA);
    Painel::gravar($this, PCT, pctEntrega($this, 1, ['tecnico' => $outroTecnico]))->assertStatus(422);
    $dela = (int) DB::table('estoque_com_terceiros')->insertGetId(['business_id' => S::VIZINHA, 'tecnico' => 1, 'contact_id' => $outroTecnico, 'location_id' => S::local(S::VIZINHA), 'variation_id' => EstoqueFixture::singleProduct(S::VIZINHA)->variationId(),
        'quantidade' => 2, 'saiu_em' => now()->toDateString(), 'volta_ate' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
    Painel::agir($this, PCT, $dela, 'voltou', ['quantidade' => 1])->assertStatus(422);
    expect((float) DB::table('estoque_com_terceiros')->where('id', $dela)->value('voltou'))->toBe(0.0)->and(Painel::linhas($this, PCT))->not->toHaveKey($dela);

    S::entrar($this, ['purchase.view']);
    Painel::agir($this, PCT, $id, 'voltou', ['quantidade' => 1])->assertForbidden();
    S::entrar($this, ['purchase.view', 'purchase.update']); // muda o controle, mas não lança ajuste
    Painel::agir($this, PCT, $id, 'perdeu', ['quantidade' => 1, 'motivo' => 'sumiu'])->assertNotFound();
    S::entrar($this, PCT_PERMISSOES, [S::local()]); // outra filial
    Painel::agir($this, PCT, $id, 'voltou', ['quantidade' => 1])->assertStatus(422);
    expect((float) DB::table('estoque_com_terceiros')->where('id', $id)->value('voltou'))->toBe(0.0);
});
