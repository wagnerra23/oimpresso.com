<?php

// @covers-us US-SELL-066

declare(strict_types=1);

use App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda;
use App\Domain\Devolucao\Services\RelatorioDevolucaoPorCausa;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Devolução — relatório por causa (2026-12-10, comparação com o mercado: "relatório geral por
 * causa"). SÓ LEITURA: período × causa, ocorrências e valor.
 *
 *   efetivadas do mês somadas por causa; o total conta cada ocorrência uma vez ................ UC-DVCAU-01
 *   aguardando recebimento separado; cancelada fora ........................................... UC-DVCAU-02
 *   período (mês passado × mês atual) e mês a mês; invertido e mais de 2 anos ................. UC-DVCAU-03
 *   isolamento por empresa (e pelo filtro de local) ........................................... UC-DVCAU-04
 *   permissão, "só as minhas" e nada gravado ................................................... UC-DVCAU-05
 *   a rota que o botão "Por causa" da lista abre ............................................... UC-DVOC-38
 *
 * Tenants: 98 (dono) × 99 (vítima). Nunca biz=4. Nada aqui grava pelo relatório.
 *
 * REGRA MESTRE — CONTA À MÃO (independente do código):
 *
 *   tenant 98 · venda V (sem nota) com 3 linhas:
 *     P placas 10 un × 100,00 = 1.000,00 · B banner 1 un × 500,00 · K adesivo 4 un × 25,00
 *
 *   DV-a  devolver 3 P (Produção) = 3 × 100,00 = 300,00 + abater 10% B (Comercial) = 10% de 500,00 = 50,00
 *         efetivada hoje · total 350,00
 *   DV-b  devolver 1 K (Transporte) = 25,00 · efetivada hoje
 *   DV-c  devolver 2 P (Produção) = 200,00 · confirmada SEM receber (aguardando recebimento)
 *   DV-d  devolver 1 P (Arte) = 100,00 · efetivada e CANCELADA (fica fora)
 *
 *   | grupo / causa              | ocorrências | devolvido | abatido | valor  |
 *   |----------------------------|-------------|-----------|---------|--------|
 *   | efetivadas · Produção      |      1      |   300,00  |   0,00  | 300,00 |
 *   | efetivadas · Comercial     |      1      |     0,00  |  50,00  |  50,00 |
 *   | efetivadas · Transporte    |      1      |    25,00  |   0,00  |  25,00 |
 *   | efetivadas · Arte, Cliente |      0      |     0,00  |   0,00  |   0,00 |
 *   | efetivadas · TOTAL         | 2 (a e b)   |   325,00  |  50,00  | 375,00 |
 *   | aguardando · Produção      |      1      |   200,00  |   0,00  | 200,00 |
 *   | aguardando · TOTAL         |      1      |   200,00  |   0,00  | 200,00 |
 *
 *   UC-DVCAU-03 · DV-b passa a ter efetivada no dia 5 do mês passado:
 *     mês atual: total 1 (DV-a), 300,00 + 50,00 = 350,00, Transporte 0
 *     do dia 1 do mês passado ao fim do mês atual: total 2, 375,00 · mês a mês:
 *       mês passado Transporte 25,00 (1) · total 25,00 (1)
 *       mês atual   Produção 300,00 (1) · Comercial 50,00 (1) · total 350,00 (1)
 *   UC-DVCAU-04 · tenant 99: uma ocorrência efetivada hoje, Produção, 40,00 (no razão dela)
 *     o 98 não vê 40,00; o serviço chamado com a empresa 99 soma só 40,00.
 *
 * Não roda local (proibicoes.md: Pest só no CI). Lane: domain-pest.yml (MySQL, descobre a pasta).
 */
uses(DatabaseTransactions::class);

function dcaVersao(): string
{
    $manifest = public_path('build-inertia/manifest.json');

    return file_exists($manifest) ? md5_file($manifest) : '1';
}

function dcaJson(): array
{
    return ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
}

function dcaUsuario(int $bizId, array $permissoes): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => 'DCA Causa',
        'username' => 'dca_' . uniqid(),
        'password' => bcrypt('ci'),
        'business_id' => $bizId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $user = User::findOrFail($id);
    foreach ($permissoes as $p) {
        Permission::findOrCreate($p, 'web');
        $user->givePermissionTo($p);
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function dcaComo(object $test, User $user): void
{
    $test->actingAs($user)->withSession([
        'user' => ['id' => $user->id, 'business_id' => (int) $user->business_id],
        'business' => [
            'id' => (int) $user->business_id,
            'date_format' => 'd/m/Y',
            'time_format' => 24,
            'currency_precision' => 2,
            'quantity_precision' => 2,
            'enabled_modules' => [],
        ],
        'currency' => ['thousand_separator' => '.', 'decimal_separator' => ',', 'symbol' => 'R$', 'code' => 'BRL'],
    ]);
    request()->setLaravelSession(app('session')->driver());
}

/** A página (sem o relatório, que é deferido). */
function dcaPagina(object $t, string $query = ''): array
{
    // withHeaders acumula entre requisições: sem limpar, o cabeçalho de recarga parcial do
    // dcaRelatorio anterior ia junto e a página voltava só com o relatório.
    $t->flushHeaders();
    $r = $t->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => dcaVersao(),
        'X-Requested-With' => 'XMLHttpRequest',
    ])->get('/vendas/devolucoes/por-causa' . $query);
    $r->assertStatus(200);

    return json_decode($r->getContent(), true);
}

/** O relatório deferido, como o `<Deferred>` da tela pede. */
function dcaRelatorio(object $t, string $query = ''): array
{
    $t->flushHeaders();
    $r = $t->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => dcaVersao(),
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Data' => 'relatorio',
        'X-Inertia-Partial-Component' => 'SellReturn/PorCausa/Index',
    ])->get('/vendas/devolucoes/por-causa' . $query);
    $r->assertStatus(200);

    return json_decode($r->getContent(), true)['props']['relatorio'];
}

/** grupo → causa → [ocorrências, devolvido, abatido, valor]; e o total do grupo. */
function dcaQuadro(array $relatorio): array
{
    $q = [];
    foreach ($relatorio['grupos'] as $g) {
        foreach ($g['linhas'] as $l) {
            $q[$g['grupo']][$l['causa']] = [(int) $l['ocorrencias'], (float) $l['devolvido'], (float) $l['abatido'], (float) $l['valor']];
        }
        $t = $g['total'];
        $q[$g['grupo']]['TOTAL'] = [(int) $t['ocorrencias'], (float) $t['devolvido'], (float) $t['abatido'], (float) $t['valor']];
    }

    return $q;
}

function dcaLinha(object $t, \Tests\Support\EstoqueProduto $p, float $qtd, float $preco): int
{
    return (int) DB::table('transaction_sell_lines')->insertGetId([
        'transaction_id' => $t->venda['transaction_id'],
        'product_id' => $p->productId,
        'variation_id' => $p->variations[0]['variation_id'],
        'quantity' => $qtd,
        'quantity_returned' => 0,
        'unit_price' => $preco,
        'unit_price_inc_tax' => $preco,
        'item_tax' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function dcaConcluir(object $t, array $itens, array $extra = []): array
{
    return $t->withHeaders(dcaJson())->post(
        "/vendas/devolucoes/venda/{$t->venda['transaction_id']}/concluir",
        array_merge(['itens' => $itens], $extra)
    )->assertOk()->json('ocorrencia');
}

/** As quatro ocorrências da conta à mão, pelo fluxo real (concluir e cancelar). */
function dcaCenario(object $t): void
{
    $dev = fn (int $linha, float $qtd, string $causa) => ['sell_line_id' => $linha, 'resolucao' => 'devolver', 'quantidade' => $qtd, 'motivo' => 'defeito', 'causa' => $causa];
    $t->dvA = dcaConcluir($t, [$dev($t->linhaP, 3, 'producao'), ['sell_line_id' => $t->linhaB, 'resolucao' => 'abater', 'percentual' => 10, 'motivo' => 'divergencia', 'causa' => 'comercial']]);
    $t->dvB = dcaConcluir($t, [$dev($t->linhaK, 1, 'transporte')]);
    $t->dvC = dcaConcluir($t, [$dev($t->linhaP, 2, 'producao')], ['receber_agora' => false]);
    $t->dvD = dcaConcluir($t, [$dev($t->linhaP, 1, 'arte')]);
    $t->withHeaders(dcaJson())->post("/vendas/devolucoes/{$t->dvD['id']}/cancelar", ['motivo' => 'lançada errado'])->assertOk();

    // PRÉ-CONDIÇÃO: os estados que a conta à mão supõe (senão o teste passa no vácuo).
    $estado = fn (array $oc) => DB::table('devolucao_ocorrencias')->where('business_id', $t->bizId)->where('id', $oc['id'])->first(['estado', 'efetivada_em', 'cancelada_em', 'total']);
    expect($estado($t->dvA)->efetivada_em)->not->toBeNull()
        ->and(round((float) $estado($t->dvA)->total, 2))->toBe(350.0)
        ->and($estado($t->dvB)->efetivada_em)->not->toBeNull()
        ->and($estado($t->dvC)->estado)->toBe('aguardando_recebimento')
        ->and($estado($t->dvC)->efetivada_em)->toBeNull()
        ->and(round((float) $estado($t->dvC)->total, 2))->toBe(200.0)
        ->and($estado($t->dvD)->estado)->toBe('cancelada');
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente — roda na lane MySQL (domain-pest).');
    }
    foreach (['devolucao_ocorrencias', 'devolucao_ocorrencia_itens', 'devolucao_lancamentos', 'users'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $this->markTestSkipped("Tabela {$tabela} ausente — roda na lane MySQL com as migrations.");
        }
    }
    if (! Schema::hasColumn('devolucao_ocorrencia_itens', 'causa')) {
        $this->markTestSkipped('Migração das causas ausente (devolucao_ocorrencia_itens.causa).');
    }

    Storage::fake();
    config(['nfebrasil.devolucao_pela_venda' => false, 'nfebrasil.devolucao_pela_venda_business_ids' => [],
        'fiscal.nota_credito' => false, 'fiscal.nota_credito_business_ids' => [], 'fiscal.devolucao_nfce' => false]);

    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBizId = (int) $this->seededSupportClientTenant()->id;
    // PRÉ-CONDIÇÃO: duas empresas DISTINTAS (senão o Tier 0 é tautológico).
    expect($this->outroBizId)->not->toBe($this->bizId);
    DB::table('business')->where('id', $this->bizId)->update(['transaction_edit_days' => null]);

    // ── tenant 98: venda V com placas, banner e adesivo ──
    $this->loc = EstoqueFixture::locationId($this->bizId);
    $this->p = EstoqueFixture::singleProduct($this->bizId);
    $this->b = EstoqueFixture::singleProduct($this->bizId);
    $this->k = EstoqueFixture::singleProduct($this->bizId);
    EstoqueFixture::setStock($this->p, 0, $this->loc, 20.0);
    EstoqueFixture::setStock($this->b, 0, $this->loc, 5.0);
    EstoqueFixture::setStock($this->k, 0, $this->loc, 10.0);
    $this->venda = EstoqueFixture::saleWithLine($this->p, 0, $this->loc, 10.0, 100.00);
    $this->linhaP = (int) $this->venda['sell_line_id'];
    $this->linhaB = dcaLinha($this, $this->b, 1.0, 500.00);
    $this->linhaK = dcaLinha($this, $this->k, 4.0, 25.00);
    $this->usuario = dcaUsuario($this->bizId, ['access_sell_return', 'access_all_locations', 'sell.payments']);
    DB::table('transactions')->where('id', $this->venda['transaction_id'])->update([
        'invoice_no' => 'DCA-' . uniqid(), 'total_before_tax' => 1600.00, 'final_total' => 1600.00,
    ]);

    // ── tenant 99 (vítima): uma ocorrência efetivada hoje, Produção, 40,00 no razão dela ──
    $this->locOutro = EstoqueFixture::locationId($this->outroBizId);
    $r = EstoqueFixture::singleProduct($this->outroBizId);
    EstoqueFixture::setStock($r, 0, $this->locOutro, 9.0);
    $vendaOutro = EstoqueFixture::saleWithLine($r, 0, $this->locOutro, 3.0, 40.00);
    $this->ocorrenciaOutro = app(OcorrenciaDevolucaoVenda::class)->criarRascunho(
        $this->outroBizId,
        $vendaOutro['transaction_id'],
        [['sell_line_id' => $vendaOutro['sell_line_id'], 'quantidade' => 1, 'motivo' => 'defeito', 'causa' => 'producao']],
        ['created_by' => EstoqueFixture::userId($this->outroBizId)]
    );
    DB::table('devolucao_ocorrencias')->where('business_id', $this->outroBizId)->where('id', $this->ocorrenciaOutro->id)
        ->update(['estado' => 'concluida', 'efetivada_em' => now(), 'total' => 40.00]);
    DB::table('devolucao_lancamentos')->insert([
        'business_id' => $this->outroBizId, 'ocorrencia_id' => $this->ocorrenciaOutro->id,
        'transaction_sell_line_id' => $vendaOutro['sell_line_id'], 'parte' => 1, 'efeito' => 'devolucao',
        'motivo' => 'defeito', 'causa' => 'producao', 'quantidade' => 1, 'valor' => 40.00, 'conta' => 'devolucao_vendas',
        'abate_cliente' => true, 'data' => Carbon::today()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    dcaComo($this, $this->usuario);

    // ANTES — medido: o 98 começa sem ocorrência no mês (senão as somas não são as da conta à mão).
    expect(DB::table('devolucao_ocorrencias')->where('business_id', $this->bizId)->count())->toBe(0);
});

// ── UC-DVCAU-01 ─────────────────────────────────────────────────────────────────────────────

it('UC-DVCAU-01 [V0] efetivadas do mês por causa: Produção 300,00 · Comercial 50,00 · Transporte 25,00 · total 2 ocorrências, 375,00', function () {
    dcaCenario($this);

    $pagina = dcaPagina($this);
    $hoje = Carbon::today();
    expect($pagina['component'])->toBe('SellReturn/PorCausa/Index')
        ->and($pagina['props'])->not->toHaveKey('relatorio')
        ->and(collect($pagina['deferredProps'] ?? [])->flatten()->all())->toContain('relatorio')
        ->and($pagina['props']['filtros']['inicio'])->toBe($hoje->copy()->startOfMonth()->toDateString())
        ->and($pagina['props']['filtros']['fim'])->toBe($hoje->copy()->endOfMonth()->toDateString())
        ->and($pagina['props']['so_as_minhas'])->toBeFalse();

    $q = dcaQuadro(dcaRelatorio($this));
    // Caminho (a): a conta à mão do cabeçalho.
    expect($q['efetivadas']['producao'])->toBe([1, 300.0, 0.0, 300.0])
        ->and($q['efetivadas']['comercial'])->toBe([1, 0.0, 50.0, 50.0])
        ->and($q['efetivadas']['transporte'])->toBe([1, 25.0, 0.0, 25.0])
        ->and($q['efetivadas']['arte'])->toBe([0, 0.0, 0.0, 0.0])
        ->and($q['efetivadas']['cliente'])->toBe([0, 0.0, 0.0, 0.0])
        ->and($q['efetivadas']['TOTAL'])->toBe([2, 325.0, 50.0, 375.0])
        ->and($q['efetivadas'])->not->toHaveKey('sem_causa');

    // Caminho (b): o total das efetivadas bate com a soma dos totais gravados nas ocorrências.
    $gravado = round((float) DB::table('devolucao_ocorrencias')->where('business_id', $this->bizId)
        ->whereIn('id', [$this->dvA['id'], $this->dvB['id']])->sum('total'), 2);
    expect($gravado)->toBe(375.0);
});

// ── UC-DVCAU-02 ─────────────────────────────────────────────────────────────────────────────

it('UC-DVCAU-02 [V0] aguardando recebimento separado (Produção 200,00); a cancelada (Arte 100,00) fica fora', function () {
    dcaCenario($this);

    $q = dcaQuadro(dcaRelatorio($this));
    expect($q['aguardando']['producao'])->toBe([1, 200.0, 0.0, 200.0])
        ->and($q['aguardando']['TOTAL'])->toBe([1, 200.0, 0.0, 200.0])
        ->and($q['efetivadas']['TOTAL'])->toBe([2, 325.0, 50.0, 375.0])
        ->and($q['efetivadas']['arte'])->toBe([0, 0.0, 0.0, 0.0])
        ->and($q['aguardando']['arte'])->toBe([0, 0.0, 0.0, 0.0]);
});

// ── UC-DVCAU-03 ─────────────────────────────────────────────────────────────────────────────

it('UC-DVCAU-03 [V0] período: DV-b no mês passado sai do mês atual e volta no período de dois meses, com o mês a mês', function () {
    dcaCenario($this);
    $passado = Carbon::today()->subMonthNoOverflow()->startOfMonth()->addDays(4)->setTime(10, 0);
    DB::table('devolucao_ocorrencias')->where('business_id', $this->bizId)->where('id', $this->dvB['id'])->update(['efetivada_em' => $passado]);

    // Mês atual (padrão): só DV-a.
    $q = dcaQuadro(dcaRelatorio($this));
    expect($q['efetivadas']['transporte'])->toBe([0, 0.0, 0.0, 0.0])
        ->and($q['efetivadas']['TOTAL'])->toBe([1, 300.0, 50.0, 350.0]);

    // Do dia 1 do mês passado ao fim do mês atual: as duas, e o mês a mês.
    $de = $passado->copy()->startOfMonth()->toDateString();
    $ate = Carbon::today()->endOfMonth()->toDateString();
    $rel = dcaRelatorio($this, "?inicio={$de}&fim={$ate}");
    expect(dcaQuadro($rel)['efetivadas']['TOTAL'])->toBe([2, 325.0, 50.0, 375.0])
        ->and($rel['meses'])->toHaveCount(2);
    [$mesPassado, $mesAtual] = $rel['meses'];
    // No JSON 25.0 chega como 25: compara como número, igual ao dcaQuadro.
    $mes = fn (array $c): array => [(int) $c['ocorrencias'], (float) $c['valor']];
    expect($mesPassado['mes'])->toBe($passado->format('Y-m'))
        ->and($mes($mesPassado['por_causa']['transporte']))->toBe([1, 25.0])
        ->and($mes($mesPassado['total']))->toBe([1, 25.0])
        ->and($mes($mesAtual['por_causa']['producao']))->toBe([1, 300.0])
        ->and($mes($mesAtual['por_causa']['comercial']))->toBe([1, 50.0])
        ->and($mes($mesAtual['total']))->toBe([1, 350.0]);

    // Período invertido é desvirado (mesmo resultado).
    $invertido = dcaPagina($this, "?inicio={$ate}&fim={$de}")['props']['filtros'];
    expect($invertido['inicio'])->toBe($de)->and($invertido['fim'])->toBe($ate)->and($invertido['cortado'])->toBeFalse();
    expect(dcaQuadro(dcaRelatorio($this, "?inicio={$ate}&fim={$de}"))['efetivadas']['TOTAL'])->toBe([2, 325.0, 50.0, 375.0]);

    // Mais de 2 anos: cortado, o fim fica, o início anda.
    $longo = dcaPagina($this, '?inicio=2020-01-01&fim=' . $ate)['props']['filtros'];
    expect($longo['cortado'])->toBeTrue()
        ->and($longo['fim'])->toBe($ate)
        ->and($longo['inicio'])->toBe(Carbon::parse($ate)->subDays(RelatorioDevolucaoPorCausa::MAX_DIAS - 1)->toDateString());

    // Data inválida cai no padrão (mês atual).
    expect(dcaPagina($this, '?inicio=2026-02-31&fim=xx')['props']['filtros']['inicio'])->toBe(Carbon::today()->startOfMonth()->toDateString());
});

// ── UC-DVCAU-04 ─────────────────────────────────────────────────────────────────────────────

it('UC-DVCAU-04 [T0] o 98 não vê a devolução do 99, nem pelo filtro de local; o 99 vê só os 40,00 dele', function () {
    dcaCenario($this);
    // PRÉ-CONDIÇÃO: a ocorrência do 99 existe, efetivada neste mês, com razão (senão passa no vácuo).
    expect(DB::table('devolucao_lancamentos')->where('business_id', $this->outroBizId)->where('ocorrencia_id', $this->ocorrenciaOutro->id)->sum('valor'))
        ->toEqual(40);

    $q = dcaQuadro(dcaRelatorio($this));
    expect($q['efetivadas']['producao'])->toBe([1, 300.0, 0.0, 300.0])
        ->and($q['efetivadas']['TOTAL'])->toBe([2, 325.0, 50.0, 375.0]);

    // Local do 99: fora da lista e ignorado no filtro.
    $pagina = dcaPagina($this, "?local={$this->locOutro}");
    expect(array_column($pagina['props']['locais'], 'id'))->not->toContain($this->locOutro)
        ->and($pagina['props']['filtros']['local'])->toBeNull();
    expect(dcaQuadro(dcaRelatorio($this, "?local={$this->locOutro}"))['efetivadas']['TOTAL'])->toBe([2, 325.0, 50.0, 375.0]);
    // Local do 98: aceito, mesmos números (tudo é desse local).
    expect(dcaPagina($this, "?local={$this->loc}")['props']['filtros']['local'])->toBe($this->loc);

    // O serviço chamado pela empresa 99 soma só o que é dela.
    $hoje = Carbon::today();
    $do99 = app(RelatorioDevolucaoPorCausa::class)->gerar($this->outroBizId, $hoje->copy()->startOfMonth(), $hoje->copy()->endOfMonth(), null, 'all', null);
    $q99 = dcaQuadro($do99);
    expect($q99['efetivadas']['producao'])->toBe([1, 40.0, 0.0, 40.0])
        ->and($q99['efetivadas']['TOTAL'])->toBe([1, 40.0, 0.0, 40.0])
        ->and($q99['aguardando']['TOTAL'])->toBe([0, 0.0, 0.0, 0.0]);
});

// ── UC-DVCAU-05 ─────────────────────────────────────────────────────────────────────────────

it('UC-DVCAU-05 [T0] sem permissão 403; "só as minhas" não traz a de outro usuário; abrir não grava nada', function () {
    dcaCenario($this);
    $contar = fn () => [
        DB::table('devolucao_ocorrencias')->where('business_id', $this->bizId)->count(),
        DB::table('devolucao_lancamentos')->where('business_id', $this->bizId)->count(),
        DB::table('devolucao_ocorrencias')->where('business_id', $this->bizId)->max('updated_at'),
    ];
    $antes = $contar();
    dcaRelatorio($this);
    expect($contar())->toBe($antes);

    $semAcesso = dcaUsuario($this->bizId, ['access_all_locations']);
    dcaComo($this, $semAcesso);
    $this->withHeaders(dcaJson())->get('/vendas/devolucoes/por-causa')->assertStatus(403);

    $soAsMinhas = dcaUsuario($this->bizId, ['access_own_sell_return', 'access_all_locations']);
    dcaComo($this, $soAsMinhas);
    expect(dcaPagina($this)['props']['so_as_minhas'])->toBeTrue();
    $q = dcaQuadro(dcaRelatorio($this));
    expect($q['efetivadas']['TOTAL'])->toBe([0, 0.0, 0.0, 0.0])
        ->and($q['aguardando']['TOTAL'])->toBe([0, 0.0, 0.0, 0.0]);
});

// ── UC-DVOC-38 ──────────────────────────────────────────────────────────────────────────────

it('UC-DVOC-38 a rota do botão "Por causa" abre com a permissão da lista e traz as cinco causas', function () {
    expect(route('vendas.devolucoes.por_causa', [], false))->toBe('/vendas/devolucoes/por-causa');
    $rel = dcaRelatorio($this);
    expect(array_column($rel['causas'], 'rotulo'))->toBe(['Produção', 'Arte', 'Comercial', 'Transporte', 'Cliente'])
        ->and(array_column($rel['grupos'], 'grupo'))->toBe(['efetivadas', 'aguardando'])
        ->and(dcaQuadro($rel)['efetivadas']['TOTAL'])->toBe([0, 0.0, 0.0, 0.0]);
});
