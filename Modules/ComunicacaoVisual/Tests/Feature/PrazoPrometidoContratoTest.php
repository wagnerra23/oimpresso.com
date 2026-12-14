<?php
// @covers-us US-COMVIS-003

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Http\Controllers\AgendaController;
use Modules\ComunicacaoVisual\Http\Controllers\OrcamentoController;
use Modules\ComunicacaoVisual\Http\Controllers\OrdemController;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Services\OrcamentoViraOs;
use Tests\Support\WithSeededTenant;

/**
 * Prazo de entrega prometido ao cliente: orçamento → OS → lista de OS e agenda.
 *
 * Âncora: CASOS-REAIS-EXTREME.md CR-EXT-08 ("Preciso para dia 14") + perfil 03-extreme-grafica
 * (prazo prometido formal em 91% das vendas) + SPEC US-COMVIS-003 ("saber onde cada OS está + prazo").
 * Contratos: Index.casos.md UC-CVPRZ-01/02 · Ordens.casos.md UC-CVPRZ-03/04 · Agenda.casos.md UC-CVPRZ-05.
 *
 * Valor: o prazo não entra em conta nenhuma — o total do orçamento é o mesmo com e sem prazo (UC-CVPRZ-01).
 * Tenant 98 contra 99 (ADR 0358). Nunca biz=4. "Hoje" fixo em 2026-12-07.
 * ⚠️ SKIP em SQLite: leia assertions, não "0 failed" (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('comvis_orcamentos', 'data_prazo')) {
        $this->markTestSkipped('Requer MySQL com comvis_orcamentos.data_prazo migrada.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    Carbon::setTestNow('2026-12-07 08:00:00');
    $this->operador = $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.orcamento.create', 'comvis.os.update_status'], $this->biz);
    $this->os = fn (int $biz, string $etapa, ?string $prazo) => DB::table('comvis_os')->insertGetId([
        'business_id' => $biz, 'numero' => 'PRZ-'.substr(uniqid(), -10), 'status_etapa' => $etapa,
        'data_prazo' => $prazo, 'valor_total' => 100, 'created_at' => now(), 'updated_at' => now(),
    ]);
});

afterEach(fn () => Carbon::setTestNow());

function cvPrzSessao($t): void
{
    $t->actingAs($t->operador);
    session(['user.business_id' => $t->biz->id, 'business.id' => $t->biz->id, 'user.id' => $t->operador->id]);
}

function cvPrzPayload(array $extra = []): array
{
    return $extra + [
        'data_emissao' => '2026-12-07',
        'itens' => [['descricao' => 'Placa ACM', 'largura_m' => 2, 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => 100]],
    ];
}

/** Lista de OS pela tela (visita parcial que pede só as props deferidas). */
function cvPrzOrdens($t, array $query = []): array
{
    cvPrzSessao($t);
    $request = Request::create('/comunicacao-visual/ordens', 'GET', $query);
    $request->headers->set('X-Inertia', 'true');
    $request->headers->set('X-Inertia-Partial-Component', 'ComunicacaoVisual/Ordens');
    $request->headers->set('X-Inertia-Partial-Data', 'ordens,contagem,filtros');
    app()->instance('request', $request);
    $resposta = app()->call([app(OrdemController::class), 'index']);

    return json_decode($resposta->toResponse($request)->getContent(), true)['props'];
}

it('UC-CVPRZ-01 · o orçamento grava o prazo prometido, reabre com ele, e o total não muda', function () {
    cvPrzSessao($this);
    $com = $this->postJson('/comunicacao-visual/api/orcamentos', cvPrzPayload(['data_prazo' => '2026-12-14']))->assertStatus(201)->json('id');
    $sem = $this->postJson('/comunicacao-visual/api/orcamentos', cvPrzPayload())->assertStatus(201)->json('id');

    // À mão: 2,00 m² × 100 = 200,00 com e sem prazo.
    $total = fn (int $id) => number_format((float) DB::table('comvis_orcamentos')->where('id', $id)->value('total'), 2, '.', '');
    expect($total($com))->toBe('200.00')->and($total($sem))->toBe('200.00')
        ->and((string) DB::table('comvis_orcamentos')->where('id', $com)->value('data_prazo'))->toStartWith('2026-12-14')
        ->and(DB::table('comvis_orcamentos')->where('id', $sem)->value('data_prazo'))->toBeNull()
        ->and(OrcamentoController::paraTela($this->biz->id, (int) $com)['data_prazo'])->toBe('2026-12-14')
        ->and(OrcamentoController::paraTela($this->biz->id, (int) $sem)['data_prazo'])->toBeNull();

    // Prazo antes da data do orçamento é recusado em PT-BR, e nada é gravado.
    $antes = DB::table('comvis_orcamentos')->where('business_id', $this->biz->id)->count();
    $this->postJson('/comunicacao-visual/api/orcamentos', cvPrzPayload(['data_prazo' => '2026-12-01']))
        ->assertStatus(422)->assertJsonValidationErrors('data_prazo');
    expect(DB::table('comvis_orcamentos')->where('business_id', $this->biz->id)->count())->toBe($antes);
});

it('UC-CVPRZ-02 · aprovar o orçamento passa o prazo prometido para a OS', function () {
    $calc = app(OrcamentoCalculator::class)->calcular(cvPrzPayload(['data_prazo' => '2026-12-14']), $this->biz->id);
    $orc = app(OrcamentoGravador::class)->gravar($this->biz->id, $calc, 'enviado');
    [$os] = app(OrcamentoViraOs::class)->aprovar($this->biz->id, (int) $orc->id);

    expect((string) DB::table('comvis_os')->where('id', $os->id)->value('data_prazo'))->toStartWith('2026-12-14')
        ->and(number_format((float) DB::table('comvis_os')->where('id', $os->id)->value('valor_total'), 2, '.', ''))->toBe('200.00');

    // Orçamento sem prazo gera OS sem prazo.
    $orc2 = app(OrcamentoGravador::class)->gravar($this->biz->id, app(OrcamentoCalculator::class)->calcular(cvPrzPayload(), $this->biz->id), 'enviado');
    [$os2] = app(OrcamentoViraOs::class)->aprovar($this->biz->id, (int) $orc2->id);
    expect(DB::table('comvis_os')->where('id', $os2->id)->value('data_prazo'))->toBeNull();
});

it('UC-CVPRZ-03 · "Atrasadas" traz só as OS em aberto com o prazo passado, desta empresa, as mais atrasadas primeiro', function () {
    $muitoAtrasada = ($this->os)($this->biz->id, 'producao', '2026-12-01');
    $atrasada = ($this->os)($this->biz->id, 'arte', '2026-12-05');
    $hoje = ($this->os)($this->biz->id, 'arte', '2026-12-07');
    $semPrazo = ($this->os)($this->biz->id, 'arte', null);
    $entregue = ($this->os)($this->biz->id, 'concluida', '2026-12-01');
    $daOutra = ($this->os)($this->outra->id, 'arte', '2026-12-01');

    $props = cvPrzOrdens($this, ['atrasadas' => '1']);
    $ids = collect($props['ordens'])->pluck('id')->all();
    $meus = array_values(array_intersect($ids, [$muitoAtrasada, $atrasada, $hoje, $semPrazo, $entregue, $daOutra]));

    expect($meus)->toBe([$muitoAtrasada, $atrasada])
        ->and($props['filtros']['atrasadas'])->toBeTrue()
        ->and($props['contagem']['atrasadas'])->toBeGreaterThanOrEqual(2);
});

it('UC-CVPRZ-04 · ordenar pelo prazo põe o que vence antes em cima e quem não tem prazo no fim', function () {
    $dia20 = ($this->os)($this->biz->id, 'arte', '2026-12-20');
    $semPrazo = ($this->os)($this->biz->id, 'arte', null);
    $dia10 = ($this->os)($this->biz->id, 'producao', '2026-12-10');

    $meus = fn (array $props) => array_values(array_intersect(collect($props['ordens'])->pluck('id')->all(), [$dia20, $semPrazo, $dia10]));

    expect($meus(cvPrzOrdens($this, ['ordem' => 'prazo'])))->toBe([$dia10, $dia20, $semPrazo])
        // Padrão sem pedir ordem: mais nova primeiro (comportamento anterior preservado).
        ->and($meus(cvPrzOrdens($this)))->toBe([$dia10, $semPrazo, $dia20]);
    $linha = collect(cvPrzOrdens($this, ['ordem' => 'prazo'])['ordens'])->firstWhere('id', $dia10);
    expect($linha['prazo'])->toBe('2026-12-10');
});

it('UC-CVPRZ-05 · na agenda, a OS a agendar vem com o prazo e a que vence antes aparece primeiro', function () {
    $dia20 = ($this->os)($this->biz->id, 'instalacao', '2026-12-20');
    $semPrazo = ($this->os)($this->biz->id, 'instalacao', null);
    $dia09 = ($this->os)($this->biz->id, 'entrega', '2026-12-09');
    $daOutra = ($this->os)($this->outra->id, 'instalacao', '2026-12-08');

    cvPrzSessao($this);
    $request = Request::create('/comunicacao-visual/agenda', 'GET');
    $request->headers->set('X-Inertia', 'true');
    app()->instance('request', $request);
    $props = json_decode(app()->call([app(AgendaController::class), 'index'])->toResponse($request)->getContent(), true)['props'];

    $lista = collect($props['os']);
    $meus = array_values(array_intersect($lista->pluck('id')->all(), [$dia20, $semPrazo, $dia09, $daOutra]));
    expect($meus)->toBe([$dia09, $dia20, $semPrazo])
        ->and($lista->firstWhere('id', $dia09)['prazo'])->toBe('2026-12-09')
        ->and($lista->firstWhere('id', $semPrazo)['prazo'])->toBeNull();
});
