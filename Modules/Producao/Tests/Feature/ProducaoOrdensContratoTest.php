<?php

declare(strict_types=1);
// Cobre UC-PCOS-01..04 (Modules/Producao/Resources/js/Pages/Producao/Ordens/Index.casos.md): lista geral de
// Ordens de Serviço, decisão [W] 2026-12-21. Fonte do caso: protótipo os-page.jsx + a decisão, não o código.

use App\Services\FeatureFlagService;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Producao\Http\Controllers\OrdensController;
use Modules\Producao\Services\ProcessoDaOrdem;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Tenant 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite: leia assertions, não "0 failed" (LC-13). */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema MySQL do UltimatePOS.');
    }
    if (! Schema::hasTable('pcp_ordens') || ! Schema::hasTable('comvis_os')) {
        $this->markTestSkipped('pcp_ordens ou comvis_os ausentes nesta lane.');
    }
    $this->pacotes = ['producao_module', 'comunicacao_visual_module'];
    $this->flagLigada = true;
    $this->partialMock(ModuleUtil::class, fn ($m) => $m->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($b, $perm) => in_array($perm, $this->pacotes, true)));
    $this->partialMock(FeatureFlagService::class, function ($m) {
        $m->shouldReceive('isOn')->byDefault()->passthru();
        $m->shouldReceive('isOn')->withSomeOfArgs(OrdensController::FLAG)->andReturnUsing(fn () => $this->flagLigada);
    });
    $this->B98 = $this->seededTenant();
    $this->b98 = (int) $this->B98->id;
    $this->B99 = $this->seededSupportClientTenant();
    $this->b99 = (int) $this->B99->id;
    $this->gestor = $this->usuarioComPermissoes(['producao.access', 'comvis.os.view', 'sell.view'], $this->B98);
    $this->semValor = $this->usuarioComPermissoes(['producao.access', 'comvis.os.view'], $this->B98);
    $this->soCv = $this->usuarioComPermissoes(['comvis.os.view'], $this->B98);
    $this->g99 = $this->usuarioComPermissoes(['producao.access', 'comvis.os.view', 'sell.view'], $this->B99);
});

function ordContato(int $biz, int $user, string $nome): int
{
    return (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => $nome, 'mobile' => '48999990000',
        'contact_status' => 'active', 'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
}

/** OS por item com venda real (preço 120 × 3) na etapa FSM `$chave`. */
function ordPcp($t, int $biz, int $user, string $chave, ?string $prazo, int $responsavel): int
{
    $proc = app(ProcessoDaOrdem::class)->garantir($biz);
    $stage = (int) DB::table('sale_process_stages')->where('process_id', $proc->id)->where('key', $chave)->value('id');
    $unit = (int) DB::table('units')->insertGetId(['business_id' => $biz, 'actual_name' => 'Unidade OS', 'short_name' => 'UO', 'allow_decimal' => 1,
        'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
    $prod = (int) DB::table('products')->insertGetId(['business_id' => $biz, 'name' => 'Fachada ACM '.uniqid(), 'type' => 'single', 'unit_id' => $unit,
        'tax_type' => 'exclusive', 'sku' => 'ORD-'.uniqid(), 'barcode_type' => 'C128', 'enable_stock' => 0, 'alert_quantity' => 0,
        'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
    $tx = (int) DB::table('transactions')->insertGetId(['business_id' => $biz, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due',
        'contact_id' => ordContato($biz, $user, 'Cliente PCP '.$biz), 'invoice_no' => 'ORD-'.uniqid(), 'transaction_date' => now(),
        'final_total' => 360, 'total_before_tax' => 360, 'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
    $linha = (int) DB::table('transaction_sell_lines')->insertGetId(['transaction_id' => $tx, 'product_id' => $prod, 'variation_id' => 0,
        'quantity' => 3, 'unit_price' => 110, 'unit_price_inc_tax' => 120, 'created_at' => now(), 'updated_at' => now()]);

    return (int) DB::table('pcp_ordens')->insertGetId(['business_id' => $biz, 'transaction_id' => $tx, 'transaction_sell_line_id' => $linha,
        'product_id' => $prod, 'quantidade' => '3.0000', 'current_stage_id' => $stage, 'prazo_prometido' => $prazo,
        'funcionario_id' => $responsavel, 'created_at' => now(), 'updated_at' => now()]);
}

function ordCv(int $biz, int $user, string $etapa, ?string $prazo): int
{
    $orc = (int) DB::table('comvis_orcamentos')->insertGetId(['business_id' => $biz, 'numero' => 'ORC-ORD-'.uniqid(),
        'contato_id' => ordContato($biz, $user, 'Cliente CV '.$biz), 'data_emissao' => '2026-12-01', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('comvis_orcamento_itens')->insert(['business_id' => $biz, 'orcamento_id' => $orc, 'descricao' => 'Lona 440 g',
        'largura_m' => '3.000', 'altura_m' => '2.000', 'quantidade' => 1, 'area_m2' => '6.000', 'ordem' => 1, 'created_at' => now(), 'updated_at' => now()]);

    return (int) DB::table('comvis_os')->insertGetId(['business_id' => $biz, 'orcamento_id' => $orc, 'numero' => 'OS-ORD'.random_int(10000, 99999),
        'status_etapa' => $etapa, 'data_prazo' => $prazo, 'valor_total' => '480.00', 'responsavel_producao_id' => $user,
        'created_at' => now(), 'updated_at' => now()]);
}

/** Prop deferida pedida como o browser pede (X-Inertia + X-Requested-With), com sessão nova. */
function ordLista($t, $user): array
{
    $t->flushSession();
    $t->actingAs($user);
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->get('/producao/ordens', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao,
        'X-Inertia-Partial-Data' => 'ordens', 'X-Inertia-Partial-Component' => 'Producao/Ordens/Index']);
    $r->assertOk();

    return collect((array) $r->json('props.ordens'))->keyBy(fn ($o) => $o['tipo'].':'.$o['id'])->all();
}

it('UC-PCOS-01 · lista as OS da Produção e da CV da empresa, sem as da outra, prazo mais cedo em cima', function () {
    $amanha = now()->addDay()->toDateString();
    $semana = now()->addDays(7)->toDateString();
    $op = ordPcp($this, $this->b98, (int) $this->gestor->id, 'em_execucao', $semana, (int) $this->gestor->id);
    $cv = ordCv($this->b98, (int) $this->gestor->id, 'producao', $amanha);
    $de99 = ordCv($this->b99, (int) $this->g99->id, 'producao', $amanha);

    $lista = ordLista($this, $this->gestor);
    expect(array_keys($lista))->toContain("pcp_ordem:$op", "comvis_os:$cv")->not->toContain("comvis_os:$de99");
    // Prazo mais cedo em cima (discriminante: a mais nova, $cv, vence antes).
    $ordem = array_keys($lista);
    expect(array_search("comvis_os:$cv", $ordem))->toBeLessThan(array_search("pcp_ordem:$op", $ordem));
    expect($lista["pcp_ordem:$op"])->toMatchArray(['numero' => 'OP '.$op, 'cliente' => 'Cliente PCP '.$this->b98,
        'prazo' => $semana, 'responsavel_id' => (int) $this->gestor->id, 'href' => '/producao/ordens/'.$op])
        ->and($lista["comvis_os:$cv"])->toMatchArray(['cliente' => 'Cliente CV '.$this->b98, 'produto' => 'Lona 440 g', 'prazo' => $amanha])
        ->and($lista["comvis_os:$cv"]['href'])->toBe('/comunicacao-visual/ordens/'.$cv);
    // A 99 vê só a sua.
    expect(array_keys(ordLista($this, $this->g99)))->toContain("comvis_os:$de99")->not->toContain("comvis_os:$cv", "pcp_ordem:$op");
});

it('UC-PCOS-02 · cada etapa cai no passo do stepper; fechadas não contam como abertas; aberta vencida é atrasada', function () {
    $ontem = now()->subDay()->toDateString();
    $u = (int) $this->gestor->id;
    $ids = [
        'pcp_ordem:'.ordPcp($this, $this->b98, $u, 'aguardando_liberacao', null, $u) => [1, 'Aguardando liberação', true, false],
        'pcp_ordem:'.ordPcp($this, $this->b98, $u, 'pausada', $ontem, $u) => [2, 'Pausada', true, true],
        'pcp_ordem:'.ordPcp($this, $this->b98, $u, 'concluida', $ontem, $u) => [5, 'Concluída', false, false],
        'comvis_os:'.ordCv($this->b98, $u, 'finalizando', $ontem) => [3, 'Acabamento', true, true],
        'comvis_os:'.ordCv($this->b98, $u, 'entrega', null) => [4, 'Pronta para entrega', true, false],
        'comvis_os:'.ordCv($this->b98, $u, 'cancelada', $ontem) => [1, 'Cancelada', false, false],
    ];
    $lista = ordLista($this, $this->gestor);
    foreach ($ids as $chave => [$passo, $rotulo, $aberta, $atrasada]) {
        expect($lista[$chave])->toMatchArray(['passo' => $passo, 'etapa' => $rotulo, 'aberta' => $aberta, 'atrasada' => $atrasada]);
    }
});

it('UC-PCOS-03 · valor = preço da linha × quantidade para quem vê venda; vazio para quem não vê', function () {
    $op = ordPcp($this, $this->b98, (int) $this->gestor->id, 'na_fila', null, (int) $this->gestor->id);
    $cv = ordCv($this->b98, (int) $this->gestor->id, 'arte', null);

    $com = ordLista($this, $this->gestor);
    expect($com["pcp_ordem:$op"]['valor'])->toBe(360.0)   // 120,00 × 3
        ->and($com["comvis_os:$cv"]['valor'])->toBe(480.0);
    $sem = ordLista($this, $this->semValor);
    expect($sem["pcp_ordem:$op"]['valor'])->toBeNull()->and($sem["comvis_os:$cv"]['valor'])->toBeNull();
});

it('UC-PCOS-04 · flag desligada = 404; sem fonte = 403; só CV vê só a CV', function () {
    $op = ordPcp($this, $this->b98, (int) $this->gestor->id, 'na_fila', null, (int) $this->gestor->id);
    $cv = ordCv($this->b98, (int) $this->gestor->id, 'arte', null);

    $this->flagLigada = false;
    $this->flushSession();
    $this->actingAs($this->gestor)->get('/producao/ordens')->assertNotFound();

    $this->flagLigada = true;
    $this->flushSession();
    $this->actingAs($this->usuarioComPermissoes([], $this->B98))->get('/producao/ordens')->assertForbidden();

    $this->flushSession();
    $this->actingAs($this->gestor)->get('/producao/ordens')->assertOk()
        ->assertInertia(fn ($p) => $p->component('Producao/Ordens/Index', false)->where('podeVerValor', true));

    $soCv = ordLista($this, $this->soCv);
    expect(array_keys($soCv))->toContain("comvis_os:$cv")->not->toContain("pcp_ordem:$op");

    // Sem o pacote da CV, a permissão da CV não abre nada.
    $this->pacotes = ['producao_module'];
    $this->flushSession();
    $this->actingAs($this->soCv)->get('/producao/ordens')->assertForbidden();
});
