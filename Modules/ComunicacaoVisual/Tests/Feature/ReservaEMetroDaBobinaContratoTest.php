<?php
// @covers-us US-COMVIS-085
// @covers-us US-COMVIS-086

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Compras\Services\NecessidadeDeCompra;
use Modules\ComunicacaoVisual\Entities\Os;
use Modules\ComunicacaoVisual\Services\MetroDaBobina;
use Modules\ComunicacaoVisual\Services\NumerosDaProducao;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Services\OrcamentoViraOs;
use Modules\ComunicacaoVisual\Services\PosCalculoDaOs;
use Modules\ComunicacaoVisual\Services\ReservaDeMaterialDaOs;
use Modules\ComunicacaoVisual\Tests\Support\CenarioDaGrafica;
use Modules\Producao\Services\AproveitamentoDeMidia;
use Tests\Support\EstoqueFixture;

/**
 * A lona guardada para a OS e o metro real da bobina. Contratos: `Ordem.casos.md` UC-CVRES-01..07 e UC-CVBOB-01..08. Tudo pela
 * rota de verdade. Tenant 98 contra 99 (ADR 0358). Nunca biz=1 nem biz=4.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDaGrafica::class);

beforeEach(function () {
    $this->montarGrafica('comvis_bobina_usos', []);
    DB::table('comvis_recursos')->where('business_id', $this->biz->id)->delete();
    $this->local = EstoqueFixture::locationId($this->biz->id, '-CVOS');
    $this->user->givePermissionTo(Spatie\Permission\Models\Permission::findOrCreate('comvis.apontamento.create', 'web'));
    $this->lona = $this->material('Lona T '.uniqid(), 50);
    DB::table('comvis_materiais')->where('id', $this->lona)->update(['preco_custo_m2' => 20]);
    /** Um lote só, a 20,00 o m². */
    $this->comprar = function (float $m2) {
        $p = EstoqueFixture::singleProduct($this->biz->id);
        EstoqueFixture::setStock($p, 0, $this->local, $m2);
        $compra = $this->por('transactions', ['location_id' => $this->local, 'type' => 'purchase', 'status' => 'received', 'payment_status' => 'paid', 'transaction_date' => '2026-10-01 09:00:00',
            'final_total' => $m2 * 20, 'total_before_tax' => $m2 * 20, 'essentials_duration' => 0, 'created_by' => $this->user->id]);
        $this->lote = (int) DB::table('purchase_lines')->insertGetId(['transaction_id' => $compra, 'product_id' => $p->productId, 'variation_id' => $p->variations[0]['variation_id'], 'quantity' => $m2, 'quantity_returned' => 0,
            'pp_without_discount' => 20, 'purchase_price' => 20, 'purchase_price_inc_tax' => 20, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('comvis_materiais')->where('id', $this->lona)->update(['product_id' => $p->productId]);

        return $this->produto = $p;
    };
    $this->saldo = fn (): float => round(EstoqueFixture::currentStock($this->produto, 0, $this->local), 3);
    $this->saiuDoLote = fn (): float => round((float) DB::table('purchase_lines')->where('id', $this->lote)->value('mfg_quantity_used'), 3);
    $this->os = function (float $l, float $a, int $q = 1): Os {
        $o = app(OrcamentoGravador::class)->gravar($this->biz->id, app(OrcamentoCalculator::class)->calcular(['data_emissao' => '2026-10-20', 'data_prazo' => '2026-10-30', 'custo_instalacao' => 0,
            'itens' => [['material_id' => $this->lona, 'descricao' => 'Peça', 'largura_m' => $l, 'altura_m' => $a, 'quantidade' => $q, 'preco_unitario_m2' => 50]]], $this->biz->id), 'enviado');
        DB::table('comvis_orcamentos')->where('id', $o->id)->update(['contato_id' => $this->cliente()]);

        return app(OrcamentoViraOs::class)->aprovar($this->biz->id, $o->id, $this->user->id)[0];
    };
    $this->etapa = fn (Os $os, string $e) => $this->api('POST', "os/{$os->id}/etapa", ['etapa' => $e, 'mesmo_assim' => true]);
    $this->entregar = function (Os $os): Os {
        session(['business' => App\Business::findOrFail($this->biz->id)]);
        $os->refresh()->forceFill(['status_etapa' => 'concluida', 'data_conclusao' => Carbon::today()->toDateString()])->save();

        return $os->refresh();
    };
    $this->imprimir = function (Os $os, array $x) {
        $id = $this->api('POST', 'apontamentos/iniciar', ['os_id' => $os->id, 'orcamento_item_id' => $os->itens()->first()->orcamento_item_id, 'maquina' => 'Plotter T'])->assertCreated()->json('id');
        $this->api('POST', "apontamentos/{$id}/finalizar", $x)->assertOk();
    };
    /** Quantidade guardada para a OS, por situação. */
    $this->guardado = fn (Os $os, string $situacao = 'active'): float => round((float) DB::table('stock_reservations')->where('business_id', $this->biz->id)->where('subject_type', (new Os)->getMorphClass())
        ->where('transaction_id', $os->id)->where('status', $situacao)->sum('qty_reserved'), 3);
    $this->situacao = fn (Os $os): array => app(ReservaDeMaterialDaOs::class)->situacao($this->biz->id, $os->id)[0];
    $this->bobina = fn (float $largura) => DB::table('comvis_materiais')->where('id', $this->lona)->update(['largura_bobina_m' => $largura]);
    $this->metro = fn (Os $os, float $metros, array $x = []) => $this->api('POST', "os/{$os->id}/metro-da-bobina", $x + ['material_id' => $this->lona, 'metros' => $metros, 'chave' => (string) Str::uuid()]);
    $this->uso = fn (Os $os): array => app(MetroDaBobina::class)->daOs($this->biz->id, $os->id, true)['usos'][0];
});

afterEach(fn () => Carbon::setTestNow());

it('UC-CVRES-01 [T0] desligada nada é guardado e nada é segurado; ligada sem a baixa do estoque, também não', function () {
    ($this->comprar)(10);
    $this->ligar('baixa_estoque');
    $a = ($this->os)(10, 3);
    $b = ($this->os)(5, 3);
    ($this->etapa)($b, 'producao')->assertOk();
    $this->desligar('baixa_estoque');
    $this->ligar('reserva_material');
    ($this->os)(5, 3);
    expect(DB::table('stock_reservations')->where('business_id', $this->biz->id)->where('subject_type', (new Os)->getMorphClass())->count())->toBe(0)
        ->and(($this->guardado)($a))->toBe(0.0)->and(($this->saldo)())->toBe(10.0);
});

it('UC-CVRES-02 [V0] a OS aprovada guarda 30 dos 40 m²; a segunda precisa de 15 e o comprador vê a falta de 5', function () {
    ($this->comprar)(40);
    $this->ligar('baixa_estoque', 'reserva_material');
    $a = ($this->os)(10, 3);
    $b = ($this->os)(5, 3);

    // Conta à mão: 40 − 30 = 10 livres; 15 − 10 = 5 faltam. O saldo não muda.
    expect([($this->guardado)($a), ($this->guardado)($b), ($this->saldo)()])->toBe([30.0, 15.0, 40.0])
        ->and(($this->situacao)($a))->toMatchArray(['precisa' => 30.0, 'guardado' => 30.0, 'falta' => 0.0])
        ->and(($this->situacao)($b))->toMatchArray(['precisa' => 15.0, 'guardado' => 10.0, 'falta' => 5.0, 'de_outra' => true]);
    // Segundo caminho: a lista de quem compra, que não conhece a gráfica.
    $compra = collect(app(NecessidadeDeCompra::class)->listar($this->biz->id))->where('product_id', $this->produto->productId)->sum(fn ($l) => (float) $l['necessidade'] - (float) $l['minimo']);
    expect($compra)->toBe(5.0);

    // Aprovar de novo não guarda duas vezes.
    app(OrcamentoViraOs::class)->aprovar($this->biz->id, (int) $a->orcamento_id, $this->user->id);
    app(ReservaDeMaterialDaOs::class)->acertar($this->biz->id, $a->id);
    expect(($this->guardado)($a))->toBe(30.0);
});

it('UC-CVRES-03 [V0] a outra OS não começa com o que está guardado; a impressão consome a reserva', function () {
    ($this->comprar)(40);
    $this->ligar('baixa_estoque', 'reserva_material');
    $a = ($this->os)(10, 3);
    $b = ($this->os)(5, 3);
    ($this->etapa)($b, 'producao')->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Faltam 5 m²') && str_contains($m, 'só há 10 livres'));
    $this->api('POST', 'apontamentos/iniciar', ['os_id' => $b->id, 'maquina' => 'Plotter T'])->assertStatus(422);

    ($this->etapa)($a, 'producao')->assertOk();
    ($this->imprimir)($a, ['m2_produzido' => 12]);
    expect([($this->saldo)(), ($this->guardado)($a), ($this->guardado)($b)])->toBe([28.0, 18.0, 15.0]); // 40 − 12; 30 − 12
    ($this->imprimir)($a, ['m2_produzido' => 18]);
    expect([($this->saldo)(), ($this->saiuDoLote)(), ($this->guardado)($a)])->toBe([10.0, 30.0, 0.0])->and(($this->guardado)($a, 'consumed'))->toBeGreaterThan(0.0);

    ($this->entregar)($a); // já saiu tudo: a entrega não tira de novo
    expect(($this->saldo)())->toBe(10.0)->and(($this->situacao)($b)['falta'])->toBe(5.0);
    // Sem ninguém na frente, falta de saldo não segura a máquina: o rolo pode ter chegado antes da nota.
    ($this->etapa)($b, 'producao')->assertOk();
});

it('UC-CVRES-04 [V0] cancelar solta uma vez só, e reabrir guarda de novo no fim da fila', function () {
    ($this->comprar)(40);
    $this->ligar('baixa_estoque', 'reserva_material', 'cancelar_os');
    $a = ($this->os)(10, 3);
    $b = ($this->os)(5, 3);
    $cancelar = fn () => $this->api('POST', "os/{$a->id}/cancelar", ['motivo' => 'Desistiu', 'responsavel' => 'cliente', 'valor_cobrar' => 0]);
    $cancelar()->assertOk();
    $cancelar()->assertStatus(422);
    expect([($this->guardado)($a), ($this->guardado)($a, 'released'), ($this->saldo)()])->toBe([0.0, 30.0, 40.0])->and(($this->situacao)($b)['falta'])->toBe(0.0);

    $a->refresh()->forceFill(['status_etapa' => 'arte'])->save();
    // B passou na frente: 40 − 15 = 25 para quem precisa de 30.
    expect(($this->guardado)($a))->toBe(30.0)->and(($this->situacao)($b)['falta'])->toBe(0.0)->and(($this->situacao)($a))->toMatchArray(['guardado' => 25.0, 'falta' => 5.0]);
    $a->refresh()->delete();
    expect(($this->guardado)($a))->toBe(0.0);
});

it('UC-CVRES-05 passar a vez põe a outra na frente; a OS de antes da função entra pelo botão', function () {
    ($this->comprar)(40);
    $this->ligar('baixa_estoque');
    $antiga = ($this->os)(10, 3);
    $this->ligar('reserva_material');
    $b = ($this->os)(5, 3);
    expect(($this->situacao)($antiga)['reservou'])->toBeFalse();
    $this->api('POST', "os/{$antiga->id}/passar-a-vez")->assertStatus(422);
    $this->api('POST', "os/{$antiga->id}/reservar-material")->assertOk()->assertJsonPath('reserva.0.falta', 5);
    $this->api('POST', "os/{$antiga->id}/reservar-material")->assertOk();
    expect(($this->guardado)($antiga))->toBe(30.0);

    $this->api('POST', "os/{$b->id}/passar-a-vez")->assertOk()->assertJsonPath('reserva.0.falta', 5); // 40 − 30 = 10 para 15
    expect(($this->situacao)($antiga)['falta'])->toBe(0.0)->and(($this->guardado)($b))->toBe(15.0);
});

it('UC-CVRES-06 a entrega sem apontamento consome a reserva, e reabrir não guarda o que já saiu', function () {
    ($this->comprar)(40);
    $this->ligar('baixa_estoque', 'reserva_material');
    $a = ($this->os)(10, 3);
    ($this->entregar)($a);
    expect([($this->saldo)(), ($this->saiuDoLote)(), ($this->guardado)($a), ($this->guardado)($a, 'consumed')])->toBe([10.0, 30.0, 0.0, 30.0]);
    $a->refresh()->forceFill(['status_etapa' => 'producao'])->save();
    expect(($this->guardado)($a))->toBe(0.0)->and(($this->saldo)())->toBe(10.0);
});

it('UC-CVRES-07 [T0] sem permissão, de outra empresa e desligada são recusados na rota; desligar solta tudo', function () {
    ($this->comprar)(40);
    $this->ligar('baixa_estoque', 'reserva_material');
    $a = ($this->os)(10, 3);
    $deFora = $this->novaOs('arte', null, [], $this->outra->id);
    $soVe = $this->usuarioComPermissoes(['comvis.os.view'], $this->biz);
    foreach (['reservar-material', 'passar-a-vez'] as $rota) {
        $this->como($soVe, 'POST', "api/os/{$a->id}/{$rota}")->assertForbidden();
        $this->api('POST', "os/{$deFora}/{$rota}")->assertNotFound();
    }
    expect(app(ReservaDeMaterialDaOs::class)->situacao($this->outra->id, $a->id))->toBe([]);
    $this->desligar('baixa_estoque');
    expect(($this->guardado)($a))->toBe(0.0);
    $this->desligar('reserva_material');
    $this->api('POST', "os/{$a->id}/reservar-material")->assertNotFound();
});

it('UC-CVBOB-01 [T0] desligada, o apontamento tira na hora como sempre e a rota não existe', function () {
    ($this->comprar)(100);
    ($this->bobina)(1.5);
    $this->ligar('baixa_estoque');
    $os = ($this->os)(1.5, 4);
    ($this->metro)($os, 4)->assertNotFound();
    ($this->imprimir)($os, ['m2_produzido' => 6, 'm2_refugo' => 1, 'refugo_motivo' => 'Cor errada']);
    expect(($this->saldo)())->toBe(93.0)->and(app(MetroDaBobina::class)->daOs($this->biz->id, $os->id, true))->toBeNull();
});

it('UC-CVBOB-02 [V0] quatro peças de duas OS juntas na bobina: 1,20 m, 1,80 m² e 36,00, divididos entre elas', function () {
    ($this->comprar)(100);
    ($this->bobina)(1.5);
    $this->ligar('baixa_estoque', 'metro_da_bobina');
    $a = ($this->os)(0.75, 0.6, 2);
    $b = ($this->os)(0.75, 0.6, 2);
    $midia = app(AproveitamentoDeMidia::class);
    $midia->salvarBobina($this->biz->id, $this->lona, ['largura_util_m' => 1.5]);
    $sim = $midia->simular($this->biz->id, $this->lona, [$a->id, $b->id]);
    expect([(float) $sim['metros_lineares'], (float) $sim['uma_a_uma']['metros_lineares']])->toBe([1.2, 2.4]);
    $arranjo = $this->por('pcp_arranjos', ['material_id' => $this->lona, 'largura_util_m' => 1.5, 'margem_m' => 0, 'permite_girar' => 1, 'metros_lineares' => $sim['metros_lineares'], 'area_util_m2' => $sim['area_util_m2'],
        'area_consumida_m2' => $sim['area_consumida_m2'], 'perda_pct' => $sim['perda_pct'], 'metros_uma_a_uma' => $sim['uma_a_uma']['metros_lineares'], 'aceito_por' => $this->user->id, 'aceito_em' => now()]);
    foreach ($sim['por_os'] as $l) {
        $this->por('pcp_arranjo_os', ['arranjo_id' => $arranjo, 'os_tipo' => 'comvis_os', 'os_id' => $l['os_id'], 'area_m2' => $l['area_m2'], 'metros_previstos' => $l['metros_previstos']]);
    }
    expect(app(MetroDaBobina::class)->daOs($this->biz->id, $a->id, true)['confirmar'][0])->toMatchArray(['previsto_m' => 1.2, 'previsto_so_esta_m' => 0.6]);

    ($this->metro)($a, 1.2)->assertCreated();
    // Conta à mão: 1,20 × 1,50 = 1,80 m² × 20,00 = 36,00, metade para cada OS (uma a uma seriam 3,60 m² e 72,00).
    foreach ([$a, $b] as $os) {
        expect(($this->uso)($os))->toMatchArray(['previsto_m' => 0.6, 'real_m' => 0.6, 'diferenca_m' => 0.0, 'm2' => 0.9, 'custo' => 18.0, 'juntas' => 2]);
    }
    // Segundo caminho: saldo e lote.
    expect([($this->saldo)(), ($this->saiuDoLote)()])->toBe([98.2, 1.8])->and((float) DB::table('comvis_consumos')->where('business_id', $this->biz->id)->where('material_id', $this->lona)->sum('custo'))->toBe(36.0);
    ($this->metro)($b, 1.2)->assertStatus(422); // já saiu junto com a outra
    ($this->entregar)($a);
    ($this->entregar)($b);
    expect(($this->saldo)())->toBe(98.2);
});

it('UC-CVBOB-03 [V0] a máquina usou mais que o previsto: a diferença aparece, a perda tem motivo e o custo real vai para a OS', function () {
    ($this->comprar)(100);
    ($this->bobina)(1.5);
    $this->ligar('baixa_estoque', 'metro_da_bobina');
    $os = ($this->os)(1.5, 4); // 6 m² = 4 m de bobina
    ($this->metro)($os, 5, ['perdidos' => 0.5])->assertStatus(422); // sem motivo
    ($this->metro)($os, 5, ['perdidos' => 5.5, 'motivo' => 'Cor errada'])->assertStatus(422);
    ($this->metro)($os, 3.9)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'ao menos 4 m')); // não dá as peças
    expect(($this->saldo)())->toBe(100.0);

    $chave = (string) Str::uuid();
    $id = ($this->metro)($os, 5, ['perdidos' => 0.5, 'motivo' => 'Cor errada', 'chave' => $chave])->assertCreated()->json('id');
    ($this->metro)($os, 5, ['perdidos' => 0.5, 'motivo' => 'Cor errada', 'chave' => $chave])->assertCreated()->assertJsonPath('id', $id); // o mesmo envio
    ($this->metro)($os, 5)->assertStatus(422); // outro clique, outra tela: já saiu
    // Conta à mão: 5 × 1,5 = 7,5 m² × 20 = 150; previsto 4 m → 1 m a mais, 25%; perdido 0,5 × 1,5 = 0,75 m².
    expect(($this->uso)($os))->toMatchArray(['previsto_m' => 4.0, 'real_m' => 5.0, 'diferenca_m' => 1.0, 'diferenca_pct' => 25.0, 'm2' => 7.5, 'custo' => 150.0])
        ->and([($this->saldo)(), ($this->saiuDoLote)()])->toBe([92.5, 7.5])
        ->and((float) app(PosCalculoDaOs::class)->daOs($this->biz->id, $os->id)['real']['material'])->toBe(150.0)
        ->and(app(MetroDaBobina::class)->daOs($this->biz->id, $os->id, false)['usos'][0]['custo'])->toBeNull();
    $motivos = collect(app(NumerosDaProducao::class)->doMes($this->biz->id, Carbon::parse('2026-10-20'), false)['motivos'])->pluck('refugo_m2', 'nome');
    expect($motivos['Cor errada'] ?? null)->toBe(0.75);
    ($this->entregar)($os);
    expect(($this->saldo)())->toBe(92.5);
});

it('UC-CVBOB-04 [V0] desfazer devolve ao lote e ao saldo uma vez só; depois da entrega não desfaz', function () {
    ($this->comprar)(100);
    ($this->bobina)(1.5);
    $this->ligar('baixa_estoque', 'metro_da_bobina');
    $os = ($this->os)(1.5, 4);
    $id = ($this->metro)($os, 40)->assertCreated()->json('id'); // digitou 40 no lugar de 4
    expect(($this->saldo)())->toBe(40.0);
    $this->api('POST', "metro-da-bobina/{$id}/desfazer")->assertOk();
    $this->api('POST', "metro-da-bobina/{$id}/desfazer")->assertStatus(422);
    expect([($this->saldo)(), ($this->saiuDoLote)()])->toBe([100.0, 0.0]);
    $certo = ($this->metro)($os, 4)->assertCreated()->json('id');
    ($this->entregar)($os);
    $this->api('POST', "metro-da-bobina/{$certo}/desfazer")->assertStatus(422);
    expect([($this->saldo)(), ($this->saiuDoLote)()])->toBe([94.0, 6.0]);
});

it('UC-CVBOB-05 [V0] o apontamento espera o metro; se ninguém informar, a entrega tira o mesmo que tiraria sem a função', function () {
    ($this->comprar)(100);
    ($this->bobina)(1.5);
    $this->ligar('baixa_estoque', 'metro_da_bobina');
    $semMetro = ($this->os)(1.5, 4);
    ($this->imprimir)($semMetro, ['m2_produzido' => 6, 'm2_refugo' => 1, 'refugo_motivo' => 'Cor errada']);
    expect(($this->saldo)())->toBe(100.0);
    ($this->entregar)($semMetro);
    expect(($this->saldo)())->toBe(93.0); // 6 + 1, como em UC-CVBOB-01

    $comMetro = ($this->os)(1.5, 4);
    ($this->imprimir)($comMetro, ['m2_produzido' => 6, 'm2_refugo' => 1, 'refugo_motivo' => 'Cor errada']);
    ($this->metro)($comMetro, 4.5)->assertCreated(); // vale o metro: 6,75, e não 7
    ($this->entregar)($comMetro);
    expect(($this->saldo)())->toBe(86.25);
});

it('UC-CVBOB-06 [V0] imprimiu parte: o resto sai na próxima confirmação ou na entrega', function () {
    ($this->comprar)(100);
    ($this->bobina)(1.5);
    $this->ligar('baixa_estoque', 'metro_da_bobina');
    $os = ($this->os)(1.5, 4);
    ($this->metro)($os, 1, ['falta_imprimir' => true])->assertCreated(); // 1,5 m²; faltam 4,5 = 3 m
    expect(app(MetroDaBobina::class)->daOs($this->biz->id, $os->id, true)['confirmar'][0]['previsto_m'])->toBe(3.0);
    ($this->metro)($os, 1, ['falta_imprimir' => true])->assertCreated();
    expect(($this->saldo)())->toBe(97.0);
    ($this->entregar)($os);
    expect(($this->saldo)())->toBe(94.0); // 6 m² no total
});

it('UC-CVBOB-07 a sobra do rolo confere com a conta e pode virar retalho sem sair do estoque', function () {
    ($this->comprar)(100);
    ($this->bobina)(1.5);
    $this->ligar('baixa_estoque', 'metro_da_bobina', 'retalhos');
    $primeira = ($this->os)(1.5, 4);
    ($this->metro)($primeira, 4, ['lote' => 'B1', 'sobra' => 50])->assertCreated();
    $segunda = ($this->os)(1.5, 4);
    $id = ($this->metro)($segunda, 4, ['lote' => 'B1', 'sobra' => 45, 'guardar_sobra' => true, 'onde' => 'Prateleira 2'])->assertCreated()->json('id');
    expect(($this->uso)($segunda))->toMatchArray(['sobra_m' => 45.0, 'sobra_esperada_m' => 46.0])->and(($this->saldo)())->toBe(88.0);
    $retalho = fn () => DB::table('comvis_retalhos')->where('business_id', $this->biz->id)->where('material_id', $this->lona)->first();
    expect([(float) $retalho()->largura_m, (float) $retalho()->altura_m, $retalho()->os_origem_id, $retalho()->baixado_em])->toBe([1.5, 45.0, null, null]);
    $this->api('POST', "metro-da-bobina/{$id}/desfazer")->assertOk();
    expect($retalho()->baixado_em)->not->toBeNull()->and(($this->saldo)())->toBe(94.0);
});

it('UC-CVBOB-08 [T0] outra empresa, sem permissão e reserva: a rota recusa, e o metro consome o que estava guardado', function () {
    ($this->comprar)(100);
    ($this->bobina)(1.5);
    $this->ligar('baixa_estoque', 'metro_da_bobina', 'reserva_material');
    $os = ($this->os)(1.5, 4);
    expect(($this->guardado)($os))->toBe(6.0);
    $corpo = ['material_id' => $this->lona, 'metros' => 4, 'chave' => (string) Str::uuid()];
    $this->como($this->usuarioComPermissoes(['comvis.os.view'], $this->biz), 'POST', "api/os/{$os->id}/metro-da-bobina", $corpo)->assertForbidden();
    $this->api('POST', 'os/'.$this->novaOs('arte', null, [], $this->outra->id).'/metro-da-bobina', $corpo)->assertNotFound();
    $operador = $this->usuarioComPermissoes(['comvis.apontamento.create'], $this->biz);
    $id = $this->como($operador, 'POST', "api/os/{$os->id}/metro-da-bobina", $corpo)->assertCreated()->json('id');
    expect([($this->guardado)($os), ($this->guardado)($os, 'consumed'), ($this->saldo)()])->toBe([0.0, 6.0, 94.0]);
    $this->como($operador, 'POST', "api/metro-da-bobina/{$id}/desfazer")->assertForbidden();
    expect(fn () => app(MetroDaBobina::class)->desfazer($this->outra->id, $id, null))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    $this->api('POST', "metro-da-bobina/{$id}/desfazer")->assertOk();
    expect([($this->guardado)($os), ($this->saldo)()])->toBe([6.0, 100.0]);
});
