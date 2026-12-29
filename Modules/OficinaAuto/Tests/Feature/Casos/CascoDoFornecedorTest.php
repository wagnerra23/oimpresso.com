<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Jobs\EnviarLinkAprovacaoWhatsappJob;
use Tests\Support\OficinaFixture;
use Tests\Support\WithSeededTenant;
use Tests\TestCase;

/**
 * Função `casco_fornecedor`: três cascos de 150 (450). Voltaram 2 (300), ficam 150 na oficina.
 *
 * @covers-us US-OFICINA-052
 */
uses(TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (! OficinaFixture::pronto()) {
        $this->markTestSkipped('Precisa do MySQL com o schema do UltimatePOS (lane oficinaauto-pest).');
    }
    Bus::fake([EnviarLinkAprovacaoWhatsappJob::class]);
    $this->f = new OficinaFixture($this);
    $this->comCascos = function (float $quantidade = 3, float $casco = 150): array {
        $os = $this->f->os();
        $item = (int) $this->f->fazer('post', $os, 'items', ['tipo' => 'peca', 'descricao' => 'Bico injetor', 'quantidade' => $quantidade, 'valor_unitario' => 500])->assertCreated()->json('id');
        $this->f->fazer('patch', $os, "items/{$item}/ficha", ['casco_valor' => $casco, 'custo_previsto' => 200])->assertOk();

        return [$os, $item];
    };
    $this->lista = fn () => $this->getJson('/oficina-auto/cascos')->assertOk()->json('cascos');
});

it('UC-OSH-52 · 3 cascos de 150: voltaram 2, o fornecedor deve 300 e 150 ficam pendentes; o recusado vira custo da OS', function () {
    $this->f->ligar('pecas', 'casco_fornecedor');
    [$os, $item] = ($this->comCascos)();
    $fechado = fn (array $l) => [(float) $l['conosco'], (float) $l['deve'], (float) $l['recebido'], (float) $l['recusado']];
    expect($fechado(($this->lista)()[0]))->toBe([450.0, 0.0, 0.0, 0.0]);

    $this->f->fazer('post', $os, "items/{$item}/casco", ['quantidade' => 2])->assertOk();
    expect($fechado(($this->lista)()[0]))->toBe([150.0, 300.0, 0.0, 0.0])->and(3 * 150.0 - 2 * 150.0)->toBe(150.0);
    $this->f->fazer('post', $os, "items/{$item}/casco", ['quantidade' => 2])->assertStatus(422); // só falta 1

    $antes = $this->f->fazer('get', $os, 'recursos')->json('lucro');
    $this->f->fazer('post', $os, "items/{$item}/casco-recusado", ['quantidade' => 1, 'motivo' => 'Carcaça trincada'])->assertOk();
    $depois = $this->f->fazer('get', $os, 'recursos')->json('lucro');
    // Receita 1.500 − peças 600 = 900; com o casco recusado, 750.
    expect([(float) $antes['pecas'], (float) $antes['lucro']])->toBe([600.0, 900.0])->and([(float) $depois['pecas'], (float) $depois['lucro'], (float) $depois['casco_recusado']])->toBe([750.0, 750.0, 150.0]);

    $this->f->fazer('post', $os, "items/{$item}/casco-credito", ['valor' => 150.01])->assertStatus(422);
    $this->f->fazer('post', $os, "items/{$item}/casco-credito", ['valor' => 150, 'como' => 'Abatido na nota'])->assertOk();
    $this->f->fazer('post', $os, "items/{$item}/casco-credito", ['valor' => 150])->assertStatus(422); // repetido não credita de novo
    expect($fechado(($this->lista)()[0]))->toBe([150.0, 0.0, 150.0, 150.0]);
    // Segundo caminho, pelo extrato: voltou = recebido + recusado + o que deve.
    $soma = fn (string $tipo) => (float) DB::table('oficina_casco_movimentos')->where('item_id', $item)->where('tipo', $tipo)->sum('valor');
    expect($soma('voltou'))->toBe(300.0)->and($soma('credito') + $soma('recusado'))->toBe(300.0);

    // O último volta e é pago: a peça sai da lista.
    $this->f->fazer('post', $os, "items/{$item}/casco")->assertOk();
    $this->f->fazer('post', $os, "items/{$item}/casco-credito")->assertOk();
    expect(($this->lista)())->toBe([])->and($soma('voltou'))->toBe(450.0)->and($this->f->ficha($item)->casco_devolvido_em)->not->toBeNull();
});

it('UC-OSH-53 · casco quebrado em centavos fecha: 1,5 × 33,33 devolvido em três vezes soma o total', function () {
    $this->f->ligar('pecas', 'casco_fornecedor');
    [$os, $item] = ($this->comCascos)(1.5, 33.33);
    foreach ([0.5, 0.5, 0.5] as $q) {
        $this->f->fazer('post', $os, "items/{$item}/casco", ['quantidade' => $q])->assertOk();
    }
    $valores = DB::table('oficina_casco_movimentos')->where('item_id', $item)->orderBy('id')->pluck('valor')->map(fn ($v) => (float) $v);
    expect(round($valores->sum(), 2))->toBe(round(1.5 * 33.33, 2));
    $this->f->fazer('post', $os, "items/{$item}/casco-recusado", ['quantidade' => 1.5, 'motivo' => 'Todos trincados'])->assertOk();
    expect(($this->lista)())->toBe([]);
});

it('UC-OSH-54 · desligada, o casco segue como antes; outra empresa e quem não pode são recusados na rota', function () {
    $this->f->ligar('pecas');
    [$os, $item] = ($this->comCascos)();
    expect(($this->lista)()[0])->not->toHaveKey('deve');
    $this->f->fazer('post', $os, "items/{$item}/casco-credito", ['valor' => 1])->assertNotFound();
    $this->f->fazer('post', $os, "items/{$item}/casco-recusado", ['quantidade' => 1, 'motivo' => 'x'])->assertNotFound();
    $this->f->fazer('post', $os, "items/{$item}/casco", ['quantidade' => 1])->assertOk();
    expect(($this->lista)())->toBe([])->and(DB::table('oficina_casco_movimentos')->where('item_id', $item)->count())->toBe(0);

    // Ligar depois não traz de volta o que já estava encerrado.
    $this->f->ligar('pecas', 'casco_fornecedor');
    expect(($this->lista)())->toBe([]);
    $this->f->fazer('post', $os, "items/{$item}/casco")->assertStatus(422);

    [$os, $item] = ($this->comCascos)();
    $this->f->como($this->f->usuario(['oficinaauto.service_order.view']));
    $this->f->fazer('post', $os, "items/{$item}/casco-credito", ['valor' => 1])->assertForbidden();
    $vizinha = $this->seededSupportClientTenant();
    app(\Modules\OficinaAuto\Services\Recursos\RecursosDaOficina::class)->definir((int) $vizinha->id, ['pecas', 'casco_fornecedor']);
    $this->f->como($this->usuarioComPermissoes(['oficinaauto.service_order.view', 'oficinaauto.service_order.update'], $vizinha));
    $this->f->fazer('post', $os, "items/{$item}/casco")->assertNotFound();
    expect(DB::table('oficina_casco_movimentos')->where('item_id', $item)->count())->toBe(0);
});
