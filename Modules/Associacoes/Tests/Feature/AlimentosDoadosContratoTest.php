<?php

declare(strict_types=1);
// @covers-us US-ASSOC-061
// Alimento doado com validade e cesta entregue (UC-ASSOCV-45..50). Tudo fictício, empresa 98 contra a 99.

use App\Services\Funcoes\FuncoesDaEmpresa;
use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Services\AlimentosDoados;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\AvisosDaGestao;

uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('assoc_cesta_entregas') || ! Schema::hasTable('empresa_funcoes')) {
        $this->markTestSkipped('Exige MySQL com as migrations das associações (ADR 0358).');
    }
    $this->withoutVite();
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    $this->travelTo(Carbon::parse('2027-03-08 09:00:00'));
    $this->t98 = $this->seededTenant();
    $this->t99 = $this->seededSupportClientTenant();
    $this->b = (int) $this->t98->id;
    $f = Mockery::mock(ModuleUtil::class)->makePartial();
    $f->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn ($b, $p) => $p === AssociacoesAcesso::PACOTE);
    app()->instance(ModuleUtil::class, $f);
    Associacao::withoutGlobalScopes()->where('business_id', $this->b)->update(['situacao' => 'desligada']); // SUPERADMIN: só a associação do teste fica ativa.
    foreach ([$this->b, (int) $this->t99->id] as $biz) {
        Associacao::withoutGlobalScopes()->create(['business_id' => $biz, 'nome' => 'Associação Fixture '.uniqid(), 'cidade' => 'Cidade Fixture', 'mensalidade_valor' => 30, 'mensalidade_dia' => 10]); // SUPERADMIN: fixture.
    }
    $this->perms = [AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR, AlimentosDoados::PERMISSAO, AlimentosDoados::PERMISSAO_FAMILIAS];
    $this->entrar = function (User $u) {
        $this->actingAs($u);
        session(['user.business_id' => (int) $u->business_id, 'user.id' => (int) $u->id]);
    };
    $this->u = $this->usuarioComPermissoes($this->perms, $this->t98);
    ($this->entrar)($this->u);
    $this->ligar = fn (int $biz) => app(FuncoesDaEmpresa::class)->definir($biz, 'associacoes', 'alimentos', true, [], (int) $this->u->id);
    $this->s = app(AlimentosDoados::class);
    $this->acao = function (string $url, array $d = []) {
        $r = $this->from('/associacoes/gestao/alimentos')->post('/associacoes/gestao/alimentos'.$url, $d);
        expect($r->status())->toBeLessThan(500, $r->status().' '.$r->exception?->getMessage());

        return $r;
    };
    $this->tela = function () {
        $v = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        $r = $this->get('/associacoes/gestao/alimentos', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $v])->assertOk()->json('props.tela');
        $this->flushHeaders();

        return $r;
    };
    $this->arroz = fn () => $this->s->cadastrar($this->b, (int) $this->u->id, 'Arroz 1 kg '.uniqid());
    $this->doar = fn (int $a, int $q, ?string $val, string $d = 'Mercado Fixture') => $this->s->receber($this->b, (int) $this->u->id, $a, $q, $val, $d);
    $this->familia = fn (string $n = 'Família Fixture') => $this->s->cadastrarFamilia($this->b, (int) $this->u->id, $n.' '.uniqid(), '48999990000', 4);
    $this->cesta = function (int $a, int $q = 2) {
        $c = $this->s->criarCesta($this->b, (int) $this->u->id, 'Básica '.uniqid());
        $this->s->porItem($this->b, $c, $a, $q);

        return $c;
    };
    /** Dois caminhos: o saldo da filial e a soma dos lotes. */
    $this->saldo = fn (int $a) => (float) DB::table('assoc_alimentos as a')->join('variation_location_details as v', 'v.variation_id', '=', 'a.variation_id')->where('a.id', $a)->sum('v.qty_available');
    $this->lote = fn (int $e) => (float) DB::table('assoc_alimento_entradas as e')->join('purchase_lines as l', 'l.id', '=', 'e.purchase_line_id')->where('e.id', $e)->value(DB::raw('l.quantity - l.quantity_sold - l.quantity_adjusted - l.quantity_returned - l.mfg_quantity_used'));
});

it('UC-ASSOCV-45 · 120 pacotes, 10 vencidos e 40 cestas de 2 deixam 30, no saldo e nos lotes', function () {
    ($this->ligar)($this->b);
    $a = ($this->arroz)();
    $velho = ($this->doar)($a, 10, '2027-03-10');
    $novo = ($this->doar)($a, 110, '2027-12-31');
    expect(($this->saldo)($a))->toEqualWithDelta(120, 0.0001);

    $this->travelTo(Carbon::parse('2027-03-11 09:00:00'));
    ($this->acao)("/entradas/{$velho}/retirar", ['motivo' => 'vencido'])->assertSessionHasNoErrors();
    expect(($this->saldo)($a))->toEqualWithDelta(110, 0.0001)->and(($this->lote)($velho))->toEqualWithDelta(0, 0.0001);

    $c = ($this->cesta)($a);
    foreach (range(1, 40) as $i) {
        $this->s->entregar($this->b, (int) $this->u->id, ($this->familia)("Família {$i}"), $c, false);
    }
    expect(($this->saldo)($a))->toEqualWithDelta(30, 0.0001)
        ->and(($this->lote)($velho) + ($this->lote)($novo))->toEqualWithDelta(30, 0.0001);
    $l = collect($this->s->alimentos($this->b, 30))->firstWhere('id', $a);
    expect($l['recebido'] - $l['perdido'] - $l['entregue'])->toEqualWithDelta(30, 0.0001)->and($l['estoque'])->toEqualWithDelta(30, 0.0001)
        ->and([$l['recebido'], $l['perdido'], $l['entregue']])->toEqual([120.0, 10.0, 80.0]);
    // O doador recebe a conta, sem nome de família.
    $texto = $this->s->prestacao($this->b, $novo, 2027);
    expect($texto)->toContain('recebemos 120, entregamos 80, perdemos 10, restam 30')->toContain('40 famílias')->not->toContain('Família 1');
});

it('UC-ASSOCV-46 · sai primeiro o que vence antes, sem data por último, e vencido não entra em cesta', function () {
    ($this->ligar)($this->b);
    $a = ($this->arroz)();
    $semData = ($this->doar)($a, 5, null);
    $longe = ($this->doar)($a, 5, '2027-12-31');
    $perto = ($this->doar)($a, 3, '2027-04-01');
    $vence = ($this->doar)($a, 4, '2027-03-09');
    $this->travelTo(Carbon::parse('2027-03-10 09:00:00'));
    $c = ($this->cesta)($a, 4);
    $f = ($this->familia)();
    ($this->acao)("/familias/{$f}/entregar", ['cesta_id' => $c])->assertSessionHasNoErrors();
    expect(array_map(fn ($e) => ($this->lote)($e), [$vence, $perto, $longe, $semData]))->toEqual([4.0, 0.0, 4.0, 5.0]);

    // Restam 13 no saldo, mas 4 estão vencidos: cesta de 10 é recusada e nada sai.
    ($this->acao)('/familias/'.($this->familia)().'/entregar', ['cesta_id' => ($this->cesta)($a, 10)])->assertSessionHasErrors('geral');
    expect(($this->saldo)($a))->toEqualWithDelta(13, 0.0001);
    ($this->acao)('/entradas', ['alimento_id' => $a, 'quantidade' => 1, 'validade' => '2027-03-09', 'doador' => 'Mercado Fixture'])->assertSessionHasErrors('geral');
    ($this->acao)("/entradas/{$longe}/retirar", ['motivo' => 'vencido'])->assertSessionHasErrors('geral');
});

it('UC-ASSOCV-47 · a segunda cesta no mês pede autorização e motivo; no mês seguinte sai de novo', function () {
    ($this->ligar)($this->b);
    $a = ($this->arroz)();
    ($this->doar)($a, 20, '2027-12-31');
    $c = ($this->cesta)($a);
    $f = ($this->familia)();
    ($this->acao)("/familias/{$f}/entregar", ['cesta_id' => $c, 'quem_recebeu' => 'Primeira'])->assertSessionHasNoErrors();
    ($this->acao)("/familias/{$f}/entregar", ['cesta_id' => $c, 'motivo' => 'eu quero'])->assertSessionHasErrors('geral');
    expect(($this->saldo)($a))->toEqualWithDelta(18, 0.0001);

    ($this->entrar)($this->usuarioComPermissoes([...$this->perms, AlimentosDoados::PERMISSAO_AUTORIZAR], $this->t98));
    ($this->acao)("/familias/{$f}/entregar", ['cesta_id' => $c, 'motivo' => ''])->assertSessionHasErrors('geral');
    ($this->acao)("/familias/{$f}/entregar", ['cesta_id' => $c, 'motivo' => 'Perdeu a casa'])->assertSessionHasNoErrors();
    expect(($this->saldo)($a))->toEqualWithDelta(16, 0.0001)
        ->and(DB::table('assoc_cesta_entregas')->where('familia_id', $f)->whereNotNull('autorizada_por')->count())->toBe(1);

    ($this->entrar)($this->u);
    $this->travelTo(Carbon::parse('2027-04-01 09:00:00'));
    ($this->acao)("/familias/{$f}/entregar", ['cesta_id' => $c])->assertSessionHasNoErrors();
    expect(($this->saldo)($a))->toEqualWithDelta(14, 0.0001);
});

it('UC-ASSOCV-48 · clique repetido grava uma vez, e cancelar devolve aos mesmos lotes uma vez só', function () {
    ($this->ligar)($this->b);
    $a = ($this->arroz)();
    $doacao = ['alimento_id' => $a, 'quantidade' => 6, 'validade' => '2027-06-30', 'doador' => 'Mercado Fixture', '_chave' => 'abc'];
    ($this->acao)('/entradas', $doacao)->assertSessionHasNoErrors();
    ($this->acao)('/entradas', $doacao);
    expect(($this->saldo)($a))->toEqualWithDelta(6, 0.0001);
    $e1 = (int) DB::table('assoc_alimento_entradas')->where('alimento_id', $a)->value('id');
    $e2 = ($this->doar)($a, 6, '2027-07-31');

    $f = ($this->familia)();
    $entrega = $this->s->entregar($this->b, (int) $this->u->id, $f, ($this->cesta)($a, 8), false);
    expect([($this->lote)($e1), ($this->lote)($e2)])->toEqual([0.0, 4.0]);
    ($this->acao)("/entradas/{$e2}/cancelar")->assertSessionHasErrors('geral');

    ($this->acao)("/entregas/{$entrega}/cancelar")->assertSessionHasNoErrors();
    ($this->acao)("/entregas/{$entrega}/cancelar")->assertSessionHasErrors('geral');
    expect([($this->lote)($e1), ($this->lote)($e2)])->toEqual([6.0, 6.0])->and(($this->saldo)($a))->toEqualWithDelta(12, 0.0001);

    // Cancelada não conta como cesta do mês, e a doação intacta pode ser cancelada.
    $nova = $this->s->entregar($this->b, (int) $this->u->id, $f, ($this->cesta)($a, 1), false);
    ($this->acao)("/entregas/{$nova}/confirmar", ['quem_recebeu' => 'Filha'])->assertSessionHasNoErrors();
    ($this->acao)("/entregas/{$nova}/confirmar", ['quem_recebeu' => 'Outra'])->assertSessionHasErrors('geral');
    ($this->acao)("/entradas/{$e2}/cancelar")->assertSessionHasNoErrors();
    expect(($this->saldo)($a))->toEqualWithDelta(5, 0.0001)->and(($this->lote)($e2))->toEqualWithDelta(0, 0.0001);
});

it('UC-ASSOCV-49 · desligada não existe; a vizinha e quem não tem a permissão são recusados na rota', function () {
    $a = ($this->arroz)();
    $e = ($this->doar)($a, 6, '2027-06-30');
    $f = ($this->familia)('Família Sigilo');
    $c = ($this->cesta)($a);
    $entrega = $this->s->entregar($this->b, (int) $this->u->id, $f, $c, false);
    $rotas = ['' => ['nome' => 'Feijão'], '/entradas' => ['alimento_id' => $a, 'quantidade' => 1, 'doador' => 'X'], "/entradas/{$e}/retirar" => ['motivo' => 'estragado'], "/entradas/{$e}/cancelar" => [], "/entradas/{$e}/prestacao" => ['ano' => 2027], '/cestas' => ['nome' => 'Outra'],
        "/cestas/{$c}/itens" => ['alimento_id' => $a, 'quantidade' => 3], '/familias' => ['nome' => 'Nova'], "/familias/{$f}/entregar" => ['cesta_id' => $c], "/familias/{$f}/encerrar" => [], "/entregas/{$entrega}/confirmar" => ['quem_recebeu' => 'X'], "/entregas/{$entrega}/cancelar" => []];
    $foto = fn () => [($this->saldo)($a), DB::table('assoc_cesta_entregas')->where('business_id', $this->b)->count(), DB::table('assoc_familias')->where('business_id', $this->b)->count(), DB::table('assoc_alimentos')->where('business_id', $this->b)->count(), DB::table('assoc_cesta_itens')->where('cesta_id', $c)->value('quantidade')];
    $antes = $foto();

    // Desligada.
    $this->get('/associacoes/gestao/alimentos')->assertNotFound();
    foreach ($rotas as $url => $d) {
        ($this->acao)($url, $d)->assertNotFound();
    }
    expect(app(AvisosDaGestao::class)->itens($this->u, $this->b))->toBe([]);

    // Ligada, sem permissão: nem quem edita a associação.
    ($this->ligar)($this->b);
    ($this->entrar)($this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->t98));
    $this->get('/associacoes/gestao/alimentos')->assertForbidden();
    foreach ($rotas as $url => $d) {
        ($this->acao)($url, $d)->assertForbidden();
    }

    // Quem só recebe alimento não vê nem atende família.
    ($this->entrar)($this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AlimentosDoados::PERMISSAO], $this->t98));
    $t = ($this->tela)();
    expect(json_encode($t, JSON_UNESCAPED_UNICODE))->not->toContain('Sigilo')->and(collect($t['blocos'])->pluck('id')->filter()->values()->all())->toBe(['lotes', 'alimentos']);
    ($this->acao)("/familias/{$f}/entregar", ['cesta_id' => $c])->assertForbidden();

    // A vizinha, com tudo ligado do lado dela.
    ($this->ligar)((int) $this->t99->id);
    ($this->entrar)($this->usuarioComPermissoes([...$this->perms, AlimentosDoados::PERMISSAO_AUTORIZAR], $this->t99));
    expect(json_encode(($this->tela)(), JSON_UNESCAPED_UNICODE))->not->toContain('Sigilo');
    foreach (["/entradas/{$e}/retirar", "/entradas/{$e}/cancelar", "/entradas/{$e}/prestacao", "/cestas/{$c}/itens", "/familias/{$f}/entregar", "/familias/{$f}/encerrar", "/entregas/{$entrega}/confirmar", "/entregas/{$entrega}/cancelar"] as $url) {
        ($this->acao)($url, $rotas[$url])->assertNotFound();
    }
    ($this->acao)('/entradas', $rotas['/entradas'])->assertSessionHasErrors('geral');
    expect($foto())->toEqual($antes);
});

it('UC-ASSOCV-50 · nome da família só na tela de quem atende, e o Início avisa o que vence com a quantidade', function () {
    ($this->ligar)($this->b);
    $a = ($this->arroz)();
    ($this->doar)($a, 6, '2027-03-20');
    $f = ($this->familia)('Família Sigilo');
    $this->s->entregar($this->b, (int) $this->u->id, $f, ($this->cesta)($a), false, '', 'Vizinha Sigilo');
    $cru = json_encode([DB::table('assoc_familias')->where('id', $f)->first(), DB::table('assoc_cesta_entregas')->where('familia_id', $f)->first(), DB::table('transactions')->where('business_id', $this->b)->where('type', 'stock_adjustment')->orderByDesc('id')->first(), DB::table('assoc_trilha')->where('business_id', $this->b)->get()], JSON_UNESCAPED_UNICODE);
    expect($cru)->not->toContain('Sigilo');
    $familias = collect(($this->tela)()['blocos'])->firstWhere('id', 'familias')['linhas'];
    expect(collect($familias)->firstWhere('id', $f)['nome'])->toContain('Família Sigilo');

    $avisos = collect(app(AvisosDaGestao::class)->itens($this->u, $this->b))->keyBy('chave');
    expect($avisos['alimento_vencendo']['titulo'])->toContain('4 alimentos vencem');
    $this->travelTo(Carbon::parse('2027-03-21 09:00:00'));
    expect(collect(app(AvisosDaGestao::class)->itens($this->u, $this->b))->firstWhere('chave', 'alimento_vencido')['titulo'])->toContain('4 alimentos vencidos');
});
