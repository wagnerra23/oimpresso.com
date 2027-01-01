<?php
// @covers-us US-COMVIS-082
// @covers-us US-COMVIS-083
// @covers-us US-COMVIS-084
// @covers-us US-COMVIS-089

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\ComunicacaoVisual\Entities\Os;
use Modules\ComunicacaoVisual\Http\Controllers\OrcamentoController;
use Modules\ComunicacaoVisual\Services\AceiteDoOrcamento;
use Modules\ComunicacaoVisual\Services\BaixaDeMaterial;
use Modules\ComunicacaoVisual\Services\CancelarOs;
use Modules\ComunicacaoVisual\Services\FilaDaProducao;
use Modules\ComunicacaoVisual\Services\Jana\EtapaDaOsAoLado;
use Modules\ComunicacaoVisual\Services\LucroDaGrafica;
use Modules\ComunicacaoVisual\Services\MaterialParaComprar;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Services\OrcamentoParaCliente;
use Modules\ComunicacaoVisual\Services\OrcamentoViraOs;
use Modules\ComunicacaoVisual\Services\OsViraVenda;
use Modules\ComunicacaoVisual\Services\PosCalculoDaOs;
use Modules\ComunicacaoVisual\Services\ProdutosDoFaturamento;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Modules\ComunicacaoVisual\Tests\Support\CenarioDaGrafica;
use Modules\NfeBrasil\Models\NfeNaturezaProduto;
use Modules\NfeBrasil\Services\SeparacaoNotasDaVenda;
use Tests\Support\EstoqueFixture;

/**
 * A OS que nasce da calculadora anda como o pedido de venda: espera arte e sinal, tira o material do estoque e vira venda.
 * Contratos: `Ordem.casos.md` UC-CVLIB-01..07, UC-CVBXA-01..11, UC-CVFEC-01..09; `Index.casos.md` UC-CVPRC-05;
 * `Painel.casos.md` UC-CVPNL-08, 17 e 18; `Ordem.casos.md` UC-CVFIC-01, 02, 05, 10 e 14. Tudo pela rota de verdade. Tenant 98 contra 99 (ADR 0358). Nunca biz=1 nem biz=4.
 *
 * Conta à mão: lona 4 × 2 = 8 m² a 50 = 400 · vinil 2 × 1 = 2 m² a 100 = 200 · instalação 300 → total 900.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDaGrafica::class);

beforeEach(function () {
    $this->montarGrafica('comvis_consumos', []);
    DB::table('comvis_recursos')->where('business_id', $this->biz->id)->delete();
    $this->local = EstoqueFixture::locationId($this->biz->id, '-CVOS');
    /** Produto com estoque e lotes comprados: [[m², custo], ...], do mais antigo ao mais novo. */
    $this->user->givePermissionTo(Spatie\Permission\Models\Permission::findOrCreate('comvis.apontamento.create', 'web'));
    $this->comEstoque = function (int $material, array $lotes) {
        $p = EstoqueFixture::singleProduct($this->biz->id);
        EstoqueFixture::setStock($p, 0, $this->local, array_sum(array_column($lotes, 0)));
        foreach ($lotes as $k => [$qtd, $custo]) {
            $compra = $this->por('transactions', ['location_id' => $this->local, 'type' => 'purchase', 'status' => 'received', 'payment_status' => 'paid', 'transaction_date' => '2026-10-0'.($k + 1).' 09:00:00',
                'final_total' => $qtd * $custo, 'total_before_tax' => $qtd * $custo, 'essentials_duration' => 0, 'created_by' => $this->user->id]);
            DB::table('purchase_lines')->insert(['transaction_id' => $compra, 'product_id' => $p->productId, 'variation_id' => $p->variations[0]['variation_id'], 'quantity' => $qtd, 'quantity_returned' => 0,
                'pp_without_discount' => $custo, 'purchase_price' => $custo, 'purchase_price_inc_tax' => $custo, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('comvis_materiais')->where('id', $material)->update(['product_id' => $p->productId]);

        return $p;
    };
    $this->lona = $this->material('Lona T '.uniqid(), 50);
    $this->vinil = $this->material('Vinil T '.uniqid(), 100);
    DB::table('comvis_materiais')->where('id', $this->lona)->update(['preco_custo_m2' => 20]);
    DB::table('comvis_materiais')->where('id', $this->vinil)->update(['preco_custo_m2' => 30]);
    $this->pecas = [['material_id' => $this->lona, 'descricao' => 'Fachada', 'largura_m' => 4, 'altura_m' => 2, 'quantidade' => 1, 'preco_unitario_m2' => 50],
        ['material_id' => $this->vinil, 'descricao' => 'Adesivo', 'largura_m' => 2, 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => 100]];
    $this->orcar = function (?int $cliente = null, array $x = []) {
        $o = app(OrcamentoGravador::class)->gravar($this->biz->id, app(OrcamentoCalculator::class)->calcular($x + ['data_emissao' => '2026-10-20', 'data_prazo' => '2026-10-30', 'custo_instalacao' => 300, 'itens' => $this->pecas], $this->biz->id), 'enviado');
        DB::table('comvis_orcamentos')->where('id', $o->id)->update(['contato_id' => $cliente ?? $this->cliente()]);

        return $o->refresh();
    };
    $this->aprovar = fn ($o) => app(OrcamentoViraOs::class)->aprovar($this->biz->id, $o->id, $this->user->id)[0];
    $this->os = fn (?int $cliente = null, array $x = []) => ($this->aprovar)(($this->orcar)($cliente, $x));
    $this->etapa = fn (Os $os, string $e) => $this->api('POST', "os/{$os->id}/etapa", ['etapa' => $e]);
    $this->entregar = function (Os $os) {
        foreach ($os->refresh()->status_etapa === 'arte' ? ['producao', 'finalizando', 'entrega'] : ['finalizando', 'entrega'] as $e) { // quem já imprimiu está em produção
            $this->api('POST', "os/{$os->id}/etapa", ['etapa' => $e, 'mesmo_assim' => true])->assertOk();
        }
        session(['business' => App\Business::findOrFail($this->biz->id)]); // como no login de verdade
        $os->refresh()->forceFill(['status_etapa' => 'concluida', 'data_conclusao' => Carbon::today()->toDateString()])->save();

        return $os->refresh();
    };
    $this->imprimir = function (Os $os, int $peca, array $x) {
        $id = $this->api('POST', 'apontamentos/iniciar', ['os_id' => $os->id, 'orcamento_item_id' => $os->itens()->orderBy('id')->get()[$peca]->orcamento_item_id, 'maquina' => 'Plotter T'])->assertCreated()->json('id');

        return $this->api('POST', "apontamentos/{$id}/finalizar", $x)->assertOk();
    };
    $this->emChapa = fn () => DB::table('comvis_materiais')->where('id', $this->lona)->update(['chapa_largura_m' => 2.44, 'chapa_altura_m' => 1.22]);
    $this->placas = fn (int $quantas) => ['material_id' => $this->lona, 'descricao' => 'Placa', 'largura_m' => 1, 'altura_m' => 1, 'quantidade' => $quantas, 'preco_unitario_m2' => 50];
    /** Guarda a sobra (de qual OS veio) e marca na OS que vai usar. */
    $this->usarRetalho = function (Os $os, float $l, float $a, ?int $de) {
        $id = $this->api('POST', 'retalhos', ['material_id' => $this->lona, 'largura_m' => $l, 'altura_m' => $a, 'os_id' => $de])->assertCreated()->json('id');
        $this->api('POST', "retalhos/{$id}/baixar", ['os_id' => $os->id])->assertOk();
    };
    $this->admin = fn () => $this->usuarioComPermissoes(['superadmin', 'comvis.material.manage'], $this->biz);
});

afterEach(fn () => Carbon::setTestNow());

it('UC-CVLIB-01 [V0] sem arte aprovada e sinal pago a OS não produz; com os dois ela volta e o prazo anda', function () {
    $this->ligar('liberar_producao', 'saldo_da_os');
    $this->api('PUT', 'recursos/liberar_producao/ajustes', ['sinal_pct' => 40])->assertOk();
    $os = ($this->os)();
    DB::table('comvis_os_itens')->where('os_id', $os->id)->orderBy('id')->limit(1)->update(['data_prazo' => '2026-10-28']);
    expect([$os->parada_motivo, $os->parada_desde->toDateString()])->toBe(['arte', '2026-10-20']);
    ($this->etapa)($os, 'producao')->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'arte') && str_contains($m, 'sinal'));

    Carbon::setTestNow('2026-10-23 08:00:00');
    $this->api('POST', "os/{$os->id}/arte-aprovada", ['quem' => ''])->assertStatus(422);
    $r = $this->api('POST', "os/{$os->id}/arte-aprovada", ['quem' => 'Cliente T', 'fora' => 'Viu impressa na loja'])->assertOk()->json();
    // Conta à mão: 40% de 900 = 360.
    expect([$r['arte']['por'], $r['sinal']['exigido'], $r['sinal']['pago'], $r['falta']])->toBe(['Cliente T', '360.00', '0.00', ['sinal']])->and($os->refresh()->parada_motivo)->toBe('sinal');
    $this->api('POST', "os/{$os->id}/recebimentos", ['valor' => 359.99, 'forma' => 'cash'])->assertCreated();
    ($this->etapa)($os, 'producao')->assertStatus(422);
    $this->api('POST', "os/{$os->id}/recebimentos", ['valor' => 0.01, 'forma' => 'cash'])->assertCreated();

    // Parou de 20 a 23/10: três dias a mais no prazo da OS e no da peça.
    expect([$os->refresh()->parada_desde, Carbon::parse($os->data_prazo)->toDateString(), Carbon::parse($os->itens()->orderBy('id')->first()->data_prazo)->toDateString()])->toBe([null, '2026-11-02', '2026-10-31']);
    ($this->etapa)($os, 'producao')->assertOk();
});

it('UC-CVACEP-13 · UC-CVACEP-14 [V0] o link diz o sinal e as parcelas antes, e o que falta depois do aceite', function () {
    $cliente = $this->cliente();
    $o = ($this->orcar)($cliente);
    $ver = fn (string $token) => app(AceiteDoOrcamento::class)->paraCliente($token);
    $link = fn () => app(AceiteDoOrcamento::class)->gerar($this->biz->id, $o->id)['token'];
    expect($ver($link()))->toMatchArray(['sinal_pct' => 0.0, 'parcelas_dias' => [], 'data_prazo' => '2026-10-30', 'proximos' => null]); // funções desligadas

    $this->ligar('liberar_producao', 'saldo_da_os');
    $this->api('PUT', 'recursos/liberar_producao/ajustes', ['sinal_pct' => 40])->assertOk();
    DB::table('comvis_orcamentos')->where('id', $o->id)->update(['parcelas_dias' => '30,60']);
    $token = $link();
    // Conta à mão: 40% de 900,00 = 360,00.
    expect($ver($token))->toMatchArray(['sinal_pct' => 40.0, 'sinal_valor' => 360.0, 'parcelas_dias' => [30, 60]]);
    $pdf = view(OrcamentoParaCliente::VIEW, OrcamentoParaCliente::montar($this->biz->id, $o->id) + ['gerado_em' => 'x'])->render();
    expect($pdf)->toContain('Sinal de 40% para começar')->toContain('360,00')->toContain('30, 60 dias depois da entrega');

    $this->semLogin();
    $this->post("/orcamento-cv/{$token}/aceitar", ['quem' => 'Bia Souza', 'versao' => $ver($token)['versao']])->assertSessionHasNoErrors();
    expect($ver($token)['proximos'])->toBe(['arte' => true, 'sinal' => ['pct' => 40.0, 'valor' => 360.0]]);
    $os = (int) DB::table('comvis_os')->where('orcamento_id', $o->id)->value('id');
    $this->api('POST', "os/{$os}/arte-aprovada", ['quem' => 'Bia', 'fora' => 'Aprovou pelo WhatsApp'])->assertOk();
    expect($ver($token)['proximos'])->toBe(['arte' => false, 'sinal' => ['pct' => 40.0, 'valor' => 360.0]]);
    // UC-CVACEP-12: a gráfica vê quem aceitou.
    expect(OrcamentoController::paraTela($this->biz->id, $o->id)['aceite'])->toBe(['por' => 'Bia Souza', 'em' => '2026-10-20']);
});

it('UC-CVLIB-02 [V0] o sinal do cadastro do cliente vale antes; zero dispensa, e sem o registro de pagamento só a arte conta', function () {
    $this->ligar('liberar_producao', 'saldo_da_os');
    app(RecursosDaGrafica::class)->ajustar($this->biz->id, 'liberar_producao', ['sinal_pct' => 50]);
    DB::table('contacts')->where('id', $fiel = $this->cliente())->update(['sinal_minimo_pct' => 0]);
    DB::table('contacts')->where('id', $novo = $this->cliente())->update(['sinal_minimo_pct' => 100]);
    $doFiel = ($this->os)($fiel);
    $this->api('POST', "os/{$doFiel->id}/arte-aprovada", ['quem' => 'Cliente T', 'fora' => 'Viu impressa na loja'])->assertOk()->assertJsonPath('sinal', null)->assertJsonPath('falta', []);
    $doNovo = ($this->os)($novo);
    $this->api('POST', "os/{$doNovo->id}/arte-aprovada", ['quem' => 'Cliente T', 'fora' => 'Viu impressa na loja'])->assertOk()->assertJsonPath('sinal.exigido', '900.00');
    $this->desligar('saldo_da_os');
    ($this->etapa)($doNovo, 'producao')->assertOk(); // não falta mais nada: deixa de estar parada ao andar
    expect($doNovo->refresh()->parada_desde)->toBeNull();
});

it('UC-CVLIB-03 mudou a arte, precisa aprovar de novo; a Jana ao lado também não passa por cima', function () {
    $this->ligar('liberar_producao', 'alteracao_arte');
    $os = ($this->os)();
    $this->api('POST', "os/{$os->id}/arte-aprovada", ['quem' => 'Cliente T', 'fora' => 'Viu impressa na loja'])->assertOk()->assertJsonPath('falta', []);
    $this->api('POST', "os/{$os->id}/alteracao-de-arte", ['o_que' => 'Trocar o telefone'])->assertCreated();
    expect($os->refresh()->arte_aprovada_em)->toBeNull();
    ($this->etapa)($os, 'producao')->assertStatus(422);
    $jana = fn () => app(EtapaDaOsAoLado::class)->propor($this->user, $this->biz->id, $os->id, ['etapa' => 'producao']);
    expect($jana()['ok'])->toBeFalse()->and($jana()['erro'])->toContain('arte');
    $this->api('POST', "os/{$os->id}/arte-aprovada", ['quem' => 'Cliente T', 'fora' => 'Viu impressa na loja'])->assertOk();
    expect($jana()['ok'])->toBeTrue();
    expect(DB::table('comvis_os_mudancas')->where('os_id', $os->id)->whereIn('tipo', ['arte_aprovada', 'arte_reaberta'])->count())->toBe(3);
});

it('UC-CVLIB-06 [V0] arte trocada com a OS já em produção: a aprovação cai e a máquina espera a nova', function (string $como) {
    Storage::fake(config('filesystems.default'));
    $this->ligar('liberar_producao', 'alteracao_arte');
    $os = ($this->os)();
    $arte = $this->api('POST', "os/{$os->id}/arquivos", ['arquivos' => [$this->imagem('arte.jpg')]])->assertCreated()->json('0.id');
    $aprovar = fn () => $this->api('POST', "os/{$os->id}/arte-aprovada", ['quem' => 'Cliente T', 'ciente' => true, 'fora' => 'Viu na loja']);
    $aprovar()->assertOk();
    ($this->etapa)($os, 'producao')->assertOk();
    $iniciar = fn () => $this->api('POST', 'apontamentos/iniciar', ['os_id' => $os->id, 'maquina' => 'Plotter T']);
    $liberacao = fn () => app(\Modules\ComunicacaoVisual\Services\LiberacaoDaOs::class)->daOs($this->biz->id, $os->id);

    // Foto ou arquivo a mais não derruba o que já foi aprovado, nem tirar o que entrou depois.
    $this->travel(2)->minutes();
    $foto = $this->api('POST', "os/{$os->id}/arquivos", ['arquivos' => [$this->imagem('foto.jpg')]])->assertCreated()->json('1.id');
    $this->api('DELETE', "os/{$os->id}/arquivos/{$foto}")->assertOk();
    expect($liberacao())->toMatchArray(['de_novo' => false])->and($liberacao()['arte']['por'])->toBe('Cliente T');

    match ($como) {
        'trocar' => $this->api('POST', "os/{$os->id}/arquivos", ['arquivos' => [$this->imagem('arte2.jpg')], 'troca' => $arte])->assertCreated(),
        'tirar' => $this->api('DELETE', "os/{$os->id}/arquivos/{$arte}")->assertOk(),
        'alteração' => $this->api('POST', "os/{$os->id}/alteracao-de-arte", ['o_que' => 'Trocar o telefone'])->assertCreated(),
    };
    expect($liberacao())->toMatchArray(['arte' => null, 'de_novo' => true])->and($os->refresh()->status_etapa)->toBe('producao')->and($os->parada_desde)->toBeNull();
    $iniciar()->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'mudou depois de aprovada'));

    $aprovar()->assertOk();
    expect($liberacao()['de_novo'])->toBeFalse();
    $iniciar()->assertCreated();
})->with(['trocar', 'tirar', 'alteração']);

it('UC-CVFIC-19 a OS que já estava em Arte antes da regra aparece na lista com o que falta, sem oferecer a produção', function () {
    $antes = $this->novaOs('arte');
    DB::table('comvis_os')->where('id', $antes)->update(['valor_total' => 900]);
    $alheia = $this->novaOs('arte', null, [], $this->outra->id);
    $ordens = app(\Modules\ComunicacaoVisual\Http\Controllers\OrdemController::class);
    $lista = fn () => collect((new ReflectionMethod($ordens, 'lista'))->invoke($ordens, $this->biz->id, null, true));
    expect($lista()->firstWhere('id', $antes)['segura'])->toBeNull();
    $this->ligar('liberar_producao', 'saldo_da_os');
    $this->api('PUT', 'recursos/liberar_producao/ajustes', ['sinal_pct' => 40])->assertOk();
    expect($lista()->firstWhere('id', $antes)['segura'])->toBe('Falta aprovar a arte e falta pagar o sinal')->and($lista()->pluck('id'))->not->toContain($alheia);
    DB::table('comvis_os')->where('id', $antes)->update(['arte_aprovada_em' => now(), 'arte_aprovada_por' => 'Cliente T']);
    expect($lista()->firstWhere('id', $antes)['segura'])->toBe('Falta pagar o sinal');
});

it('UC-CVLIB-05 [V0] a máquina não começa sem arte e sinal, nem com a OS parada por eles; quem já produzia segue', function () {
    $this->ligar('liberar_producao', 'saldo_da_os', 'espera_cliente');
    $this->api('PUT', 'recursos/liberar_producao/ajustes', ['sinal_pct' => 40])->assertOk();
    $iniciar = fn (int $os) => $this->api('POST', 'apontamentos/iniciar', ['os_id' => $os, 'maquina' => 'Plotter T']);
    $abertos = fn (int $os) => DB::table('comvis_apontamentos')->where('business_id', $this->biz->id)->where('os_id', $os)->count();
    $segura = fn (int $os) => app(\Modules\ComunicacaoVisual\Services\MudancasDaFicha::class)->montar($this->biz->id, $os, true, true)['segura_impressao'];
    $fim = fn ($r) => $this->api('POST', 'apontamentos/'.$r->assertCreated()->json('id').'/finalizar', ['m2_produzido' => 1])->assertOk();

    $os = ($this->os)();
    $iniciar($os->id)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'aprovar a arte') && str_contains($m, 'sinal'));
    expect($abertos($os->id))->toBe(0)->and($segura($os->id))->toContain('aprovar a arte');
    $this->api('POST', "os/{$os->id}/arte-aprovada", ['quem' => 'Cliente T', 'fora' => 'Viu impressa na loja'])->assertOk();
    $iniciar($os->id)->assertStatus(422)->assertJsonPath('message', fn ($m) => ! str_contains($m, 'arte') && str_contains($m, 'sinal'));
    $this->api('POST', "os/{$os->id}/recebimentos", ['valor' => 360, 'forma' => 'cash'])->assertCreated(); // 40% de 900
    expect($segura($os->id))->toBeNull();
    $fim($iniciar($os->id));

    // Já produzia quando a função foi ligada: segue. Parou no meio por causa da arte: a máquina espera voltar.
    $produzindo = $this->novaOs('producao');
    $fim($iniciar($produzindo));
    $this->api('POST', "os/{$produzindo}/parar", ['motivo' => 'arte'])->assertSuccessful();
    $iniciar($produzindo)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Voltar a produzir'));
    $this->api('POST', "os/{$produzindo}/retomar")->assertSuccessful();
    $fim($iniciar($produzindo));

    // Desligada, a máquina começa como sempre.
    $this->desligar('liberar_producao');
    $this->desligar('espera_cliente');
    $fim($iniciar($this->novaOs('arte')));
});
it('UC-CVLIB-04 Tier 0, quem não mexe na OS, função desligada e o que ficou parado quando desliga', function () {
    $antes = ($this->os)(); // nasceu com a função desligada: não para
    expect($antes->parada_desde)->toBeNull();
    $this->api('POST', "os/{$antes->id}/arte-aprovada", ['quem' => 'X'])->assertNotFound();
    $this->ligar('liberar_producao');
    $alheia = $this->novaOs('arte', null, [], $this->outra->id);
    $this->api('POST', "os/{$alheia}/arte-aprovada", ['quem' => 'X'])->assertNotFound();
    $this->api('DELETE', "os/{$alheia}/arte-aprovada")->assertNotFound();
    $this->como($this->usuarioComPermissoes(['comvis.os.view'], $this->biz), 'POST', "api/os/{$antes->id}/arte-aprovada", ['quem' => 'X'])->assertForbidden();
    $produzindo = $this->novaOs('producao'); // já produzia quando a função foi ligada: segue
    $this->api('POST', "os/{$produzindo}/etapa", ['etapa' => 'finalizando'])->assertOk();
    $parada = ($this->os)();
    expect($parada->parada_motivo)->toBe('arte');
    $this->desligar('liberar_producao');
    expect($parada->refresh()->parada_desde)->toBeNull();
    ($this->etapa)($parada, 'producao')->assertOk();
});

it('UC-CVLIB-07 desligar a liberação solta a OS que ela parou, mesmo com a espera do cliente ligada; a parada por outro motivo fica', function () {
    $this->ligar('liberar_producao', 'espera_cliente'); // as duas juntas: é como a empresa que nunca escolheu fica (US-COMVIS-089)
    $porArte = ($this->os)();
    $porMaterial = ($this->os)();
    $this->api('POST', "os/{$porMaterial->id}/arte-aprovada", ['quem' => 'Cliente T', 'fora' => 'Aprovou no balcão'])->assertOk()->assertJsonPath('falta', []);
    $this->api('POST', "os/{$porMaterial->id}/parar", ['motivo' => 'material'])->assertSuccessful();
    expect([$porArte->refresh()->parada_motivo, $porMaterial->refresh()->parada_motivo])->toBe(['arte', 'material']);
    ($this->etapa)($porArte, 'producao')->assertStatus(422);

    Carbon::setTestNow('2026-10-22 08:00:00');
    $this->api('PUT', 'recursos/liberar_producao', ['ligado' => false])->assertOk();
    // Parou de 20 a 22/10: o prazo de 30/10 anda os dois dias. A que alguém parou por outro motivo segue parada.
    expect([$porArte->refresh()->parada_desde, Carbon::parse($porArte->data_prazo)->toDateString(), $porMaterial->refresh()->parada_motivo])->toBe([null, '2026-11-01', 'material']);
    ($this->etapa)($porArte, 'producao')->assertOk();

    // Já estava desligada: desligar de novo não mexe na que alguém parou à mão por arte.
    $aMao = ($this->os)();
    expect($aMao->parada_desde)->toBeNull();
    $this->api('POST', "os/{$aMao->id}/parar", ['motivo' => 'arte'])->assertSuccessful();
    $this->desligar('liberar_producao');
    expect($aMao->refresh()->parada_motivo)->toBe('arte');
});

it('UC-CVBXA-01 [V0] o impresso e o perdido saem do estoque pelo custo do lote, e a entrega tira só o resto', function () {
    $this->ligar('baixa_estoque');
    $lona = ($this->comEstoque)($this->lona, [[5, 10], [20, 12]]);
    $vinil = ($this->comEstoque)($this->vinil, [[10, 30]]);
    $os = ($this->os)();
    ($this->imprimir)($os, 0, ['m2_produzido' => 8, 'm2_refugo' => 1, 'refugo_motivo' => 'Cor errada']);
    expect(EstoqueFixture::currentStock($lona, 0, $this->local))->toBe(16.0)->and(EstoqueFixture::currentStock($vinil, 0, $this->local))->toBe(10.0);
    ($this->entregar)($os);
    $os->forceFill(['observacoes' => 'x'])->save(); // mexer de novo na OS entregue não tira outra vez
    expect(EstoqueFixture::currentStock($lona, 0, $this->local))->toBe(16.0)->and(EstoqueFixture::currentStock($vinil, 0, $this->local))->toBe(8.0);
    // Conta à mão: lona 5 × 10 + 4 × 12 = 98 · vinil 2 × 30 = 60.
    $saiu = collect(app(BaixaDeMaterial::class)->daOs($this->biz->id, $os->id)['saiu'])->pluck('custo', 'm2')->all();
    expect($saiu)->toEqual(['9' => 98, '2' => 60]);
    $pc = app(PosCalculoDaOs::class)->daOs($this->biz->id, $os->id);
    expect([$pc['do_estoque'], $pc['real']['material']])->toBe([true, '158.00']);
});

it('UC-CVBXA-02 material do cliente, sem produto ou sem compra: nada trava, e a ficha diz o que ficou sem custo', function () {
    $this->ligar('baixa_estoque');
    $lona = ($this->comEstoque)($this->lona, [[3, 10]]); // só 3 m² comprados para 8
    $this->pecas[] = ['material_id' => $this->lona, 'descricao' => 'Lona dele', 'largura_m' => 1, 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => 10];
    $os = ($this->os)();
    DB::table('comvis_orcamento_itens')->where('orcamento_id', $os->orcamento_id)->where('descricao', 'Lona dele')->update(['material_do_cliente' => true]);
    ($this->entregar)($os);
    $c = app(BaixaDeMaterial::class)->daOs($this->biz->id, $os->id);
    expect(EstoqueFixture::currentStock($lona, 0, $this->local))->toBe(-5.0)->and([$c['saiu'][0]['m2'], $c['saiu'][0]['sem_compra'], $c['saiu'][0]['custo']])->toBe([8.0, 5.0, 30.0])->and($c['sem_estoque'])->toHaveCount(1);
    expect(app(PosCalculoDaOs::class)->daOs($this->biz->id, $os->id)['do_estoque'])->toBeFalse(); // custo com buraco não vale
});

it('UC-CVBXA-03 desligada não tira nada, e o estoque da outra empresa não muda', function () {
    $lona = ($this->comEstoque)($this->lona, [[20, 10]]);
    $os = ($this->os)();
    ($this->imprimir)($os, 0, ['m2_produzido' => 8]);
    ($this->entregar)($os);
    expect(EstoqueFixture::currentStock($lona, 0, $this->local))->toBe(20.0)->and(DB::table('comvis_consumos')->where('os_id', $os->id)->count())->toBe(0);
    $this->ligar('baixa_estoque');
    $antes = DB::table('comvis_consumos')->where('business_id', $this->outra->id)->count();
    $alheia = $this->novaOs('entrega', null, [], $this->outra->id);
    Os::withoutGlobalScopes()->find($alheia)->forceFill(['status_etapa' => 'concluida'])->save(); // SUPERADMIN: fixture da 99, com a função desligada nela
    expect(DB::table('comvis_consumos')->where('business_id', $this->outra->id)->count())->toBe($antes);
});

it('UC-CVBXA-04 [V0] cobrou chapa inteira: a entrega tira as chapas do orçamento, uma vez só, e o custo acompanha', function () {
    $this->ligar('baixa_estoque', 'regras_preco');
    ($this->emChapa)();
    $lona = ($this->comEstoque)($this->lona, [[20, 10]]);
    $this->pecas = [($this->placas)(3)];
    $os = ($this->os)();
    DB::table('comvis_materiais')->where('id', $this->lona)->update(['chapa_largura_m' => 3, 'chapa_altura_m' => 2, 'perda_pct' => 50]); // o cadastro de hoje não muda o que foi orçado
    ($this->entregar)($os);
    // Conta à mão: 2 chapas × 2,44 × 1,22 = 5,9536 → 5,954 m² · 20 − 5,954 = 14,046 · 5,954 × 10 = 59,54.
    expect(EstoqueFixture::currentStock($lona, 0, $this->local))->toBe(14.046);
    // Segundo caminho: o que o orçamento gravou no item e o cobrado (preço de 50 o m²).
    $item = DB::table('comvis_orcamento_itens')->where('orcamento_id', $os->orcamento_id)->first();
    $consumo = DB::table('comvis_consumos')->where('os_id', $os->id)->get();
    expect([(int) $item->chapas, (float) $item->area_m2])->toBe([2, 3.0])->and($consumo)->toHaveCount(1)
        ->and([(float) $consumo[0]->quantidade, (float) $consumo[0]->custo])->toBe([round((float) $item->subtotal / 50, 3), 59.54]);
    $pc = app(PosCalculoDaOs::class)->daOs($this->biz->id, $os->id);
    expect([$pc['do_estoque'], $pc['real']['material']])->toBe([true, '59.54']);

    $os->forceFill(['status_etapa' => 'entrega'])->save();
    $os->forceFill(['status_etapa' => 'concluida'])->save(); // entregue de novo: não tira outra vez
    expect(EstoqueFixture::currentStock($lona, 0, $this->local))->toBe(14.046);
});

it('UC-CVBXA-05 [V0] a perda do cadastro sai junto; o mínimo por peça é só preço e não tira material', function () {
    $this->ligar('baixa_estoque');
    DB::table('comvis_materiais')->where('id', $this->lona)->update(['perda_pct' => 10]);
    DB::table('comvis_materiais')->where('id', $this->vinil)->update(['perda_pct' => 10, 'minimo_m2' => 1]);
    $lona = ($this->comEstoque)($this->lona, [[20, 10]]);
    $vinil = ($this->comEstoque)($this->vinil, [[10, 30]]);
    $this->pecas[1]['altura_m'] = 0.25; // 2 × 0,25 = 0,5 m², cobrado como 1 m² + 10%
    $os = ($this->os)();
    DB::table('comvis_materiais')->where('id', $this->lona)->update(['perda_pct' => 50]);
    ($this->entregar)($os);
    // Conta à mão: lona 8 × 1,10 = 8,8 · vinil 0,5 × 1,10 = 0,55, e não 1,1.
    expect(EstoqueFixture::currentStock($lona, 0, $this->local))->toBe(11.2)->and(EstoqueFixture::currentStock($vinil, 0, $this->local))->toBe(9.45);
});

it('UC-CVBXA-06 [V0] o que foi medido não ganha perda por cima; só a parte sem apontar sai pelo orçamento', function () {
    $this->ligar('baixa_estoque', 'retalhos');
    DB::table('comvis_materiais')->where('id', $this->lona)->update(['perda_pct' => 10]);
    $lona = ($this->comEstoque)($this->lona, [[50, 10]]);
    $placa = ($this->placas)(1);
    $fachada = $this->pecas[0];

    // Fachada de 8 m² apontada inteira (8 + 1 perdido = 9) e placa de 1 m² sem apontar (1 × 1,10): 10,1 m².
    $this->pecas = [$fachada, $placa];
    $os = ($this->os)();
    ($this->imprimir)($os, 0, ['m2_produzido' => 8, 'm2_refugo' => 1, 'refugo_motivo' => 'Cor errada']);
    expect(EstoqueFixture::currentStock($lona, 0, $this->local))->toBe(41.0);
    ($this->entregar)($os);
    expect(EstoqueFixture::currentStock($lona, 0, $this->local))->toBe(39.9);

    // 3 bons + 1 perdido = 4 já saíram. O perdido não é peça pronta: faltam 8 − 3 = 5, com a perda 5 × 1,10 = 5,5. Total 9,5.
    $this->pecas = [$fachada];
    $metade = ($this->os)();
    ($this->imprimir)($metade, 0, ['m2_produzido' => 3, 'm2_refugo' => 1, 'refugo_motivo' => 'Cor errada']);
    ($this->entregar)($metade);
    expect(EstoqueFixture::currentStock($lona, 0, $this->local))->toBe(30.4); // 39,9 − 9,5
    expect(DB::table('comvis_consumos')->where('os_id', $metade->id)->orderBy('id')->pluck('quantidade')->map(fn ($q) => (float) $q)->all())->toBe([4.0, 5.5]);

    // O m² perdido também não vira retalho: sobra 9,5 − 8 − 1 = 0,5, menos que os 0,9 guardados. Sai 0,9 × 1,10 = 0,99.
    $this->pecas = [['altura_m' => 0.9] + $placa];
    $usa = ($this->os)();
    ($this->usarRetalho)($usa, 1, 0.9, $metade->id);
    ($this->entregar)($usa);
    expect(EstoqueFixture::currentStock($lona, 0, $this->local))->toBe(29.41);
});

it('UC-CVBXA-07 [T0] chapa com material do cliente, função desligada e outra empresa: nada sai', function () {
    $this->ligar('regras_preco');
    ($this->emChapa)();
    $lona = ($this->comEstoque)($this->lona, [[20, 10]]);
    $doVizinho = EstoqueFixture::singleProduct($this->outra->id);
    $lojaVizinha = EstoqueFixture::locationId($this->outra->id, '-CVOS');
    EstoqueFixture::setStock($doVizinho, 0, $lojaVizinha, 20);
    $this->pecas = [($this->placas)(3)];
    $consumos = fn (int $os) => DB::table('comvis_consumos')->where('os_id', $os)->count();

    $desligada = ($this->entregar)(($this->os)());
    expect($consumos($desligada->id))->toBe(0);

    $this->ligar('baixa_estoque');
    $dele = ($this->os)();
    DB::table('comvis_orcamento_itens')->where('orcamento_id', $dele->orcamento_id)->update(['material_do_cliente' => true]);
    ($this->entregar)($dele);
    expect($consumos($dele->id))->toBe(0)->and(EstoqueFixture::currentStock($lona, 0, $this->local))->toBe(20.0);

    // Material da 98 apontando para produto da 99: não alcança o estoque dela.
    $produto = DB::table('comvis_materiais')->where('id', $this->lona)->value('product_id');
    DB::table('comvis_materiais')->where('id', $this->lona)->update(['product_id' => $doVizinho->productId]);
    $torta = ($this->entregar)(($this->os)());
    expect($consumos($torta->id))->toBe(0);
    DB::table('comvis_materiais')->where('id', $this->lona)->update(['product_id' => $produto]);

    ($this->entregar)(($this->os)());
    expect(EstoqueFixture::currentStock($lona, 0, $this->local))->toBe(14.046) // 20 − 5,954
        ->and(EstoqueFixture::currentStock($doVizinho, 0, $lojaVizinha))->toBe(20.0);
});

it('UC-CVBXA-08 [V0] a sobra que já saiu e virou retalho não sai outra vez na OS que a usa', function () {
    $this->ligar('baixa_estoque', 'regras_preco', 'retalhos');
    ($this->emChapa)();
    $lona = ($this->comEstoque)($this->lona, [[20, 10]]);
    $saldo = fn () => EstoqueFixture::currentStock($lona, 0, $this->local);
    $this->pecas = [($this->placas)(3)];
    $origem = ($this->entregar)(($this->os)());
    expect($saldo())->toBe(14.046); // 2 chapas; sobram 5,954 − 3 = 2,954 m² na prateleira
    $this->pecas = [($this->placas)(1)];
    $usar = $this->usarRetalho;

    $comRetalho = ($this->os)();
    $usar($comRetalho, 1.44, 1.22, $origem->id);
    ($this->entregar)($comRetalho);
    expect($saldo())->toBe(14.046);

    // Apontada: a impressão no retalho também não tira.
    $apontada = ($this->os)();
    $usar($apontada, 1.05, 1.1, $origem->id);
    ($this->imprimir)($apontada, 0, ['m2_produzido' => 1]);
    ($this->entregar)($apontada);
    expect($saldo())->toBe(14.046);

    // Sem OS de origem não há prova de que saiu, e retalho da 99 não vale na 98: sai a chapa, 14,046 − 2,977 = 11,069.
    $semProva = ($this->os)();
    $usar($semProva, 1.2, 1.2, null);
    $this->por('comvis_retalhos', ['business_id' => $this->outra->id, 'material_id' => $this->lona, 'largura_m' => 1, 'altura_m' => 1, 'os_origem_id' => $origem->id, 'os_uso_id' => $semProva->id, 'baixado_em' => now()]);
    ($this->entregar)($semProva);
    expect($saldo())->toBe(11.069);
});

it('UC-CVBXA-09 [V0] impressão em andamento segura a entrega; a que termina depois da entrega não tira de novo', function () {
    config(['inertia.ssr.enabled' => false]);
    $this->ligar('baixa_estoque', 'regras_preco');
    ($this->emChapa)();
    $lona = ($this->comEstoque)($this->lona, [[20, 10]]);
    $saldo = fn () => EstoqueFixture::currentStock($lona, 0, $this->local);
    $this->pecas = [($this->placas)(3)];
    $abrir = fn (Os $os) => $this->api('POST', 'apontamentos/iniciar', ['os_id' => $os->id, 'orcamento_item_id' => $os->itens()->value('orcamento_item_id'), 'maquina' => 'Plotter T'])->assertCreated()->json('id');
    $prontas = function (Os $os) {
        foreach (['producao', 'finalizando', 'entrega'] as $e) {
            $this->api('POST', "os/{$os->id}/etapa", ['etapa' => $e, 'mesmo_assim' => true])->assertOk();
        }
    };
    $concluir = fn (Os $os) => $this->api('POST', "os/{$os->id}/etapa", ['etapa' => 'concluida', 'mesmo_assim' => true]);

    $os = ($this->os)();
    $prontas($os);
    $id = $abrir($os);
    $concluir($os)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'impressão em andamento') && str_contains($m, 'Plotter T'));
    expect($os->refresh()->status_etapa)->toBe('entrega')->and($saldo())->toBe(20.0)
        ->and($this->como($this->user, 'GET', "ordens/{$os->id}")->assertOk()->viewData('page')['props']['travas']['concluida'])->toContain('impressão em andamento');
    // Vale o medido: apontou 3 m², saem 3, sem completar até as 2 chapas (decisão pendente do dono).
    $this->api('POST', "apontamentos/{$id}/finalizar", ['m2_produzido' => 3])->assertOk();
    $concluir($os)->assertOk();
    expect($saldo())->toBe(17.0);

    // OS entregue por fora da tela com a impressão aberta: saíram as chapas, 17 − 5,954 = 11,046; terminar não tira mais 3.
    $velha = ($this->os)();
    $id = $abrir($velha);
    ($this->entregar)($velha);
    expect($saldo())->toBe(11.046);
    $this->api('POST', "apontamentos/{$id}/finalizar", ['m2_produzido' => 3])->assertOk();
    expect($saldo())->toBe(11.046)->and(DB::table('comvis_consumos')->where('os_id', $velha->id)->count())->toBe(1);

    // Função desligada: a entrega segue como sempre foi.
    $this->desligar('baixa_estoque');
    $desligada = ($this->os)();
    $prontas($desligada);
    $abrir($desligada);
    $concluir($desligada)->assertOk();
    expect($saldo())->toBe(11.046);
});

it('UC-CVBXA-10 [V0] retalho cobre parte da OS: saem só as chapas do resto; cobre tudo: o material custa zero', function () {
    $this->ligar('baixa_estoque', 'regras_preco', 'retalhos');
    ($this->emChapa)();
    $lona = ($this->comEstoque)($this->lona, [[20, 10]]);
    $saldo = fn () => EstoqueFixture::currentStock($lona, 0, $this->local);
    $this->pecas = [($this->placas)(3)];
    $origem = ($this->entregar)(($this->os)());
    expect($saldo())->toBe(14.046); // sobram 2,954 m²

    // 1 das 3 placas sai do retalho; as outras 2 cabem em 1 chapa: 2,977, e não 2/3 das 2 chapas (3,969).
    $parte = ($this->os)();
    ($this->usarRetalho)($parte, 1.44, 1.22, $origem->id);
    $ficha = app(BaixaDeMaterial::class)->daOs($this->biz->id, $parte->id);
    expect($ficha['vai_sair'][0]['m2'])->toBe(2.977)->and($ficha['pecas'][0]['motivo'])->toBe('1 chapa inteira, o resto sai de retalho');
    ($this->entregar)($parte);
    expect($saldo())->toBe(11.069); // 14,046 − 2,977

    // A única placa sai do retalho: nada sai, e o custo é zero, não o previsto.
    $this->pecas = [($this->placas)(1)];
    $toda = ($this->os)();
    ($this->usarRetalho)($toda, 1.05, 1.1, $origem->id);
    ($this->entregar)($toda);
    expect($saldo())->toBe(11.069);
    $pc = fn () => app(PosCalculoDaOs::class)->daOs($this->biz->id, $toda->id);
    expect([$pc()['do_estoque'], $pc()['real']['material']])->toBe([true, '0.00']);
    DB::table('comvis_os')->where('business_id', $this->biz->id)->where('id', '!=', $toda->id)->update(['status_etapa' => 'cancelada']);
    $total = app(LucroDaGrafica::class)->doMes($this->biz->id, Carbon::parse('2026-10-01'))['total'];
    expect((float) $total['custo'])->toBe(0.0)->and((float) $total['lucro'])->toBe((float) $toda->valor_total);

    // Imprimiu mais do que o retalho dá e nada saiu do estoque: volta a ser "não sei", e não zero.
    $this->por('comvis_apontamentos', ['os_id' => $toda->id, 'operador_id' => $this->user->id, 'iniciado_em' => now(), 'finalizado_em' => now(), 'm2_produzido' => 2]);
    expect($pc()['do_estoque'])->toBeFalse();
});

it('UC-CVBXA-11 [V0] a ficha diz quanto vai sair na entrega e por quê, com o número que a entrega tira', function () {
    $this->ligar('baixa_estoque', 'regras_preco');
    ($this->emChapa)();
    DB::table('comvis_materiais')->where('id', $this->vinil)->update(['perda_pct' => 10]);
    $lona = ($this->comEstoque)($this->lona, [[20, 10]]);
    $vinil = ($this->comEstoque)($this->vinil, [[10, 30]]);
    $this->pecas[0] = ($this->placas)(3);
    $os = ($this->os)();
    $ficha = fn () => app(BaixaDeMaterial::class)->daOs($this->biz->id, $os->id);
    expect(array_map(fn ($p) => [$p['m2'], $p['motivo']], $ficha()['pecas']))->toBe([[5.954, '2 chapas inteiras'], [2.2, 'com 10% de perda']])
        ->and(array_column($ficha()['vai_sair'], 'm2'))->toEqualCanonicalizing([5.954, 2.2])->and($ficha()['saiu'])->toBe([]);
    ($this->entregar)($os);
    expect($ficha()['vai_sair'])->toBe([])->and(array_column($ficha()['saiu'], 'm2'))->toEqualCanonicalizing([5.954, 2.2])
        ->and([EstoqueFixture::currentStock($lona, 0, $this->local), EstoqueFixture::currentStock($vinil, 0, $this->local)])->toBe([14.046, 7.8]);
    // Outra empresa não lê nada desta OS.
    expect(app(BaixaDeMaterial::class)->daOs($this->outra->id, $os->id))->toBe(['saiu' => [], 'vai_sair' => [], 'pecas' => [], 'sem_estoque' => []]);
});

it('UC-CVPNL-08 [V0] a compra usa a conta da entrega: chapa inteira, e não a área', function () {
    DB::table('comvis_os')->where('business_id', $this->biz->id)->update(['status_etapa' => 'cancelada']);
    $this->ligar('baixa_estoque', 'regras_preco');
    ($this->emChapa)();
    $lona = ($this->comEstoque)($this->lona, [[4, 10]]);
    $this->pecas = [($this->placas)(3)];
    $os = ($this->os)();
    // Conta à mão: 2 chapas = 5,954 · tem 4 → comprar 1,954. Pela área daria 3 − 4, e a compra diria "tem".
    $l = collect(app(MaterialParaComprar::class)->listar($this->biz->id))->firstWhere('material_id', $this->lona);
    expect([$l['precisa_m2'], $l['tem_m2'], $l['comprar_m2']])->toBe([5.954, 4.0, 1.954]);
    ($this->entregar)($os); // segundo caminho: sem comprar, a entrega deixa o saldo devendo o mesmo tanto
    expect(EstoqueFixture::currentStock($lona, 0, $this->local))->toBe(-1.954);
});

it('UC-CVFEC-01 [V0] só o administrador liga a venda da OS; ela sai com a comissão, o sinal e as parcelas combinadas', function () {
    $this->api('PUT', 'recursos/faturar_os', ['ligado' => true])->assertForbidden();
    $this->ligar('saldo_da_os', 'combinado_cliente');
    $orc = ($this->orcar)();
    DB::table('comvis_orcamentos')->where('id', $orc->id)->update(['vendedor_id' => $this->user->id]);
    $this->api('PUT', "orcamentos/{$orc->id}/combinado", ['entregar_a' => null, 'entregar_endereco' => null, 'pedido_cliente' => null, 'parcelas_dias' => '60, 30, 30,90'])->assertOk()->assertJsonPath('parcelas_dias', '30,60,90');
    $this->api('PUT', "orcamentos/{$orc->id}/combinado", ['entregar_a' => null, 'entregar_endereco' => null, 'pedido_cliente' => null, 'parcelas_dias' => 'todo mês'])->assertStatus(422);
    $semVenda = ($this->entregar)(($this->os)());
    expect($semVenda->transaction_id)->toBeNull(); // desligada: como sempre foi

    $this->como(($this->admin)(), 'PUT', 'api/recursos/faturar_os', ['ligado' => true])->assertOk();
    expect(OsViraVenda::ligado($this->biz->id))->toBeTrue()->and(OsViraVenda::ligado($this->outra->id))->toBeFalse();
    $os = ($this->aprovar)($orc);
    $this->api('POST', "os/{$os->id}/recebimentos", ['valor' => 200, 'forma' => 'cash'])->assertCreated();
    ($this->entregar)($os);
    $t = DB::table('transactions')->where('id', $os->transaction_id)->first();
    // Conta à mão: 900 − 200 = 700 em três vezes = 233,33 + 233,33 + 233,34.
    expect([(float) $t->final_total, $t->payment_status, (int) $t->commission_agent])->toBe([900.0, 'partial', $this->user->id])
        ->and(DB::table('sell_parcelas')->where('transaction_id', $t->id)->orderBy('numero')->get(['valor', 'vencimento'])->map(fn ($p) => [(float) $p->valor, substr((string) $p->vencimento, 0, 10)])->all())
        ->toBe([[233.33, '2026-11-19'], [233.33, '2026-12-19'], [233.34, '2027-01-18']]);
    $this->actingAs($this->usuarioComPermissoes(['access_all_locations'], $this->biz)); // o relatório de comissão
    expect((float) app(App\Utils\TransactionUtil::class)->getTotalSellCommission($this->biz->id, '2026-10-20', '2026-10-20', null, $this->user->id)['total_sales_with_commission'])->toBe(900.0);
});

it('UC-CVFEC-02 [V0] OS cancelada com valor a cobrar vira venda desse valor; o que o cliente pagou a mais aparece para devolver', function () {
    $this->ligar('saldo_da_os', 'cancelar_os');
    $this->como(($this->admin)(), 'PUT', 'api/recursos/faturar_os', ['ligado' => true])->assertOk();
    $cancelar = function (Os $os, float $v) {
        session(['business' => App\Business::findOrFail($this->biz->id)]); // como no login de verdade: a empresa inteira na sessão
        app(CancelarOs::class)->cancelar($this->biz->id, $os->id, 'Desistiu', 'cliente', $v, $this->user->id);
    };
    $os = ($this->os)();
    $this->api('POST', "os/{$os->id}/recebimentos", ['valor' => 450, 'forma' => 'cash'])->assertCreated();
    $cancelar($os, 320.5);
    $t = DB::table('transactions')->where('id', $os->refresh()->transaction_id)->first();
    $s = $this->api('GET', "os/{$os->id}/saldo")->assertOk()->json('data');
    // Conta à mão: cobra 320,50 dos 450 pagos; devolve 129,50.
    expect([(float) $t->final_total, $t->payment_status, (float) DB::table('transaction_payments')->where('transaction_id', $t->id)->sum('amount')])->toBe([320.5, 'paid', 320.5])
        ->and([$s['total'], $s['recebido'], $s['saldo'], $s['cancelada']])->toBe(['320.50', '450.00', '-129.50', true]);

    $semPagar = ($this->os)();
    $cancelar($semPagar, 100);
    expect(DB::table('transactions')->where('id', $semPagar->refresh()->transaction_id)->value('payment_status'))->toBe('due');
    $semValor = ($this->os)();
    $cancelar($semValor, 0);
    expect($semValor->refresh()->transaction_id)->toBeNull();

    // A devolução se registra mesmo depois da venda, só até o que sobra.
    $this->api('POST', "os/{$os->id}/devolucoes", ['valor' => 129.51, 'forma' => 'cash'])->assertStatus(422);
    $this->api('POST', "os/{$os->id}/devolucoes", ['valor' => 129.5, 'forma' => 'cash'])->assertCreated();
    expect($this->api('GET', "os/{$os->id}/saldo")->json('data.saldo'))->toBe('0.00');

    // Visita perdida e arte extra já feitas entram na venda; o serviço a mais que não chegou a ser feito, não. Conta à mão: 100 + 80 + 30,10.
    $comExtras = ($this->os)();
    foreach (['visita_improdutiva' => 80, 'alteracao_arte' => 30.1, 'extra_no_local' => 500] as $tipo => $v) {
        \Modules\ComunicacaoVisual\Entities\MudancaDaOs::create(['business_id' => $this->biz->id, 'os_id' => $comExtras->id, 'tipo' => $tipo, 'motivo' => 'x', 'valor_cobrar' => $v]);
    }
    $cancelar($comExtras, 100);
    $venda = (float) DB::table('transactions')->where('id', $comExtras->refresh()->transaction_id)->value('final_total');
    expect($venda)->toBe(210.1)->and((float) $this->api('GET', "os/{$comExtras->id}/saldo")->json('data.total'))->toBe($venda);
});

it('UC-CVFEC-03 [V0] sem a venda ligada, o valor do cancelamento se recebe pela própria OS', function () {
    $this->ligar('saldo_da_os', 'cancelar_os');
    $os = ($this->os)();
    $this->api('POST', "os/{$os->id}/cancelar", ['motivo' => 'Desistiu', 'responsavel' => 'cliente', 'valor_cobrar' => 250])->assertOk();
    $this->api('POST', "os/{$os->id}/recebimentos", ['valor' => 250.01, 'forma' => 'cash'])->assertStatus(422);
    $this->api('POST', "os/{$os->id}/recebimentos", ['valor' => 250, 'forma' => 'cash'])->assertCreated();
    expect($this->api('GET', "os/{$os->id}/saldo")->json('data.saldo'))->toBe('0.00');

    // Nem com visita perdida guardada nasce venda sem a função ligada, e o valor da OS não muda.
    $comVisita = ($this->os)();
    \Modules\ComunicacaoVisual\Entities\MudancaDaOs::create(['business_id' => $this->biz->id, 'os_id' => $comVisita->id, 'tipo' => 'visita_improdutiva', 'motivo' => 'x', 'valor_cobrar' => 80]);
    $vendas = fn () => DB::table('transactions')->where('business_id', $this->biz->id)->where('type', 'sell')->count();
    $antes = $vendas();
    $this->api('POST', "os/{$comVisita->id}/cancelar", ['motivo' => 'Desistiu', 'responsavel' => 'cliente', 'valor_cobrar' => 100])->assertOk();
    expect([$vendas(), $comVisita->refresh()->transaction_id, (float) $comVisita->valor_total])->toBe([$antes, null, 900.0]);
});

it('UC-CVFEC-04 [V0] a venda da OS se separa em produto e serviço para as duas notas, sem sobrar centavo', function () {
    $this->como(($this->admin)(), 'PUT', 'api/recursos/faturar_os', ['ligado' => true])->assertOk();
    $os = ($this->entregar)(($this->os)(null, ['desconto' => 90]));
    $servico = (int) DB::table('products')->where('business_id', $this->biz->id)->where('sku', config('comunicacao-visual.faturamento.sku_servico'))->value('id');
    // O contador decidiu que a instalação é serviço; até lá ela fica pendente e nada é emitido.
    expect(app(SeparacaoNotasDaVenda::class)->separar($this->biz->id, (int) $os->transaction_id)['pendentes'])->toContain($servico);
    NfeNaturezaProduto::withoutGlobalScopes()->where('business_id', $this->biz->id)->where('product_id', $servico)->update(['natureza' => 'servico']); // SUPERADMIN: decisão do contador na 98
    $s = app(SeparacaoNotasDaVenda::class)->separar($this->biz->id, (int) $os->transaction_id);
    // Conta à mão: 900 − 90 = 810. Desconto na proporção: 600/900 × 90 = 60 no produto, 30 na instalação.
    expect([$s['final_total'], $s['mercadoria']['total'], $s['servico']['total']])->toBe([810.0, 540.0, 270.0]);
});

it('UC-CVFEC-05 produto do faturamento que controla estoque não deixa ligar, e quem fatura pelo cancelamento ouve o motivo', function () {
    app(ProdutosDoFaturamento::class)->garantir($this->biz->id);
    DB::table('products')->where('business_id', $this->biz->id)->where('sku', config('comunicacao-visual.faturamento.sku_material'))->update(['enable_stock' => 1]);
    $this->como(($this->admin)(), 'PUT', 'api/recursos/faturar_os', ['ligado' => true])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'controla estoque'));
    expect(OsViraVenda::ligado($this->biz->id))->toBeFalse();
    $this->artisan('comunicacao-visual:funcoes', ['empresas' => (string) $this->biz->id, '--ligar' => 'faturar_os'])->assertFailed();
});

it('UC-CVPRC-05 [V0] desconto maior que o pedido é recusado em todo caminho, e zero ainda vale', function () {
    $corpo = fn (float $desconto, float $extras = 0) => ['data_emissao' => '2026-10-20', 'desconto' => $desconto, 'extras' => $extras, 'itens' => [$this->pecas[0]]]; // 400
    foreach ([['POST', 'calcular'], ['POST', 'orcamentos']] as [$m, $rota]) {
        $this->api($m, $rota, $corpo(400.01))->assertStatus(422)->assertJsonPath('message', fn ($x) => str_contains($x, 'maior que o orçamento'));
        $this->api($m, $rota, $corpo(0, -401))->assertStatus(422);
    }
    expect((float) app(OrcamentoCalculator::class)->calcular($corpo(400), $this->biz->id)['total'])->toBe(0.0);
    $velho = ($this->orcar)(); // gravado antes do piso existir
    DB::table('comvis_orcamentos')->where('id', $velho->id)->update(['desconto' => 1000, 'total' => -100]);
    expect(fn () => ($this->aprovar)($velho))->toThrow(DomainException::class, 'negativo');
    expect(DB::table('comvis_os')->where('orcamento_id', $velho->id)->exists())->toBeFalse();
});

it('UC-CVPNL-17 [V0] o lucro do mês usa o que foi gasto de verdade: perda, lote do estoque e terceiro', function () {
    $mes = Carbon::parse('2026-10-01');
    $lucro = fn () => app(LucroDaGrafica::class)->doMes($this->biz->id, $mes);
    DB::table('comvis_os')->where('business_id', $this->biz->id)->update(['status_etapa' => 'cancelada']);
    $prevista = ($this->entregar)(($this->os)());
    // Conta à mão: 900 − (8 × 20 + 2 × 30) = 680.
    expect([(float) $lucro()['total']['lucro'], $lucro()['com_real']])->toBe([680.0, 0]);
    // Imprimiu 10 m² a mais por erro. Custo médio do m²: 220 ÷ 10 = 22 → 20 m² × 22 = 440 → 900 − 440 = 460.
    $this->ligar('painel_producao');
    $comPerda = ($this->os)();
    ($this->imprimir)($comPerda, 0, ['m2_produzido' => 10, 'm2_refugo' => 10, 'refugo_motivo' => 'Cor errada']);
    ($this->entregar)($comPerda);
    expect([(float) $lucro()['total']['lucro'], $lucro()['com_real'], $lucro()['os']])->toBe([1140.0, 1, 2]);
    // Pelo estoque: lona 8 × 25 + vinil 2 × 40 = 280, mesmo sem custo no cadastro → 900 − 280 = 620.
    $this->ligar('baixa_estoque');
    ($this->comEstoque)($this->lona, [[50, 25]]);
    ($this->comEstoque)($this->vinil, [[50, 40]]);
    DB::table('comvis_materiais')->whereIn('id', [$this->lona, $this->vinil])->update(['preco_custo_m2' => 0]);
    ($this->entregar)(($this->os)());
    expect([(float) $lucro()['total']['lucro'], $lucro()['com_real'], $lucro()['sem_custo']])->toBe([1760.0, 2, 0]);
    foreach (['cliente', 'vendedor', 'tipo'] as $por) {
        expect(round(array_sum(array_column($lucro()[$por], 'lucro')), 2))->toBe(1760.0);
    }
});

it('UC-CVPNL-18 a previsão pula o feriado que a empresa cadastrou no RH', function () {
    DB::table('comvis_os')->where('business_id', $this->biz->id)->update(['status_etapa' => 'cancelada']);
    ($this->os)(); // 8 m² e 2 m²: a 5 m² por dia, a primeira peça termina no 2º dia e a segunda também
    $dias = fn () => array_values(array_unique(array_column(app(FilaDaProducao::class)->montar($this->biz->id, 5.0), 'previsao')));
    expect($dias())->toBe(['2026-10-21']); // terça 20 e quarta 21
    $this->por('essentials_holidays', ['name' => 'Aniversário da cidade', 'start_date' => '2026-10-21', 'end_date' => '2026-10-22']);
    expect($dias())->toBe(['2026-10-23']);
    $this->por('essentials_holidays', ['business_id' => $this->outra->id, 'name' => 'Da outra', 'start_date' => '2026-10-23', 'end_date' => '2026-10-23']);
    expect($dias())->toBe(['2026-10-23']);
});

it('UC-CVPNL-18 a previsão pula o feriado nacional sem ninguém cadastrar', function () {
    DB::table('essentials_holidays')->where('business_id', $this->biz->id)->delete();
    DB::table('comvis_os')->where('business_id', $this->biz->id)->update(['status_etapa' => 'cancelada']);
    ($this->os)();
    Carbon::setTestNow('2026-12-24 08:00:00'); // quinta; sexta é Natal; a segunda metade fica para segunda 28
    expect(array_values(array_unique(array_column(app(FilaDaProducao::class)->montar($this->biz->id, 5.0), 'previsao'))))->toBe(['2026-12-28']);
});
it('UC-CVFEC-06 [V0] entregue e a venda não nasceu: a ficha avisa, o botão diz o motivo e depois cria uma só', function () {
    $this->como(($this->admin)(), 'PUT', 'api/recursos/faturar_os', ['ligado' => true])->assertOk();
    $produto = fn (int $estoque) => DB::table('products')->where('business_id', $this->biz->id)->where('sku', config('comunicacao-visual.faturamento.sku_material'))->update(['enable_stock' => $estoque]);
    $aviso = fn (int $os) => app(\Modules\ComunicacaoVisual\Services\MudancasDaFicha::class)->montar($this->biz->id, $os, true, true)['venda_nao_nasceu'];
    $produto(1);
    $os = ($this->entregar)(($this->os)());
    expect([$os->transaction_id, $aviso($os->id)])->toBe([null, true]);
    $this->api('POST', "os/{$os->id}/venda")->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'controla estoque'));

    $produto(0);
    $vender = fn () => $this->actingAs($this->user)->withSession(['user.business_id' => $this->biz->id, 'business' => App\Business::findOrFail($this->biz->id), 'user.id' => $this->user->id])->postJson("/comunicacao-visual/api/os/{$os->id}/venda"); // empresa inteira na sessão, como no login
    $venda = $vender()->assertCreated()->json('venda_id');
    $vender()->assertCreated()->assertJsonPath('venda_id', $venda);
    expect([$aviso($os->id), (float) DB::table('transactions')->where('id', $venda)->value('final_total')])->toBe([false, 900.0]);

    // Entregue antes de ligar: pode ter sido lançada à mão, então nem avisa nem cria. Outra empresa é 404.
    $velha = $this->novaOs('concluida', null, []);
    DB::table('comvis_os')->where('id', $velha)->update(['data_conclusao' => Carbon::today()->subDay()->toDateString(), 'orcamento_id' => ($this->orcar)()->id]);
    expect($aviso($velha))->toBeFalse();
    $this->api('POST', "os/{$velha}/venda")->assertStatus(422);
    $this->api('POST', 'os/'.$this->novaOs('concluida', null, [], $this->outra->id).'/venda')->assertNotFound();
});

it('UC-CVFEC-07 [T0] o administrador que entrou na empresa pelo modo suporte liga a venda da OS; o suporte comum, não', function () {
    $super = $this->usuarioComPermissoes([], $this->outra);
    $comum = $this->usuarioComPermissoes([], $this->outra);
    config(['constants.administrator_usernames' => $super->username]);
    $ligar = fn (int $veioDe) => $this->withSession(['previous_user_id' => $veioDe])->api('PUT', 'recursos/faturar_os', ['ligado' => true]);
    $ligar($comum->id)->assertForbidden()->assertJsonPath('message', fn ($m) => str_contains($m, 'Só o administrador do oimpresso'));
    expect(OsViraVenda::ligado($this->biz->id))->toBeFalse();
    $ligar($super->id)->assertOk();
    expect([OsViraVenda::ligado($this->biz->id), OsViraVenda::ligado($this->outra->id)])->toBe([true, false]);
});

it('UC-CVFEC-08 [V0] quem nunca escolheu recebe tudo ligado: a OS entregue tira o material uma vez e vira uma venda só, com os dois produtos nascidos nela', function () {
    $skus = [(string) config('comunicacao-visual.faturamento.sku_material'), (string) config('comunicacao-visual.faturamento.sku_servico')];
    $produtos = fn () => DB::table('products')->where('business_id', $this->biz->id)->whereIn('sku', $skus);
    $produtos()->update(['sku' => DB::raw("CONCAT('ANTES-', id)")]); // a empresa nunca ligou a venda da OS na tela: não tem os dois produtos
    $lona = ($this->comEstoque)($this->lona, [[50, 20]]);
    $saldo = fn () => EstoqueFixture::currentStock($lona, 0, $this->local);
    // O que a publicação e a primeira abertura do módulo fazem na empresa sem escolha gravada: todas ligadas. A que nasce desligada (UC-CVMUD-30) fica fora.
    expect(app(RecursosDaGrafica::class)->ligarPorPadrao($this->biz->id))->toBe(count(RecursosDaGrafica::CATALOGO) - count(RecursosDaGrafica::NASCEM_DESLIGADAS))->and($produtos()->count())->toBe(0)
        ->and(array_filter(RecursosDaGrafica::NASCEM_DESLIGADAS, fn (string $f) => app(RecursosDaGrafica::class)->ligado($this->biz->id, $f)))->toBe([]);

    $os = ($this->os)();
    expect([$os->parada_motivo, (float) $os->valor_total, $saldo()])->toBe(['arte', 900.0, 50.0]); // nasce esperando a arte; guardar o material não mexe no saldo
    ($this->etapa)($os, 'producao')->assertStatus(422);
    $this->api('POST', "os/{$os->id}/arte-aprovada", ['quem' => 'Cliente T', 'fora' => 'Aprovou no balcão'])->assertOk()->assertJsonPath('falta', []);
    $os = ($this->entregar)($os);
    // Pedir de novo a venda e a saída do material da OS entregue devolve a mesma venda e não tira outra vez.
    expect(app(OsViraVenda::class)->faturar($this->biz->id, $os->id, $this->user->id))->toBe([(int) $os->transaction_id, false]);
    app(BaixaDeMaterial::class)->daEntrega($os, $this->user->id);

    // Conta à mão: lona 4 × 2 = 8 m² a 50 = 400 · vinil 2 × 1 = 2 m² a 100 = 200 · instalação 300 → 900. Só a lona tem estoque: 50 − 8 = 42, a 20 = 160.
    $venda = DB::table('transactions')->where('id', $os->refresh()->transaction_id)->first();
    $porProduto = DB::table('transaction_sell_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')->where('l.transaction_id', $venda->id)
        ->groupBy('p.sku')->selectRaw('p.sku, SUM(l.unit_price_inc_tax * l.quantity) as v')->pluck('v', 'sku')->map(fn ($v) => (float) $v)->all();
    $cliente = (int) DB::table('comvis_orcamentos')->where('id', $os->orcamento_id)->value('contato_id');
    $saiu = app(BaixaDeMaterial::class)->daOs($this->biz->id, $os->id)['saiu'];
    expect([(float) $venda->final_total, $venda->status, (int) $venda->contact_id])->toBe([900.0, 'final', $cliente])
        ->and($porProduto)->toEqual([$skus[0] => 600.0, $skus[1] => 300.0]) // segundo caminho: as partes gravadas somam o total
        ->and((float) DB::table('transaction_payments')->where('transaction_id', $venda->id)->sum('amount'))->toBe(0.0) // nasce inteira a receber
        ->and(DB::table('transactions')->where('business_id', $this->biz->id)->where('type', 'sell')->where('contact_id', $cliente)->count())->toBe(1)
        ->and($produtos()->pluck('enable_stock')->map(fn ($e) => (int) $e)->all())->toBe([0, 0])
        ->and([$saldo(), count($saiu), $saiu[0]['m2'], $saiu[0]['sem_compra'], $saiu[0]['custo']])->toBe([42.0, 1, 8.0, 0.0, 160.0]);

    // Com a chave desligada nada muda. A venda da OS só o administrador desliga; as outras, a própria gráfica.
    $this->api('PUT', 'recursos/faturar_os', ['ligado' => false])->assertForbidden();
    $this->como(($this->admin)(), 'PUT', 'api/recursos/faturar_os', ['ligado' => false])->assertOk();
    $this->api('PUT', 'recursos/baixa_estoque', ['ligado' => false])->assertOk();
    $this->api('PUT', 'recursos/liberar_producao', ['ligado' => false])->assertOk();
    $dois = ($this->os)();
    expect($dois->parada_desde)->toBeNull();
    $dois = ($this->entregar)($dois);
    expect([$dois->transaction_id, $saldo(), app(BaixaDeMaterial::class)->daOs($this->biz->id, $dois->id)['saiu'], $produtos()->count()])->toBe([null, 42.0, [], 2]);
});

it('UC-CVFEC-09 [V0] a OS entregue antes de a venda ligar fica como está: a ficha não promete venda nem deixa criar, nem a entregue mais cedo no mesmo dia e mexida depois', function () {
    $entregue = function (string $quando) {
        Carbon::setTestNow($quando);

        return $this->novaOs('concluida', null, ['data_conclusao' => Carbon::today()->toDateString()]);
    };
    $ontem = $entregue('2026-10-19 17:00:00');
    $cedo = $entregue('2026-10-20 08:00:00');
    Carbon::setTestNow('2026-10-20 09:00:00');
    $pelaTela = (int) ($this->entregar)(($this->os)())->id; // entregue pela tela às 9h: a trilha da OS guarda a hora
    Carbon::setTestNow('2026-10-20 10:00:00');
    app(RecursosDaGrafica::class)->ligarPorPadrao($this->biz->id); // a venda da OS liga às 10h
    DB::table('comvis_os')->where('id', $pelaTela)->update(['updated_at' => '2026-10-20 11:30:00']); // alguém grava a OS de novo depois de ligar
    $depois = $entregue('2026-10-20 11:00:00');
    $amanha = $entregue('2026-10-21 09:00:00');
    $aberta = $this->novaOs('entrega');
    $venda = app(OsViraVenda::class);
    /** [a ficha promete a venda, a ficha avisa que a venda não nasceu] */
    $ficha = fn (int $os) => [$venda->prometeVenda($this->biz->id, $os), $venda->faltouNascer($this->biz->id, Os::query()->where('comvis_os.business_id', $this->biz->id)->whereKey($os)->firstOrFail())];

    expect([$ficha($ontem), $ficha($cedo), $ficha($pelaTela), $ficha($depois), $ficha($amanha), $ficha($aberta)])->toBe([[false, false], [false, false], [false, false], [true, true], [true, true], [true, false]]);
    foreach ([$ontem, $cedo, $pelaTela] as $antiga) { // pode ter sido lançada à mão: o botão não cria outra
        $this->api('POST', "os/{$antiga}/venda")->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'lance a venda à mão'));
    }
    expect(DB::table('comvis_os')->whereIn('id', [$ontem, $cedo, $pelaTela])->whereNotNull('transaction_id')->count())->toBe(0);
    $naFicha = fn (int $os) => $this->como($this->user, 'GET', "ordens/{$os}")->assertOk()->viewData('page')['props']['viraVenda']; // o que a tela recebe
    expect([$naFicha($cedo), $naFicha($pelaTela), $naFicha($depois)])->toBe([false, false, true]);

    // Desligada na empresa, a ficha não promete venda de nenhuma.
    $this->desligar('faturar_os');
    expect([$ficha($depois), $ficha($aberta)])->toBe([[false, false], [false, false]]);
});

it('UC-CVFIC-01 [T0] a arte chega, troca e sai depois que o orçamento virou OS; aprovada e trocada, volta a esperar', function () {
    Storage::fake(config('filesystems.default'));
    $this->ligar('liberar_producao', 'conferir_arquivo');
    $o = ($this->orcar)();
    Storage::put('media/1_1_logo.pdf', 'x');
    $this->por('media', ['file_name' => '1_1_logo.pdf', 'model_type' => Modules\ComunicacaoVisual\Entities\Orcamento::class, 'model_id' => $o->id]);
    $os = ($this->aprovar)($o);
    $mandar = fn (array $x, ?int $de = null, $quem = null) => $this->como($quem ?? $this->user, 'POST', 'api/os/'.($de ?? $os->id).'/arquivos', $x);
    $nomes = fn (array $l) => array_column($l, 'nome');
    $veio = $mandar(['arquivos' => [$this->imagem('arte.jpg')]])->assertCreated()->json();
    expect($nomes($veio))->toBe(['logo.pdf', 'arte.jpg']);
    Storage::assertExists('media/'.basename(urldecode($veio[1]['url'])));
    // A conferência roda para o arquivo novo: 60 px em 4 m é qualidade baixa.
    $ficha = fn () => app(Modules\ComunicacaoVisual\Services\MudancasDaFicha::class)->montar($this->biz->id, $os->id, true, true);
    expect($ficha()['arquivos_conferidos'][$veio[1]['id']]['graves'])->not->toBe([]);

    $this->api('POST', "os/{$os->id}/arte-aprovada", ['quem' => 'Cliente T', 'ciente' => true])->assertOk()->assertJsonPath('falta', []);
    $depois = $mandar(['arquivos' => [$this->imagem('arte2.jpg')], 'troca' => $veio[1]['id']])->assertCreated()->json();
    expect($nomes($depois))->toBe(['logo.pdf', 'arte2.jpg'])->and($os->refresh()->arte_aprovada_em)->toBeNull()->and($os->parada_motivo)->toBe('arte')
        ->and(DB::table('comvis_os_mudancas')->where('os_id', $os->id)->where('tipo', 'arte_reaberta')->value('motivo'))->toContain('arte2.jpg');
    Storage::assertMissing('media/'.basename(urldecode($veio[1]['url'])));
    $this->api('DELETE', "os/{$os->id}/arquivos/{$depois[0]['id']}")->assertOk()->assertJsonCount(1);
    Storage::assertExists('media/1_1_logo.pdf'); // o orçamento ainda usa o mesmo arquivo

    foreach (['virus.exe', 'arte.svg'] as $ruim) {
        $mandar(['arquivos' => [Illuminate\Http\UploadedFile::fake()->create($ruim, 10)]])->assertStatus(422);
    }
    $mandar(['arquivos' => [Illuminate\Http\UploadedFile::fake()->create('grande.pdf', 50 * 1024 + 1)]])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, '50 MB'));
    $alheia = $this->novaOs('arte', null, [], $this->outra->id);
    $deles = $this->por('media', ['business_id' => $this->outra->id, 'file_name' => '1_1_deles.pdf', 'model_type' => Os::class, 'model_id' => $alheia]);
    $mandar(['arquivos' => [$this->imagem()]], $alheia)->assertNotFound();
    $this->api('DELETE', "os/{$alheia}/arquivos/{$deles}")->assertNotFound();
    $this->api('DELETE', "os/{$os->id}/arquivos/{$deles}")->assertNotFound();
    $mandar(['arquivos' => [$this->imagem()], 'troca' => $deles])->assertNotFound();
    $mandar(['arquivos' => [$this->imagem()]], null, $this->usuarioComPermissoes(['comvis.os.view'], $this->biz))->assertForbidden();
    DB::table('comvis_os')->where('id', $os->id)->update(['status_etapa' => 'concluida']);
    $mandar(['arquivos' => [$this->imagem()]])->assertStatus(422);
});

it('UC-CVFIC-02 sem arquivo só aprova dizendo como; arte com aviso grave só aprova com a pessoa ciente, e fica guardado', function () {
    Storage::fake(config('filesystems.default'));
    $this->ligar('liberar_producao', 'conferir_arquivo');
    $os = ($this->os)();
    $aprovar = fn (array $x = []) => $this->api('POST', "os/{$os->id}/arte-aprovada", $x + ['quem' => 'Cliente T']);
    $motivo = fn () => (string) DB::table('comvis_os_mudancas')->where('os_id', $os->id)->where('tipo', 'arte_aprovada')->orderByDesc('id')->value('motivo');
    $aprovar()->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Anexe a arte'));
    $aprovar(['fora' => 'Viu impressa na loja'])->assertOk();
    expect($motivo())->toBe('Por Cliente T. Aprovada fora do sistema: Viu impressa na loja.');

    $this->api('POST', "os/{$os->id}/arquivos", ['arquivos' => [$this->imagem('arte.jpg')]])->assertCreated();
    $aprovar(['fora' => 'x'])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'proporção') && str_contains($m, 'pontos por polegada') && ! str_contains($m, 'RGB'));
    $aprovar(['ciente' => true])->assertOk();
    expect($motivo())->toContain('Aprovada com aviso: arte.jpg:');
    $this->desligar('conferir_arquivo');
    $this->api('DELETE', "os/{$os->id}/arte-aprovada")->assertOk();
    $aprovar()->assertOk(); // sem a conferência não há aviso a confirmar
});

it('UC-CVFIC-05 pronta com reimpressão pendente ou peça sem registro pergunta antes; seguir fica anotado', function () {
    $this->ligar('dado_variavel', 'painel_producao', 'comecar_avanca');
    $os = ($this->os)();
    ($this->imprimir)($os, 0, ['m2_produzido' => 8]);
    ($this->etapa)($os, 'finalizando')->assertOk();
    $item = (int) $os->itens()->orderBy('id')->value('id');
    $this->por('comvis_dados_variaveis', ['os_item_id' => $item, 'linha' => 2, 'valor' => 'Ana', 'situacao' => 'falhou']);
    ($this->etapa)($os, 'entrega')->assertStatus(422)->assertJsonPath('confirmar', true)->assertJsonPath('message', '1 item de "Fachada" para reimprimir. Sem produção registrada: Adesivo. Seguir assim mesmo?');
    expect($os->refresh()->status_etapa)->toBe('finalizando');
    $this->api('POST', "os/{$os->id}/etapa", ['etapa' => 'entrega', 'mesmo_assim' => true])->assertOk();
    expect(DB::table('comvis_os_mudancas')->where('os_id', $os->id)->where('tipo', 'seguiu_com_aviso')->value('motivo'))->toBe('1 item de "Fachada" para reimprimir. Sem produção registrada: Adesivo.');

    $semRegistro = ($this->os)(); // quem não registra produção não é cobrado por isso
    foreach (['producao', 'finalizando', 'entrega'] as $e) {
        ($this->etapa)($semRegistro, $e)->assertOk();
    }
});

it('UC-CVFIC-10 começar o trabalho leva a OS para Produção na empresa que ligou, com a máquina do cadastro e os m² que faltam', function () {
    $maquina = $this->por('pcp_postos', ['nome' => 'Plotter Látex 1', 'ativo' => 1] + (Illuminate\Support\Facades\Schema::hasColumn('pcp_postos', 'tipo') ? ['tipo' => DB::table('pcp_postos')->value('tipo') ?? 'maquina'] : []));
    $this->ligar('liberar_producao');
    $os = ($this->os)();
    $desligada = ($this->os)();
    $iniciar = fn (Os $os, int $k, string $m) => $this->api('POST', 'apontamentos/iniciar', ['os_id' => $os->id, 'orcamento_item_id' => $os->itens()->orderBy('id')->get()[$k]->orcamento_item_id, 'maquina' => $m]);
    $iniciar($os, 0, 'x')->assertStatus(422); // falta a arte
    expect($os->refresh()->status_etapa)->toBe('arte');
    $this->api('POST', "os/{$os->id}/arte-aprovada", ['quem' => 'Cliente T', 'fora' => 'Viu impressa na loja'])->assertOk();
    $this->ligar('comecar_avanca');
    $id = $iniciar($os, 0, 'plotter latex1')->assertCreated()->assertJsonPath('maquina', 'Plotter Látex 1')->json('id');
    expect($os->refresh()->status_etapa)->toBe('producao');
    $props = fn () => $this->como($this->user, 'GET', "ordens/{$os->id}")->assertOk()->viewData('page')['props'];
    config(['inertia.ssr.enabled' => false]);
    expect((float) $props()['meuApontamento']['m2_falta'])->toBe(8.0)->and(array_column($props()['maquinas'], 'id'))->toContain($maquina);
    $this->api('POST', "apontamentos/{$id}/finalizar", ['m2_produzido' => 5])->assertOk();
    $this->desligar('comecar_avanca');
    $this->desligar('liberar_producao');
    $iniciar($os, 0, 'Router da rua')->assertCreated()->assertJsonPath('maquina', 'Router da rua');
    expect((float) $props()['meuApontamento']['m2_falta'])->toBe(3.0); // Conta à mão: 8 − 5.
    $this->api('POST', 'apontamentos/'.$props()['meuApontamento']['id'].'/finalizar', ['m2_produzido' => 3])->assertOk();
    $iniciar($desligada, 0, 'Router da rua')->assertCreated(); // empresa que não ligou: a etapa só muda no botão
    expect($desligada->refresh()->status_etapa)->toBe('arte');
});

it('UC-CVFIC-14 a ficha diz tudo o que falta e por que a etapa trava; a lista não oferece o que seria recusado', function () {
    config(['inertia.ssr.enabled' => false]);
    $this->ligar('liberar_producao', 'saldo_da_os', 'espera_cliente', 'combinado_cliente');
    app(RecursosDaGrafica::class)->ajustar($this->biz->id, 'liberar_producao', ['sinal_pct' => 50]);
    $o = ($this->orcar)();
    $o->forceFill(['parcelas_dias' => '30,60', 'por_conta_cliente' => "Ponto de energia\n\nLicença da prefeitura"])->save();
    $os = ($this->aprovar)($o);
    $ficha = $this->como($this->user, 'GET', "ordens/{$os->id}")->assertOk()->viewData('page')['props'];
    expect($ficha['mudancas']['parada']['motivo'])->toBe('Falta aprovar a arte e pagar o sinal')->and($ficha['travas']['producao'])->toContain('falta aprovar a arte e falta pagar o sinal')
        ->and($ficha['mudancas']['combinado']['parcelas'])->toBe([30, 60])->and($ficha['mudancas']['por_conta_cliente'])->toBe(['Ponto de energia', 'Licença da prefeitura'])
        ->and($ficha['os']['vai_instalar'])->toBeTrue()->and($ficha['podeAnexar'])->toBeTrue();
    $lista = new ReflectionMethod(Modules\ComunicacaoVisual\Http\Controllers\OrdemController::class, 'lista');
    $linha = fn () => collect($lista->invoke(app(Modules\ComunicacaoVisual\Http\Controllers\OrdemController::class), $this->biz->id, null, true))->firstWhere('id', $os->id);
    expect($linha()['segura'])->toBe('Falta aprovar a arte');
    $this->desligar('liberar_producao');
    $this->desligar('espera_cliente');
    expect($linha()['segura'])->toBeNull();
    expect($this->como($this->usuarioComPermissoes(['comvis.os.view'], $this->biz), 'GET', "ordens/{$os->id}")->viewData('page')['props']['mudancas']['combinado']['parcelas'])->toBe([]);
});
