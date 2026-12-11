<?php
// @covers-us US-REL-003

declare(strict_types=1);
// Cobre UC-LOS-01..06 (Modules/Producao/Resources/js/Pages/Producao/LucroPorOs/Index.casos.md) — CU-REL-GRAF-05, 06 e 09
// do SDD-relatorios-grafica-v1.0.

use App\Domain\Fsm\Models\SaleProcessStage;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Producao\Entities\Ordem;
use Modules\Producao\Services\CustoRealService;
use Modules\Producao\Services\LucroPorOs;
use Modules\Producao\Services\PrevistoRealizadoDaOrdem;
use Modules\Producao\Services\ProcessoDaOrdem;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-REL-003 — Lucro por OS. Só leitura de VALOR (regra mestre): cada número é feito à mão abaixo E
 * recalculado no teste a partir das linhas cruas do banco (`losRecalcular()`, sem os serviços).
 *
 * Arranjo, tenant 98, uma venda:
 *   O1  4 × 25,00 = 100,00 · concluída, custo congelado 62,00
 *       material 20,00 (consumo) · máquina 1 h × 30,00 = 30,00 (posto Impressão)
 *       instalação 1 h × 12,00 = 12,00 (posto de pessoa do setor "Instalação")
 *       → pessoa 0,00 · custo 62,00 · lucro 38,00 · margem 38,00% · confere
 *   O2  2 × 30,00 = 60,00 · em execução, material 7,50 → custo 7,50 · lucro 52,50 · margem 87,50%
 *   O3  cancelada → fora da lista
 *   O4  1 × 80,00 · concluída, congelado 30,00, nenhum apontamento nem consumo → colunas 0,00 · NÃO confere
 *
 * ⚠️ SKIP em SQLite: leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema MySQL do UltimatePOS.');
    }
    if (! Schema::hasTable('pcp_consumos') || ! Schema::hasColumn('transaction_sell_lines', 'custo_previsto')) {
        $this->markTestSkipped('pcp_consumos ou transaction_sell_lines.custo_previsto ausente.');
    }
    $this->B98 = $this->seededTenant();
    $this->b98 = (int) $this->B98->id;
    $processo = app(ProcessoDaOrdem::class)->garantir($this->b98);
    $this->etapa = fn (string $chave) => (int) SaleProcessStage::where('process_id', $processo->id)->where('key', $chave)->value('id');
    $this->op = $this->usuarioComPermissoes(['producao.access', 'access_all_locations'], $this->B98);
    $this->gestor = $this->usuarioComPermissoes(['producao.access', 'producao.desempenho.ver', 'access_all_locations'], $this->B98);

    $unit = (int) (DB::table('units')->where('business_id', $this->b98)->value('id') ?? DB::table('units')->insertGetId([
        'business_id' => $this->b98, 'actual_name' => 'Unidade', 'short_name' => 'un', 'allow_decimal' => 1, 'created_by' => $this->op->id,
        'created_at' => now(), 'updated_at' => now()]));
    $sku = 'LOS-'.uniqid();
    $this->pid = DB::table('products')->insertGetId(['business_id' => $this->b98, 'name' => 'Fachada '.$sku, 'type' => 'single', 'unit_id' => $unit,
        'sku' => $sku, 'enable_stock' => 0, 'alert_quantity' => 0, 'tax_type' => 'exclusive', 'barcode_type' => 'C128',
        'created_by' => $this->op->id, 'created_at' => now(), 'updated_at' => now()]);
    $grupo = DB::table('product_variations')->insertGetId(['product_id' => $this->pid, 'name' => 'DUMMY', 'is_dummy' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $this->variacao = fn () => DB::table('variations')->insertGetId(['product_id' => $this->pid, 'product_variation_id' => $grupo,
        'name' => 'V'.uniqid(), 'sub_sku' => $sku.'-'.uniqid(), 'default_purchase_price' => 0, 'dpp_inc_tax' => 0, 'profit_percent' => 0,
        'default_sell_price' => 25, 'sell_price_inc_tax' => 25, 'created_at' => now(), 'updated_at' => now()]);

    $this->venda = fn (int $biz) => DB::table('transactions')->insertGetId(['business_id' => $biz, 'type' => 'sell', 'status' => 'final',
        'payment_status' => 'due', 'transaction_date' => now(), 'final_total' => 0, 'essentials_duration' => 0, 'created_by' => $this->op->id,
        'created_at' => now(), 'updated_at' => now()]);
    $this->linha = fn (int $venda, string $qtd, string $preco) => DB::table('transaction_sell_lines')->insertGetId([
        'transaction_id' => $venda, 'product_id' => $this->pid, 'variation_id' => ($this->variacao)(), 'quantity' => $qtd, 'unit_price' => $preco,
        'unit_price_inc_tax' => $preco, 'unit_price_before_discount' => $preco, 'item_tax' => 0, 'custo_previsto' => null,
        'created_at' => now(), 'updated_at' => now()]);
    // SUPERADMIN: fixture da empresa do teste (a OS nasce já na situação do caso; o motor só barra UPDATE).
    $this->os = fn (int $biz, int $venda, int $linha, ?string $situacao, ?string $custoReal = null) => Ordem::withoutGlobalScopes()->create([
        'business_id' => $biz, 'transaction_id' => $venda, 'transaction_sell_line_id' => $linha, 'product_id' => $this->pid,
        'quantidade' => '1.0000', 'current_stage_id' => $situacao !== null ? ($this->etapa)($situacao) : null, 'custo_real' => $custoReal]);

    $this->v = ($this->venda)($this->b98);
    $this->o1 = ($this->os)($this->b98, $this->v, ($this->linha)($this->v, '4', '25.00'), 'concluida', '62.0000');
    $this->o2 = ($this->os)($this->b98, $this->v, ($this->linha)($this->v, '2', '30.00'), 'em_execucao');
    $this->o3 = ($this->os)($this->b98, $this->v, ($this->linha)($this->v, '1', '1000.00'), 'cancelada');
    $this->o4 = ($this->os)($this->b98, $this->v, ($this->linha)($this->v, '1', '80.00'), 'concluida', '30.0000');

    $posto = fn (string $nome, string $tipo, string $custo, ?string $setor) => DB::table('pcp_postos')->insertGetId([
        'business_id' => $this->b98, 'codigo' => 'LOS-'.uniqid(), 'nome' => $nome, 'setor' => $setor, 'tipo_custo' => $tipo,
        'custo_hora' => $custo, 'created_at' => now(), 'updated_at' => now()]);
    $impressao = $posto('Impressão', 'maquina', '30.00', 'Impressão');
    $instalacao = $posto('Equipe de fachada', 'pessoa', '12.00', 'Instalação');

    // Um par inicio/fim fechado de 1 h no posto, na OS.
    $this->apontar = function (int $ordemId, int $postoId, string $tipo, string $custo) {
        $de = now()->subHours(3)->startOfSecond();
        $base = ['business_id' => $this->b98, 'os_tipo' => Ordem::OS_TIPO, 'os_id' => $ordemId, 'posto_id' => $postoId,
            'tipo_custo' => $tipo, 'custo_hora' => $custo, 'iniciado_por' => $this->op->id, 'origem' => 'manual'];
        $i = DB::table('pcp_apontamentos')->insertGetId($base + ['chave_idempotencia' => 'los-i-'.uniqid(), 'tipo' => 'inicio', 'momento' => $de]);
        DB::table('pcp_apontamentos')->insert($base + ['chave_idempotencia' => 'los-f-'.uniqid(), 'tipo' => 'fim', 'inicio_id' => $i,
            'momento' => $de->copy()->addHour()]);
    };
    ($this->apontar)($this->o1->id, $impressao, 'maquina', '30.00');
    ($this->apontar)($this->o1->id, $instalacao, 'pessoa', '12.00');

    $prog = DB::table('pcp_programacoes')->insertGetId(['business_id' => $this->b98, 'os_tipo' => Ordem::OS_TIPO, 'os_id' => $this->o1->id,
        'posto_id' => $impressao, 'bloco' => 1, 'trilha' => 0, 'nome' => 'Impressão', 'user_id' => $this->op->id,
        'inicio_previsto' => now()->subHour(), 'fim_previsto' => now(), 'status' => 'concluida', 'created_by' => $this->op->id,
        'created_at' => now(), 'updated_at' => now()]);
    $this->consumo = fn (Ordem $o, string $custo) => DB::table('pcp_consumos')->insert(['business_id' => $this->b98, 'chave' => 'los-'.uniqid(),
        'ordem_id' => $o->id, 'programacao_id' => $prog, 'product_id' => $this->pid, 'variation_id' => ($this->variacao)(), 'quantidade' => '1.0000',
        'custo' => $custo, 'transaction_id' => $this->v, 'transaction_sell_line_id' => $o->transaction_sell_line_id, 'user_id' => $this->op->id,
        'momento' => now(), 'created_at' => now(), 'updated_at' => now()]);
    ($this->consumo)($this->o1, '20.0000');
    ($this->consumo)($this->o2, '7.5000');

    $this->linhasDoRelatorio = fn () => collect(app(LucroPorOs::class)->pagina($this->b98, [], 'all')->items())->keyBy('id');
});

/**
 * Caminho 2: a mesma conta direto das linhas cruas, sem os serviços. Valores em centavos (inteiros).
 *
 * @return array{receita: int, material: int, maquina: int, pessoa: int, instalacao: int}
 */
function losRecalcular(int $ordemId): array
{
    $l = DB::table('pcp_ordens as o')->join('transaction_sell_lines as l', 'l.id', '=', 'o.transaction_sell_line_id')
        ->where('o.id', $ordemId)->first(['l.quantity', 'l.unit_price']);
    $receita = (int) round((float) $l->quantity * (float) $l->unit_price * 100);
    $material = (int) round((float) DB::table('pcp_consumos')->where('ordem_id', $ordemId)->sum('custo') * 100);

    $out = ['maquina' => 0, 'pessoa' => 0, 'instalacao' => 0];
    $pares = DB::table('pcp_apontamentos as i')->join('pcp_apontamentos as f', 'f.inicio_id', '=', 'i.id')
        ->join('pcp_postos as p', 'p.id', '=', 'i.posto_id')->where('i.os_id', $ordemId)->where('i.tipo', 'inicio')
        ->get(['i.tipo_custo', 'i.custo_hora', 'p.setor', 'i.momento as de', 'f.momento as ate']);
    foreach ($pares as $p) {
        $horas = (strtotime($p->ate) - strtotime($p->de)) / 3600;
        $chave = in_array(mb_strtolower(trim((string) $p->setor)), ['instalação', 'instalacao'], true) ? 'instalacao' : $p->tipo_custo;
        $out[$chave] += (int) round($horas * (float) $p->custo_hora * 100);
    }

    return ['receita' => $receita, 'material' => $material] + $out;
}

/** "12.3400" → 1234 centavos. */
function losCentavos(string $v): int
{
    return intdiv(LucroPorOs::dm($v), 100);
}

it('UC-LOS-01 · OS concluída: os números da Ficha da OS, cada coluna provada por dois caminhos', function () {
    $antes = DB::table('pcp_ordens')->where('business_id', $this->b98)->orderBy('id')->pluck('custo_real')->all();

    $l = ($this->linhasDoRelatorio)()->get($this->o1->id);

    expect($l)->toMatchArray(['status' => 'realizado', 'receita' => '100.0000', 'material' => '20.0000', 'maquina' => '30.0000',
        'pessoa' => '0.0000', 'instalacao' => '12.0000', 'custo' => '62.0000', 'lucro' => '38.0000', 'margem_pct' => '38.00', 'confere' => true]);

    // Caminho 2: linhas cruas.
    $c = losRecalcular($this->o1->id);
    expect(losCentavos($l['receita']))->toBe($c['receita'])
        ->and(losCentavos($l['material']))->toBe($c['material'])
        ->and(losCentavos($l['maquina']))->toBe($c['maquina'])
        ->and(losCentavos($l['pessoa']))->toBe($c['pessoa'])
        ->and(losCentavos($l['instalacao']))->toBe($c['instalacao'])
        ->and(losCentavos($l['lucro']))->toBe($c['receita'] - losCentavos((string) $this->o1->fresh()->custo_real));

    // Caminho 3: os mesmos números da Ficha da OS.
    $ficha = app(PrevistoRealizadoDaOrdem::class)->daOrdem($this->b98, $this->o1->id);
    expect($l['receita'])->toBe($ficha['receita'])->and($l['custo'])->toBe($ficha['realizado'])->and($l['margem_pct'])->toBe($ficha['margem_real_pct']);

    // Nada foi gravado.
    expect(DB::table('pcp_ordens')->where('business_id', $this->b98)->orderBy('id')->pluck('custo_real')->all())->toBe($antes);
});

it('UC-LOS-02 · instalação sai de máquina e de pessoa; o custo da OS não muda', function () {
    $custo = app(CustoRealService::class);
    $todo = $custo->daOs($this->b98, Ordem::OS_TIPO, $this->o1->id);
    $instal = $custo->instalacaoDaOs($this->b98, Ordem::OS_TIPO, $this->o1->id);

    // O daOs() segue somando a instalação em pessoa, como antes: 30 + 12 + 20 = 62.
    expect($todo)->toMatchArray(['maquina' => '30.00', 'pessoa' => '12.00', 'material' => '20.00', 'total' => '62.00']);
    expect($instal)->toBe(['maquina' => '0.00', 'pessoa' => '12.00', 'total' => '12.00']);

    $l = ($this->linhasDoRelatorio)()->get($this->o1->id);
    $soma = LucroPorOs::dm($l['material']) + LucroPorOs::dm($l['maquina']) + LucroPorOs::dm($l['pessoa']) + LucroPorOs::dm($l['instalacao']);
    expect(LucroPorOs::texto($soma))->toBe($l['custo']);
});

it('UC-LOS-03 · OS em andamento com o custo de hoje; cancelada fora; congelado que não bate avisa', function () {
    $linhas = ($this->linhasDoRelatorio)();

    expect($linhas->get($this->o2->id))->toMatchArray(['status' => 'em_andamento', 'receita' => '60.0000', 'material' => '7.5000',
        'custo' => '7.5000', 'lucro' => '52.5000', 'margem_pct' => '87.50', 'confere' => true]);
    expect($linhas->has($this->o3->id))->toBeFalse();
    expect($linhas->get($this->o4->id))->toMatchArray(['custo' => '30.0000', 'material' => '0.0000', 'maquina' => '0.0000',
        'lucro' => '50.0000', 'confere' => false]);

    $c = losRecalcular($this->o2->id);
    expect(losCentavos($linhas->get($this->o2->id)['lucro']))->toBe($c['receita'] - $c['material']);
});

it('UC-LOS-04 · a tela é do gestor: sem custo 403; a empresa 99 não aparece; o total é a soma da página', function () {
    $this->partialMock(ModuleUtil::class, fn ($m) => $m->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($b, $perm) => $perm === 'producao_module'));

    $b99 = (int) $this->seededSupportClientTenant()->id;
    $v99 = ($this->venda)($b99);
    // SUPERADMIN: OS da empresa 99, para provar que não aparece para a 98.
    $o99 = ($this->os)($b99, $v99, ($this->linha)($v99, '1', '10.00'), null, '5.0000');

    $this->actingAs($this->op)->get('/producao/relatorios/lucro-por-os')->assertForbidden();

    $r = $this->actingAs($this->gestor)->get('/producao/relatorios/lucro-por-os')->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component('Producao/LucroPorOs/Index', false));
    $props = $r->viewData('page')['props'];
    $ids = collect($props['linhas'])->pluck('id')->all();

    expect($ids)->toContain($this->o1->id)->toContain($this->o2->id)->toContain($this->o4->id)
        ->not->toContain($this->o3->id)->not->toContain($o99->id);

    $soma = array_sum(array_map(fn (array $l) => LucroPorOs::dm($l['receita']), $props['linhas']));
    expect($props['total_pagina']['receita'])->toBe(LucroPorOs::texto($soma));
});

/**
 * UC-LOS-05 — total do período. Isolado por um cliente só desta venda (a empresa 98 pode ter outras OS).
 * Conta à mão, com as OS do arranjo: receita 100,00 + 60,00 + 80,00 = 240,00 (O3 cancelada fica fora);
 * custo 62,00 + 7,50 + 30,00 = 99,50; lucro 140,50; margem média 140,50 ÷ 240,00 = 58,54%.
 */
it('UC-LOS-05 · o total do período soma todas as OS do filtro, não só a página', function () {
    $cliente = DB::table('contacts')->insertGetId(['business_id' => $this->b98, 'type' => 'customer', 'name' => 'LOS '.uniqid(),
        'mobile' => '0', 'created_by' => $this->op->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('transactions')->where('id', $this->v)->update(['contact_id' => $cliente]);
    $filtro = ['contact_id' => (string) $cliente];

    $total = app(LucroPorOs::class)->totalDoPeriodo($this->b98, $filtro, 'all');
    expect($total)->toBe(['os' => 3, 'receita' => '240.0000', 'custo' => '99.5000', 'garantia' => '0.0000', 'abatido' => '0.0000',
        'lucro' => '140.5000', 'margem_pct' => '58.54']);

    // Caminho 2: a soma das linhas que a tela mostra para o mesmo filtro.
    $linhas = collect(app(LucroPorOs::class)->pagina($this->b98, $filtro, 'all')->items());
    $soma = fn (string $k) => LucroPorOs::texto($linhas->sum(fn (array $l) => LucroPorOs::dm($l[$k])));
    expect([$total['receita'], $total['custo'], $total['lucro']])->toBe([$soma('receita'), $soma('custo'), $soma('lucro')]);

    // Caminho 3: receita direto das linhas cruas, sem os serviços (centavos).
    $receita = array_sum(array_map(fn ($o) => losRecalcular($o->id)['receita'], [$this->o1, $this->o2, $this->o4]));
    expect(losCentavos($total['receita']))->toBe($receita);

    // Período sem OS: zeros e margem sem valor.
    expect(app(LucroPorOs::class)->totalDoPeriodo($this->b98, $filtro + ['start_date' => '2001-01-01', 'end_date' => '2001-01-31'], 'all'))
        ->toBe(['os' => 0, 'receita' => '0.0000', 'custo' => '0.0000', 'garantia' => '0.0000', 'abatido' => '0.0000',
            'lucro' => '0.0000', 'margem_pct' => null]);
});

it('UC-LOS-05 · na tela, o total do período chega depois, numa recarga parcial', function () {
    $this->partialMock(ModuleUtil::class, fn ($m) => $m->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($b, $perm) => $perm === 'producao_module'));
    $cliente = DB::table('contacts')->insertGetId(['business_id' => $this->b98, 'type' => 'customer', 'name' => 'LOS '.uniqid(),
        'mobile' => '0', 'created_by' => $this->op->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('transactions')->where('id', $this->v)->update(['contact_id' => $cliente]);
    $url = '/producao/relatorios/lucro-por-os?contact_id='.$cliente;

    // Primeira carga: o total do período não vem junto.
    $r = $this->actingAs($this->gestor)->get($url)->assertOk();
    expect($r->viewData('page')['props'])->not->toHaveKey('total_periodo');

    // Recarga parcial pedindo o total, como o <Deferred> faz.
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $p = $this->actingAs($this->gestor)->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao,
        'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Partial-Component' => 'Producao/LucroPorOs/Index',
        'X-Inertia-Partial-Data' => 'total_periodo'])->get($url)->assertOk();
    expect($p->json('props.total_periodo'))->toBe(['os' => 3, 'receita' => '240.0000', 'custo' => '99.5000', 'garantia' => '0.0000',
        'abatido' => '0.0000', 'lucro' => '140.5000', 'margem_pct' => '58.54']);
});

/**
 * Arranjo do UC-LOS-06 (G-6, devolução onda 5), em cima de O1 (receita 100,00, custo congelado 62,00).
 * Pula se a base não tem o retrabalho (onda 4) ou a devolução por ocorrência.
 *
 * @return array{g1: Ordem, g2: Ordem, g3: Ordem, c1: Ordem, g99: Ordem, b99: int}
 */
function losArranjoGarantia(object $t): array
{
    if (! Schema::hasColumn('pcp_ordens', 'retrabalho_tipo') || ! Schema::hasTable('devolucao_ocorrencia_itens')
        || ! Schema::hasColumn('devolucao_ocorrencia_itens', 'resolucao')) {
        $t->markTestSkipped('Retrabalho (pcp_ordens.retrabalho_tipo) ou devolução por ocorrência ausente.');
    }
    $linhaO1 = (int) $t->o1->transaction_sell_line_id;
    // Linha de O1 com imposto: 25,00 sem imposto, 27,50 com. A receita (sem imposto) segue 100,00.
    DB::table('transaction_sell_lines')->where('id', $linhaO1)->update(['unit_price_inc_tax' => '27.5000']);

    // SUPERADMIN: fixture da empresa do teste, como a OS que a devolução abre (OsDeRetrabalho::abrir).
    $retrabalho = fn (int $biz, int $venda, string $tipo, ?string $situacao, ?string $custoReal) => Ordem::withoutGlobalScopes()->create([
        'business_id' => $biz, 'transaction_id' => $venda, 'transaction_sell_line_id' => null, 'product_id' => $t->pid,
        'quantidade' => '1.0000', 'current_stage_id' => $situacao !== null ? ($t->etapa)($situacao) : null, 'custo_real' => $custoReal,
        'origem' => Ordem::ORIGEM_RETRABALHO, 'retrabalho_tipo' => $tipo, 'retrabalho_de_linha_id' => $linhaO1]);

    $g1 = $retrabalho($t->b98, $t->v, Ordem::RETRABALHO_GARANTIA, 'concluida', '15.0000');
    $g2 = $retrabalho($t->b98, $t->v, Ordem::RETRABALHO_GARANTIA, 'em_execucao', null);
    $g3 = $retrabalho($t->b98, $t->v, Ordem::RETRABALHO_GARANTIA, 'cancelada', '1000.0000');
    $c1 = $retrabalho($t->b98, $t->v, Ordem::RETRABALHO_COBRAVEL, 'concluida', '7.0000');

    // G2 em execução: 5,00 de material consumido hoje.
    DB::table('pcp_consumos')->insert(['business_id' => $t->b98, 'chave' => 'los-g-'.uniqid(), 'ordem_id' => $g2->id,
        'programacao_id' => (int) DB::table('pcp_programacoes')->where('business_id', $t->b98)->where('os_id', $t->o1->id)->value('id'),
        'product_id' => $t->pid, 'variation_id' => ($t->variacao)(), 'quantidade' => '1.0000', 'custo' => '5.0000',
        'transaction_id' => $t->v, 'transaction_sell_line_id' => $linhaO1, 'user_id' => $t->op->id,
        'momento' => now(), 'created_at' => now(), 'updated_at' => now()]);

    // Empresa 99: retrabalho em garantia e abatimento apontados para a linha da 98 — não podem entrar.
    $b99 = (int) $t->seededSupportClientTenant()->id;
    $v99 = ($t->venda)($b99);
    // SUPERADMIN: OS da empresa 99, para provar que não entra na 98.
    $g99 = $retrabalho($b99, $v99, Ordem::RETRABALHO_GARANTIA, null, '500.0000');

    $abater = function (int $biz, int $venda, string $estado, ?string $efetivadaEm, string $resolucao, string $total) use ($linhaO1) {
        $seq = (int) DB::table('devolucao_ocorrencias')->where('business_id', $biz)->where('area', 'venda')->max('sequencial') + 1;
        $oc = DB::table('devolucao_ocorrencias')->insertGetId(['business_id' => $biz, 'area' => 'venda', 'sequencial' => $seq,
            'numero' => sprintf('DV-%04d', $seq), 'origem_transaction_id' => $venda, 'estado' => $estado, 'efetivada_em' => $efetivadaEm,
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('devolucao_ocorrencia_itens')->insert(['business_id' => $biz, 'ocorrencia_id' => $oc, 'transaction_sell_line_id' => $linhaO1,
            'quantidade' => '1.0000', 'preco_unitario' => $total, 'total' => $total, 'resolucao' => $resolucao,
            'created_at' => now(), 'updated_at' => now()]);
    };
    $abater($t->b98, $t->v, 'concluida', now()->toDateTimeString(), 'abater', '11.0000');   // conta: 11,00 × 25 ÷ 27,5 = 10,00
    $abater($t->b98, $t->v, 'rascunho', null, 'abater', '50.0000');                          // rascunho: fora
    $abater($t->b98, $t->v, 'cancelada', now()->toDateTimeString(), 'abater', '40.0000');    // cancelada: fora
    $abater($t->b98, $t->v, 'concluida', now()->toDateTimeString(), 'devolver', '25.0000');  // devolveu, não abateu: fora
    $abater($b99, $v99, 'concluida', now()->toDateTimeString(), 'abater', '300.0000');        // empresa 99: fora

    return ['g1' => $g1, 'g2' => $g2, 'g3' => $g3, 'c1' => $c1, 'g99' => $g99, 'b99' => $b99];
}

/**
 * UC-LOS-06 — garantia e abatimento entram na margem da OS ORIGINAL (decisão de 2026-12-09).
 * Conta à mão, O1: X = receita 4 × 25,00 = 100,00 · Y = custo congelado 62,00
 *   Z = garantia = G1 concluída 15,00 (congelado) + G2 em execução 5,00 (material de hoje) = 20,00
 *       (G3 cancelada, 1.000,00, fora; a OS da empresa 99, 500,00, fora)
 *   W = abatido = 11,00 com imposto × 25,00 ÷ 27,50 = 10,00
 *       (rascunho 50,00, cancelado 40,00, item "devolver" 25,00 e o da empresa 99, 300,00: fora)
 *   lucro = X − Y − Z − W = 100,00 − 62,00 − 20,00 − 10,00 = 8,00 · margem 8,00 ÷ 100,00 = 8,00% (antes 38,00%)
 *   C1 (cobrável, concluída, 7,00) segue como linha própria: receita 0,00 · lucro −7,00 · sem margem.
 * Total do período, só desta venda: O1 + O2 + O4 + C1 = 4 OS · receita 100,00 + 60,00 + 80,00 + 0,00 = 240,00 ·
 *   custo 62,00 + 7,50 + 30,00 + 7,00 = 106,50 · garantia 20,00 · abatido 10,00 ·
 *   lucro 240,00 − 106,50 − 20,00 − 10,00 = 103,50 · margem 103,50 ÷ 240,00 = 43,125% → 43,13%.
 */
it('UC-LOS-06 · garantia e abatimento entram na margem da OS original; o retrabalho em garantia não vira linha', function () {
    $a = losArranjoGarantia($this);
    $antes = DB::table('pcp_ordens')->where('business_id', $this->b98)->orderBy('id')->pluck('custo_real')->all();

    $linhas = ($this->linhasDoRelatorio)();

    expect($linhas->get($this->o1->id))->toMatchArray(['receita' => '100.0000', 'custo' => '62.0000', 'garantia' => '20.0000',
        'abatido' => '10.0000', 'lucro' => '8.0000', 'margem_pct' => '8.00', 'margem_sem_garantia_pct' => '38.00', 'confere' => true]);
    // O retrabalho em garantia não vira linha (nem o cancelado, nem o da 99); o cobrável segue como hoje.
    expect($linhas->has($a['g1']->id))->toBeFalse()
        ->and($linhas->has($a['g2']->id))->toBeFalse()
        ->and($linhas->has($a['g3']->id))->toBeFalse()
        ->and($linhas->has($a['g99']->id))->toBeFalse();
    expect($linhas->get($a['c1']->id))->toMatchArray(['receita' => '0.0000', 'custo' => '7.0000', 'garantia' => '0.0000',
        'abatido' => '0.0000', 'lucro' => '-7.0000', 'margem_pct' => null]);
    // Outras OS da venda não pegam garantia nem abatimento de O1.
    expect($linhas->get($this->o2->id))->toMatchArray(['garantia' => '0.0000', 'abatido' => '0.0000', 'lucro' => '52.5000', 'margem_pct' => '87.50']);

    // Caminho 2: o custo de cada retrabalho é o da Ficha da OS dele (uma conta, um lugar).
    $ficha = app(PrevistoRealizadoDaOrdem::class);
    $z = LucroPorOs::dm((string) $ficha->daOrdem($this->b98, $a['g1']->id)['realizado'])
        + LucroPorOs::dm((string) $ficha->daOrdem($this->b98, $a['g2']->id)['realizado']);
    expect(LucroPorOs::texto($z))->toBe('20.0000');

    // Caminho 3: linhas cruas, em centavos — X − Y − Z − W.
    $c = losRecalcular($this->o1->id);
    $w = (int) round(11.00 * 25.00 / 27.50 * 100);
    expect(losCentavos($linhas->get($this->o1->id)['lucro']))->toBe($c['receita'] - 6200 - (1500 + 500) - $w);

    // Total do período isolado num cliente só desta venda.
    $cliente = DB::table('contacts')->insertGetId(['business_id' => $this->b98, 'type' => 'customer', 'name' => 'LOS '.uniqid(),
        'mobile' => '0', 'created_by' => $this->op->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('transactions')->where('id', $this->v)->update(['contact_id' => $cliente]);
    $filtro = ['contact_id' => (string) $cliente];
    $total = app(LucroPorOs::class)->totalDoPeriodo($this->b98, $filtro, 'all');
    expect($total)->toBe(['os' => 4, 'receita' => '240.0000', 'custo' => '106.5000', 'garantia' => '20.0000', 'abatido' => '10.0000',
        'lucro' => '103.5000', 'margem_pct' => '43.13']);

    // O total é a soma das linhas da tela para o mesmo filtro.
    $pagina = collect(app(LucroPorOs::class)->pagina($this->b98, $filtro, 'all')->items());
    $soma = fn (string $k) => LucroPorOs::texto($pagina->sum(fn (array $l) => LucroPorOs::dm($l[$k])));
    expect([$total['custo'], $total['garantia'], $total['abatido'], $total['lucro']])
        ->toBe([$soma('custo'), $soma('garantia'), $soma('abatido'), $soma('lucro')]);

    // Só leitura: nada foi gravado.
    expect(DB::table('pcp_ordens')->where('business_id', $this->b98)->orderBy('id')->pluck('custo_real')->all())->toBe($antes);
});

it('UC-LOS-06 · na tela, o total da página soma garantia e abatido e a empresa 99 não entra', function () {
    $this->partialMock(ModuleUtil::class, fn ($m) => $m->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($b, $perm) => $perm === 'producao_module'));
    $a = losArranjoGarantia($this);
    $cliente = DB::table('contacts')->insertGetId(['business_id' => $this->b98, 'type' => 'customer', 'name' => 'LOS '.uniqid(),
        'mobile' => '0', 'created_by' => $this->op->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('transactions')->where('id', $this->v)->update(['contact_id' => $cliente]);

    $props = $this->actingAs($this->gestor)->get('/producao/relatorios/lucro-por-os?contact_id='.$cliente)->assertOk()
        ->viewData('page')['props'];
    $ids = collect($props['linhas'])->pluck('id')->all();

    expect($ids)->toContain($this->o1->id)->toContain($a['c1']->id)
        ->not->toContain($a['g1']->id)->not->toContain($a['g2']->id)->not->toContain($a['g99']->id);
    expect($props['total_pagina'])->toMatchArray(['garantia' => '20.0000', 'abatido' => '10.0000', 'lucro' => '103.5000']);
});
