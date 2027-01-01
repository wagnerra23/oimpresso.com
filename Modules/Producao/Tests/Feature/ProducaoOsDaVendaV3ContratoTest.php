<?php
// @covers-us US-SELL-082

declare(strict_types=1);
// Cobre UC-PCROT-07..12 (Producao/Roteiros/Index.casos.md) — núcleo da gráfica na Venda V3, frente F2:
// a venda V3 da gráfica entra no processo do modelo e, aprovada, vira uma OS do PCP por item.

use App\Domain\Fsm\Modelos\AplicarModelo;
use App\Domain\Fsm\Models\SaleProcess;
use App\Domain\Fsm\Models\SaleProcessStage;
use App\Domain\Fsm\Services\ExecuteStageActionService;
use App\Scopes\ScopeByBusiness;
use App\Services\Sells\IniciarPipelineVendaV3;
use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Producao\Entities\Ordem;
use Modules\Producao\Entities\Programacao;
use Modules\Producao\Services\CriarOsDaVenda;
use Modules\Producao\Services\MedidasDoItemDaVenda;
use Modules\Producao\Services\PrazoPelaFila;
use Modules\Producao\Services\FichaDaOrdem;
use Spatie\Permission\Models\Role;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Tenant 98 × 99 (ADR 0358; nunca biz=4). Sem flag desde [W] 2026-12-13: vale para toda empresa
 * com modelo de gráfica e Producao no pacote. As medidas do item vêm de `sell_line_producao`,
 * da frente F1: sem a tabela no banco, a fonte é trocada por uma fixa (a OS copia o que a fonte der),
 * e o leitor de verdade é provado no último caso, com ou sem a tabela.
 * ⚠️ SKIP em SQLite: leia assertions, não "0 failed" (LC-13).
 */
beforeEach(function () {
    $this->pacoteProducao = true;
    $this->partialMock(\App\Utils\ModuleUtil::class, function ($m) {
        $m->shouldReceive('hasThePermissionInSubscription')->byDefault()->passthru();
        $m->shouldReceive('hasThePermissionInSubscription')->withSomeOfArgs('producao_module')->andReturnUsing(fn () => $this->pacoteProducao);
    });
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema MySQL do UltimatePOS.');
    }
    if (! Schema::hasTable('pcp_ordens') || ! Schema::hasColumn('pcp_roteiros', 'padrao')) {
        $this->markTestSkipped('pcp_ordens/pcp_roteiros.padrao ausentes — migrations do Modules/Producao não rodaram.');
    }
    $this->B98 = $this->seededTenant();
    $this->b98 = (int) $this->B98->id;
    $this->B99 = $this->seededSupportClientTenant();
    $this->b99 = (int) $this->B99->id;
    $this->vendedor = $this->usuarioComPermissoes(['sell.view', 'sell.update'], $this->B98);
});

/** Roteiro em sequência: Impressão → Acabamento. */
function v3osRoteiro(int $biz, string $nome, bool $padrao = false, bool $ativo = true): int
{
    $id = DB::table('pcp_roteiros')->insertGetId(['business_id' => $biz, 'familia' => 'Comunicação visual', 'nome' => $nome.' '.uniqid(),
        'ativo' => $ativo, 'padrao' => $padrao, 'created_at' => now(), 'updated_at' => now()]);
    $e = fn ($bloco, $nome, $horas) => ['business_id' => $biz, 'roteiro_id' => $id, 'bloco' => $bloco, 'trilha' => 0, 'ordem' => 0,
        'nome' => $nome, 'horas' => $horas, 'created_at' => now(), 'updated_at' => now()];
    DB::table('pcp_roteiro_etapas')->insert([$e(1, 'Impressão', 1), $e(2, 'Acabamento', 0.5)]);

    return $id;
}

/** @return array{0:int,1:int} produto e variação na empresa */
function v3osProduto(int $biz, int $userId, string $nome): array
{
    $suf = random_int(100000, 999999);
    $unit = DB::table('units')->insertGetId(['business_id' => $biz, 'actual_name' => 'Metro quadrado', 'short_name' => 'm2', 'allow_decimal' => 1,
        'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);
    $prod = DB::table('products')->insertGetId(['business_id' => $biz, 'name' => $nome, 'type' => 'single', 'unit_id' => $unit, 'tax_type' => 'exclusive',
        'sku' => 'V3OS-'.$suf, 'barcode_type' => 'C128', 'enable_stock' => 0, 'alert_quantity' => 0, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);
    $pv = DB::table('product_variations')->insertGetId(['product_id' => $prod, 'name' => 'DUMMY', 'is_dummy' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $var = DB::table('variations')->insertGetId(['name' => 'DUMMY', 'product_id' => $prod, 'product_variation_id' => $pv, 'sub_sku' => 'V3OS-'.$suf,
        'default_purchase_price' => 0, 'dpp_inc_tax' => 0, 'profit_percent' => 0, 'default_sell_price' => 0, 'sell_price_inc_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);

    return [$prod, $var];
}

/**
 * Venda como a V3 grava (sem etapa), com 2 itens: lona ligada a um roteiro e adesivo sem roteiro.
 * `$modelo` null = a empresa fica no modelo que já tinha.
 */
function v3osVenda($teste, ?string $modelo): Transaction
{
    if ($modelo !== null) {
        app(AplicarModelo::class)->aplicar($teste->b98, $modelo);
    }
    // Sem modelo aplicado (empresa no legado) o papel ainda não existe: nasce como o AplicarModelo o cria.
    $teste->vendedor->assignRole(Role::firstOrCreate(['name' => 'vendas.enviar#'.$teste->b98, 'guard_name' => 'web', 'business_id' => $teste->b98]));
    $tx = new Transaction();
    foreach (['business_id' => $teste->b98, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'contact_id' => 1,
        'invoice_no' => 'V3OS-'.uniqid(), 'transaction_date' => now(), 'total_before_tax' => 100, 'final_total' => 100,
        'created_by' => $teste->vendedor->id] as $k => $v) {
        $tx->{$k} = $v;
    }
    $tx->save();
    [$lona, $vLona] = v3osProduto($teste->b98, (int) $teste->vendedor->id, 'Lona 440 g impressa');
    [$adesivo, $vAdesivo] = v3osProduto($teste->b98, (int) $teste->vendedor->id, 'Adesivo vinil recortado');
    $teste->lona = $lona;
    $teste->adesivo = $adesivo;
    $teste->linhaLona = (int) DB::table('transaction_sell_lines')->insertGetId(['transaction_id' => $tx->id, 'product_id' => $lona, 'variation_id' => $vLona,
        'quantity' => 2, 'unit_price' => 30, 'unit_price_inc_tax' => 33, 'created_at' => now(), 'updated_at' => now()]);
    $teste->linhaAdesivo = (int) DB::table('transaction_sell_lines')->insertGetId(['transaction_id' => $tx->id, 'product_id' => $adesivo, 'variation_id' => $vAdesivo,
        'quantity' => 1, 'unit_price' => 40, 'unit_price_inc_tax' => 44, 'created_at' => now(), 'updated_at' => now()]);
    $teste->roteiroLona = v3osRoteiro($teste->b98, 'Lona');
    DB::table('pcp_produto_roteiro')->insert(['business_id' => $teste->b98, 'product_id' => $lona, 'roteiro_id' => $teste->roteiroLona,
        'created_at' => now(), 'updated_at' => now()]);

    return $tx;
}

/** A fonte das medidas responde fixo (a tabela da F1 pode não estar neste banco). */
function v3osMedidasFixas(array $porLinha): void
{
    app()->instance(MedidasDoItemDaVenda::class, new class($porLinha) extends MedidasDoItemDaVenda
    {
        public function __construct(private array $porLinha) {}

        public function daVenda(int $businessId, array $linhaIds): array
        {
            return array_intersect_key($this->porLinha, array_flip($linhaIds));
        }
    });
}

function v3osOrdens(int $biz, int $txId)
{
    // SUPERADMIN: o teste confere a empresa explicitamente.
    return Ordem::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $biz)->where('transaction_id', $txId)->orderBy('id')->get();
}

/** Avança a venda pelo motor até "Aprovado" (cv-pequena e grafica: 1 passo; cv-pcp passa por Enviado). */
function v3osAprovar($teste, Transaction $tx): void
{
    for ($i = 0; $i < 4 && SaleProcessStage::find($tx->fresh()->current_stage_id)?->key !== 'aprovado'; $i++) {
        app(ExecuteStageActionService::class)->execute($tx->fresh(), 'avancar', $teste->vendedor);
    }
    expect(SaleProcessStage::find($tx->fresh()->current_stage_id)->key)->toBe('aprovado');
}

function v3osComo($teste, $user)
{
    $teste->flushSession();

    return $teste->actingAs($user);
}

it('UC-PCROT-07 · o gestor marca o roteiro padrão: um só por empresa, desmarcar deixa sem; 99 não marca o da 98; sem producao.access 403', function () {
    $gestor = $this->usuarioComPermissoes(['producao.access'], $this->B98);
    $a = v3osRoteiro($this->b98, 'Banner', true);
    $b = v3osRoteiro($this->b98, 'Placa');
    $padrao = fn () => DB::table('pcp_roteiros')->where('business_id', $this->b98)->where('padrao', true)->pluck('id')->map(fn ($i) => (int) $i)->all();

    v3osComo($this, $gestor)->put("/producao/roteiros/$b/padrao", ['padrao' => true])->assertSessionHasNoErrors();
    expect($padrao())->toBe([$b]);
    expect(app(CriarOsDaVenda::class)->roteiroPadrao($this->b98))->toBe($b);

    $this->put("/producao/roteiros/$b/padrao", ['padrao' => false])->assertSessionHasNoErrors();
    expect($padrao())->toBe([])->and(app(CriarOsDaVenda::class)->roteiroPadrao($this->b98))->toBeNull();

    // Roteiro padrão inativo não vale.
    DB::table('pcp_roteiros')->where('id', $a)->update(['padrao' => true, 'ativo' => false]);
    expect(app(CriarOsDaVenda::class)->roteiroPadrao($this->b98))->toBeNull();

    $daOutra = $this->usuarioComPermissoes(['producao.access'], $this->B99);
    v3osComo($this, $daOutra)->put("/producao/roteiros/$b/padrao", ['padrao' => true])->assertNotFound();
    $semAcesso = $this->usuarioComPermissoes(['sell.view'], $this->B98);
    v3osComo($this, $semAcesso)->put("/producao/roteiros/$b/padrao", ['padrao' => true])->assertForbidden();
    expect(DB::table('pcp_roteiros')->where('id', $b)->value('padrao'))->toBeFalsy();
});

it('UC-PCROT-08 · sem flag, a venda V3 de empresa com modelo de gráfica nasce no Orçamento do processo do modelo', function (string $modelo) {
    $tx = v3osVenda($this, $modelo);
    $servico = app(IniciarPipelineVendaV3::class);
    $servico->iniciar($tx, (int) $this->vendedor->id);

    $chave = 'flx_'.str_replace('-', '_', $modelo).'_venda';
    $etapa = SaleProcessStage::findOrFail($tx->fresh()->current_stage_id);
    $processo = SaleProcess::withoutGlobalScope(ScopeByBusiness::class)->findOrFail($etapa->process_id);
    expect($processo->key)->toBe($chave)->and((int) $processo->business_id)->toBe($this->b98);
    expect((bool) $etapa->is_initial)->toBeTrue()->and($etapa->key)->toBe('orcamento');
    expect($servico->chaveDoProcesso($this->b98))->toBe($chave);

    $h = DB::table('sale_stage_history')->where('business_id', $this->b98)->where('transaction_id', $tx->id)->get();
    expect($h)->toHaveCount(1)->and($h[0]->action_id)->toBeNull()->and((int) $h[0]->to_stage_id)->toBe((int) $etapa->id);
    expect(json_decode($h[0]->payload_snapshot, true))->toMatchArray(['process_key' => $chave, 'modelo' => $modelo, 'origem' => 'venda_v3']);
})->with(['cv-pequena', 'cv-pcp', 'grafica']);

it('UC-PCROT-08 · as outras empresas não mudam: com modelo sem produção ou no legado, a venda V3 vai ao venda_com_producao', function (?string $modelo) {
    if ($modelo === null) {
        DB::table('fsm_modelos_empresa')->updateOrInsert(['business_id' => $this->b98], ['modelo' => 'legado', 'updated_at' => now()]);
    }
    $tx = v3osVenda($this, $modelo);
    $servico = app(IniciarPipelineVendaV3::class);
    $servico->iniciar($tx, (int) $this->vendedor->id);

    $etapa = SaleProcessStage::findOrFail($tx->fresh()->current_stage_id);
    $processo = SaleProcess::withoutGlobalScope(ScopeByBusiness::class)->findOrFail($etapa->process_id);
    expect($processo->key)->toBe(IniciarPipelineVendaV3::PROCESSO)->and((int) $processo->business_id)->toBe($this->b98);
    expect($servico->chaveDoProcesso($this->b98))->toBe(IniciarPipelineVendaV3::PROCESSO);
    expect(json_decode(DB::table('sale_stage_history')->where('transaction_id', $tx->id)->value('payload_snapshot'), true)['process_key'])
        ->toBe(IniciarPipelineVendaV3::PROCESSO);
})->with([
    'balcão' => ['balcao'],
    'legado' => [null],
]);

it('UC-PCROT-09 · aprovada, a venda V3 da gráfica vira uma OS por item, com o roteiro do produto ou o padrão, e as medidas do item', function (string $modelo) {
    $tx = v3osVenda($this, $modelo);
    $padrao = v3osRoteiro($this->b98, 'Padrão da casa', true);
    v3osMedidasFixas([
        $this->linhaLona => ['pecas' => 2, 'altura' => '1.2000', 'largura' => '0.8000', 'area' => '1.9200', 'tipo_impressao' => 'Digital UV',
            'local_aplicacao' => 'Fachada da loja', 'funcionario_id' => (int) $this->vendedor->id],
        $this->linhaAdesivo => ['pecas' => 10, 'altura' => '0.3000', 'largura' => '0.3000', 'area' => '0.9000', 'tipo_impressao' => 'Recorte',
            'local_aplicacao' => 'Vitrine', 'funcionario_id' => null],
    ]);
    app(IniciarPipelineVendaV3::class)->iniciar($tx, (int) $this->vendedor->id);
    expect(v3osOrdens($this->b98, $tx->id))->toHaveCount(0);

    v3osAprovar($this, $tx);

    $ordens = v3osOrdens($this->b98, $tx->id)->keyBy('transaction_sell_line_id');
    expect($ordens)->toHaveCount(2);
    $lona = $ordens[$this->linhaLona];
    $adesivo = $ordens[$this->linhaAdesivo];
    expect((int) $lona->roteiro_id)->toBe($this->roteiroLona)->and((int) $adesivo->roteiro_id)->toBe($padrao);
    expect($lona->currentStage->key)->toBe('aguardando_liberacao');
    expect([(int) $lona->pecas, (float) $lona->altura, (float) $lona->largura, (float) $lona->area, $lona->tipo_impressao, $lona->local_aplicacao, (int) $lona->funcionario_id])
        ->toBe([2, 1.2, 0.8, 1.92, 'Digital UV', 'Fachada da loja', (int) $this->vendedor->id]);
    expect([(int) $adesivo->pecas, (float) $adesivo->area, $adesivo->local_aplicacao, $adesivo->funcionario_id])->toBe([10, 0.9, 'Vitrine', null]);
    expect((float) $lona->quantidade)->toBe(2.0);
    // As etapas do roteiro viram programações das duas OS.
    expect(Programacao::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $this->b98)->where('os_tipo', Ordem::OS_TIPO)
        ->whereIn('os_id', $ordens->pluck('id'))->count())->toBe(4);
})->with(['cv-pequena', 'cv-pcp', 'grafica']);

it('UC-PCROT-09 · sem roteiro padrão, o item sem roteiro continua sem OS (UC-PCROT-02)', function () {
    $tx = v3osVenda($this, 'cv-pequena');
    app(IniciarPipelineVendaV3::class)->iniciar($tx, (int) $this->vendedor->id);
    v3osAprovar($this, $tx);

    $ordens = v3osOrdens($this->b98, $tx->id);
    expect($ordens)->toHaveCount(1)->and((int) $ordens[0]->transaction_sell_line_id)->toBe($this->linhaLona);
});

it('UC-PCROT-10 · "1 OS por produto" pela rota da Produção cria as OS uma vez só, e a aprovação depois não duplica', function () {
    $tx = v3osVenda($this, 'cv-pequena');
    v3osRoteiro($this->b98, 'Padrão da casa', true);
    app(IniciarPipelineVendaV3::class)->iniciar($tx, (int) $this->vendedor->id);
    $url = "/producao/vendas/{$tx->id}/criar-os";

    v3osComo($this, $this->vendedor)->postJson($url)->assertOk()
        ->assertJson(['success' => true, 'created_count' => 2, 'existing_count' => 0, 'sem_roteiro' => 0]);
    $ids = v3osOrdens($this->b98, $tx->id)->pluck('id')->all();
    expect($ids)->toHaveCount(2);
    $programacoes = Programacao::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $this->b98)->where('os_tipo', Ordem::OS_TIPO)->count();

    $this->postJson($url)->assertOk()->assertJson(['success' => true, 'created_count' => 0, 'existing_count' => 2]);
    v3osAprovar($this, $tx);

    expect(v3osOrdens($this->b98, $tx->id)->pluck('id')->all())->toBe($ids);
    expect(Programacao::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $this->b98)->where('os_tipo', Ordem::OS_TIPO)->count())->toBe($programacoes);
});

it('UC-PCROT-11 · sem Producao no pacote, a rota responde caminho=oficina e não cria nada', function () {
    $tx = v3osVenda($this, 'cv-pequena');
    v3osRoteiro($this->b98, 'Padrão da casa', true);
    $url = "/producao/vendas/{$tx->id}/criar-os";

    $this->pacoteProducao = false;
    v3osComo($this, $this->vendedor)->postJson($url)->assertNotFound()->assertJson(['success' => false, 'caminho' => 'oficina']);

    expect(v3osOrdens($this->b98, $tx->id))->toHaveCount(0);
});

it('UC-PCROT-12 · Tier 0 e permissão: a 99 não cria OS da venda da 98 (404) e quem não altera venda nem produz recebe 403', function () {
    $tx = v3osVenda($this, 'cv-pequena');
    v3osRoteiro($this->b98, 'Padrão da casa', true);
    $url = "/producao/vendas/{$tx->id}/criar-os";

    $da99 = $this->usuarioComPermissoes(['sell.update', 'producao.access'], $this->B99);
    v3osComo($this, $da99)->postJson($url)->assertNotFound()->assertJson(['success' => false])->assertJsonMissing(['caminho' => 'oficina']);
    expect(app(CriarOsDaVenda::class)->criarComResumo($this->b99, (int) $tx->id))->toMatchArray(['venda' => false, 'ordens' => []]);

    $soVe = $this->usuarioComPermissoes(['sell.view'], $this->B98);
    v3osComo($this, $soVe)->postJson($url)->assertForbidden();

    expect(Ordem::withoutGlobalScope(ScopeByBusiness::class)->where('transaction_id', $tx->id)->count())->toBe(0);

    // Quem produz (producao.access) pode, na empresa dele.
    $pcp = $this->usuarioComPermissoes(['producao.access'], $this->B98);
    v3osComo($this, $pcp)->postJson($url)->assertOk()->assertJson(['created_count' => 2]);
});

it('UC-PCROT-09 · o leitor de medidas lê sell_line_producao só da empresa; sem a tabela da F1, nenhum item tem medida', function () {
    $tx = v3osVenda($this, null);
    $leitor = new MedidasDoItemDaVenda();
    $linhas = [$this->linhaLona, $this->linhaAdesivo];

    if (! Schema::hasTable(MedidasDoItemDaVenda::TABELA)) {
        expect($leitor->daVenda($this->b98, $linhas))->toBe([]);

        return;
    }

    $outro = $this->usuarioComPermissoes([], $this->B99);
    DB::table('transaction_sell_lines')->where('id', $this->linhaLona)->update(['quantity' => 9]); // 3 × 1,5 × 2 m: a quantidade que a V3 grava
    DB::table(MedidasDoItemDaVenda::TABELA)->insert([
        ['business_id' => $this->b98, 'transaction_id' => $tx->id, 'transaction_sell_line_id' => $this->linhaLona, 'pecas' => 3, 'altura' => 1.5, 'largura' => 2, 'area' => 9,
            'tipo_impressao' => 'Digital solvente', 'local_aplicacao' => '  ', 'funcionario_id' => $outro->id],
        // Linha de outra empresa apontando o mesmo item: nunca entra.
        ['business_id' => $this->b99, 'transaction_id' => $tx->id, 'transaction_sell_line_id' => $this->linhaAdesivo, 'pecas' => 99, 'altura' => 9, 'largura' => 9, 'area' => 9,
            'tipo_impressao' => 'X', 'local_aplicacao' => 'X', 'funcionario_id' => null],
    ]);

    $m = $leitor->daVenda($this->b98, $linhas);
    expect(array_keys($m))->toBe([$this->linhaLona]);
    expect($m[$this->linhaLona]['pecas'])->toBe(3)->and((float) $m[$this->linhaLona]['area'])->toBe(9.0);
    expect($m[$this->linhaLona]['tipo_impressao'])->toBe('Digital solvente');
    // Texto vazio vira nulo; funcionário de outra empresa não vai para a OS.
    expect($m[$this->linhaLona]['local_aplicacao'])->toBeNull()->and($m[$this->linhaLona]['funcionario_id'])->toBeNull();
});

it('UC-PCROT-16 · a OS nasce com as instruções de produção do item, e a Ficha as mostra; o item de outra empresa e a observação interna não vêm', function () {
    if (! Schema::hasTable(MedidasDoItemDaVenda::TABELA) || ! Schema::hasColumn(MedidasDoItemDaVenda::TABELA, 'acabamento')
        || ! Schema::hasColumn('pcp_ordens', 'prioridade')) {
        $this->markTestSkipped('colunas das instruções (UC-V449) ausentes — migrations não rodaram.');
    }
    $tx = v3osVenda($this, 'grafica');
    v3osRoteiro($this->b98, 'Padrão da casa', true);
    $posto = (int) DB::table('pcp_postos')->insertGetId(['business_id' => $this->b98, 'codigo' => 'V3OS-'.uniqid(), 'nome' => 'Látex HP 3600',
        'setor' => 'Impressão', 'tipo_custo' => 'maquina', 'custo_hora' => '30.00', 'created_at' => now(), 'updated_at' => now()]);
    $postoAlheio = (int) DB::table('pcp_postos')->insertGetId(['business_id' => $this->b99, 'codigo' => 'V3OS-'.uniqid(), 'nome' => 'Posto da 99',
        'tipo_custo' => 'maquina', 'custo_hora' => '30.00', 'created_at' => now(), 'updated_at' => now()]);
    $local = EstoqueFixture::locationId($this->b98, '-V3OS');
    $localAlheio = EstoqueFixture::locationId($this->b99, '-V3OS');
    $base = ['business_id' => $this->b98, 'transaction_id' => $tx->id, 'pecas' => 1, 'created_at' => now(), 'updated_at' => now()];
    // Um insert por item: as colunas diferem, e o insert de várias linhas exige as mesmas em todas.
    DB::table(MedidasDoItemDaVenda::TABELA)->insert(
        $base + ['transaction_sell_line_id' => $this->linhaLona, 'acabamento' => 'Ilhós', 'posto_id' => $posto, 'prioridade' => 'urgente',
            'local_estoque_id' => $local, 'prazo_equipe' => '2026-12-29', 'prazo_etapa' => '2026-12-30', 'obs_producao' => 'Conferir a cor',
            'arquivo_arte' => '\\\\servidor\\artes\\lona.pdf', 'obs_interna' => 'Cliente paga no fim do mês']
    );
    // O item aponta posto e local da 99: os nomes não podem vir para a OS da 98 (Tier 0).
    DB::table(MedidasDoItemDaVenda::TABELA)->insert(
        $base + ['transaction_sell_line_id' => $this->linhaAdesivo, 'posto_id' => $postoAlheio, 'local_estoque_id' => $localAlheio, 'prioridade' => 'normal']
    );

    app(IniciarPipelineVendaV3::class)->iniciar($tx, (int) $this->vendedor->id);
    v3osAprovar($this, $tx);

    $ordens = v3osOrdens($this->b98, $tx->id)->keyBy('transaction_sell_line_id');
    expect($ordens)->toHaveCount(2);
    $lona = $ordens[$this->linhaLona];
    $adesivo = $ordens[$this->linhaAdesivo];
    $nomeLocal = (string) DB::table('business_locations')->where('id', $local)->value('name');
    expect([$lona->equipamento, $lona->prioridade, $lona->requisitar_de, substr((string) $lona->prazo_equipe, 0, 10), substr((string) $lona->prazo_etapa, 0, 10),
        $lona->obs_producao, $lona->arquivo_arte, $lona->acabamentos])
        ->toBe(['Látex HP 3600 · Impressão', 'urgente', $nomeLocal, '2026-12-29', '2026-12-30', 'Conferir a cor', '\\\\servidor\\artes\\lona.pdf', 'Ilhós']);
    // Controle: a outra linha copiou o que era dela (prioridade), e só os nomes alheios ficaram de fora.
    expect([$adesivo->prioridade, $adesivo->equipamento, $adesivo->requisitar_de])->toBe(['normal', null, null]);
    expect(Schema::hasColumn('pcp_ordens', 'obs_interna'))->toBeFalse();
    expect((float) $lona->quantidade)->toBe(2.0);

    $os = app(FichaDaOrdem::class)->montar($this->b98, (int) $lona->id)['os'];
    expect([$os['equipamento'], $os['prioridade'], $os['requisitar_de'], $os['prazo_equipe'], $os['prazo_etapa'], $os['obs_producao'], $os['arquivo_arte']])
        ->toBe(['Látex HP 3600 · Impressão', 'urgente', $nomeLocal, '2026-12-29', '2026-12-30', 'Conferir a cor', '\\\\servidor\\artes\\lona.pdf']);
    expect(json_encode($os))->not->toContain('paga no fim');
});

it('UC-PCROT-17 · desativar o roteiro: deixa de gerar OS e sai do prazo, tira a marca de padrão, e reativar volta; 99 404; sem producao.access 403', function () {
    $gestor = $this->usuarioComPermissoes(['producao.access'], $this->B98);
    $tx = v3osVenda($this, 'cv-pequena');
    $padrao = v3osRoteiro($this->b98, 'Padrão da casa', true);
    $url = "/producao/roteiros/{$this->roteiroLona}/ativo";

    // CONTROLE: ativo, a lona entra no prazo (o adesivo não tem roteiro; o prazo não usa o padrão).
    $antes = app(PrazoPelaFila::class)->daVenda($this->b98, $tx->id);
    expect($antes['itens'])->toHaveCount(1)->and($antes['sem_roteiro'])->toHaveCount(1);

    v3osComo($this, $gestor)->put($url, ['ativo' => false])->assertSessionHasNoErrors();
    $this->put("/producao/roteiros/$padrao/ativo", ['ativo' => false])->assertSessionHasNoErrors();
    expect(DB::table('pcp_roteiros')->where('id', $this->roteiroLona)->value('ativo'))->toBeFalsy();
    expect(DB::table('pcp_roteiros')->where('id', $padrao)->value('padrao'))->toBeFalsy();
    // O vínculo do produto fica, para reativar sem religar.
    expect(DB::table('pcp_produto_roteiro')->where('business_id', $this->b98)->where('product_id', $this->lona)->value('roteiro_id'))->toBe($this->roteiroLona);

    // Inativo não entra no prazo nem gera OS: a lona conta como produto sem roteiro.
    $depois = app(PrazoPelaFila::class)->daVenda($this->b98, $tx->id);
    expect($depois['itens'])->toHaveCount(0)->and($depois['sem_roteiro'])->toHaveCount(2);
    app(IniciarPipelineVendaV3::class)->iniciar($tx, (int) $this->vendedor->id);
    v3osComo($this, $this->vendedor)->postJson("/producao/vendas/{$tx->id}/criar-os")->assertOk()
        ->assertJson(['created_count' => 0, 'sem_roteiro' => 2]);
    expect(v3osOrdens($this->b98, $tx->id))->toHaveCount(0);

    // Reativar volta a gerar a OS da lona.
    v3osComo($this, $gestor)->put($url, ['ativo' => true])->assertSessionHasNoErrors();
    v3osComo($this, $this->vendedor)->postJson("/producao/vendas/{$tx->id}/criar-os")->assertOk()->assertJson(['created_count' => 1]);
    expect((int) v3osOrdens($this->b98, $tx->id)[0]->transaction_sell_line_id)->toBe($this->linhaLona);

    $daOutra = $this->usuarioComPermissoes(['producao.access'], $this->B99);
    v3osComo($this, $daOutra)->put($url, ['ativo' => false])->assertNotFound();
    $semAcesso = $this->usuarioComPermissoes(['sell.view'], $this->B98);
    v3osComo($this, $semAcesso)->put($url, ['ativo' => false])->assertForbidden();
    expect(DB::table('pcp_roteiros')->where('id', $this->roteiroLona)->value('ativo'))->toBeTruthy();
});

it('UC-PCROT-18 [V0] · a quantidade mudou por fora das medidas: a OS leva a quantidade vendida e as instruções, não a peça antiga', function () {
    if (! Schema::hasTable(MedidasDoItemDaVenda::TABELA)) {
        $this->markTestSkipped('Sem a tabela de medidas da V3.');
    }
    $tx = v3osVenda($this, null);
    DB::table(MedidasDoItemDaVenda::TABELA)->insert(['business_id' => $this->b98, 'transaction_id' => $tx->id, 'transaction_sell_line_id' => $this->linhaLona,
        'pecas' => 3, 'altura' => 1.5, 'largura' => 2, 'area' => 9, 'tipo_impressao' => 'Digital solvente', 'local_aplicacao' => 'Fachada']);
    $ler = fn (float $vendida) => DB::table('transaction_sell_lines')->where('id', $this->linhaLona)->update(['quantity' => $vendida])
        ? (new MedidasDoItemDaVenda())->daVenda($this->b98, [$this->linhaLona])[$this->linhaLona] : [];

    $certa = $ler(9);
    expect([$certa['pecas'], (float) $certa['altura'], (float) $certa['largura'], (float) $certa['area']])->toBe([3, 1.5, 2.0, 9.0]);
    expect($ler(9.01)['pecas'])->toBe(3); // a casa decimal da empresa
    $velha = $ler(6);
    expect([$velha['pecas'], $velha['altura'], $velha['largura'], $velha['area']])->toBe([null, null, null, null]);
    expect([$velha['tipo_impressao'], $velha['local_aplicacao']])->toBe(['Digital solvente', 'Fachada']);
});
