<?php
// @covers-us US-COMVIS-050
// @covers-us US-COMVIS-051
// @covers-us US-COMVIS-052
// @covers-us US-COMVIS-053
// @covers-us US-COMVIS-054
// @covers-us US-COMVIS-055

declare(strict_types=1);

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\ComunicacaoVisual\Entities\Orcamento;
use Modules\ComunicacaoVisual\Entities\OrcamentoItem;
use Modules\ComunicacaoVisual\Services\EmpenhoDoGoverno;
use Modules\ComunicacaoVisual\Services\FilaDaProducao;
use Modules\ComunicacaoVisual\Services\LucroDaGrafica;
use Modules\ComunicacaoVisual\Services\MetaDaEquipe;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Services\OrcamentoViraOs;
use Modules\ComunicacaoVisual\Services\PedidoPelaInternet;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Modules\ComunicacaoVisual\Services\VersoesDoOrcamento;
use Tests\Support\EstoqueFixture;
use Tests\Support\WithSeededTenant;

/**
 * Gráfica grande: lucro por cliente, vendedor e tipo; equipe com meta; empenho; produzir em outra unidade; pedido pela
 * internet. Contratos: `Painel.casos.md` UC-CVPNL-11..16 e 25 e `PedidoPublico.casos.md` UC-CVPED-01..03.
 * Contas feitas à mão nos testes. Tenant 98 contra 99 (ADR 0358). Nunca biz=1 nem biz=4. ⚠️ SKIP em SQLite: leia assertions.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('comvis_empenho_itens')) {
        $this->markTestSkipped('Requer MySQL com a migration de equipes e empenhos.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    Carbon::setTestNow('2026-10-20 08:00:00');
    DB::table('comvis_os')->whereIn('business_id', [$this->biz->id, $this->outra->id])->update(['status_etapa' => 'cancelada']);
    $this->user = $this->usuarioComPermissoes(['comvis.os.update_status', 'comvis.os.view', 'comvis.orcamento.create', 'comvis.orcamento.view', 'comvis.material.manage'], $this->biz);
    $this->ligar = fn (string ...$r) => array_map(fn ($x) => app(RecursosDaGrafica::class)->definir($this->biz->id, $x, true, null), $r);
    $this->como = fn ($u = null) => $this->actingAs($u ?? $this->user)->withSession(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id, 'user.id' => ($u ?? $this->user)->id]);
    $this->api = fn (string $m, string $rota, array $d = [], $u = null) => ($this->como)($u)->json($m, "/comunicacao-visual/api/{$rota}", $d);
    $this->material = fn (int $biz, string $nome, string $categoria, float $preco, ?float $custo) => (int) DB::table('comvis_materiais')->insertGetId(['business_id' => $biz, 'nome' => $nome.' '.uniqid(), 'categoria' => $categoria, 'unidade' => 'm2',
        'preco_venda_m2' => $preco, 'preco_custo_m2' => $custo ?? 0, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $this->cliente = fn (int $biz, string $nome) => (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => $nome, 'mobile' => '', 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    /** Orçamento enviado; peças = [material, m², preço]. */
    $this->orcar = function (int $biz, array $pecas, ?int $contato = null, ?int $vendedor = null) {
        $o = app(OrcamentoGravador::class)->gravar($biz, app(OrcamentoCalculator::class)->calcular(['data_emissao' => '2026-10-20', 'data_prazo' => '2026-10-30',
            'itens' => array_map(fn ($p) => ['material_id' => $p[0], 'descricao' => 'Peça', 'largura_m' => $p[1], 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => $p[2]], $pecas)], $biz), 'enviado');
        DB::table('comvis_orcamentos')->where('id', $o->id)->update(['contato_id' => $contato, 'vendedor_id' => $vendedor]);

        return $o->refresh();
    };
    $this->os = fn ($orc) => app(OrcamentoViraOs::class)->aprovar($orc->business_id, $orc->id)[0];
    $this->entregar = fn ($os, string $dia = '2026-10-20') => DB::table('comvis_os')->where('id', $os->id)->update(['status_etapa' => 'concluida', 'data_conclusao' => $dia]);
    $this->lona = ($this->material)($this->biz->id, 'Lona', 'lona', 50, 30);
    $this->vinil = ($this->material)($this->biz->id, 'Vinil', 'vinil', 80, 40);
});

afterEach(fn () => Carbon::setTestNow());

it('UC-CVPNL-11 lucro do mês por cliente, vendedor e tipo fecha com a conta à mão, e OS sem custo fica fora', function () {
    $semCusto = ($this->material)($this->biz->id, 'Tecido', 'tecido', 60, null);
    $ana = ($this->cliente)($this->biz->id, 'Ana Ótica');
    // OS 1: lona 10 m² × 50 = 500, custo 300 · vinil 5 m² × 80 = 400, custo 200 · terceiro 90 → valor 900, custo 590, lucro 310
    $um = ($this->os)(($this->orcar)($this->biz->id, [[$this->lona, 10, 50], [$this->vinil, 5, 80]], $ana, $this->user->id));
    DB::table('comvis_terceiros')->insert(['business_id' => $this->biz->id, 'os_id' => $um->id, 'tipo' => 'outro', 'descricao' => 'Corte', 'custo' => 90, 'enviado_em' => '2026-10-20', 'created_at' => now(), 'updated_at' => now()]);
    // OS 2: lona 2 m² × 50 = 100, custo 60, balcão e sem vendedor → lucro 40
    $dois = ($this->os)(($this->orcar)($this->biz->id, [[$this->lona, 2, 50]]));
    $tres = ($this->os)(($this->orcar)($this->biz->id, [[$semCusto, 1, 60]]));
    $foraDoMes = ($this->os)(($this->orcar)($this->biz->id, [[$this->lona, 7, 50]]));
    array_map($this->entregar, [$um, $dois, $tres]);
    ($this->entregar)($foraDoMes, '2026-09-30');

    $l = app(LucroDaGrafica::class)->doMes($this->biz->id, Carbon::parse('2026-10-01'));
    expect($l['total'])->toBe(['valor' => 1000, 'custo' => 650, 'lucro' => 350, 'pct' => 35.0])
        ->and([$l['os'], $l['sem_custo']])->toBe([2, 1])
        ->and(array_map(fn ($x) => [$x['nome'], (float) $x['lucro']], $l['cliente']))->toBe([['Ana Ótica', 310.0], ['Balcão', 40.0]])
        ->and(array_column($l['vendedor'], 'nome')[1])->toBe('Sem vendedor')
        // Terceiro de 90 dividido por 500 e 400: 50 na lona, 40 no vinil. Lona 600 − 410 = 190 · vinil 400 − 240 = 160.
        ->and(array_map(fn ($x) => [$x['nome'], (float) $x['valor'], (float) $x['custo'], (float) $x['lucro']], $l['tipo']))->toBe([['lona', 600.0, 410.0, 190.0], ['vinil', 400.0, 240.0, 160.0]])
        ->and(app(LucroDaGrafica::class)->doMes($this->outra->id, Carbon::parse('2026-10-01'))['os'])->toBe(0);
    foreach (['cliente', 'vendedor', 'tipo'] as $por) {
        expect(round(array_sum(array_column($l[$por], 'lucro')), 2))->toBe(350.0);
    }
    expect(LucroDaGrafica::dividir(100, [1, 1, 1]))->toBe([33, 33, 34])->and(LucroDaGrafica::dividir(7, [0, 0]))->toBe([3, 4]);
});

it('UC-CVPNL-11 o lucro só aparece para quem vê custo, e a troca de material leva o custo do novo', function () {
    ($this->ligar)('painel_producao', 'mudar_aceito');
    $os = ($this->os)(($this->orcar)($this->biz->id, [[$this->lona, 10, 50]]));
    $nova = app(VersoesDoOrcamento::class)->mudar($this->biz->id, $os->id);
    // Mesma medida e mesmo preço, em vinil: custo 10 × 40 = 400 no lugar de 300.
    ($this->api)('PUT', "orcamentos/{$nova->id}", ['data_emissao' => '2026-10-20', 'data_prazo' => '2026-10-30',
        'itens' => [['material_id' => $this->vinil, 'descricao' => 'Peça', 'largura_m' => 10, 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => 50]]])->assertOk();
    app(OrcamentoViraOs::class)->aprovar($this->biz->id, $nova->id);
    expect((int) DB::table('comvis_os_itens')->where('os_id', $os->id)->value('material_id'))->toBe($this->vinil);
    ($this->entregar)($os);
    expect((float) app(LucroDaGrafica::class)->doMes($this->biz->id, Carbon::parse('2026-10-01'))['total']['lucro'])->toBe(100.0);

    ($this->como)()->get('/comunicacao-visual/painel?mes=2026-10')->assertInertia(fn (AssertableInertia $p) => $p->loadDeferredProps(fn (AssertableInertia $d) => $d->where('lucro.os', 1)->etc()));
    ($this->como)($this->usuarioComPermissoes(['comvis.os.view'], $this->biz))->get('/comunicacao-visual/painel?mes=2026-10')->assertInertia(fn (AssertableInertia $p) => $p->loadDeferredProps(fn (AssertableInertia $d) => $d->where('lucro', null)->etc()));
});

it('UC-CVPNL-12 equipe soma o vendido, compara com a meta e muda o percentual do supervisor ao bater', function () {
    $deLa = $this->usuarioComPermissoes(['comvis.os.view'], $this->outra);
    $bia = $this->usuarioComPermissoes(['comvis.os.view'], $this->biz);
    $equipe = ['nome' => 'Rua', 'supervisor_id' => $this->user->id, 'vendedores' => [$this->user->id, $bia->id], 'meta_mes' => 1000, 'pct_supervisor' => 1.5, 'pct_com_meta' => 2];
    ($this->api)('POST', 'equipes', $equipe)->assertNotFound();
    ($this->ligar)('meta_equipe');
    ($this->api)('POST', 'equipes', ['vendedores' => [$bia->id, $deLa->id]] + $equipe)->assertNotFound();
    ($this->api)('POST', 'equipes', $equipe, $bia)->assertForbidden();
    $id = ($this->api)('POST', 'equipes', $equipe)->assertCreated()->json('id');
    $ver = fn () => app(MetaDaEquipe::class)->doMes($this->biz->id, Carbon::parse('2026-10-01'))[0];

    ($this->entregar)(($this->os)(($this->orcar)($this->biz->id, [[$this->lona, 12, 50]], null, $bia->id)));
    ($this->entregar)(($this->os)(($this->orcar)($this->biz->id, [[$this->lona, 9, 50]]))); // sem vendedor: não conta
    // 600 de 1.000 = 60% · 600 × 1,5% = 9,00
    expect([(float) $ver()['vendido'], $ver()['atingido_pct'], $ver()['bateu'], $ver()['comissao']])->toBe([600.0, 60.0, false, 9.0]);
    ($this->entregar)(($this->os)(($this->orcar)($this->biz->id, [[$this->lona, 8, 50]], null, $this->user->id)));
    // 1.000 de 1.000: bateu · 1.000 × 2% = 20,00
    expect([$ver()['bateu'], $ver()['pct'], $ver()['comissao']])->toBe([true, 2.0, 20.0]);
    ($this->api)('PUT', "equipes/{$id}", ['ativo' => false] + $equipe)->assertOk();
    expect(app(MetaDaEquipe::class)->doMes($this->biz->id, Carbon::parse('2026-10-01')))->toBe([]);
});

it('UC-CVPNL-13 o empenho segura o pedido fora do saldo, do preço, do prazo ou do material', function () {
    ($this->ligar)('empenho', 'mudar_aceito');
    $orgao = ($this->cliente)($this->biz->id, 'Prefeitura Teste');
    $outroCliente = ($this->cliente)($this->biz->id, 'Outro');
    $lonaDeLa = ($this->material)($this->outra->id, 'Lona', 'lona', 50, 30);
    $dados = ['contato_id' => $orgao, 'numero' => '2026NE1', 'vale_ate' => '2026-12-31', 'itens' => [['material_id' => $this->lona, 'm2' => 30, 'preco_m2' => 45]]];
    ($this->api)('POST', 'empenhos', ['itens' => [['material_id' => $lonaDeLa, 'm2' => 1, 'preco_m2' => 1]]] + $dados)->assertNotFound();
    $id = ($this->api)('POST', 'empenhos', $dados)->assertCreated()->json('id');
    ($this->api)('POST', 'empenhos', $dados)->assertStatus(422);
    $saldo = fn () => app(EmpenhoDoGoverno::class)->saldo($this->biz->id, $id)[$this->lona]['saldo'];

    $orc = ($this->orcar)($this->biz->id, [[$this->lona, 20, 45]], $orgao);
    ($this->api)('PUT', 'orcamentos/'.($this->orcar)($this->biz->id, [[$this->lona, 1, 45]], $outroCliente)->id.'/empenho', ['empenho_id' => $id])->assertStatus(422);
    ($this->api)('PUT', "orcamentos/{$orc->id}/empenho", ['empenho_id' => $id])->assertOk();
    $os = ($this->os)($orc->refresh());
    expect($saldo())->toBe(10.0);

    $recusa = function (array $peca, string $aviso) use ($orgao, $id) {
        $o = ($this->orcar)($this->biz->id, [$peca], $orgao);
        app(EmpenhoDoGoverno::class)->ligar($this->biz->id, $o->id, $id);
        expect(fn () => ($this->os)($o->refresh()))->toThrow(DomainException::class, $aviso);
    };
    $recusa([$this->lona, 11, 45], 'saldo de 10,00');
    $recusa([$this->lona, 5, 50], 'R$ '.'45,00');
    $recusa([$this->vinil, 1, 80], 'não está no empenho');

    // Versão nova da mesma OS: 20 volta para a conta, então 28 cabe nos 30.
    $nova = app(VersoesDoOrcamento::class)->mudar($this->biz->id, $os->id);
    expect((int) $nova->empenho_id)->toBe($id);
    ($this->api)('PUT', "orcamentos/{$nova->id}", ['contato_id' => $orgao, 'data_emissao' => '2026-10-20', 'itens' => [['material_id' => $this->lona, 'descricao' => 'Peça', 'largura_m' => 28, 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => 45]]])->assertOk();
    app(OrcamentoViraOs::class)->aprovar($this->biz->id, $nova->id);
    expect($saldo())->toBe(2.0);
    DB::table('comvis_os')->where('id', $os->id)->update(['status_etapa' => 'cancelada']);
    expect($saldo())->toBe(30.0);
    Carbon::setTestNow('2027-01-02 08:00:00');
    $recusa([$this->lona, 1, 45], 'venceu');
});

it('UC-CVPNL-21 o empenho se corrige, reforça e anula, com quem fez e por quê, e nunca fica com saldo negativo', function () {
    ($this->ligar)('empenho');
    $orgao = ($this->cliente)($this->biz->id, 'Prefeitura Teste');
    $dados = ['contato_id' => $orgao, 'numero' => '2026NE7', 'vale_ate' => '2026-12-31', 'itens' => [['material_id' => $this->lona, 'm2' => 30, 'preco_m2' => 45]]];
    $id = ($this->api)('POST', 'empenhos', $dados)->assertCreated()->json('id');
    $orc = ($this->orcar)($this->biz->id, [[$this->lona, 20, 45]], $orgao);
    app(EmpenhoDoGoverno::class)->ligar($this->biz->id, $orc->id, $id);
    ($this->os)($orc->refresh()); // 20 m² usados
    $ver = fn () => app(EmpenhoDoGoverno::class)->listar($this->biz->id)[0] ?? null;
    $lona = fn () => array_values(array_intersect_key($ver()['itens'][0], ['m2' => 1, 'saldo' => 1]));
    $mov = fn (string $tipo, float $m2, ?int $material = null) => ($this->api)('POST', "empenhos/{$id}/movimentos", ['tipo' => $tipo, 'motivo' => 'Nota 2026NE9', 'itens' => [['material_id' => $material ?? $this->lona, 'm2' => $m2]]]);

    // Conta à mão: 30 + 15 = 45, saldo 25 · anula 25 → 20, saldo 0 · mais 0,001 não dá.
    $mov('reforco', 15)->assertOk();
    expect($lona())->toBe([45.0, 25.0]);
    $mov('anulacao', 25.001)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'só dá para anular 25 m²'));
    $mov('anulacao', 25)->assertOk();
    expect($lona())->toBe([20.0, 0.0]);
    $mov('reforco', 1, $this->vinil)->assertStatus(422);

    // Corrigir: motivo obrigatório, nunca abaixo do usado, material em OS não sai, e o que muda fica escrito.
    $corrigir = fn (array $x) => ($this->api)('PUT', "empenhos/{$id}", $x + ['motivo' => 'Digitado errado'] + $dados);
    ($this->api)('PUT', "empenhos/{$id}", $dados)->assertStatus(422)->assertJsonValidationErrors('motivo');
    $corrigir(['itens' => [['material_id' => $this->lona, 'm2' => 19, 'preco_m2' => 45]]])->assertStatus(422);
    $corrigir(['itens' => [['material_id' => $this->vinil, 'm2' => 5, 'preco_m2' => 80]]])->assertStatus(422);
    $corrigir(['contato_id' => ($this->cliente)($this->biz->id, 'Outro órgão')])->assertStatus(422);
    $corrigir(['numero' => '2026NE8', 'itens' => [['material_id' => $this->lona, 'm2' => 40, 'preco_m2' => 46], ['material_id' => $this->vinil, 'm2' => 5, 'preco_m2' => 80]]])->assertOk();
    expect([$ver()['numero'], $lona(), count($ver()['itens'])])->toBe(['2026NE8', [40.0, 20.0], 2]);
    $h = $ver()['historico'];
    expect(array_column($h, 'tipo'))->toBe(['correcao', 'anulacao', 'reforco'])->and($h[0]['quando'])->toBe('20/10/2026 08:00')->and($h[0]['quem'])->not->toBeNull()
        ->and($h[0]['motivo'])->toBe('Digitado errado')->and(implode(' ', $h[0]['mudancas']))->toContain('2026NE7 para 2026NE8')->toContain('20 m² para 40 m²')->toContain('45,00 para R$ '.'46,00')->toContain('entrou com 5 m²');

    // Outra empresa e quem não cuida do cadastro não chegam nele.
    expect(fn () => app(EmpenhoDoGoverno::class)->movimentar($this->outra->id, $id, 'reforco', [['material_id' => $this->lona, 'm2' => 1]], 'x'))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    ($this->api)('POST', "empenhos/{$id}/movimentos", ['tipo' => 'reforco', 'motivo' => 'x', 'itens' => [['material_id' => $this->lona, 'm2' => 1]]], $this->usuarioComPermissoes(['comvis.os.view'], $this->biz))->assertForbidden();
});

it('UC-CVPNL-21 empenho anulado por inteiro sai da lista, e o mesmo número pode ser cadastrado de novo', function () {
    ($this->ligar)('empenho');
    $dados = ['contato_id' => ($this->cliente)($this->biz->id, 'Câmara Teste'), 'numero' => '2026NE5', 'vale_ate' => '2026-12-31', 'itens' => [['material_id' => $this->lona, 'm2' => 30, 'preco_m2' => 4.5]]];
    $id = ($this->api)('POST', 'empenhos', $dados)->assertCreated()->json('id');
    ($this->api)('POST', "empenhos/{$id}/movimentos", ['tipo' => 'anulacao', 'motivo' => 'Lançado duas vezes', 'itens' => [['material_id' => $this->lona, 'm2' => 30]]])->assertOk();
    $lista = fn () => app(EmpenhoDoGoverno::class)->listar($this->biz->id);
    expect($lista())->toBe([]);
    ($this->api)('PUT', "empenhos/{$id}", ['motivo' => 'x'] + $dados)->assertNotFound();
    $dados['itens'][0]['preco_m2'] = 45;
    expect(($this->api)('POST', 'empenhos', $dados)->assertCreated()->json('id'))->toBe($id);
    expect([$lista()[0]['itens'][0]['saldo'], $lista()[0]['itens'][0]['preco_m2'], array_column($lista()[0]['historico'], 'tipo')])->toBe([30.0, 45.0, ['correcao', 'anulacao']]);
});

it('UC-CVPNL-14 a OS vendida numa unidade entra na fila da que produz, e a venda não muda de lugar', function () {
    ($this->ligar)('painel_producao', 'outra_unidade');
    $longe = EstoqueFixture::locationId($this->biz->id, 'B');
    $deLa = EstoqueFixture::locationId($this->outra->id);
    $um = ($this->os)(($this->orcar)($this->biz->id, [[$this->lona, 3, 50]]));
    $dois = ($this->os)(($this->orcar)($this->biz->id, [[$this->lona, 4, 50]]));
    ($this->api)('PUT', "os/{$um->id}/unidade", ['unidade' => $deLa])->assertStatus(422);
    ($this->api)('PUT', "os/{$um->id}/unidade", ['unidade' => $longe])->assertOk();
    $fila = fn (?int $u) => array_column(app(FilaDaProducao::class)->montar($this->biz->id, null, null, $u), 'numero');
    expect($fila($longe))->toBe([$um->numero])->and($fila(null))->toBe([$um->numero, $dois->numero])
        ->and((float) DB::table('comvis_os')->where('id', $um->id)->value('valor_total'))->toBe(150.0);
    ($this->como)()->get("/comunicacao-visual/painel?unidade={$longe}")->assertInertia(fn (AssertableInertia $p) => $p->where('unidade', $longe)->loadDeferredProps(fn (AssertableInertia $d) => $d->has('fila', 1)->etc()));
    DB::table('comvis_os')->where('id', $um->id)->update(['status_etapa' => 'entrega']);
    ($this->api)('PUT', "os/{$um->id}/unidade", ['unidade' => null])->assertStatus(422);
});

it('UC-CVPNL-15 materiais, preços e regras são os mesmos em todas as unidades da empresa', function () {
    $antes = app(OrcamentoCalculator::class)->calcular(['data_emissao' => '2026-10-20', 'itens' => [['material_id' => $this->lona, 'descricao' => 'Peça', 'largura_m' => 3, 'altura_m' => 1, 'quantidade' => 1]]], $this->biz->id)['total'];
    $filial = EstoqueFixture::locationId($this->biz->id, 'Filial');
    \Spatie\Permission\Models\Permission::firstOrCreate(['name' => "location.{$filial}", 'guard_name' => 'web']);
    $daFilial = $this->usuarioComPermissoes(["location.{$filial}", 'comvis.orcamento.create', 'comvis.orcamento.view', 'comvis.material.manage'], $this->biz);
    $total = ($this->api)('POST', 'orcamentos', ['data_emissao' => '2026-10-20', 'itens' => [['material_id' => $this->lona, 'descricao' => 'Peça', 'largura_m' => 3, 'altura_m' => 1, 'quantidade' => 1]]], $daFilial)->assertCreated()->json();
    expect((float) $total['total'])->toBe(150.0)->and((float) $antes)->toBe(150.0)
        // Sem vendedor escolhido, o orçamento é de quem fez: é o que soma no lucro e na meta por vendedor.
        ->and((int) $total['vendedor_id'])->toBe((int) $daFilial->id);
});

it('UC-CVPNL-16 cliente com conta vencida ou acima do limite não abre pedido, e pelo link ele não lê o que deve', function () {
    $c = ($this->cliente)($this->biz->id, 'Cliente a prazo');
    DB::table('contacts')->where('id', $c)->update(['credit_limit' => 1000]);
    $venda = (int) DB::table('transactions')->insertGetId(['business_id' => $this->biz->id, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'partial', 'contact_id' => $c, 'transaction_date' => '2026-10-10 10:00:00',
        'pay_term_number' => 30, 'pay_term_type' => 'days', 'total_before_tax' => 500, 'final_total' => 500, 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('transaction_payments')->insert(['business_id' => $this->biz->id, 'transaction_id' => $venda, 'amount' => 100, 'is_return' => 0, 'method' => 'cash', 'paid_on' => now(), 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    ($this->os)(($this->orcar)($this->biz->id, [[$this->lona, 5, 50]], $c)); // 250 em produção
    ($this->ligar)('limite_cliente');
    $aprovar = fn ($o, ?int $u) => app(OrcamentoViraOs::class)->aprovar($this->biz->id, $o->id, $u);

    // Deve 400 + 250 em produção: sobram 350 dos 1.000. Pedido de 350 cabe; mais 50 não.
    $aprovar(($this->orcar)($this->biz->id, [[$this->lona, 7, 50]], $c), $this->user->id);
    $mais = ($this->orcar)($this->biz->id, [[$this->lona, 1, 50]], $c);
    expect(fn () => $aprovar($mais, $this->user->id))->toThrow(DomainException::class, sprintf('Passa do limite deste cliente (R$ %s): ele já tem R$ %s em aberto e R$ %s em produção.', '1.000,00', '400,00', '600,00'));
    expect(fn () => $aprovar($mais, null))->toThrow(DomainException::class, 'Fale com a gráfica para seguir com este pedido.');
    DB::table('contacts')->where('id', $c)->update(['credit_limit' => null]);
    Carbon::setTestNow('2026-11-10 08:00:00'); // a venda venceu em 09/11
    expect(fn () => $aprovar($mais, $this->user->id))->toThrow(DomainException::class, 'R$ '.'400,00 vencidos');
    app(RecursosDaGrafica::class)->definir($this->biz->id, 'limite_cliente', false, null);
    expect($aprovar($mais, $this->user->id)[1])->toBeTrue();
});

it('UC-CVPNL-25 [V0] na venda com parcelas combinadas só conta como vencida a parcela que já venceu e a entrada sem pagar', function () {
    $c = ($this->cliente)($this->biz->id, 'Cliente parcelado');
    ($this->ligar)('limite_cliente');
    $venda = fn (int $contato, float $total) => (int) DB::table('transactions')->insertGetId(['business_id' => $this->biz->id, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'partial', 'contact_id' => $contato,
        'transaction_date' => '2026-10-20 08:00:00', 'total_before_tax' => $total, 'final_total' => $total, 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    $pagar = fn (int $v, float $quanto) => DB::table('transaction_payments')->insert(['business_id' => $this->biz->id, 'transaction_id' => $v, 'amount' => $quanto, 'is_return' => 0, 'method' => 'cash', 'paid_on' => now(), 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    $parcela = fn (int $biz, int $v, int $n, float $valor, string $dia, float $total) => DB::table('sell_parcelas')->insert(['business_id' => $biz, 'transaction_id' => $v, 'numero' => $n, 'valor' => $valor, 'vencimento' => $dia,
        'forma_pagamento' => 'boleto', 'total_da_venda' => $total, 'created_at' => now(), 'updated_at' => now()]);
    $vencido = fn (int $contato) => app(\Modules\ComunicacaoVisual\Services\LimiteDoCliente::class)->situacao($this->biz->id, $contato)['vencido'];
    $aprovar = fn (int $contato) => app(OrcamentoViraOs::class)->aprovar($this->biz->id, ($this->orcar)($this->biz->id, [[$this->lona, 1, 50]], $contato)->id, $this->user->id);

    // Venda de 900,00 em 20/10, sem prazo: entrada de 200,00 paga e 700,00 em 233,33 (19/11) + 233,33 (19/12) + 233,34 (18/01).
    $v = $venda($c, 900);
    $pagar($v, 200);
    array_map(fn (array $p) => $parcela($this->biz->id, $v, $p[0], $p[1], $p[2], 900), [[1, 233.33, '2026-11-19'], [2, 233.33, '2026-12-19'], [3, 233.34, '2027-01-18']]);

    // No dia seguinte ao da venda nada venceu: o cliente abre pedido. Sem olhar as parcelas, os 700,00 contariam como vencidos.
    Carbon::setTestNow('2026-10-21 08:00:00');
    expect(app(\Modules\ComunicacaoVisual\Services\LimiteDoCliente::class)->situacao($this->biz->id, $c))->toMatchArray(['devendo' => 700.0, 'vencido' => 0.0])
        ->and($aprovar($c)[1])->toBeTrue();

    // 20/11: venceu a primeira. Devia ter entrado 200,00 + 233,33 e entrou 200,00 → 233,33 vencidos.
    Carbon::setTestNow('2026-11-20 08:00:00');
    expect($vencido($c))->toBe(233.33);
    expect(fn () => $aprovar($c))->toThrow(DomainException::class, 'R$ '.'233,33 vencidos');
    $pagar($v, 233.33);
    expect($vencido($c))->toBe(0.0)->and($aprovar($c)[1])->toBeTrue();

    // O total da venda mudou: o plano deixa de valer e volta a regra da data da venda + prazo. 950,00 − 433,33 = 516,67.
    DB::table('transactions')->where('id', $v)->update(['final_total' => 950]);
    expect($vencido($c))->toBe(516.67);
    DB::table('transactions')->where('id', $v)->update(['final_total' => 900]);
    expect($vencido($c))->toBe(0.0);

    // Parcela gravada com outra empresa não é plano desta venda (Tier 0): sem plano, 900,00 − 433,33 = 466,67.
    DB::table('sell_parcelas')->where('transaction_id', $v)->delete();
    $parcela($this->outra->id, $v, 1, 466.67, '2027-06-01', 900);
    expect($vencido($c))->toBe(466.67);

    // Entrada que ninguém pagou: venda de 300,00 com uma parcela de 200,00 para 10/01. No dia da venda nada conta; no dia seguinte, os 100,00.
    $d = ($this->cliente)($this->biz->id, 'Cliente sem entrada');
    Carbon::setTestNow('2026-10-20 08:00:00');
    $w = $venda($d, 300);
    $parcela($this->biz->id, $w, 1, 200, '2027-01-10', 300);
    expect($vencido($d))->toBe(0.0);
    Carbon::setTestNow('2026-10-21 08:00:00');
    expect($vencido($d))->toBe(100.0);
    expect(fn () => $aprovar($d))->toThrow(DomainException::class, 'R$ '.'100,00 vencidos');
});

it('UC-CVPED-01 o link só abre com a função ligada, mostra os materiais escolhidos e o preço é o do servidor', function () {
    $lonaDeLa = ($this->material)($this->outra->id, 'Lona', 'lona', 50, 30);
    ($this->ligar)('pedido_internet');
    $url = ($this->api)('PUT', 'pedido-internet', ['materiais' => [$this->lona, $lonaDeLa]])->assertOk()->json('url');
    $path = parse_url($url, PHP_URL_PATH);
    $r = $this->get($path)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('ComunicacaoVisual/PedidoPublico')->has('materiais', 1)->where('materiais.0.id', $this->lona));
    expect(array_keys($r->viewData('page')['props']['materiais'][0]))->toBe(['id', 'nome']);

    $item = ['material_id' => $this->lona, 'largura_m' => 2, 'altura_m' => 1.5, 'quantidade' => 2];
    // 2 × 1,5 × 2 = 6 m² × 50 = 300,00; preço mandado pelo navegador não vale nada
    $this->postJson("{$path}/preco", ['itens' => [$item + ['preco_unitario_m2' => 1]]])->assertOk()->assertExactJson(['itens' => [300], 'total' => 300]);
    $this->postJson("{$path}/preco", ['itens' => [['material_id' => $this->vinil] + $item]])->assertStatus(422);
    $this->postJson("{$path}/preco", ['itens' => [['material_id' => $lonaDeLa] + $item]])->assertStatus(422);
    $this->get('/pedido-cv/'.str_repeat('a', 48))->assertNotFound();
    // Mudar os materiais não troca o link que já está no site da gráfica.
    expect(($this->api)('PUT', 'pedido-internet', ['materiais' => [$this->vinil]])->json('url'))->toBe($url);
    app(RecursosDaGrafica::class)->definir($this->biz->id, 'pedido_internet', false, null);
    $this->get($path)->assertNotFound();
});

it('UC-CVPED-02 o pedido entra como rascunho para conferir, sem OS, sem venda e sem mensagem', function () {
    ($this->ligar)('pedido_internet');
    $path = '/pedido-cv/'.app(PedidoPelaInternet::class)->ajustar($this->biz->id, [$this->lona])['codigo'];
    $corpo = ['itens' => [['material_id' => $this->lona, 'largura_m' => 1, 'altura_m' => 1, 'quantidade' => 1]], 'nome' => 'Cliente da Rua', 'telefone' => '(48) 90000-0000', 'recado' => 'Entrega na portaria'];
    [$os, $vendas] = [DB::table('comvis_os')->count(), DB::table('transactions')->count()];
    $this->postJson($path, $corpo + ['total_visto' => 49.99])->assertStatus(422);
    $this->postJson($path, ['nome' => ''] + $corpo + ['total_visto' => 50])->assertStatus(422);
    $numero = $this->postJson($path, $corpo + ['total_visto' => 50])->assertCreated()->json('numero');

    $o = Orcamento::withoutGlobalScopes()->where('business_id', $this->biz->id)->where('numero', $numero)->firstOrFail(); // SUPERADMIN: sessão pública, sem empresa
    expect([$o->status, (float) $o->total, (bool) $o->pela_internet, $o->contato_id])->toBe(['rascunho', 50.0, true, null])
        ->and($o->observacoes)->toContain('Cliente da Rua')->toContain('90000-0000')->toContain('portaria')
        ->and((int) OrcamentoItem::withoutGlobalScopes()->where('orcamento_id', $o->id)->count())->toBe(1)
        ->and([DB::table('comvis_os')->count(), DB::table('transactions')->count()])->toBe([$os, $vendas]);
});

it('UC-CVPED-04 o orçamento mostra quem pediu e quem já é cliente com o telefone; salvar não apaga', function () {
    ($this->ligar)('pedido_internet');
    $path = '/pedido-cv/'.app(PedidoPelaInternet::class)->ajustar($this->biz->id, [$this->lona])['codigo'];
    $corpo = ['itens' => [['material_id' => $this->lona, 'largura_m' => 1, 'altura_m' => 1, 'quantidade' => 1]], 'nome' => 'Ana, da Padaria', 'telefone' => '(48) 98888-7766', 'recado' => "Com ilhós.\nLigue, telefone 123.", 'total_visto' => 50];
    DB::table('contacts')->where('id', ($this->cliente)($this->outra->id, 'De outra empresa'))->update(['mobile' => '48988887766']);
    $numero = $this->postJson($path, $corpo)->assertCreated()->json('numero');
    $id = (int) DB::table('comvis_orcamentos')->where('business_id', $this->biz->id)->where('numero', $numero)->value('id');
    $quem = fn () => \Modules\ComunicacaoVisual\Http\Controllers\OrcamentoController::paraTela($this->biz->id, $id)['quem_pediu'];
    expect($quem())->toBe(['nome' => 'Ana, da Padaria', 'telefone' => '(48) 98888-7766', 'recado' => "Com ilhós.\nLigue, telefone 123.", 'ja_cliente' => null]);

    DB::table('contacts')->where('id', $ana = ($this->cliente)($this->biz->id, 'Padaria da Ana'))->update(['mobile' => '+55 48 98888-7766']);
    expect($quem()['ja_cliente'])->toBe(['id' => $ana, 'nome' => 'Padaria da Ana', 'celular' => '+55 48 98888-7766']);
    // A calculadora não manda a observação: antes, salvar apagava o nome e o telefone.
    ($this->api)('PUT', "orcamentos/{$id}", ['data_emissao' => '2026-10-20', 'contato_id' => $ana, 'itens' => [['descricao' => 'Lona', 'largura_m' => 1, 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => 50]]])->assertOk();
    expect($quem()['nome'])->toBe('Ana, da Padaria');
    $comum = ($this->orcar)($this->biz->id, [[$this->lona, 1, 50]]);
    expect(\Modules\ComunicacaoVisual\Http\Controllers\OrcamentoController::paraTela($this->biz->id, $comum->id)['quem_pediu'])->toBeNull();
});

it('UC-CVPED-03 robô não grava, e a empresa tem limite de pedidos por dia', function () {
    ($this->ligar)('pedido_internet');
    $path = '/pedido-cv/'.app(PedidoPelaInternet::class)->ajustar($this->biz->id, [$this->lona])['codigo'];
    $corpo = ['itens' => [['material_id' => $this->lona, 'largura_m' => 1, 'altura_m' => 1, 'quantidade' => 1]], 'nome' => 'Fulano', 'telefone' => '48900000000', 'total_visto' => 50];
    $tem = fn () => DB::table('comvis_orcamentos')->where('business_id', $this->biz->id)->where('pela_internet', true)->count();
    $this->postJson($path, $corpo + ['site' => 'http://spam.example'])->assertCreated()->assertExactJson(['numero' => null]);
    expect($tem())->toBe(0);
    $id = $this->postJson($path, $corpo)->assertCreated() ? DB::table('comvis_orcamentos')->where('business_id', $this->biz->id)->where('pela_internet', true)->value('id') : null;
    $linha = (array) DB::table('comvis_orcamentos')->where('id', $id)->first();
    unset($linha['id']);
    foreach (range(1, PedidoPelaInternet::ABERTOS_NO_DIA - 1) as $k) {
        DB::table('comvis_orcamentos')->insert(['numero' => "NET-{$k}"] + $linha);
    }
    $this->postJson($path, $corpo)->assertStatus(422);
    expect($tem())->toBe(PedidoPelaInternet::ABERTOS_NO_DIA);
});
