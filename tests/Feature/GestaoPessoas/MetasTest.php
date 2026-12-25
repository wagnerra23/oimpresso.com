<?php

declare(strict_types=1);
// @covers-us US-ESS-016

use App\Services\Gestao\Metas;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;
use Tests\Support\GestaoFixture as G;

uses(DatabaseTransactions::class);

/** Metas: quanto falta, ritmo do mês, cadeia empresa > loja > setor > pessoa, e histórico que não muda. */
beforeEach(function () {
    G::relogio('2026-11-15 09:00:00');
    $this->t = $this->seededTenant();
    $this->biz = (int) $this->t->id;
    G::ligar($this->biz, 'metas');
    $this->setor = G::categoria($this->biz, 'Comercial');
    $this->ana = G::pessoa($this->biz, 'Ana', $this->setor);
    $this->bia = G::pessoa($this->biz, 'Bia', $this->setor);
    $this->chefe = $this->usuarioComPermissoes(['essentials.access_sales_target', 'sales_representative.view', 'access_all_locations'], $this->t);
    $this->actingAs($this->chefe);
});
afterEach(fn () => G::relogio(null));

function metaCria(object $t, array $d): int
{
    $t->post('/gestao/metas', $d + ['titulo' => 'Meta', 'indicador' => 'venda', 'escopo' => 'empresa', 'mes' => '2026-11', 'alvo' => 1000])->assertSessionHasNoErrors();

    return (int) DB::table('gestao_metas')->where('business_id', $t->biz)->max('id');
}

function metaVe(object $t, int $id, ?\App\User $quem = null): ?array
{
    return collect(app(Metas::class)->doMes($quem ?? $t->chefe, CarbonImmutable::parse('2026-11-01')))->firstWhere('id', $id);
}

it('UC-META-01: mostra quanto falta e se está no ritmo, com a venda líquida de devolução', function () {
    $id = metaCria($this, ['escopo' => 'pessoa', 'escopo_id' => $this->ana->id]);
    G::venda($this->biz, 400, '2026-11-05', $this->ana->id);
    $v = G::venda($this->biz, 300, '2026-11-06', $this->ana->id);
    DB::table('transaction_sell_lines')->where('transaction_id', $v)->update(['quantity_returned' => 1]);

    $m = metaVe($this, $id);
    expect($m['realizado'])->toEqual(400.0)->and($m['falta'])->toEqual(600.0)->and($m['no_ritmo'])->toBeFalse()->and($m['previsao'])->toEqual(800.0)->and($m['por_dia'])->toEqual(40.0);
    G::venda($this->biz, 100, '2026-11-07', $this->ana->id);
    expect(metaVe($this, $id)['no_ritmo'])->toBeTrue();
});

it('UC-META-02: metas em cadeia somam as de baixo, e a cadeia errada é recusada', function () {
    $emp = metaCria($this, ['alvo' => 2000]);
    $set = metaCria($this, ['escopo' => 'setor', 'escopo_id' => $this->setor, 'pai_id' => $emp, 'alvo' => 1500]);
    metaCria($this, ['escopo' => 'pessoa', 'escopo_id' => $this->ana->id, 'pai_id' => $set, 'alvo' => 700]);
    metaCria($this, ['escopo' => 'pessoa', 'escopo_id' => $this->bia->id, 'pai_id' => $set, 'alvo' => 800]);
    G::venda($this->biz, 100, '2026-11-05', $this->ana->id);
    G::venda($this->biz, 50, '2026-11-05', $this->bia->id);

    $s = metaVe($this, $set);
    expect($s['realizado'])->toEqual(150.0)->and($s['soma_abaixo'])->toEqual(['quantas' => 2, 'alvo' => 1500.0, 'realizado' => 150.0]);
    $this->post('/gestao/metas', ['titulo' => 'x', 'indicador' => 'venda', 'escopo' => 'empresa', 'mes' => '2026-11', 'alvo' => 1, 'pai_id' => $set])->assertSessionHasErrors('gestao');
});

it('UC-META-03: meta da loja conta só as vendas dela', function () {
    $loja = EstoqueFixture::locationId($this->biz);
    $id = metaCria($this, ['escopo' => 'loja', 'escopo_id' => $loja]);
    $antes = metaVe($this, $id)['realizado'];
    G::venda($this->biz, 90, '2026-11-05', $this->ana->id);
    expect(round(metaVe($this, $id)['realizado'] - $antes, 2))->toEqual(90.0);
});

it('UC-META-04: meta que não é de venda: clientes novos medidos, e a manual andada pelo responsável', function () {
    $novos = metaCria($this, ['indicador' => 'novos_clientes', 'escopo' => 'pessoa', 'escopo_id' => $this->ana->id, 'alvo' => 2]);
    DB::table('contacts')->where('id', G::cliente($this->biz, 'Novo'))->update(['created_by' => $this->ana->id]);
    expect(metaVe($this, $novos)['realizado'])->toEqual(1.0);

    $manual = metaCria($this, ['indicador' => 'manual', 'alvo' => 10, 'responsavel_id' => $this->bia->id, 'prazo' => '2026-11-28']);
    $this->actingAs($this->ana)->post("/gestao/metas/{$manual}/andamento", ['valor' => 9])->assertSessionHasErrors('gestao');
    $this->actingAs($this->bia)->post("/gestao/metas/{$manual}/andamento", ['valor' => 4, 'nota' => 'Quatro entregas'])->assertSessionHasNoErrors();
    $m = metaVe($this, $manual, $this->bia);
    expect($m['realizado'])->toEqual(4.0)->and($m['responsavel'])->toBe('Bia')->and($m['prazo'])->toBe('2026-11-28')->and($m['previsao'])->toBeNull();
});

it('UC-META-05: cada um vê a própria meta; a do colega, só quem comanda o setor', function () {
    $id = metaCria($this, ['escopo' => 'pessoa', 'escopo_id' => $this->ana->id]);
    $emp = metaCria($this, []);
    expect(metaVe($this, $id, $this->ana))->not->toBeNull()->and(metaVe($this, $id, $this->bia))->toBeNull()->and(metaVe($this, $emp, $this->bia))->toBeNull();
    G::responsavel($this->biz, $this->setor, $this->bia->id);
    expect(metaVe($this, $id, $this->bia))->not->toBeNull();
    $this->actingAs($this->ana)->post('/gestao/metas', ['titulo' => 'x', 'indicador' => 'venda', 'escopo' => 'pessoa', 'escopo_id' => $this->ana->id, 'mes' => '2026-11', 'alvo' => 1])->assertSessionHasErrors('gestao');
});

it('UC-META-06: mês terminado guarda o realizado e o histórico conta as batidas', function () {
    $id = metaCria($this, ['escopo' => 'pessoa', 'escopo_id' => $this->ana->id, 'alvo' => 100]);
    metaCria($this, ['escopo' => 'pessoa', 'escopo_id' => $this->bia->id, 'alvo' => 100]);
    G::venda($this->biz, 120, '2026-11-30', $this->ana->id);
    G::relogio('2026-12-05 05:10:00');
    $this->artisan('gestao:diario', ['--business-id' => $this->biz])->assertSuccessful();
    G::venda($this->biz, 500, '2026-11-10', $this->bia->id); // lançada depois

    expect((float) DB::table('gestao_metas')->where('id', $id)->value('realizado_final'))->toEqual(120.0);
    $h = collect(app(Metas::class)->historico($this->chefe))->firstWhere('mes', '2026-11');
    expect($h['metas'])->toBe(2)->and($h['batidas'])->toBe(1);
    $this->delete("/gestao/metas/{$id}")->assertSessionHasErrors('gestao');
});

it('UC-META-07: meta da empresa vizinha não abre nem muda', function () {
    $outra = (int) \App\Business::where('id', '!=', $this->biz)->orderByDesc('id')->value('id');
    $id = DB::table('gestao_metas')->insertGetId(['business_id' => $outra, 'titulo' => 'x', 'mes' => '2026-11-01', 'alvo' => 5, 'criado_por' => 1]);
    $this->delete("/gestao/metas/{$id}")->assertSessionHasErrors('gestao');
    expect(DB::table('gestao_metas')->where('id', $id)->exists())->toBeTrue()->and(metaVe($this, $id))->toBeNull();
});
