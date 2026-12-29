<?php
// @covers-us US-COMVIS-087
// @covers-us US-COMVIS-066
// @covers-us US-COMVIS-067

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Services\EstruturaEmBarras;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Services\OrcamentoParaCliente;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Modules\ComunicacaoVisual\Services\VersoesDoOrcamento;
use Tests\Support\WithSeededTenant;

/**
 * Orçamento da fachada: letra caixa, estrutura em barras, luminoso, veículo, instalação fora de hora e de cidade, o que
 * fica por conta do cliente e opções na mesma proposta.
 * Contrato: `resources/js/Pages/ComunicacaoVisual/Index.casos.md` UC-CVFAC-01..09.
 * Valor sempre por dois caminhos: conta à mão × soma do banco. Tenant 98 contra 99 (ADR 0358). Nunca biz=1 nem biz=4.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('comvis_orcamentos', 'opcao_grupo')) {
        $this->markTestSkipped('Requer MySQL com as migrations do orçamento da fachada.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    Carbon::setTestNow('2026-10-20 08:00:00');
    $this->user = $this->usuarioComPermissoes(['comvis.orcamento.create', 'comvis.orcamento.view', 'comvis.material.manage'], $this->biz);
    $this->ligar = fn (string ...$r) => array_map(fn ($x) => app(RecursosDaGrafica::class)->definir($this->biz->id, $x, true, null), $r);
    $this->ligar->__invoke('regras_preco');
    $this->api = fn (string $m, string $rota, array $d = []) => $this->actingAs($this->user)
        ->withSession(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id, 'user.id' => $this->user->id])->json($m, "/comunicacao-visual/api/{$rota}", $d);
    $this->regra = fn (string $tipo, string $nome, float $valor, array $x = []) => (int) ($this->api)('POST', 'regras-de-preco', $x + ['tipo' => $tipo, 'nome' => $nome, 'modo' => 'unidade', 'valor' => $valor])->assertCreated()->json('regra.id');
    $this->mat = (int) DB::table('comvis_materiais')->insertGetId(['business_id' => $this->biz->id, 'nome' => 'ACM F '.uniqid(), 'categoria' => 'acm', 'unidade' => 'm2', 'preco_venda_m2' => 200, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $this->orcar = fn (array $itens, array $x = []) => ($this->api)('POST', 'orcamentos', $x + ['data_emissao' => '2026-10-20', 'itens' => array_map(fn ($i) => $i + ['descricao' => 'Peça', 'largura_m' => 1, 'altura_m' => 1, 'quantidade' => 1], $itens)]);
    // Segundo caminho do valor: soma o que ficou gravado nas peças e no cabeçalho.
    $this->somaDoBanco = function (int $id) {
        $o = DB::table('comvis_orcamentos')->where('id', $id)->first();
        $i = DB::table('comvis_orcamento_itens')->where('orcamento_id', $id)->get();

        return round($i->sum(fn ($x) => (float) $x->subtotal + array_sum(array_column(json_decode((string) $x->acabamentos_json, true) ?: [], 'valor'))) - (float) $o->desconto + (float) $o->extras + (float) $o->custo_instalacao + (float) $o->custo_entrega, 2);
    };
    $this->idDe = fn ($r) => (int) ($r->assertCreated()->json('orcamento.id') ?? $r->json('id'));
    $this->total = fn (int $id) => (float) DB::table('comvis_orcamentos')->where('id', $id)->value('total');
});

afterEach(fn () => Carbon::setTestNow());

it('UC-CVFAC-01 [V0] letra caixa cobra por letra, pela altura, e a proposta não mostra m²', function () {
    $p = ($this->regra)('letra', 'Letra ACM', 60, ['a_partir_de' => 10]);
    ($this->regra)('letra', 'Letra ACM', 95, ['a_partir_de' => 40]);
    ($this->regra)('letra', 'Letra inox', 300, ['a_partir_de' => 10]);
    // 8 letras de 45 cm: faixa de 40 cm da mesma família, 8 × 95 = 760.
    $id = ($this->idDe)(($this->orcar)([['descricao' => 'PADARIA', 'altura_m' => 0.45, 'largura_m' => 0.3, 'quantidade' => 8, 'regra_peca_id' => $p]]));
    expect([($this->total)($id), ($this->somaDoBanco)($id)])->toBe([760.0, 760.0])
        ->and((int) DB::table('comvis_orcamento_itens')->where('orcamento_id', $id)->value('regra_peca_id'))->toBe($p);
    $doc = OrcamentoParaCliente::montar($this->biz->id, $id);
    expect($doc['itens'][0]['por_peca'])->toBeTrue()->and(view(OrcamentoParaCliente::VIEW, $doc + ['gerado_em' => 'x'])->render())->toContain('por peça')->not->toContain('0,3 ×');
    ($this->orcar)([['altura_m' => 0.05, 'regra_peca_id' => $p]])->assertStatus(422);
});

it('UC-CVFAC-17 [V0] o custo de cada letra entra na margem, na peça gravada e no lucro da OS; sem custo, a margem continua escondida', function () {
    $p = ($this->regra)('letra', 'Letra ACM', 60, ['a_partir_de' => 10, 'fator' => 20]);
    ($this->regra)('letra', 'Letra ACM', 95, ['a_partir_de' => 40, 'fator' => 38.5]);
    $sem = ($this->regra)('letra', 'Letra inox', 300, ['a_partir_de' => 10]);
    DB::table('comvis_materiais')->where('id', $this->mat)->update(['preco_custo_m2' => 50]);
    $itens = [['descricao' => 'PADARIA', 'altura_m' => 0.45, 'largura_m' => 0.3, 'quantidade' => 8, 'regra_peca_id' => $p], ['descricao' => 'Painel', 'largura_m' => 2, 'material_id' => $this->mat, 'preco_automatico' => true]];
    $conta = fn (array $i, $quem = null) => $this->actingAs($quem ?? $this->user)->withSession(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id])
        ->postJson('/comunicacao-visual/api/calcular', ['data_emissao' => '2026-10-20', 'itens' => array_map(fn ($x) => $x + ['descricao' => 'Peça', 'largura_m' => 1, 'altura_m' => 1, 'quantidade' => 1], $i)])->assertOk();
    // Conta à mão: letras 8 × 95 = 760, custam 8 × 38,50 = 308; painel 2 m² × 200 = 400, custa 2 × 50 = 100. 1160 − 408 = 752.
    $r = $conta($itens)->assertJsonPath('total', 1160)->assertJsonPath('margem.custo', 408)->assertJsonPath('margem.margem', 752);
    expect($r->json('itens.0'))->not->toHaveKey('custo_da_peca');
    $conta([['altura_m' => 0.45, 'regra_peca_id' => $sem]])->assertJsonPath('margem.margem', null);

    // Quem não cuida do custo não o recebe, nem na conta nem nas regras.
    $vendedor = $this->usuarioComPermissoes(['comvis.orcamento.create', 'comvis.orcamento.view'], $this->biz);
    expect(json_encode($conta($itens, $vendedor)->json()))->not->toContain('308')->not->toContain('custo_da_peca')
        ->and(collect(\Modules\ComunicacaoVisual\Http\Controllers\RegraDePrecoController::paraTela($this->biz->id, true)['regras'])->where('tipo', 'letra')->pluck('fator')->filter()->all())->toBe([]);

    $id = ($this->idDe)(($this->orcar)($itens));
    expect(DB::table('comvis_orcamento_itens')->where('orcamento_id', $id)->orderBy('ordem')->pluck('custo_previsto')->map(fn ($c) => (float) $c)->all())->toBe([308.0, 100.0]);
    // Na OS: impressos os 2 m² do painel, o material custou 308 + 100.
    $os = (int) app(\Modules\ComunicacaoVisual\Services\OrcamentoViraOs::class)->aprovar($this->biz->id, $id)[0]->id;
    DB::table('comvis_apontamentos')->insert(['business_id' => $this->biz->id, 'os_id' => $os, 'operador_id' => $this->user->id, 'iniciado_em' => now()->subHour(), 'finalizado_em' => now(), 'm2_produzido' => 2, 'created_at' => now(), 'updated_at' => now()]);
    $pc = app(\Modules\ComunicacaoVisual\Services\PosCalculoDaOs::class)->daOs($this->biz->id, $os);
    expect([$pc['orcado']['material'], $pc['real']['material']])->toBe(['408.00', '408.00']);
});

it('UC-CVFAC-02 [V0] fachada: painel por m² e estrutura por metro no mesmo orçamento', function () {
    $e = ($this->regra)('estrutura', 'Metalon 20 × 20', 18, ['modo' => 'metro', 'fator' => 1]);
    // 4 × 1 m a 200 = 800. Quadro: 2×4 + 2×1 + 3 travessas de 1 = 13 m × 18 = 234. Total 1034.
    $id = ($this->idDe)(($this->orcar)([['largura_m' => 4, 'material_id' => $this->mat, 'preco_automatico' => true, 'regras' => [$e]]]));
    expect([($this->total)($id), ($this->somaDoBanco)($id)])->toBe([1034.0, 1034.0]);
});

it('UC-CVFAC-03 [V0] estrutura em barras inteiras, com a sobra dita', function () {
    // Cortes de 4 × 1 m com 3 travessas: 4, 4, 1, 1, 1, 1, 1. Em barras de 6 m: (4+1+1) e (4+1+1) e (1) = 3 barras, sobra 5 m.
    ['cortes' => $c, 'metros' => $m] = EstruturaEmBarras::cortes(4, 1, 1, 1);
    expect($m)->toBe(13.0)->and(EstruturaEmBarras::encaixar($c, 6))->toBe(['barras' => 3, 'sobra_m' => 5.0])
        ->and(EstruturaEmBarras::encaixar([7500, 7500], 6))->toBe(['barras' => 3, 'sobra_m' => 3.0]) // 2 inteiras + 1,5 + 1,5
        ->and(EstruturaEmBarras::encaixar([6000], 6))->toBe(['barras' => 1, 'sobra_m' => 0.0]);
    ($this->api)('POST', 'regras-de-preco', ['tipo' => 'estrutura', 'nome' => 'x', 'modo' => 'barra', 'valor' => 1])->assertStatus(422);
    $e = ($this->regra)('estrutura', 'Metalon', 90, ['modo' => 'barra', 'a_partir_de' => 6, 'fator' => 1]);
    $id = ($this->idDe)(($this->orcar)([['largura_m' => 4, 'material_id' => $this->mat, 'preco_automatico' => true, 'regras' => [$e]]]));
    expect([($this->total)($id), ($this->somaDoBanco)($id)])->toBe([1070.0, 1070.0]) // 800 + 3 × 90
        ->and(json_decode((string) DB::table('comvis_orcamento_itens')->where('orcamento_id', $id)->value('acabamentos_json'), true)[0]['nome'])->toBe('Metalon: 3 barras de 6 m, sobra 5 m');
    // UC-CVFAC-16: a gráfica vê barras e sobra; o cliente vê o nome e o valor.
    $porMetro = ($this->regra)('estrutura', 'Tubo: 20 × 20', 18, ['modo' => 'metro', 'fator' => 1]);
    $b = ($this->idDe)(($this->orcar)([['largura_m' => 4, 'material_id' => $this->mat, 'preco_automatico' => true, 'regras' => [$e, $porMetro]]]));
    expect(OrcamentoParaCliente::montar($this->biz->id, $b)['itens'][0]['acabamentos'])->toEqual([['nome' => 'Metalon', 'valor' => 270], ['nome' => 'Tubo: 20 × 20', 'valor' => 234]]);
});

it('UC-CVFAC-04 [V0] luminoso calcula os módulos pela área e a fonte mais barata que aguenta com folga', function () {
    $led = ($this->regra)('led', 'LED branco', 2.5, ['a_partir_de' => 40, 'fator' => 1.2]);
    ($this->orcar)([['material_id' => $this->mat, 'preco_automatico' => true, 'regras' => [$led]]])->assertStatus(422); // sem fonte cadastrada
    ($this->regra)('fonte', 'Fonte', 80, ['a_partir_de' => 60]);
    ($this->regra)('fonte', 'Fonte', 150, ['a_partir_de' => 200]);
    // 2 m² × 40 = 80 módulos = 200,00. 80 × 1,2 W × 1,2 = 115,2 W: duas de 60 (160) ou uma de 200 (150) → 150. Material 400.
    $id = ($this->idDe)(($this->orcar)([['largura_m' => 2, 'material_id' => $this->mat, 'preco_automatico' => true, 'regras' => [$led]]]));
    expect([($this->total)($id), ($this->somaDoBanco)($id)])->toBe([750.0, 750.0])
        ->and(array_column(json_decode((string) DB::table('comvis_orcamento_itens')->where('orcamento_id', $id)->value('acabamentos_json'), true), 'nome'))->toBe(['LED branco: 80 módulos', 'Fonte: 1 de 200 W']);
    ($this->api)('POST', 'regras-de-preco', ['tipo' => 'led', 'nome' => 'x', 'modo' => 'unidade', 'valor' => 1, 'a_partir_de' => 40])->assertStatus(422); // sem watts
});

it('UC-CVFAC-05 [V0] envelopamento cobra pelo tipo do veículo e pela parte', function () {
    $capo = ($this->regra)('veiculo', 'Hatch · capô', 280);
    $lateral = ($this->regra)('veiculo', 'Hatch · lateral', 350);
    $id = ($this->idDe)(($this->orcar)([['descricao' => 'Capô', 'regra_peca_id' => $capo], ['descricao' => 'Laterais', 'quantidade' => 2, 'regra_peca_id' => $lateral]]));
    expect([($this->total)($id), ($this->somaDoBanco)($id)])->toBe([980.0, 980.0]); // 280 + 2 × 350
});

it('UC-CVFAC-06 [V0] instalação: munck por dia, noite, outra cidade com diária e hospedagem', function () {
    ($this->regra)('instalacao_km', 'Km', 2);
    ($this->regra)('instalacao_hora', 'Hora', 40);
    $munck = ($this->regra)('instalacao_equipamento', 'Munck', 600, ['modo' => 'fixo']);
    $noite = ($this->regra)('instalacao_horario', 'Noite', 50, ['modo' => 'percentual']);
    $peca = [['material_id' => $this->mat, 'preco_automatico' => true]]; // 200
    ($this->orcar)($peca, ['instalacao' => ['pessoas' => 2, 'diarias' => 2]])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'diária de viagem'));
    ($this->orcar)($peca, ['instalacao' => ['horarios' => [$noite]]])->assertStatus(422);
    ($this->regra)('instalacao_diaria', 'Diária', 90);
    ($this->regra)('instalacao_hospedagem', 'Hotel', 130);
    // 300 km × 2 = 600; 2 × 8 h × 40 = 640; munck 600 × 2 dias = 1200; noite 50% de 640 = 320; 2 × 2 × 90 = 360; 2 × 1 × 130 = 260. Soma 3380.
    $id = ($this->idDe)(($this->orcar)($peca, ['instalacao' => ['km' => 300, 'pessoas' => 2, 'horas' => 8, 'equipamentos' => [$munck], 'dias_equipamento' => 2, 'horarios' => [$noite], 'diarias' => 2, 'noites' => 1]]));
    $o = DB::table('comvis_orcamentos')->where('id', $id)->first();
    $json = json_decode((string) $o->instalacao_json, true);
    expect([(float) $o->custo_instalacao, ($this->total)($id), ($this->somaDoBanco)($id), array_sum(array_column($json['linhas'], 'valor'))])->toEqual([3380.0, 3580.0, 3580.0, 3380.0]);
    // Repetir leva as mesmas escolhas.
    $novo = app(VersoesDoOrcamento::class)->repetir($this->biz->id, $id)['orcamento'];
    expect((float) $novo->total)->toBe(3580.0);
});

it('UC-CVFAC-07 a proposta diz o que fica por conta do cliente, na página e no PDF', function () {
    $id = ($this->idDe)(($this->orcar)([['material_id' => $this->mat, 'preco_automatico' => true]], ['por_conta_cliente' => "Ponto de energia\nLicença <b>"]));
    $doc = OrcamentoParaCliente::montar($this->biz->id, $id);
    expect($doc['por_conta_cliente'])->toBe("Ponto de energia\nLicença <b>")
        ->and(view(OrcamentoParaCliente::VIEW, $doc + ['gerado_em' => 'x'])->render())->toContain('Fica por conta do cliente')->toContain('Licença &lt;b&gt;')
        ->and(view(OrcamentoParaCliente::VIEW, ['por_conta_cliente' => null] + $doc + ['gerado_em' => 'x'])->render())->not->toContain('por conta do cliente');
});

it('UC-CVFAC-08 três opções no mesmo link: o cliente troca, aceita uma e as outras se encerram', function () {
    $id = ($this->idDe)(($this->orcar)([['descricao' => 'Lona', 'material_id' => $this->mat, 'preco_automatico' => true]]));
    ($this->api)('POST', "orcamentos/{$id}/opcoes", ['nome' => 'ACM'])->assertNotFound();
    ($this->ligar)('proposta_com_opcoes');
    ($this->api)('POST', "orcamentos/{$id}/opcoes", [])->assertStatus(422);
    $b = ($this->api)('POST', "orcamentos/{$id}/opcoes", ['nome' => 'Com luz'])->assertCreated()->json('id');
    $c = ($this->api)('POST', "orcamentos/{$b}/opcoes", ['nome' => 'Completa'])->assertCreated()->json('id');
    ($this->api)('POST', "orcamentos/{$id}/opcoes", ['nome' => 'Quarta'])->assertStatus(422);
    DB::table('comvis_orcamentos')->where('id', $b)->update(['total' => 500]);
    $token = basename((string) ($this->api)('POST', "orcamentos/{$id}/link")->assertSuccessful()->json('url'));
    auth()->logout();
    $this->flushSession();
    $props = fn () => $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => \Inertia\Inertia::getVersion()])->get("/orcamento-cv/{$token}")->assertOk()->json('props.orcamento');
    expect($props()['opcao_id'])->toBe($id)->and(array_column($props()['opcoes'], 'total', 'nome'))->toEqual(['Opção 1' => 200.0, 'Com luz' => 500.0, 'Completa' => 200.0]);
    $alheio = app(OrcamentoGravador::class)->gravar($this->outra->id, app(OrcamentoCalculator::class)->calcular(['data_emissao' => '2026-10-20', 'itens' => [['descricao' => 'x', 'largura_m' => 1, 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => 1]]], $this->outra->id), 'enviado');
    $this->flushHeaders()->post("/orcamento-cv/{$token}/opcao", ['opcao' => $alheio->id])->assertSessionHasErrors('decisao');
    $this->post("/orcamento-cv/{$token}/opcao", ['opcao' => $c])->assertRedirect("/orcamento-cv/{$token}");
    expect($props()['opcao_id'])->toBe($c);
    $this->flushHeaders()->post("/orcamento-cv/{$token}/aceitar", ['versao' => $props()['versao']])->assertRedirect()->assertSessionHasNoErrors();
    $st = DB::table('comvis_orcamentos')->whereIn('id', [$id, $b, $c])->pluck('status', 'id')->all();
    expect($st)->toEqual([$id => 'recusado', $b => 'recusado', $c => 'aprovado'])
        ->and(DB::table('comvis_orcamentos')->where('id', $b)->value('motivo_perda'))->toBe('outra_opcao')
        ->and((int) DB::table('comvis_os')->where('orcamento_id', $c)->count())->toBe(1)->and($props()['opcoes'])->toBe([]);
});

it('UC-CVACEP-15 [V0] duas abas do mesmo link: quem está vendo uma opção não aceita a outra, nem quando custam o mesmo', function () {
    ($this->ligar)('proposta_com_opcoes');
    $a = ($this->idDe)(($this->orcar)([['descricao' => 'Lona', 'material_id' => $this->mat, 'preco_automatico' => true]]));
    $b = ($this->api)('POST', "orcamentos/{$a}/opcoes", ['nome' => 'Mesmo preço, outra peça'])->assertCreated()->json('id');
    DB::table('comvis_orcamento_itens')->where('orcamento_id', $b)->update(['descricao' => 'Adesivo']);
    expect(($this->total)($a))->toBe(($this->total)($b));
    $token = basename((string) ($this->api)('POST', "orcamentos/{$a}/link")->assertSuccessful()->json('url'));
    auth()->logout();
    $this->flushSession();
    $versao = fn () => $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => \Inertia\Inertia::getVersion()])->get("/orcamento-cv/{$token}")->assertOk()->json('props.orcamento.versao');
    $decisoes = fn () => [DB::table('comvis_os')->whereIn('orcamento_id', [$a, $b])->count(), DB::table('comvis_orcamento_aceites')->whereIn('orcamento_id', [$a, $b])->whereNotNull('decisao')->count()];

    $abaUm = $versao();
    $this->flushHeaders()->post("/orcamento-cv/{$token}/opcao", ['opcao' => $b])->assertSessionHasNoErrors(); // a outra aba
    $abaDois = $versao();
    expect($abaUm)->not->toBe($abaDois);

    $this->flushHeaders()->post("/orcamento-cv/{$token}/aceitar", ['versao' => $abaUm])->assertSessionHasErrors('decisao');
    $this->post("/orcamento-cv/{$token}/aceitar")->assertSessionHasErrors('decisao'); // página aberta antes desta mudança
    $this->post("/orcamento-cv/{$token}/ajuste", ['comentario' => 'Trocar a cor', 'versao' => $abaUm])->assertSessionHasErrors('decisao');
    expect($decisoes())->toBe([0, 0]);

    $this->post("/orcamento-cv/{$token}/aceitar", ['versao' => $abaDois])->assertSessionHasNoErrors();
    $this->post("/orcamento-cv/{$token}/aceitar", ['versao' => $abaDois])->assertSessionHasErrors('decisao'); // clique duplo
    expect($decisoes())->toBe([1, 1])->and((int) DB::table('comvis_os')->whereIn('orcamento_id', [$a, $b])->value('orcamento_id'))->toBe($b);
});

it('UC-CVFAC-09 com as regras desligadas nada disso muda a conta', function () {
    $e = ($this->regra)('estrutura', 'Metalon', 18, ['modo' => 'metro']);
    app(RecursosDaGrafica::class)->definir($this->biz->id, 'regras_preco', false, null);
    $id = ($this->idDe)(($this->orcar)([['material_id' => $this->mat, 'regras' => [$e], 'regra_peca_id' => 999999]], ['instalacao' => ['diarias' => 5, 'pessoas' => 2]]));
    expect(($this->total)($id))->toBe(200.0);
});

it('UC-CVFIC-18 o que ficou por conta do cliente vira linha em "Antes de instalar", só na empresa que ligou', function () {
    $aprovar = function () {
        $id = ($this->idDe)(($this->orcar)([['material_id' => $this->mat, 'preco_automatico' => true]], ['por_conta_cliente' => "Ponto de energia; licença da prefeitura.\n\n"]));
        [$os] = app(\Modules\ComunicacaoVisual\Services\OrcamentoViraOs::class)->aprovar($this->biz->id, $id, null);

        return DB::table('comvis_os_pendencias')->where('os_id', $os->id)->orderBy('id')->get(['tipo', 'descricao', 'resolvida_em'])->map(fn ($p) => array_values((array) $p))->all();
    };
    expect($aprovar())->toBe([]);
    ($this->ligar)('pendencias');
    expect($aprovar())->toBe([['local', 'Por conta do cliente: Ponto de energia', null], ['local', 'Por conta do cliente: licença da prefeitura', null]]);
});
