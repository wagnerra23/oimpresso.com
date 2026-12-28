<?php

declare(strict_types=1);
// Cobre UC-VLOJ-566 a 568 (caso G10: inventário por RFID, sem equipamento nosso).

use App\Services\Loja\EtiquetasRfid;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/** CONTA À MÃO: saldo P 5 e M 5. Leitora acha 3 P e 1 M (várias vezes cada): conta 3 e 1. Aprovado: P 5 → 3, M 5 → 1. */
uses(DatabaseTransactions::class);

beforeEach(function () {
    CaixaDaLoja::semRede();
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    DB::table('business')->where('id', $this->biz)->update(['common_settings' => null]);
    foreach (['contagem_de_estoque', 'inventario_rfid'] as $r) {
        app(RegrasDaLoja::class)->definir($this->biz, $r, true);
    }
    $this->loja = EstoqueFixture::locationId($this->biz, '-RFID');
    $this->contadora = $this->usuarioComPermissoes(['estoque.contar', 'access_all_locations'], $this->empresa);
    CaixaDaLoja::entrar($this, $this->contadora);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P', 'M'], 80.0, [$this->loja => 5.0]);
    $this->sku = fn (int $i) => (string) DB::table('variations')->where('id', $this->peca->variations[$i]['variation_id'])->value('sub_sku');
    $this->epc = fn (int $n) => sprintf('3034257BF7194E40%08X', $n);
    $this->id = (int) $this->postJson('/estoque/contagens', ['location_id' => $this->loja])->assertOk()->json('contagem.id');
    $this->url = "/estoque/contagens/{$this->id}";
    $this->ligar = fn (int $i, array $n, array $mais = []) => $this->postJson("{$this->url}/rfid/ligar", $mais + ['codigo' => ($this->sku)($i), 'texto' => implode("\n", array_map($this->epc, $n))]);
    $this->ler = fn (string $texto) => $this->postJson("{$this->url}/rfid", ['texto' => $texto]);
    $this->contado = fn () => DB::table('estoque_contagem_itens')->where('contagem_id', $this->id)->orderBy('variation_id')->pluck('qtd_contada')->map(fn ($q) => (float) $q)->all();
});

it('UC-VLOJ-566 · cada etiqueta conta uma vez, mesmo em leituras repetidas, e as desconhecidas aparecem para ligar', function () {
    ($this->ligar)(0, [1, 2, 3])->assertOk()->assertJsonPath('ligadas', 3);
    ($this->ligar)(1, [4])->assertOk();
    $csv = "EPC;TID;RSSI;Hora\n".implode("\n", array_map(fn (int $n) => ($this->epc)($n).';E2801160600002091234ABCD;-52;2026-12-24 10:00:0'.$n, [1, 2, 1, 9, 2]));
    $r = ($this->ler)($csv)->assertOk()->json('leitura');
    expect([$r['contadas'], $r['repetidas'], $r['desconhecidas']])->toBe([2, 0, [($this->epc)(9)]])->and(($this->contado)())->toBe([2.0]);
    // A segunda passada traz as mesmas e mais duas; com espaço e minúscula, é a mesma etiqueta.
    $r = ($this->ler)(implode("\n", [strtolower(chunk_split(($this->epc)(1), 4, ' ')), ($this->epc)(2), ($this->epc)(3), ($this->epc)(4)]))->assertOk()->json('leitura');
    expect([$r['contadas'], $r['repetidas']])->toBe([2, 2])->and(($this->contado)())->toBe([3.0, 1.0]);

    $gerente = $this->usuarioComPermissoes(['estoque.contar', 'estoque.aprovar_contagem', 'access_all_locations'], $this->empresa);
    CaixaDaLoja::entrar($this, $gerente);
    $this->postJson("{$this->url}/fechar")->assertOk();
    expect([EstoqueFixture::currentStock($this->peca, 0, $this->loja), EstoqueFixture::currentStock($this->peca, 1, $this->loja)])->toBe([5.0, 5.0]); // ler não mexe no saldo
    $this->postJson("{$this->url}/aprovar")->assertOk();
    expect([EstoqueFixture::currentStock($this->peca, 0, $this->loja), EstoqueFixture::currentStock($this->peca, 1, $this->loja)])->toBe([3.0, 1.0]);
    ($this->ler)(($this->epc)(1))->assertStatus(422); // contagem encerrada
});

it('UC-VLOJ-567 · contar a peça de novo libera as etiquetas dela; etiqueta de outra peça só muda se a pessoa confirmar', function () {
    ($this->ligar)(0, [1, 2])->assertOk();
    ($this->ler)(($this->epc)(1)."\n".($this->epc)(2))->assertOk();
    $this->deleteJson("{$this->url}/itens/{$this->peca->variations[0]['variation_id']}")->assertOk();
    ($this->ler)(($this->epc)(1))->assertOk()->assertJsonPath('leitura.contadas', 1);
    ($this->ler)(($this->epc)(1))->assertOk()->assertJsonPath('leitura.repetidas', 1);
    expect(($this->contado)())->toBe([1.0]);
    ($this->ligar)(1, [2, 3])->assertStatus(422)->assertJsonPath('mensagem', '1 destas etiquetas já é de outra peça.');
    expect(DB::table('loja_etiquetas_rfid')->where('business_id', $this->biz)->where('epc', ($this->epc)(3))->exists())->toBeFalse();
    ($this->ligar)(1, [2, 3], ['trocar' => true])->assertOk();
    expect((int) DB::table('loja_etiquetas_rfid')->where('business_id', $this->biz)->where('epc', ($this->epc)(2))->value('variation_id'))->toBe((int) $this->peca->variations[1]['variation_id']);
    ($this->ler)('24/12/2026 10:00 -52')->assertStatus(422);
    expect(app(EtiquetasRfid::class)->epcs('20261224100000,-52,12345678'))->toBe([]); // data e sinal não são etiqueta
});

it('UC-VLOJ-568 · [T0] fora do setor não conta, a etiqueta da vizinha é desconhecida aqui, e a chave desligada responde 404', function () {
    $outra = CaixaDaLoja::peca($this->biz, ['U'], 50.0, [$this->loja => 2.0]);
    $this->postJson("{$this->url}/cancelar")->assertOk();
    $marca = (int) DB::table('brands')->insertGetId(['business_id' => $this->biz, 'name' => 'Marca RFID', 'created_by' => $this->contadora->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('products')->where('id', $outra->productId ?? DB::table('variations')->where('id', $outra->variations[0]['variation_id'])->value('product_id'))->update(['brand_id' => $marca]);
    $this->id = (int) $this->postJson('/estoque/contagens', ['location_id' => $this->loja, 'brand_id' => $marca])->assertOk()->json('contagem.id');
    $this->url = "/estoque/contagens/{$this->id}";
    ($this->ligar)(0, [1])->assertOk();
    $r = ($this->ler)(($this->epc)(1))->assertOk()->json('leitura');
    expect([$r['contadas'], count($r['fora_do_setor'])])->toBe([0, 1])->and(($this->contado)())->toBe([]);

    $vizinha = $this->seededSupportClientTenant();
    DB::table('loja_etiquetas_rfid')->insert(['business_id' => $vizinha->id, 'epc' => ($this->epc)(7), 'variation_id' => $outra->variations[0]['variation_id'], 'created_at' => now(), 'updated_at' => now()]);
    expect(($this->ler)(($this->epc)(7))->json('leitura.desconhecidas'))->toBe([($this->epc)(7)]);
    foreach (['contagem_de_estoque', 'inventario_rfid'] as $x) {
        app(RegrasDaLoja::class)->definir((int) $vizinha->id, $x, true);
    }
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['estoque.contar', 'access_all_locations'], $vizinha));
    ($this->ler)(($this->epc)(1))->assertNotFound();
    CaixaDaLoja::entrar($this, $this->contadora);
    app(RegrasDaLoja::class)->definir($this->biz, 'inventario_rfid', false);
    ($this->ler)(($this->epc)(1))->assertNotFound();
    expect($this->get($this->url)->assertOk()->viewData('page')['props'])->not->toHaveKey('rfid');
});
