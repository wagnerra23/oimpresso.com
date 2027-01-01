<?php
// @covers-us US-PCP-036

declare(strict_types=1);

use App\Contracts\Rh\CalendarioDaEmpresa;
use App\Contracts\Rh\LicencasDaEquipe;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Producao\Services\AlocacaoDaEtapa;
use Modules\Producao\Services\SemanaDaProducao;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Distribuir a semana: UC-PCPES-01 a 06 (Pessoas/Index.casos.md). Tenant 98 × 99 (ADR 0358), pelas rotas de verdade.
 * Relógio parado na quinta 15/10/2026, 10:00; turno 08:00–18:00; folga sábado e domingo: os 5 dias úteis vão até 21/10.
 * ⚠️ SKIP em SQLite: leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema MySQL do UltimatePOS.');
    }
    if (! Schema::hasTable('pcp_pessoas') || ! Schema::hasColumn('pcp_programacoes', 'programada_em')) {
        $this->markTestSkipped('pcp_pessoas ausente: migrations não rodaram.');
    }
    Carbon::setTestNow(Carbon::parse('2026-10-15 10:00:00'));
    $this->pacote = true;
    $this->partialMock(ModuleUtil::class, fn ($m) => $m->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($b, $perm) => $perm === 'producao_module' && $this->pacote));
    // RH falso: o teste diz quem está ausente e em que dia; feriado só o que ele marcar.
    $this->rh = (object) ['ausentes' => [], 'feriados' => []];
    app()->instance(LicencasDaEquipe::class, Mockery::mock(LicencasDaEquipe::class, fn ($m) => $m->shouldReceive('conflita')
        ->andReturnUsing(fn ($b, $u, $de, $ate) => collect($this->rh->ausentes[$u] ?? [])->contains(fn ($d) => $d >= $de && $d <= $ate))));
    app()->instance(CalendarioDaEmpresa::class, Mockery::mock(CalendarioDaEmpresa::class, function ($m) {
        $m->shouldReceive('expediente')->andReturn(null);
        $m->shouldReceive('diasNaoUteis')->andReturnUsing(fn () => $this->rh->feriados);
    }));
    $this->B98 = $this->seededTenant();
    $this->b98 = (int) $this->B98->id;
    $this->B99 = $this->seededSupportClientTenant();
    $this->b99 = (int) $this->B99->id;
    DB::table('pcp_turnos')->whereIn('business_id', [$this->b98, $this->b99])->delete();
    $this->gestor = $this->usuarioComPermissoes(['producao.access', 'producao.etapa.mover'], $this->B98);
    $this->ana = $this->usuarioComPermissoes(['producao.access'], $this->B98);
    $this->beto = $this->usuarioComPermissoes(['producao.access'], $this->B98);
    $this->g99 = $this->usuarioComPermissoes(['producao.access', 'producao.etapa.mover'], $this->B99);
});

afterEach(fn () => Carbon::setTestNow());

function dsPosto(int $biz, array $operadores, array $extra = []): int
{
    $id = (int) DB::table('pcp_postos')->insertGetId($extra + ['business_id' => $biz, 'codigo' => 'DS-'.uniqid(), 'nome' => 'Roland', 'setor' => 'Impressão',
        'tipo_custo' => 'maquina', 'custo_hora' => '30.00', 'horas_por_dia' => '10.00', 'created_at' => now(), 'updated_at' => now()]);
    foreach ($operadores as $u) {
        DB::table('pcp_posto_operadores')->insert(['business_id' => $biz, 'posto_id' => $id, 'user_id' => $u, 'created_at' => now(), 'updated_at' => now()]);
    }

    return $id;
}

function dsOs(int $biz, string $prazo = '2026-10-30'): int
{
    $orc = (int) DB::table('comvis_orcamentos')->insertGetId(['business_id' => $biz, 'numero' => 'ORC-DS-'.uniqid(), 'data_emissao' => '2026-10-10', 'created_at' => now(), 'updated_at' => now()]);

    return (int) DB::table('comvis_os')->insertGetId(['business_id' => $biz, 'orcamento_id' => $orc, 'numero' => 'OS-DS'.uniqid(), 'status_etapa' => 'producao',
        'data_prazo' => $prazo, 'valor_total' => 0, 'created_at' => now(), 'updated_at' => now()]);
}

/** Etapa de `$horas`, com a previsão do roteiro em 01/10: ninguém pôs num dia, salvo `programada_em`. */
function dsEtapa(int $biz, int $os, ?int $posto, int $horas, array $extra = []): int
{
    return (int) DB::table('pcp_programacoes')->insertGetId($extra + ['business_id' => $biz, 'os_tipo' => 'comvis_os', 'os_id' => $os, 'posto_id' => $posto, 'bloco' => 1,
        'nome' => 'Imprimir', 'inicio_previsto' => '2026-10-01 08:00:00', 'fim_previsto' => Carbon::parse('2026-10-01 08:00:00')->addHours($horas), 'status' => 'pendente',
        'created_by' => 1, 'created_at' => now(), 'updated_at' => now()]);
}

function dsPost(object $t, object $quem, string $acao, array $dados = [])
{
    return $t->actingAs($quem)->withSession(['user.business_id' => $quem->business_id, 'user.id' => $quem->id, 'business.id' => $quem->business_id])
        ->postJson('/producao/pessoas/distribuicao/'.$acao, $dados);
}

/** @return array<string, mixed> só as etapas deste teste */
function dsPrevia(object $t, array $dados = []): array
{
    return dsPost($t, $t->gestor, 'previa', $dados)->assertOk()->json();
}

function dsItens(array $previa, array $ids): array
{
    return collect($previa['plano'])->whereIn('id', $ids)->map(fn ($p) => ['id' => $p['id'], 'user_id' => $p['user_id'], 'inicio' => $p['inicio']])->values()->all();
}

function dsLinha(int $id): array
{
    return (array) DB::table('pcp_programacoes')->where('id', $id)->first(['user_id', 'inicio_previsto', 'fim_previsto', 'programada_em', 'status']);
}

it('UC-PCPES-01 · a máquina e a pessoa pegam um trabalho por vez, o que vence antes vem primeiro, e nada é gravado', function () {
    $posto = dsPosto($this->b98, [$this->ana->id]);
    $depois = dsEtapa($this->b98, dsOs($this->b98, '2026-10-29'), $posto, 3);
    $antes = dsEtapa($this->b98, dsOs($this->b98, '2026-10-16'), $posto, 3);
    $eventos = DB::table('pcp_eventos')->count();
    $linha = dsLinha($antes);

    $p = collect(dsPrevia($this)['plano'])->keyBy('id');

    // À mão: agora 10:00. A que vence dia 16 faz 10–13; a outra só cabe em seguida, 13–16.
    expect([$p[$antes]['inicio'], $p[$antes]['fim']])->toBe(['2026-10-15 10:00', '2026-10-15 13:00'])
        ->and([$p[$depois]['inicio'], $p[$depois]['fim']])->toBe(['2026-10-15 13:00', '2026-10-15 16:00'])
        ->and($p[$antes]['user_id'])->toBe($this->ana->id);
    expect(dsLinha($antes))->toBe($linha)->and(DB::table('pcp_eventos')->count())->toBe($eventos);
});

it('UC-PCPES-01 · respeita jornada, ausência, feriado, folga, a etapa anterior e o que já tem dia', function () {
    $posto = dsPosto($this->b98, [$this->ana->id]);
    DB::table('pcp_pessoas')->insert(['business_id' => $this->b98, 'user_id' => $this->ana->id, 'inicio' => '08:00', 'fim' => '12:00', 'created_at' => now(), 'updated_at' => now()]);
    $this->rh->ausentes[$this->ana->id] = ['2026-10-16'];
    $this->rh->feriados = ['2026-10-19'];
    // Já marcada na terça às 08:00, 1 h: ocupa a Ana e não entra na prévia.
    $marcada = dsEtapa($this->b98, dsOs($this->b98), dsPosto($this->b98, [$this->ana->id]), 1, ['user_id' => $this->ana->id,
        'inicio_previsto' => '2026-10-20 08:00:00', 'fim_previsto' => '2026-10-20 09:00:00', 'programada_em' => now()]);
    $os = dsOs($this->b98);
    $um = dsEtapa($this->b98, $os, $posto, 3);
    $dois = dsEtapa($this->b98, $os, $posto, 1, ['bloco' => 2, 'nome' => 'Acabamento']);

    $p = collect(dsPrevia($this)['plano'])->keyBy('id');

    // À mão: hoje sobram 2 h (10–12) e precisa de 3; sexta ausente; fim de semana; segunda feriado; terça livre 09–12.
    expect($p[$um]['inicio'])->toBe('2026-10-20 09:00')->and($p[$um]['fim'])->toBe('2026-10-20 12:00')
        ->and($p[$dois]['inicio'])->toBe('2026-10-21 08:00')
        ->and($p->has($marcada))->toBeFalse();
});

it('UC-PCPES-01 · instalação e visita ocupam a pessoa; instalação não é distribuída; posto sem operador fica de fora', function () {
    $posto = dsPosto($this->b98, [$this->ana->id]);
    DB::table('comvis_visitas')->insert(['business_id' => $this->b98, 'tipo' => 'medicao', 'tecnico_id' => $this->ana->id, 'inicio' => '2026-10-15 10:00:00',
        'fim' => '2026-10-15 15:00:00', 'status' => 'agendada', 'created_at' => now(), 'updated_at' => now()]);
    $livre = dsEtapa($this->b98, dsOs($this->b98), $posto, 2);
    $inst = dsEtapa($this->b98, dsOs($this->b98), dsPosto($this->b98, [$this->ana->id], ['setor' => 'Instalação', 'nome' => 'Equipe de rua']), 1);
    $semGente = dsEtapa($this->b98, dsOs($this->b98), dsPosto($this->b98, [], ['nome' => 'Router']), 1);

    $r = dsPrevia($this);

    expect(collect($r['plano'])->firstWhere('id', $livre)['inicio'])->toBe('2026-10-15 15:00')
        ->and(collect($r['plano'])->pluck('id')->contains($inst))->toBeFalse()
        ->and(collect($r['fora'])->firstWhere('id', $semGente)['motivo'])->toBe('Ninguém está marcado para operar Router');
});

it('UC-PCPES-02 · trocar a pessoa vale só para quem faz; tirar deixa a seguinte sem dia', function () {
    $posto = dsPosto($this->b98, [$this->ana->id, $this->beto->id]);
    $os = dsOs($this->b98);
    $um = dsEtapa($this->b98, $os, $posto, 1, ['user_id' => $this->ana->id]);
    $dois = dsEtapa($this->b98, $os, $posto, 1, ['bloco' => 2, 'nome' => 'Acabamento']);

    expect(collect(dsPrevia($this)['plano'])->firstWhere('id', $um)['user_id'])->toBe($this->ana->id);
    $trocada = collect(dsPrevia($this, ['fixos' => [['id' => $um, 'user_id' => $this->beto->id]]])['plano'])->firstWhere('id', $um);
    expect([$trocada['user_id'], $trocada['motivo']])->toBe([$this->beto->id, 'Escolha sua']);
    // CONTROLE: o gestor não opera o posto; a escolha é ignorada.
    expect(collect(dsPrevia($this, ['fixos' => [['id' => $um, 'user_id' => $this->gestor->id]]])['plano'])->firstWhere('id', $um)['user_id'])->toBe($this->ana->id);

    $fora = collect(dsPrevia($this, ['tirados' => [$um]])['fora'])->keyBy('id');
    expect([$fora[$um]['motivo'], $fora[$um]['volta']])->toBe(['Você tirou da prévia', true])
        ->and($fora[$dois]['motivo'])->toBe('Espera Imprimir, que está sem dia');
});

it('UC-PCPES-03 · confirmar grava pessoa, horário, registro e aviso; a segunda vez não programa de novo', function () {
    $id = dsEtapa($this->b98, dsOs($this->b98), dsPosto($this->b98, [$this->ana->id]), 2);
    $itens = dsItens(dsPrevia($this), [$id]);
    $eventos = fn (string $tipo) => DB::table('pcp_eventos')->where('business_id', $this->b98)->where('tipo', $tipo)->where('dados->programacao_id', $id)->get();

    $r = dsPost($this, $this->gestor, 'confirmar', ['etapas' => $itens])->assertOk()->json();

    expect($r['programadas'])->toBe(1)->and($r['recusadas'])->toBe([])
        ->and(dsLinha($id))->toBe(['user_id' => $this->ana->id, 'inicio_previsto' => '2026-10-15 10:00:00', 'fim_previsto' => '2026-10-15 12:00:00',
            'programada_em' => '2026-10-15 10:00:00', 'status' => 'pendente'])
        ->and($eventos(AlocacaoDaEtapa::EV_ALOCADA))->toHaveCount(1)
        ->and($eventos(AlocacaoDaEtapa::EV_AVISO_REPROGRAMADA)->pluck('user_id')->all())->toBe([$this->ana->id]);

    $r2 = dsPost($this, $this->gestor, 'confirmar', ['etapas' => $itens])->assertOk()->json();
    expect([$r2['programadas'], $r2['lote']])->toBe([0, null])
        ->and($r2['recusadas'][0]['motivo'])->toBe('Esta etapa já foi programada, começou ou terminou')
        ->and($eventos(AlocacaoDaEtapa::EV_ALOCADA))->toHaveCount(1);
});

it('UC-PCPES-03 · o que outra pessoa programou depois da prévia é recusado, e o resto entra', function () {
    $posto = dsPosto($this->b98, [$this->ana->id]);
    $a = dsEtapa($this->b98, dsOs($this->b98, '2026-10-16'), $posto, 1);
    $b = dsEtapa($this->b98, dsOs($this->b98, '2026-10-17'), $posto, 1);
    $c = dsEtapa($this->b98, dsOs($this->b98, '2026-10-20'), dsPosto($this->b98, [$this->beto->id]), 1);
    $itens = dsItens(dsPrevia($this), [$a, $b, $c]);
    expect($itens)->toHaveCount(3);

    // No meio, outro gestor põe a primeira exatamente em cima da segunda (11:00).
    app(AlocacaoDaEtapa::class)->alocar($this->b98, $a, $this->gestor, $this->ana->id, '2026-10-15 11:00:00');
    $r = dsPost($this, $this->gestor, 'confirmar', ['etapas' => $itens])->assertOk()->json();

    $nome = trim($this->ana->first_name.' '.$this->ana->last_name);
    expect($r['programadas'])->toBe(1)
        ->and(collect($r['recusadas'])->pluck('motivo', 'id')->all())->toBe([$a => 'Esta etapa já foi programada, começou ou terminou', $b => "{$nome} já tem outro trabalho nessa hora"])
        ->and($r['recusadas'][0]['numero'])->not->toBeNull()
        ->and(dsLinha($a)['inicio_previsto'])->toBe('2026-10-15 11:00:00')
        ->and(dsLinha($b)['programada_em'])->toBeNull()
        ->and(dsLinha($c)['user_id'])->toBe($this->beto->id);
});

it('UC-PCPES-03 · horário inventado no pedido é recusado: fora do turno, no passado e com quem não faz', function () {
    $id = dsEtapa($this->b98, dsOs($this->b98), dsPosto($this->b98, [$this->ana->id]), 2);
    $motivo = fn (int $quem, string $ini) => dsPost($this, $this->gestor, 'confirmar', ['etapas' => [['id' => $id, 'user_id' => $quem, 'inicio' => $ini]]])->assertOk()->json('recusadas.0.motivo');

    expect($motivo($this->ana->id, '2026-10-15 17:00'))->toStartWith('Fica fora do horário de')
        ->and($motivo($this->ana->id, '2026-10-15 08:00'))->toBe('O horário da prévia já passou')
        ->and($motivo($this->ana->id, '2026-10-17 10:00'))->toBe('Esse dia ficou sem expediente ou a pessoa está ausente')
        ->and($motivo($this->beto->id, '2026-10-15 10:00'))->toBe('Quem foi escolhido não faz mais esta etapa')
        ->and(dsLinha($id)['programada_em'])->toBeNull();
});

it('UC-PCPES-03/04 · outra empresa é 404 e nada muda; sem permissão ou sem o pacote é 403 na rota', function () {
    $id = dsEtapa($this->b98, dsOs($this->b98), dsPosto($this->b98, [$this->ana->id]), 2);
    $de99 = dsEtapa($this->b99, dsOs($this->b99), dsPosto($this->b99, [$this->g99->id]), 2);
    $item = ['etapas' => [['id' => $id, 'user_id' => $this->ana->id, 'inicio' => '2026-10-15 10:00']]];

    expect(collect(dsPrevia($this)['plano'])->pluck('id'))->toContain($id)->not->toContain($de99);
    dsPost($this, $this->g99, 'confirmar', $item)->assertNotFound();
    // Uma etapa da outra empresa no meio derruba o pedido inteiro.
    dsPost($this, $this->gestor, 'confirmar', ['etapas' => [$item['etapas'][0], ['id' => $de99, 'user_id' => $this->ana->id, 'inicio' => '2026-10-15 13:00']]])->assertNotFound();
    expect(dsLinha($id)['programada_em'])->toBeNull()->and(dsLinha($de99)['programada_em'])->toBeNull();

    foreach (['previa' => [], 'confirmar' => $item, 'desfazer' => ['lote' => '7b0e9c1e-0f0a-4a55-9a0e-1d6a3c1f0a11']] as $acao => $dados) {
        dsPost($this, $this->ana, $acao, $dados)->assertForbidden();
    }
    $lote = dsPost($this, $this->gestor, 'confirmar', $item)->assertOk()->json('lote');
    dsPost($this, $this->g99, 'desfazer', ['lote' => $lote])->assertNotFound();
    expect(dsLinha($id)['programada_em'])->not->toBeNull();

    $this->pacote = false;
    dsPost($this, $this->gestor, 'previa')->assertForbidden();
});

it('UC-PCPES-04 · desfazer volta o que era, deixa o que já começou, e repetir não muda nada', function () {
    $volta = dsEtapa($this->b98, dsOs($this->b98), dsPosto($this->b98, [$this->ana->id]), 2);
    $comecou = dsEtapa($this->b98, dsOs($this->b98), dsPosto($this->b98, [$this->beto->id]), 1);
    $era = dsLinha($volta);
    $lote = dsPost($this, $this->gestor, 'confirmar', ['etapas' => dsItens(dsPrevia($this), [$volta, $comecou])])->assertOk()->json('lote');
    expect(dsLinha($volta))->not->toBe($era);
    DB::table('pcp_programacoes')->where('id', $comecou)->update(['status' => 'iniciada']);

    $r = dsPost($this, $this->gestor, 'desfazer', ['lote' => $lote])->assertOk()->json();

    expect($r['desfeitas'])->toBe(1)->and(array_column($r['mantidas'], 'motivo'))->toBe(['Já começou ou terminou'])
        ->and(dsLinha($volta))->toBe($era)
        ->and(dsLinha($comecou)['user_id'])->toBe($this->beto->id);
    dsPost($this, $this->gestor, 'desfazer', ['lote' => $lote])->assertOk()->assertExactJson(['desfeitas' => 0, 'mantidas' => []]);
    expect(collect(dsPrevia($this)['plano'])->pluck('id'))->toContain($volta); // volta a contar como sem dia
});

it('UC-PCPES-05 · a semana traz o programado de cada um; quem não coordena vê só a própria linha; nada da outra empresa', function () {
    $os = dsOs($this->b98);
    dsEtapa($this->b98, $os, dsPosto($this->b98, [$this->ana->id]), 1, ['user_id' => $this->ana->id, 'inicio_previsto' => '2026-10-15 08:00:00',
        'fim_previsto' => '2026-10-15 11:00:00', 'programada_em' => now()]);
    // Sobreposta das 10 às 12: as horas ocupadas são 08–12, e não 3 + 2.
    dsEtapa($this->b98, $os, dsPosto($this->b98, [$this->ana->id]), 1, ['user_id' => $this->ana->id, 'inicio_previsto' => '2026-10-15 10:00:00',
        'fim_previsto' => '2026-10-15 12:00:00', 'programada_em' => now()]);
    $previsao = dsEtapa($this->b98, $os, dsPosto($this->b98, [$this->ana->id]), 1, ['user_id' => $this->ana->id, 'inicio_previsto' => '2026-10-16 08:00:00',
        'fim_previsto' => '2026-10-16 09:00:00']);
    $this->rh->ausentes[$this->ana->id] = ['2026-10-14'];

    $s = app(SemanaDaProducao::class);
    $todos = collect($s->tabela($this->b98, Carbon::parse('2026-10-12'), null)['pessoas'])->keyBy('id');
    expect($todos->keys())->toContain($this->ana->id, $this->beto->id)->not->toContain($this->g99->id)
        ->and($todos[$this->ana->id]['ocupado'])->toBe(['2026-10-15' => 240])
        ->and($todos[$this->ana->id]['ausente'])->toBe(['2026-10-14'])
        ->and(array_column($todos[$this->ana->id]['itens'], 'chave'))->not->toContain('e'.$previsao);
    expect(array_column($s->tabela($this->b98, Carbon::parse('2026-10-12'), $this->beto->id)['pessoas'], 'id'))->toBe([$this->beto->id]);
    expect($s->tabela($this->b99, Carbon::parse('2026-10-12'), $this->ana->id)['pessoas'])->toBe([]);
});

it('UC-PCPES-06 · horário e setor: salva, limpa, recusa o fim antes do início, outra empresa e quem não coordena', function () {
    $put = fn (object $quem, int $id, array $d) => $this->actingAs($quem)->withSession(['user.business_id' => $quem->business_id, 'user.id' => $quem->id,
        'business.id' => $quem->business_id])->putJson("/producao/pessoas/{$id}", $d);
    $dela = fn () => (array) DB::table('pcp_pessoas')->where('business_id', $this->b98)->where('user_id', $this->ana->id)->first(['setor', 'inicio', 'fim']);

    $put($this->gestor, $this->ana->id, ['setor' => 'Impressão', 'inicio' => '08:00', 'fim' => '12:00'])->assertRedirect();
    expect($dela())->toBe(['setor' => 'Impressão', 'inicio' => '08:00:00', 'fim' => '12:00:00']);
    $put($this->gestor, $this->ana->id, ['inicio' => '12:00', 'fim' => '08:00'])->assertStatus(422)->assertJsonValidationErrors('fim');
    $put($this->gestor, $this->ana->id, ['inicio' => '12:00'])->assertStatus(422);
    $put($this->g99, $this->ana->id, ['inicio' => '01:00', 'fim' => '02:00'])->assertNotFound();
    $put($this->beto, $this->ana->id, ['inicio' => '01:00', 'fim' => '02:00'])->assertForbidden();
    expect($dela()['inicio'])->toBe('08:00:00');
    // Campo que não veio não é campo em branco: o setor fica, e meio horário é recusado.
    $put($this->gestor, $this->ana->id, ['inicio' => '08:00', 'fim' => '12:00'])->assertRedirect();
    $put($this->gestor, $this->ana->id, ['inicio' => null])->assertStatus(422);
    expect($dela())->toBe(['setor' => 'Impressão', 'inicio' => '08:00:00', 'fim' => '12:00:00']);
    $put($this->gestor, $this->ana->id, ['setor' => null, 'inicio' => null, 'fim' => null])->assertRedirect();
    expect($dela())->toBe(['setor' => null, 'inicio' => null, 'fim' => null])
        ->and(DB::table('pcp_pessoas')->where('user_id', $this->ana->id)->count())->toBe(1);

    // O setor desempata: Beto é do setor do posto, e a Ana (id menor) não.
    $put($this->gestor, $this->beto->id, ['setor' => 'Impressão'])->assertRedirect();
    $id = dsEtapa($this->b98, dsOs($this->b98), dsPosto($this->b98, [$this->ana->id, $this->beto->id]), 1);
    expect(collect(dsPrevia($this)['plano'])->firstWhere('id', $id)['user_id'])->toBe($this->beto->id);
});
