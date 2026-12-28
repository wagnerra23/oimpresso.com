<?php
// @covers-us US-COMVIS-039
// @covers-us US-COMVIS-040
// @covers-us US-COMVIS-041
// @covers-us US-COMVIS-042
// @covers-us US-COMVIS-047

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\ComunicacaoVisual\Services\FilaDaProducao;
use Modules\ComunicacaoVisual\Services\MaterialParaComprar;
use Modules\ComunicacaoVisual\Services\NumerosDaProducao;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Services\OrcamentoViraOs;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Modules\ComunicacaoVisual\Services\RotaDoDia;
use Tests\Support\EstoqueFixture;
use Tests\Support\WithSeededTenant;

/**
 * Painel da gráfica média: fila com urgência, compra somando as OS, rota do dia, números do mês e manutenção.
 * Contrato: `resources/js/Pages/ComunicacaoVisual/Painel.casos.md` UC-CVPNL-01..10.
 *
 * Cenário, hoje terça 20/10/2026, 20 m² por dia (conta à mão nos testes):
 *   B  10 m², prazo 20/10   A  20 m² com 5 já impressos, prazo 21/10   C  40 m², prazo 30/10, seca em 48 h
 * Tenant 98 contra 99 (ADR 0358). Nunca biz=1 nem biz=4. ⚠️ SKIP em SQLite: leia assertions.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('comvis_os', 'andamento_token')) {
        $this->markTestSkipped('Requer MySQL com a migration da gráfica média e grande.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    Carbon::setTestNow('2026-10-20 08:00:00');
    // A base do CI pode trazer OS semeada: a fila deste teste tem só as três de baixo.
    DB::table('comvis_os')->whereIn('business_id', [$this->biz->id, $this->outra->id])->update(['status_etapa' => 'cancelada']);
    $this->user = $this->usuarioComPermissoes(['comvis.os.update_status', 'comvis.os.view', 'comvis.material.manage', 'comvis.apontamento.create'], $this->biz);
    $this->ligar = fn (string ...$r) => array_map(fn ($x) => app(RecursosDaGrafica::class)->definir($this->biz->id, $x, true, null), $r);
    $this->como = fn ($u = null) => $this->actingAs($u ?? $this->user)->withSession(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id, 'user.id' => ($u ?? $this->user)->id]);
    $this->api = fn (string $m, string $rota, array $d = []) => ($this->como)()->json($m, "/comunicacao-visual/api/{$rota}", $d);
    $this->material = fn (int $biz, array $x = []) => (int) DB::table('comvis_materiais')->insertGetId($x + ['business_id' => $biz, 'nome' => 'Lona P '.uniqid(), 'categoria' => 'lona', 'unidade' => 'm2',
        'preco_venda_m2' => 50, 'preco_custo_m2' => 30, 'perda_pct' => 10, 'estoque_minimo_m2' => 5, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $this->nova = function (int $biz, int $material, float $l, float $a, int $q, string $prazo, array $orc = []) {
        $o = app(OrcamentoGravador::class)->gravar($biz, app(OrcamentoCalculator::class)->calcular(['data_emissao' => '2026-10-19', 'data_prazo' => $prazo,
            'itens' => [['material_id' => $material, 'descricao' => 'Banner', 'largura_m' => $l, 'altura_m' => $a, 'quantidade' => $q, 'preco_unitario_m2' => 50]]], $biz), 'enviado');
        $orc === [] || DB::table('comvis_orcamentos')->where('id', $o->id)->update($orc);

        return app(OrcamentoViraOs::class)->aprovar($biz, $o->id)[0];
    };
    $this->apontar = fn (object $os, float $m2, int $seg, array $x = []) => DB::table('comvis_apontamentos')->insertGetId($x + ['business_id' => $os->business_id, 'os_id' => $os->id, 'orcamento_item_id' => $os->itens[0]->orcamento_item_id,
        'operador_id' => $this->user->id, 'maquina' => 'Plotter 1', 'iniciado_em' => now()->subSeconds($seg), 'finalizado_em' => now(), 'duracao_segundos' => $seg, 'm2_produzido' => $m2, 'created_at' => now(), 'updated_at' => now()]);
    $this->mat = ($this->material)($this->biz->id);
    $this->matSeca = ($this->material)($this->biz->id, ['secagem_horas' => 48]);
    $this->a = ($this->nova)($this->biz->id, $this->mat, 2, 5, 2, '2026-10-21');
    $this->b = ($this->nova)($this->biz->id, $this->mat, 2, 5, 1, '2026-10-20');
    $this->c = ($this->nova)($this->biz->id, $this->matSeca, 4, 10, 1, '2026-10-30');
    ($this->apontar)($this->a, 5, 1800);
    ($this->apontar)($this->a, 99, 60, ['observacoes' => '[CANCELADO] errei']);
    $this->fila = fn (?float $r = 20.0) => app(FilaDaProducao::class)->montar($this->biz->id, $r);
});

afterEach(fn () => Carbon::setTestNow());

it('UC-CVPNL-01 sem nenhum bloco ligado o painel não existe; ligado abre só com permissão e só o que está ligado', function () {
    ($this->como)()->get('/comunicacao-visual/painel')->assertNotFound();
    ($this->ligar)('painel_producao');
    ($this->como)()->get('/comunicacao-visual/painel')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('ComunicacaoVisual/Painel')
        ->where('ligado.painel_producao', true)->where('ligado.rota_do_dia', false)->where('combinado', null)->where('manutencao', null)
        ->loadDeferredProps(fn (AssertableInertia $d) => $d->has('fila', 3)->where('compra', [])->where('rota', null)->where('numeros.pessoas', null)));
    ($this->como)($this->usuarioComPermissoes(['comvis.orcamento.view'], $this->biz))->get('/comunicacao-visual/painel')->assertForbidden();
});

it('UC-CVPNL-02 a fila mostra o que falta, na ordem do prazo, com a previsão pelo ritmo', function () {
    $ver = fn (array $f) => array_map(fn ($p) => [$p['numero'], $p['falta_m2'], $p['previsao'], $p['atrasa']], $f);
    // 10 → 1 dia (20/10) · 10+15=25 → 2 dias (21/10) · 25+40=65 → 4 dias (23/10) e mais 48 h de secagem (25/10)
    expect($ver(($this->fila)()))->toBe([[$this->b->numero, 10.0, '2026-10-20', false], [$this->a->numero, 15.0, '2026-10-21', false], [$this->c->numero, 40.0, '2026-10-25', false]]);
    // 10 m² por dia: 65 m² = 7 dias úteis (20, 21, 22, 23, 26, 27, 28) e mais 2 = 30/10. A passa de 21 para 22/10.
    expect(array_column(($this->fila)(10.0), 'previsao'))->toBe(['2026-10-20', '2026-10-22', '2026-10-30'])
        ->and(array_column(($this->fila)(10.0), 'atrasa'))->toBe([false, true, false])
        ->and(array_column(($this->fila)(null), 'previsao'))->toBe([null, null, null]);
});

it('UC-CVPNL-19 acabou o expediente, a previsão começa no dia seguinte; sem feriado no RH, o painel avisa', function () {
    // 65 m² a 20 por dia, como no UC-CVPNL-02. Às 20h50 de terça a conta começa na quarta 21: 21/10, 22/10 e 26/10 (pula o fim de semana) mais 48 h.
    Carbon::setTestNow('2026-10-20 20:50:00');
    expect(array_column(($this->fila)(), 'previsao'))->toBe(['2026-10-21', '2026-10-22', '2026-10-28']);
    Carbon::setTestNow('2026-10-20 17:59:00');
    expect(array_column(($this->fila)(), 'previsao')[0])->toBe('2026-10-20');

    ($this->ligar)('painel_producao');
    ($this->api)('PUT', 'recursos/painel_producao/ajustes', ['m2_por_dia' => 20])->assertOk();
    $avisa = function (bool $sim) { ($this->como)()->get('/comunicacao-visual/painel')->assertInertia(fn (AssertableInertia $p) => $p->where('semFeriado', $sim)->etc()); };
    DB::table('essentials_holidays')->where('business_id', $this->biz->id)->delete();
    $avisa(true);
    DB::table('essentials_holidays')->insert(['business_id' => $this->biz->id, 'name' => 'Natal', 'start_date' => '2026-12-25', 'end_date' => '2026-12-25', 'created_at' => now(), 'updated_at' => now()]);
    $avisa(false);
});

it('UC-CVPNL-19 sem o RH no pacote, o painel não oferece um cadastro que daria acesso negado', function () {
    ($this->ligar)('painel_producao');
    ($this->api)('PUT', 'recursos/painel_producao/ajustes', ['m2_por_dia' => 20])->assertOk();
    DB::table('essentials_holidays')->where('business_id', $this->biz->id)->delete();
    ($this->como)()->get('/comunicacao-visual/painel')->assertInertia(fn (AssertableInertia $p) => $p->where('semFeriado', true)->where('abreFeriados', false)->etc());
});

it('UC-CVPNL-23 a OS que ainda espera arte ou sinal não tem data na fila, mesmo a que nasceu antes de ligar a regra', function () {
    $ver = fn () => array_map(fn ($p) => [$p['numero'], $p['parada'], $p['previsao'] === null], ($this->fila)());
    DB::table('comvis_os')->where('id', $this->c->id)->update(['status_etapa' => 'producao']);
    expect($ver())->toBe([[$this->b->numero, false, false], [$this->a->numero, false, false], [$this->c->numero, false, false]]);
    ($this->ligar)('liberar_producao');
    expect(DB::table('comvis_os')->where('id', $this->b->id)->value('parada_desde'))->toBeNull(); // a de antes não parou
    DB::table('comvis_os')->where('id', $this->a->id)->update(['arte_aprovada_em' => now(), 'arte_aprovada_por' => 'Bia']);
    expect($ver())->toBe([[$this->b->numero, true, true], [$this->a->numero, false, false], [$this->c->numero, false, false]]);
});

it('UC-CVPNL-03 trabalho urgente passa na frente e diz quem passa a atrasar', function () {
    $deLa = ($this->nova)($this->outra->id, ($this->material)($this->outra->id), 1, 1, 1, '2026-10-21');
    ($this->ligar)('painel_producao');
    ($this->api)('PUT', 'recursos/painel_producao/ajustes', ['m2_por_dia' => 0])->assertStatus(422);
    ($this->api)('PUT', 'recursos/painel_producao/ajustes', ['m2_por_dia' => 20])->assertOk();
    // C primeiro: 40 → 2 dias · 50 → 3 dias, B vai a 22/10 · 65 → 4 dias, A vai a 23/10
    $r = ($this->api)('GET', "os/{$this->c->id}/se-for-urgente")->assertOk()->json('atrasam');
    expect(array_map(fn ($o) => [$o['numero'], $o['previsao']], $r))->toBe([[$this->b->numero, '2026-10-22'], [$this->a->numero, '2026-10-23']]);
    ($this->api)('PUT', "os/{$this->c->id}/urgente", ['urgente' => true])->assertOk();
    expect(($this->fila)()[0]['numero'])->toBe($this->c->numero);
    ($this->api)('PUT', "os/{$deLa->id}/urgente", ['urgente' => true])->assertNotFound();
    expect((bool) DB::table('comvis_os')->where('id', $deLa->id)->value('urgente'))->toBeFalse();
});

it('UC-CVPNL-04 peças do mesmo pedido com prazos diferentes: o da peça ganha do prazo da OS', function () {
    ($this->ligar)('painel_producao');
    $peca = $this->c->itens[0]->id;
    ($this->api)('PUT', "pecas/{$peca}/prazo", ['prazo' => '2026-10-19'])->assertStatus(422);
    ($this->api)('PUT', "pecas/{$peca}/prazo", ['prazo' => '2026-10-20'])->assertOk();
    expect(array_column(($this->fila)(), 'prazo'))->toBe(['2026-10-20', '2026-10-20', '2026-10-21'])
        ->and(collect(($this->fila)())->firstWhere('item_id', $peca)['prazo_da_peca'])->toBeTrue();
    ($this->api)('PUT', "pecas/{$peca}/prazo", ['prazo' => null])->assertOk();
    expect(collect(($this->fila)())->firstWhere('item_id', $peca)['prazo'])->toBe('2026-10-30');
});

it('UC-CVPNL-05 refugo com motivo, produção por máquina e lote misturado saem do apontamento', function () {
    $abrir = fn () => ($this->api)('POST', 'apontamentos/iniciar', ['os_id' => $this->a->id, 'orcamento_item_id' => $this->a->itens[0]->orcamento_item_id, 'maquina' => 'Plotter 1'])->assertCreated()->json('id');
    $id = $abrir();
    ($this->ligar)('painel_producao');
    Carbon::setTestNow('2026-10-20 09:00:00');
    ($this->api)('POST', "apontamentos/{$id}/finalizar", ['m2_produzido' => 15, 'm2_refugo' => 5])->assertStatus(422);
    ($this->api)('POST', "apontamentos/{$id}/finalizar", ['m2_produzido' => 15, 'm2_refugo' => 5, 'refugo_motivo' => 'Cor errada', 'lote' => 'L2'])->assertOk();
    DB::table('comvis_apontamentos')->where('os_id', $this->a->id)->whereNull('lote')->update(['lote' => 'L1']);

    $n = app(NumerosDaProducao::class)->doMes($this->biz->id, Carbon::parse('2026-10-01'), false);
    // 5 + 15 = 20 m² em 30 min + 1 h = 1,5 h → 13,33 m²/h; perdeu 5 de 25 = 20%
    expect($n['maquinas'])->toBe([['nome' => 'Plotter 1', 'm2' => 20.0, 'refugo_m2' => 5.0, 'm2_por_hora' => 13.33, 'curtos' => 0, 'refugo_pct' => 20.0]])
        ->and($n['motivos'])->toBe([['nome' => 'Cor errada', 'refugo_m2' => 5.0]])
        ->and($n['pessoas'])->toBeNull()
        ->and($n['lotes_misturados'])->toBe([['os_id' => (int) $this->a->id, 'numero' => (string) $this->a->numero, 'lotes' => 'L1, L2']])
        ->and(app(NumerosDaProducao::class)->doMes($this->biz->id, Carbon::parse('2026-10-01'), true)['pessoas'][0]['m2'])->toBe(20.0)
        ->and(app(NumerosDaProducao::class)->doMes($this->outra->id, Carbon::parse('2026-10-01'), true)['maquinas'])->toBe([]);
});

it('UC-CVPNL-20 apontamento de menos de um minuto conta no m² impresso e fica fora do m² por hora', function () {
    $doMes = fn () => app(NumerosDaProducao::class)->doMes($this->biz->id, Carbon::parse('2026-10-01'), false)['maquinas'][0];
    // Conta à mão: 5 m² em 30 min = 10 m²/h. Mais 25 m² em 7 segundos: impresso 30, e o ritmo continua 10 (com ele daria 59,77).
    ($this->apontar)($this->a, 25, 7);
    expect([$doMes()['m2'], $doMes()['m2_por_hora'], $doMes()['curtos']])->toBe([30.0, 10.0, 1]);
    ($this->apontar)($this->a, 5, 1800); // 10 m² em 1 h
    expect([$doMes()['m2'], $doMes()['m2_por_hora'], $doMes()['curtos']])->toBe([35.0, 10.0, 1]);
});

it('UC-CVPNL-06 desligada, o apontamento ignora refugo e lote e segue como sempre', function () {
    $id = ($this->api)('POST', 'apontamentos/iniciar', ['os_id' => $this->a->id])->assertCreated()->json('id');
    ($this->api)('POST', "apontamentos/{$id}/finalizar", ['m2_produzido' => 1, 'm2_refugo' => 5, 'refugo_motivo' => 'Outro', 'lote' => 'X'])->assertOk();
    $l = DB::table('comvis_apontamentos')->where('id', $id)->first();
    expect([$l->m2_refugo, $l->refugo_motivo, $l->lote])->toBe([null, null, null]);
});

it('UC-CVPNL-07 pontualidade: a instalação que o cliente remarcou não conta como atraso', function () {
    foreach ([[$this->a, '2026-10-21'], [$this->b, '2026-10-22'], [$this->c, '2026-10-31']] as [$os, $fim]) {
        DB::table('comvis_os')->where('id', $os->id)->update(['status_etapa' => 'concluida', 'data_conclusao' => $fim]);
    }
    $p = fn () => app(NumerosDaProducao::class)->doMes($this->biz->id, Carbon::parse('2026-10-15'), false)['pontualidade'];
    expect($p())->toBe(['no_prazo' => 1, 'atrasadas' => 2, 'fora_da_conta' => 0, 'pct' => 33.3]);
    DB::table('comvis_os_mudancas')->insert(['business_id' => $this->biz->id, 'os_id' => $this->c->id, 'tipo' => 'instalacao_remarcada', 'motivo' => 'Loja fechada', 'responsavel' => 'cliente', 'created_at' => now(), 'updated_at' => now()]);
    expect($p())->toBe(['no_prazo' => 1, 'atrasadas' => 1, 'fora_da_conta' => 1, 'pct' => 50.0]);
});

it('UC-CVPNL-08 [V0] a compra soma o que falta de todas as OS, com a perda e o mínimo, menos o que tem', function () {
    $produto = EstoqueFixture::singleProduct($this->biz->id, true)->productId;
    DB::table('variation_location_details')->where('product_id', $produto)->delete();
    $var = DB::table('variations')->where('product_id', $produto)->first(['id', 'product_variation_id']);
    DB::table('variation_location_details')->insert(['product_id' => $produto, 'product_variation_id' => $var->product_variation_id, 'variation_id' => $var->id,
        'location_id' => EstoqueFixture::locationId($this->biz->id, '-CV'), 'qty_available' => 20, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('comvis_materiais')->where('id', $this->mat)->update(['product_id' => $produto]);

    // Lona: faltam 10 + 15 = 25 m², com 10% de perda = 27,5; mínimo 5, tem 20 → comprar 12,5. O outro não tem produto ligado.
    $l = collect(app(MaterialParaComprar::class)->listar($this->biz->id))->keyBy('material_id');
    expect(array_intersect_key($l[$this->mat], ['precisa_m2' => 1, 'tem_m2' => 1, 'minimo_m2' => 1, 'comprar_m2' => 1]))->toBe(['precisa_m2' => 27.5, 'tem_m2' => 20.0, 'minimo_m2' => 5.0, 'comprar_m2' => 12.5])
        ->and($l[$this->mat]['os'])->toHaveCount(2)
        ->and([$l[$this->matSeca]['precisa_m2'], $l[$this->matSeca]['tem_m2'], $l[$this->matSeca]['comprar_m2']])->toBe([44.0, null, null])
        ->and((float) DB::table('variation_location_details')->where('product_id', $produto)->sum('qty_available'))->toBe(20.0) // só lê
        ->and(app(MaterialParaComprar::class)->listar($this->outra->id))->toBe([]);
});

it('UC-CVPNL-09 a rota junta instalações e entregas do dia, com horário, quem recebe e endereço', function () {
    DB::table('comvis_os')->where('id', $this->b->id)->update(['status_etapa' => 'entrega']);
    DB::table('comvis_orcamentos')->where('id', $this->b->orcamento_id)->update(['entregar_a' => 'Loja Centro', 'entregar_endereco' => 'Rua das Flores, 10']);
    DB::table('comvis_os')->where('id', $this->c->id)->update(['status_etapa' => 'entrega']); // prazo 30/10: não é de hoje
    DB::table('cv_instalacoes')->insert(['business_id' => $this->biz->id, 'os_id' => $this->a->id, 'data_agendada' => '2026-10-20 14:30:00', 'status' => 'agendada', 'veiculo' => 'Fiorino', 'created_at' => now(), 'updated_at' => now()]);
    $r = app(RotaDoDia::class)->montar($this->biz->id, Carbon::parse('2026-10-20'));
    expect(array_map(fn ($p) => [$p['tipo'], $p['numero'], $p['hora'], $p['veiculo'], $p['quem'], $p['endereco']], $r['paradas']))->toBe([
        ['instalacao', (string) $this->a->numero, '14:30', 'Fiorino', null, null],
        ['entrega', (string) $this->b->numero, null, null, 'Loja Centro', 'Rua das Flores, 10'],
    ])->and($r['sem_endereco'])->toBe(1)->and(app(RotaDoDia::class)->montar($this->outra->id, Carbon::parse('2026-10-20'))['paradas'])->toBe([]);
});

it('UC-CVPNL-10 manutenção marcada segura a máquina: não aceita etapa, e não entra por cima de etapa', function () {
    if (! Schema::hasTable('pcp_paradas_maquina')) {
        $this->markTestSkipped('Produção ausente.');
    }
    ($this->ligar)('manutencao_maquina');
    $posto = fn (int $biz) => (int) DB::table('pcp_postos')->insertGetId(['business_id' => $biz, 'codigo' => 'M-'.uniqid(), 'nome' => 'Plotter 1', 'tipo_custo' => 'maquina', 'custo_hora' => 50, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $m = $posto($this->biz->id);
    $etapa = fn (string $ini, string $fim) => (int) DB::table('pcp_programacoes')->insertGetId(['business_id' => $this->biz->id, 'os_tipo' => 'comvis_os', 'os_id' => $this->a->id, 'posto_id' => $m, 'bloco' => 1, 'nome' => 'Impressão',
        'inicio_previsto' => $ini, 'fim_previsto' => $fim, 'status' => 'pendente', 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    $e = $etapa('2026-10-21 08:00:00', '2026-10-21 10:00:00');
    $marcar = fn (int $p, string $i, string $f) => ($this->api)('POST', 'paradas', ['posto_id' => $p, 'inicio' => $i, 'fim' => $f, 'motivo' => 'Troca do cabeçote']);
    $marcar($m, '2026-10-21 09:00', '2026-10-21 12:00')->assertStatus(422);
    $marcar($m, '2026-10-21 12:00', '2026-10-21 10:00')->assertStatus(422);
    $marcar($posto($this->outra->id), '2026-10-22 09:00', '2026-10-22 12:00')->assertNotFound();
    $id = $marcar($m, '2026-10-21 10:00', '2026-10-21 12:00')->assertCreated()->json('id');

    $gestor = $this->usuarioComPermissoes(['producao.access', 'producao.etapa.mover'], $this->biz);
    $alocar = fn (string $ini) => app(\Modules\Producao\Services\AlocacaoDaEtapa::class)->alocar($this->biz->id, $e, $gestor, null, $ini);
    expect(fn () => $alocar('2026-10-21 09:00:00'))->toThrow(\Modules\Producao\Exceptions\ApontamentoRecusado::class, 'Máquina parada até 21/10 12:00');
    expect($alocar('2026-10-21 12:00:00')->fim_previsto->format('H:i'))->toBe('14:00');
    // O roteiro que cairia às 11h começa quando a máquina volta.
    expect(app(\Modules\Producao\Services\ParadasDaMaquina::class)->depois($this->biz->id, $m, Carbon::parse('2026-10-21 11:00'), 30)->format('H:i'))->toBe('12:00');
    ($this->api)('DELETE', "paradas/{$id}")->assertOk();
    expect($alocar('2026-10-21 10:00:00')->inicio_previsto->format('H:i'))->toBe('10:00');
});
