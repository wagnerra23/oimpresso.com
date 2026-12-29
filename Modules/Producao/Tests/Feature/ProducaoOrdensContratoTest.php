<?php

declare(strict_types=1);
// Cobre UC-PCOS-01..05 (Modules/Producao/Resources/js/Pages/Producao/Ordens/Index.casos.md): lista geral de
// Ordens de Serviço sobre as 4 fontes de OS, decisão [W] 2026-12-21. Fonte do caso: a decisão + os-page.jsx.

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
    foreach (['pcp_ordens', 'pcp_programacoes', 'comvis_os', 'service_orders', 'oficina_service_order_items', 'repair_job_sheets'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $this->markTestSkipped("$tabela ausente nesta lane.");
        }
    }
    $this->pacotes = ['producao_module', 'comunicacao_visual_module', 'oficina_auto_module', 'repair_module'];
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
    $todas = ['producao.access', 'comvis.os.view', 'oficinaauto.service_order.view', 'job_sheet.view_all'];
    $this->gestor = $this->usuarioComPermissoes([...$todas, 'sell.view'], $this->B98);
    $this->semValor = $this->usuarioComPermissoes($todas, $this->B98);
    $this->g99 = $this->usuarioComPermissoes([...$todas, 'sell.view'], $this->B99);
    $this->u = (int) $this->gestor->id;
});

function ordContato(int $biz, int $user, string $nome): int
{
    return (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => $nome, 'mobile' => '48999990000',
        'contact_status' => 'active', 'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
}

/** Processo FSM próprio da empresa, com as etapas na ordem dada; devolve chave → id da etapa. */
function ordProcesso(int $biz, array $etapas): array
{
    $p = (int) DB::table('sale_processes')->insertGetId(['business_id' => $biz, 'key' => 'ord_teste_'.uniqid(), 'name' => 'OS teste',
        'created_at' => now(), 'updated_at' => now()]);
    $ids = [];
    foreach (array_values($etapas) as $i => [$chave, $nome, $terminal, $cancelada]) {
        $ids[$chave] = (int) DB::table('sale_process_stages')->insertGetId(['process_id' => $p, 'key' => $chave, 'name' => $nome,
            'sort_order' => $i, 'is_initial' => $i === 0, 'is_terminal' => $terminal, 'is_cancelled' => $cancelada,
            'created_at' => now(), 'updated_at' => now()]);
    }

    return $ids;
}

/** OS da Oficina: sem `$stage`, anda só pelo `status` (caso das OS importadas do legado). Itens 100 + 50. */
function ordOficina(int $biz, int $user, ?int $stage, string $status, ?string $prazo, bool $itens = false): int
{
    $contato = ordContato($biz, $user, 'Cliente Oficina '.$biz);
    $veiculo = (int) DB::table('vehicles')->insertGetId(['business_id' => $biz, 'contact_id' => $contato, 'plate' => 'ORD'.random_int(1000, 9999),
        'vehicle_type' => 'caminhao', 'created_at' => now(), 'updated_at' => now()]);
    $os = (int) DB::table('service_orders')->insertGetId(['business_id' => $biz, 'vehicle_id' => $veiculo, 'contact_id' => $contato,
        'status' => $status, 'current_stage_id' => $stage, 'expected_completion' => $prazo, 'assigned_user_id' => $user,
        'created_at' => now(), 'updated_at' => now()]);
    foreach ($itens ? [['peca', '100.00'], ['mao_obra', '50.00']] : [] as [$tipo, $v]) {
        DB::table('oficina_service_order_items')->insert(['business_id' => $biz, 'service_order_id' => $os, 'tipo' => $tipo,
            'descricao' => 'Item '.$tipo, 'quantidade' => 1, 'valor_unitario' => $v, 'valor_total' => $v, 'created_at' => now(), 'updated_at' => now()]);
    }

    return $os;
}

/** Estados de reparo da empresa, na ordem: Recebido · Em conserto · Pronto (concluído). */
function ordStatusRepair(int $biz): array
{
    $ids = [];
    foreach ([['Recebido', 0], ['Em conserto', 0], ['Pronto', 1]] as $i => [$nome, $fim]) {
        $ids[$nome] = (int) DB::table('repair_statuses')->insertGetId(['business_id' => $biz, 'name' => $nome.' '.$biz, 'sort_order' => 900 + $i,
            'is_completed_status' => $fim, 'created_at' => now(), 'updated_at' => now()]);
    }

    return $ids;
}

function ordRepair(int $biz, int $user, int $status, ?string $prazo, ?int $tecnico = null): int
{
    return (int) DB::table('repair_job_sheets')->insertGetId(['business_id' => $biz, 'contact_id' => ordContato($biz, $user, 'Cliente Repair '.$biz),
        'job_sheet_no' => 'JS-'.uniqid(), 'service_type' => 'carry_in', 'serial_no' => 'SN1', 'status_id' => $status, 'delivery_date' => $prazo,
        'service_staff' => $tecnico ?? $user, 'estimated_cost' => '90.0000', 'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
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

/** OS por item com venda real (preço 120 × 3), situação FSM `$chave` e o roteiro dado (nome, status). */
function ordPcp(int $biz, int $user, string $chave, ?string $prazo, array $roteiro = []): int
{
    $proc = app(ProcessoDaOrdem::class)->garantir($biz);
    $stage = (int) DB::table('sale_process_stages')->where('process_id', $proc->id)->where('key', $chave)->value('id');
    $unit = (int) DB::table('units')->insertGetId(['business_id' => $biz, 'actual_name' => 'Unidade OS', 'short_name' => 'UO', 'allow_decimal' => 1,
        'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
    $prod = (int) DB::table('products')->insertGetId(['business_id' => $biz, 'name' => 'Fachada ACM', 'type' => 'single', 'unit_id' => $unit,
        'tax_type' => 'exclusive', 'sku' => 'ORD-'.uniqid(), 'barcode_type' => 'C128', 'enable_stock' => 0, 'alert_quantity' => 0,
        'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
    // A linha da venda tem FK para `variations`: o produto precisa da variação DUMMY, como qualquer produto single.
    $grupo = (int) DB::table('product_variations')->insertGetId(['product_id' => $prod, 'name' => 'DUMMY', 'is_dummy' => 1,
        'created_at' => now(), 'updated_at' => now()]);
    $variacao = (int) DB::table('variations')->insertGetId(['product_id' => $prod, 'product_variation_id' => $grupo, 'name' => 'DUMMY',
        'sub_sku' => 'ORD-'.uniqid(), 'default_purchase_price' => 0, 'dpp_inc_tax' => 0, 'profit_percent' => 0,
        'default_sell_price' => 120, 'sell_price_inc_tax' => 120, 'created_at' => now(), 'updated_at' => now()]);
    $tx = (int) DB::table('transactions')->insertGetId(['business_id' => $biz, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due',
        'contact_id' => ordContato($biz, $user, 'Cliente PCP '.$biz), 'invoice_no' => 'ORD-'.uniqid(), 'transaction_date' => now(),
        'final_total' => 360, 'total_before_tax' => 360, 'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
    $linha = (int) DB::table('transaction_sell_lines')->insertGetId(['transaction_id' => $tx, 'product_id' => $prod, 'variation_id' => $variacao,
        'quantity' => 3, 'unit_price' => 110, 'unit_price_inc_tax' => 120, 'created_at' => now(), 'updated_at' => now()]);
    $os = (int) DB::table('pcp_ordens')->insertGetId(['business_id' => $biz, 'transaction_id' => $tx, 'transaction_sell_line_id' => $linha,
        'product_id' => $prod, 'quantidade' => '3.0000', 'current_stage_id' => $stage, 'prazo_prometido' => $prazo,
        'funcionario_id' => $user, 'created_at' => now(), 'updated_at' => now()]);
    foreach ($roteiro as $i => [$nome, $status]) {
        DB::table('pcp_programacoes')->insert(['business_id' => $biz, 'os_tipo' => 'pcp_ordem', 'os_id' => $os, 'nome' => $nome,
            'inicio_previsto' => now()->addHours($i), 'fim_previsto' => now()->addHours($i + 1), 'status' => $status,
            'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
    }

    return $os;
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

it('UC-PCOS-01 · uma lista com as OS das 4 fontes da empresa, sem as da outra, prazo mais cedo em cima', function () {
    $st = ordStatusRepair($this->b98);
    $of = ordOficina($this->b98, $this->u, null, 'aberta', now()->addDays(1)->toDateString());
    $js = ordRepair($this->b98, $this->u, $st['Recebido'], now()->addDays(2)->toDateString());
    $cv = ordCv($this->b98, $this->u, 'producao', now()->addDays(3)->toDateString());
    $op = ordPcp($this->b98, $this->u, 'na_fila', now()->addDays(4)->toDateString());
    $de99 = ordOficina($this->b99, (int) $this->g99->id, null, 'aberta', now()->addDay()->toDateString());

    $lista = ordLista($this, $this->gestor);
    $nossas = ["oficina:$of", "assistencia:$js", "cv:$cv", "producao:$op"];
    expect(array_keys($lista))->toContain(...$nossas)->not->toContain("oficina:$de99");
    // Prazo mais cedo em cima: a ordem esperada é a dos prazos, não a da fonte nem a do id.
    expect(array_values(array_filter(array_keys($lista), fn ($k) => in_array($k, $nossas, true))))->toBe($nossas);
    expect($lista["oficina:$of"])->toMatchArray(['cliente' => 'Cliente Oficina '.$this->b98, 'responsavel_id' => $this->u,
        'href' => '/oficina-auto/ordens-servico/'.$of])
        ->and($lista["assistencia:$js"]['href'])->toBe('/repair/job-sheet/'.$js)
        ->and($lista["cv:$cv"])->toMatchArray(['descricao' => 'Lona 440 g', 'href' => '/comunicacao-visual/ordens/'.$cv])
        ->and($lista["producao:$op"])->toMatchArray(['numero' => 'OP '.$op, 'descricao' => 'Fachada ACM', 'href' => '/producao/ordens/'.$op]);
    expect(array_keys(ordLista($this, $this->g99)))->toContain("oficina:$de99")->not->toContain(...$nossas);
});

it('UC-PCOS-02 · a etapa vem do processo do documento, nunca de passos fixos; vencida aberta é atrasada', function () {
    $ontem = now()->subDay()->toDateString();
    $proc = ordProcesso($this->b98, [['recepcao', 'Recepção', false, false], ['execucao', 'Em execução', false, false],
        ['entregue', 'Entregue', true, false], ['cancelado', 'Cancelado', true, true]]);
    $ofFsm = ordOficina($this->b98, $this->u, $proc['execucao'], 'aberta', $ontem);
    $ofLegado = ordOficina($this->b98, $this->u, null, 'historico', $ontem);
    $st = ordStatusRepair($this->b98);
    $jsAberta = ordRepair($this->b98, $this->u, $st['Em conserto'], null);
    $jsPronta = ordRepair($this->b98, $this->u, $st['Pronto'], $ontem);
    $cv = ordCv($this->b98, $this->u, 'finalizando', $ontem);
    $op = ordPcp($this->b98, $this->u, 'em_execucao', null, [['Impressão', 'concluida'], ['Corte', 'iniciada'], ['Instalação', 'pendente']]);

    $l = ordLista($this, $this->gestor);
    expect($l["oficina:$ofFsm"])->toMatchArray(['etapa' => 'Em execução', 'passos' => ['Recepção', 'Em execução', 'Entregue'],
        'atual' => 1, 'aberta' => true, 'atrasada' => true]);
    expect($l["oficina:$ofLegado"])->toMatchArray(['etapa' => 'Historico', 'passos' => [], 'aberta' => false, 'atrasada' => false]);
    $nomes = array_map(fn ($n) => $n.' '.$this->b98, ['Recebido', 'Em conserto', 'Pronto']);
    expect($l["assistencia:$jsAberta"]['passos'])->toContain(...$nomes)
        ->and($l["assistencia:$jsAberta"]['passos'][$l["assistencia:$jsAberta"]['atual']])->toBe($nomes[1])
        ->and($l["assistencia:$jsPronta"])->toMatchArray(['etapa' => $nomes[2], 'aberta' => false, 'atrasada' => false]);
    expect($l["cv:$cv"])->toMatchArray(['etapa' => 'Acabamento', 'aberta' => true, 'atrasada' => true])
        ->and($l["cv:$cv"]['passos'])->not->toContain('Cancelada');
    expect($l["producao:$op"])->toMatchArray(['etapa' => 'Corte', 'passos' => ['Impressão', 'Corte', 'Instalação'],
        'atual' => 1, 'situacao' => 'Em execução', 'aberta' => true]);
});

it('UC-PCOS-03 · valor de cada fonte para quem vê venda; vazio para quem não vê', function () {
    $st = ordStatusRepair($this->b98);
    $of = ordOficina($this->b98, $this->u, null, 'aberta', null, itens: true);
    $js = ordRepair($this->b98, $this->u, $st['Recebido'], null);
    $cv = ordCv($this->b98, $this->u, 'arte', null);
    $op = ordPcp($this->b98, $this->u, 'na_fila', null);

    $com = ordLista($this, $this->gestor);
    // toEqual: o JSON devolve 150, não 150.0; o valor comparado é o mesmo.
    expect($com["oficina:$of"]['valor'])->toEqual(150.0)        // peça 100,00 + mão de obra 50,00
        ->and($com["assistencia:$js"]['valor'])->toEqual(90.0)  // custo estimado da ficha
        ->and($com["cv:$cv"]['valor'])->toEqual(480.0)
        ->and($com["producao:$op"]['valor'])->toEqual(360.0);   // 120,00 × 3
    $sem = ordLista($this, $this->semValor);
    foreach (["oficina:$of", "assistencia:$js", "cv:$cv", "producao:$op"] as $k) {
        expect($sem[$k]['valor'])->toBeNull();
    }
});

it('UC-PCOS-04 · flag desligada = 404; sem fonte = 403; cada fonte só com pacote e permissão', function () {
    $of = ordOficina($this->b98, $this->u, null, 'aberta', null);
    $cv = ordCv($this->b98, $this->u, 'arte', null);

    $this->flagLigada = false;
    $this->flushSession();
    $this->actingAs($this->gestor)->get('/producao/ordens')->assertNotFound();

    $this->flagLigada = true;
    $this->flushSession();
    $this->actingAs($this->usuarioComPermissoes(['sell.view'], $this->B98))->get('/producao/ordens')->assertForbidden();

    $soOficina = $this->usuarioComPermissoes(['oficinaauto.service_order.view'], $this->B98);
    expect(array_keys(ordLista($this, $soOficina)))->toContain("oficina:$of")->not->toContain("cv:$cv");

    // Sem o pacote da Oficina, a permissão da Oficina não abre nada.
    $this->pacotes = ['producao_module', 'comunicacao_visual_module', 'repair_module'];
    $this->flushSession();
    $this->actingAs($soOficina)->get('/producao/ordens')->assertForbidden();
});

it('UC-PCOS-05 · o filtro de tipo só traz as fontes que a pessoa vê; no Repair, quem só vê as suas vê só as suas', function () {
    $chaves = fn ($t) => collect($t)->pluck('chave')->all();
    $this->flushSession();
    $this->actingAs($this->gestor)->get('/producao/ordens')->assertOk()
        ->assertInertia(fn ($p) => $p->component('Producao/Ordens/Index', false)
            ->where('tipos', fn ($t) => $chaves($t) === ['oficina', 'assistencia', 'cv', 'producao']));

    $tecnico = $this->usuarioComPermissoes(['job_sheet.view_assigned'], $this->B98);
    $st = ordStatusRepair($this->b98);
    $minha = ordRepair($this->b98, $this->u, $st['Recebido'], null, (int) $tecnico->id);
    $alheia = ordRepair($this->b98, $this->u, $st['Recebido'], null);
    $this->flushSession();
    $this->actingAs($tecnico)->get('/producao/ordens')->assertOk()
        ->assertInertia(fn ($p) => $p->where('tipos', fn ($t) => $chaves($t) === ['assistencia']));
    expect(array_keys(ordLista($this, $tecnico)))->toContain("assistencia:$minha")->not->toContain("assistencia:$alheia");
});
