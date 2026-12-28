<?php
// @covers-us US-COMVIS-032
// @covers-us US-COMVIS-033

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Http\Controllers\OrcamentoController;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoViraOs;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Modules\ComunicacaoVisual\Services\RegrasDePreco;
use Tests\Support\WithSeededTenant;

/**
 * Regras de preço da gráfica pequena: faixa, contrato, dificuldade, urgência, preparo, pedido mínimo, margem mínima,
 * chapa inteira, material do cliente, instalação por componente e modelo de produto.
 * Contrato: `resources/js/Pages/ComunicacaoVisual/Index.casos.md` UC-CVREG-01..12.
 *
 * REGRA MESTRE (valor), dupla prova: a conta à mão está escrita em cada caso, e o segundo caminho é a soma das linhas
 * lida do banco depois de salvar pela rota de verdade. Material: 50,00 o m², custo 30,00.
 * Tenant 98 contra 99 (ADR 0358). Nunca biz=1 nem biz=4.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('comvis_regras_preco')) {
        $this->markTestSkipped('Requer MySQL com a migration das regras de preço.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    $this->user = $this->usuarioComPermissoes(['comvis.orcamento.create', 'comvis.orcamento.view', 'comvis.material.manage'], $this->biz);
    session(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id, 'user.id' => $this->user->id]);
    $this->api = fn (string $m, string $rota, array $d = []) => $this->actingAs($this->user)
        ->withSession(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id, 'user.id' => $this->user->id])->json($m, "/comunicacao-visual/api/{$rota}", $d);
    $this->ligar = fn () => app(RecursosDaGrafica::class)->definir($this->biz->id, 'regras_preco', true, null);
    $this->material = fn (array $x = [], ?int $biz = null) => (int) DB::table('comvis_materiais')->insertGetId($x + ['business_id' => $biz ?? $this->biz->id, 'nome' => 'Lona R '.uniqid(), 'categoria' => 'lona', 'unidade' => 'm2',
        'preco_venda_m2' => 50, 'preco_custo_m2' => 30, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $this->cliente = fn (?int $biz = null) => (int) DB::table('contacts')->insertGetId(['business_id' => $biz ?? $this->biz->id, 'type' => 'customer', 'name' => 'Cliente Regra', 'mobile' => '', 'contact_id' => 'R'.uniqid(),
        'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    $this->regra = fn (string $tipo, string $modo, float $valor, array $x = []) => (int) ($this->api)('POST', 'regras-de-preco', $x + ['tipo' => $tipo, 'nome' => 'Regra '.$tipo, 'modo' => $modo, 'valor' => $valor])->assertCreated()->json('regra.id');
    $this->lona = ($this->material)();
    $this->peca = fn (float $l, float $a, int $q = 1, array $x = []) => $x + ['material_id' => $this->lona, 'descricao' => 'Peça', 'largura_m' => $l, 'altura_m' => $a, 'quantidade' => $q, 'preco_automatico' => true];
    $this->conta = fn (array $itens, array $x = []) => app(OrcamentoCalculator::class)->calcular($x + ['data_emissao' => now()->toDateString(), 'itens' => $itens], $this->biz->id);
    // Salva pela rota e devolve [total do cabeçalho, soma das linhas do banco + serviços], os dois caminhos.
    $this->salvar = function (array $itens, array $x = []) {
        $this->id = (int) ($this->api)('POST', 'orcamentos', $x + ['data_emissao' => now()->toDateString(), 'data_validade' => now()->addDays(10)->toDateString(), 'itens' => $itens])->assertCreated()->json('id');
        $o = DB::table('comvis_orcamentos')->where('id', $this->id)->first();
        $l = (float) DB::table('comvis_orcamento_itens')->where('orcamento_id', $this->id)->selectRaw('SUM(subtotal + valor_acabamentos) s')->value('s');

        return [(float) $o->total, round($l - (float) $o->desconto + (float) $o->extras + (float) $o->custo_instalacao + (float) $o->custo_entrega, 2)];
    };
});

it('UC-CVREG-01 [V0] desligada, nada muda: mesma conta, mesmas chaves, e o cadastro responde 404', function () {
    DB::table('comvis_materiais')->where('id', $this->lona)->update(['chapa_largura_m' => 2, 'chapa_altura_m' => 1, 'preco_aplicacao_m2' => 5]);
    DB::table('comvis_regras_preco')->insert(['business_id' => $this->biz->id, 'tipo' => 'pedido_minimo', 'nome' => 'Mínimo', 'modo' => 'fixo', 'valor' => 999, 'a_partir_de' => 0, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $limpo = ($this->conta)([['material_id' => $this->lona, 'descricao' => 'Peça', 'largura_m' => 1, 'altura_m' => 1, 'quantidade' => 1]]);
    $com = ($this->conta)([($this->peca)(1, 1, 1, ['material_do_cliente' => true, 'regras' => [1]])], ['regra_urgencia_id' => 1, 'instalacao' => ['km' => 10]]);

    expect($com)->toBe($limpo)->and($com['total'])->toBe(50.0)->and($com)->not->toHaveKey('avisos');
    ($this->api)('POST', 'regras-de-preco', ['tipo' => 'preparo', 'nome' => 'x', 'modo' => 'fixo', 'valor' => 1])->assertNotFound();
    ($this->api)('POST', 'modelos', [])->assertNotFound();
});

it('UC-CVREG-02 [V0] a maior faixa de m² alcançada vale, e o preço digitado ganha da faixa', function () {
    ($this->ligar)();
    ($this->regra)('faixa_m2', 'percentual', 10, ['material_id' => $this->lona, 'a_partir_de' => 20]);
    ($this->regra)('faixa_m2', 'preco', 40, ['material_id' => $this->lona, 'a_partir_de' => 50]);

    // 10 × 50 = 500 · 20 × 45 = 900 · 50 × 40 = 2.000
    foreach ([[10, 500.0, 'tabela'], [20, 900.0, 'faixa'], [50, 2000.0, 'faixa']] as [$m2, $total, $origem]) {
        $c = ($this->conta)([($this->peca)($m2, 1)]);
        expect([$c['total'], $c['itens'][0]['preco_origem']])->toBe([$total, $origem]);
    }
    $digitado = ($this->conta)([['material_id' => $this->lona, 'descricao' => 'Peça', 'largura_m' => 20, 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => 60]]);
    expect($digitado['total'])->toBe(1200.0)->and(($this->salvar)([($this->peca)(20, 1)]))->toBe([900.0, 900.0]);
});

it('UC-CVREG-03 [V0] contrato vigente do cliente ganha da faixa; vencido, volta a tabela', function () {
    ($this->ligar)();
    $c = ($this->cliente)();
    ($this->regra)('faixa_m2', 'preco', 45, ['material_id' => $this->lona, 'a_partir_de' => 1]);
    $r = ($this->regra)('contrato', 'preco', 38, ['material_id' => $this->lona, 'contato_id' => $c, 'vale_ate' => now()->addMonth()->toDateString()]);

    expect(($this->salvar)([($this->peca)(10, 1)], ['contato_id' => $c]))->toBe([380.0, 380.0])
        ->and(DB::table('comvis_orcamento_itens')->where('orcamento_id', $this->id)->value('preco_origem'))->toBe('contrato')
        ->and(($this->conta)([($this->peca)(10, 1)])['total'])->toBe(450.0);

    DB::table('comvis_regras_preco')->where('id', $r)->update(['vale_ate' => now()->subDay()->toDateString()]);
    expect(($this->conta)([($this->peca)(10, 1)], ['contato_id' => $c])['total'])->toBe(450.0);
});

it('UC-CVREG-04 [V0] preço por peça na etiqueta: 99 a 2,00 e 100 a 1,20', function () {
    ($this->ligar)();
    ($this->regra)('faixa_unidade', 'unidade', 2, ['material_id' => $this->lona, 'a_partir_de' => 1]);
    ($this->regra)('faixa_unidade', 'unidade', 1.2, ['material_id' => $this->lona, 'a_partir_de' => 100]);

    expect(($this->conta)([($this->peca)(0.1, 0.05, 99)])['total'])->toBe(198.0)
        ->and(($this->salvar)([($this->peca)(0.1, 0.05, 100)]))->toBe([120.0, 120.0]);
});

it('UC-CVREG-05 [V0] preparo, dificuldade, impressão e urgência somam na peça, e o pedido mínimo completa', function () {
    ($this->ligar)();
    ($this->regra)('preparo', 'fixo', 30);
    $dif = ($this->regra)('dificuldade', 'percentual', 20);
    $imp = ($this->regra)('impressao', 'm2', 5);
    $urg = ($this->regra)('urgencia', 'percentual', 25);
    $peca = ($this->peca)(2, 1, 1, ['regras' => [$dif, $imp]]);

    // 2 × 50 = 100 · preparo 30 · dificuldade 20% de 100 = 20 · impressão 2 × 5 = 10 → 160 · urgência 25% = 40 → 200
    $c = ($this->conta)([$peca], ['regra_urgencia_id' => $urg]);
    expect(array_column($c['itens'][0]['acabamentos'], 'valor', 'tipo'))->toBe(['regra_preparo' => 30.0, 'regra_dificuldade' => 20.0, 'regra_impressao' => 10.0, 'regra_urgencia' => 40.0])
        ->and($c['total'])->toBe(200.0);

    ($this->regra)('pedido_minimo', 'fixo', 250);
    expect(($this->salvar)([$peca], ['regra_urgencia_id' => $urg, 'custo_entrega' => 15]))->toBe([265.0, 265.0]); // 200 + 50 de complemento + entrega

    // Reabrir devolve as escolhas, e salvar de novo não soma a mesma regra duas vezes.
    $aberto = OrcamentoController::paraTela($this->biz->id, $this->id);
    expect($aberto['itens'][0]['regras'])->toBe([$dif, $imp])->and((int) $aberto['regra_urgencia_id'])->toBe($urg)->and($aberto['itens'][0]['preco_automatico'])->toBeTrue();
    ($this->api)('PUT', "orcamentos/{$this->id}", ['data_emissao' => now()->toDateString(), 'custo_entrega' => 15, 'regra_urgencia_id' => $urg, 'itens' => $aberto['itens']])->assertOk();
    expect((float) DB::table('comvis_orcamentos')->where('id', $this->id)->value('total'))->toBe(265.0);

    // A OS recebe o mesmo valor aceito.
    [$os] = app(OrcamentoViraOs::class)->aprovar($this->biz->id, $this->id);
    expect((float) $os->refresh()->valor_total)->toBe(265.0);
    ($this->conta)([($this->peca)(1, 1, 1, ['regras' => [$urg]])]);
})->throws(InvalidArgumentException::class, 'não está mais disponível');

it('UC-CVREG-06 abaixo da margem mínima só salva quem cuida do custo, e a recusa não mostra o custo', function () {
    ($this->ligar)();
    ($this->regra)('margem_minima', 'percentual', 45); // 50 de venda e 30 de custo = 40%
    expect(($this->salvar)([($this->peca)(1, 1)]))->toBe([50.0, 50.0]);

    $this->user = $this->usuarioComPermissoes(['comvis.orcamento.create'], $this->biz);
    $d = ['data_emissao' => now()->toDateString(), 'itens' => [($this->peca)(1, 1)]];
    $antes = DB::table('comvis_orcamentos')->where('business_id', $this->biz->id)->count();
    $r = ($this->api)('POST', 'orcamentos', $d)->assertStatus(422);
    expect($r->json('message'))->not->toContain('30')->not->toContain('45')->not->toContain('40')
        ->and(DB::table('comvis_orcamentos')->where('business_id', $this->biz->id)->count())->toBe($antes);
    unset($d['itens'][0]['preco_automatico']);
    $d['itens'][0]['preco_unitario_m2'] = 60; // 50% de margem
    ($this->api)('POST', 'orcamentos', $d)->assertCreated();
});

it('UC-CVREG-07 [V0] cliente traz o material: cobra só a aplicação e o custo do material é zero', function () {
    ($this->ligar)();
    expect(fn () => ($this->conta)([($this->peca)(2, 1, 1, ['material_do_cliente' => true])]))->toThrow(InvalidArgumentException::class, 'preço de aplicação');
    DB::table('comvis_materiais')->where('id', $this->lona)->update(['preco_aplicacao_m2' => 18, 'minimo_m2' => 5]);

    expect(($this->salvar)([($this->peca)(2, 1, 1, ['material_do_cliente' => true])]))->toBe([36.0, 36.0])
        ->and((float) DB::table('comvis_orcamento_itens')->where('orcamento_id', $this->id)->value('custo_previsto'))->toBe(0.0);
});

it('UC-CVREG-08 [V0] material em chapa cobra as chapas inteiras e diz a sobra', function (float $l, float $a, int $q, int $chapas) {
    expect(RegrasDePreco::chapas($l, $a, $q, 2.44, 1.22))->toBe($chapas);
})->with([[1, 1, 3, 2], [1.22, 2.44, 1, 1], [0.61, 1.22, 5, 2], [3, 1, 1, 2], [3, 2, 1, 3]]);

it('UC-CVREG-08b [V0] três placas de 1 × 1 em chapa de 2,44 × 1,22 gastam 2 chapas', function () {
    ($this->ligar)();
    DB::table('comvis_materiais')->where('id', $this->lona)->update(['chapa_largura_m' => 2.44, 'chapa_altura_m' => 1.22]);
    // 2 × 2,44 × 1,22 = 5,954 m² × 50 = 297,70; sobra 5,954 − 3 = 2,954; custo 5,954 × 30 = 178,62
    $c = ($this->conta)([($this->peca)(1, 1, 3)])['itens'][0];
    expect([$c['chapas'], $c['sobra_m2'], $c['subtotal']])->toBe([2, 2.954, 297.7])
        ->and(($this->salvar)([($this->peca)(1, 1, 3)]))->toBe([297.7, 297.7])
        ->and((float) DB::table('comvis_orcamento_itens')->where('orcamento_id', $this->id)->value('custo_previsto'))->toBe(178.62);
});

it('UC-CVREG-09 [V0] instalação por componente: km, equipe, altura e andaime', function () {
    ($this->ligar)();
    ($this->regra)('instalacao_km', 'unidade', 2);
    ($this->regra)('instalacao_hora', 'unidade', 35);
    ($this->regra)('instalacao_altura', 'percentual', 20, ['a_partir_de' => 4]);
    $and = ($this->regra)('instalacao_equipamento', 'fixo', 150);
    // 40 km × 2 = 80 · 2 × 3 h × 35 = 210 · 20% de 210 = 42 · andaime 150 = 482
    $x = ['instalacao' => ['km' => 40, 'pessoas' => 2, 'horas' => 3, 'altura_m' => 5, 'equipamentos' => [$and]]];
    expect(($this->salvar)([($this->peca)(1, 1)], $x))->toBe([532.0, 532.0])
        ->and((float) DB::table('comvis_orcamentos')->where('id', $this->id)->value('custo_instalacao'))->toBe(482.0)
        ->and(OrcamentoController::paraTela($this->biz->id, $this->id)['instalacao']['km'])->toEqual(40);
});

it('UC-CVREG-15 [V0] serviço próprio (retirar o adesivo velho, descartar) entra por m² ou valor fixo e vai para a OS', function () {
    $ac = fn (string $n, string $t, float $p) => (int) DB::table('cv_acabamentos')->insertGetId(['business_id' => $this->biz->id, 'nome' => $n, 'tipo' => $t, 'preco' => $p, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    // 6 m² × 50 = 300 · retirada 6 × 12 = 72 · descarte fixo 40 = 412. Não depende da função "regras_preco".
    $peca = ($this->peca)(3, 2, 1, ['acabamentos' => [['acabamento_id' => $ac('Retirar adesivo velho '.uniqid(), 'm2', 12)], ['acabamento_id' => $ac('Descarte '.uniqid(), 'fixo', 40)]]]);
    expect(($this->salvar)([$peca]))->toBe([412.0, 412.0]);
    [$os] = app(OrcamentoViraOs::class)->aprovar($this->biz->id, $this->id);
    expect((float) $os->refresh()->valor_total)->toBe(412.0);
});

it('UC-CVREG-10 medida que parece centímetro avisa, e não trava', function () {
    ($this->ligar)();
    expect(($this->conta)([($this->peca)(120, 80)])['avisos'])->toHaveCount(1)
        ->and(($this->conta)([($this->peca)(12, 1)])['avisos'])->toBe([]);
});

it('UC-CVREG-11 [V0] modelo de fachada vira lona, estrutura e elétrica com a medida do trabalho', function () {
    ($this->ligar)();
    $ferro = ($this->material)(['preco_venda_m2' => 22]);
    $luz = ($this->material)(['preco_venda_m2' => 180]);
    $m = (int) ($this->api)('POST', 'modelos', ['nome' => 'Fachada', 'pecas' => [
        ['descricao' => 'Lona', 'material_id' => $this->lona, 'forma' => 'area'],
        ['descricao' => 'Metalon', 'material_id' => $ferro, 'forma' => 'perimetro', 'medida_m' => 1],
        ['descricao' => 'Elétrica', 'material_id' => $luz, 'forma' => 'fixa', 'medida_m' => 1]]])->assertCreated()->json('id');
    $itens = ($this->api)('POST', "modelos/{$m}/montar", ['largura' => 4, 'altura' => 1])->assertOk()->json('itens');

    // 4 × 1 × 50 = 200 · perímetro 10 m × 22 = 220 · elétrica 180 = 600
    expect(($this->salvar)($itens))->toBe([600.0, 600.0]);
    ($this->api)('POST', 'modelos', ['nome' => 'Fachada', 'pecas' => [['descricao' => 'x', 'material_id' => $this->lona, 'forma' => 'area']]])->assertStatus(422);
});

it('UC-CVREG-12 [V0] regra, material, cliente e modelo de outra empresa não entram', function () {
    ($this->ligar)();
    app(RecursosDaGrafica::class)->definir($this->outra->id, 'regras_preco', true, null);
    $mat = ($this->material)([], $this->outra->id);
    $r = (int) DB::table('comvis_regras_preco')->insertGetId(['business_id' => $this->outra->id, 'tipo' => 'preparo', 'nome' => 'Alheia', 'modo' => 'fixo', 'valor' => 70, 'a_partir_de' => 0, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $mod = (int) DB::table('comvis_modelos')->insertGetId(['business_id' => $this->outra->id, 'nome' => 'Alheio', 'pecas_json' => '[]', 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $base = ['tipo' => 'faixa_m2', 'nome' => 'x', 'modo' => 'preco', 'valor' => 1];

    ($this->api)('PUT', "regras-de-preco/{$r}", $base + ['material_id' => $this->lona])->assertNotFound();
    ($this->api)('POST', 'regras-de-preco', $base + ['material_id' => $mat])->assertStatus(422)->assertJsonValidationErrors('material_id');
    ($this->api)('POST', 'regras-de-preco', ['tipo' => 'contrato', 'material_id' => $this->lona, 'contato_id' => ($this->cliente)($this->outra->id)] + $base)->assertStatus(422)->assertJsonValidationErrors('contato_id');
    ($this->api)('POST', "modelos/{$mod}/montar", ['largura' => 1, 'altura' => 1])->assertNotFound();
    ($this->api)('POST', 'modelos', ['nome' => 'M', 'pecas' => [['descricao' => 'x', 'material_id' => $mat, 'forma' => 'area']]])->assertStatus(422);
    expect(($this->conta)([($this->peca)(1, 1)])['total'])->toBe(50.0);

    // Só quem cuida do cadastro mexe na regra.
    $this->user = $this->usuarioComPermissoes(['comvis.orcamento.create'], $this->biz);
    ($this->api)('POST', 'regras-de-preco', $base + ['material_id' => $this->lona])->assertForbidden();
});

it('UC-CVREG-13 regra que não fecha é recusada com a mensagem', function (array $d, string $campo) {
    ($this->ligar)();
    ($this->api)('POST', 'regras-de-preco', $d + ['nome' => 'x', 'valor' => 5])->assertStatus(422)->assertJsonValidationErrors($campo);
})->with([
    [['tipo' => 'urgencia', 'modo' => 'fixo'], 'modo'], [['tipo' => 'faixa_m2', 'modo' => 'preco'], 'material_id'],
    [['tipo' => 'preparo', 'modo' => 'fixo', 'vale_de' => '2026-10-10', 'vale_ate' => '2026-10-01'], 'vale_ate'], [['tipo' => 'inventado', 'modo' => 'fixo'], 'tipo'],
]);

it('UC-CVREG-21 garantia é em meses e prazo de atendimento em horas: só número inteiro, e volta como foi digitado', function () {
    ($this->ligar)();
    foreach ([['garantia_parte', 'meses inteiros'], ['prazo_chamado', 'horas inteiras']] as [$tipo, $aviso]) {
        foreach ([0, 1.5] as $valor) {
            expect(($this->api)('POST', 'regras-de-preco', ['tipo' => $tipo, 'nome' => 'x', 'modo' => 'fixo', 'valor' => $valor])->assertStatus(422)->json('errors.valor.0'))->toContain($aviso);
        }
        expect((float) ($this->api)('POST', 'regras-de-preco', ['tipo' => $tipo, 'nome' => 'x', 'modo' => 'fixo', 'valor' => 12])->assertSuccessful()->json('regra.valor'))->toBe(12.0);
    }
});

it('UC-CVREG-16 [V0] o reaberto traz o total gravado, e quem produz não vê a linha que é só preço', function () {
    ($this->ligar)();
    ($this->regra)('pedido_minimo', 'fixo', 400);
    $r = ($this->regra)('impressao', 'm2', 20);
    // À mão: 1 m² a 50,00 = 50,00; + 1 m² × 20,00 da impressão = 70,00; mínimo 400,00 completa com 330,00.
    expect(($this->salvar)([($this->peca)(1, 1, 1, ['regras' => [$r]])]))->toBe([400.0, 400.0]);
    $tela = \Modules\ComunicacaoVisual\Http\Controllers\OrcamentoController::paraTela($this->biz->id, $this->id);
    expect([$tela['subtotal'], $tela['total_acabamentos'], $tela['total'], $tela['itens'][0]['subtotal']])->toBe([50.0, 350.0, 400.0, 50.0]);

    $json = DB::table('comvis_orcamento_itens')->where('orcamento_id', $this->id)->value('acabamentos_json');
    expect(\Modules\ComunicacaoVisual\Services\FichaDaOs::nomesDosAcabamentos($json))->toBe(['Regra impressao']);
});
