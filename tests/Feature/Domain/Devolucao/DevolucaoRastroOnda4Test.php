<?php

// @covers-us US-SELL-066

declare(strict_types=1);

use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Services\FinanceiroDaDevolucao;
use App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda;
use App\Domain\Devolucao\Services\RazaoDaDevolucao;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Devolução V3.2 · ONDA 4 · PONTOS DO WAGNER (2026-12-09) — rastreabilidade:
 *
 *   um item em várias partes, cada uma com motivo e causa; partes acima do saldo: 422 ............. UC-DVREG-19
 *   razão de lançamentos: um por parte, com a conta; Σ do que abate do cliente = total; cancelar
 *     grava o estorno e o saldo do razão volta a zero ................................................ UC-DVREG-20
 *   aba Rastro na gaveta: efeitos, baixas no Financeiro e total por causa ......................... UC-DVOC-32
 *   Tier 0: o rastro da ocorrência do 99 não aparece para o 98 ..................................... UC-DVOC-33
 *   a baixa da devolução leva a ocorrência e a observação legível; o título mostra o selo ......... UC-FSELO-01
 *   baixa feita fora da devolução fica sem origem (só de hoje pra frente; nada antigo muda) ........ UC-FSELO-02
 *
 * Tenants: 98 (dono) × 99 (vítima). Nunca biz=4. Empresa 4 intocada: nada aqui faz backfill.
 *
 * REGRA MESTRE — CONTA À MÃO (independente do código):
 *
 *   tenant 98 · venda V (sem nota, cliente C) com 3 linhas:
 *     P placas 10 un × 100,00 = 1.000,00 · estoque P 20
 *     B banner  1 un × 500,00 =   500,00 · estoque B 5
 *     K adesivo 4 un ×  25,00 =   100,00 · estoque K 10
 *     total da venda 1.600,00 · título a receber T de 1.600,00 (quando o teste cria)
 *
 *   UC-DVREG-19 · partes no MESMO item P (uma ocorrência):
 *     parte 1 devolver 3 (Produção) = 3 × 100,00 = 300,00 · fica com o cliente 10 − 3 = 7
 *     parte 2 abater 10% (Comercial) sobre o que fica: 7 × 100,00 = 700,00 · 10% = 70,00
 *     ocorrência 300,00 + 70,00 = 370,00 · estoque P 20 + 3 = 23 · devolvido P 3 · sell_return 370,00
 *   UC-DVREG-19 · dois abatimentos no banner B (outra ocorrência, em sequência):
 *     40% de 500,00 = 200,00 · o segundo vale sobre o que sobrou: 10% de 300,00 = 30,00
 *     ocorrência 230,00 · estoque B 5 (abater não mexe) · sell_return 370,00 + 230,00 = 600,00
 *   partes que passam do saldo: devolver 6 + devolver 5 = 11 > 10 → 422, nada muda
 *   devolver 10 + abater 10% em P: não sobra nada com o cliente → 422, nada muda
 *
 *   UC-DVREG-20 · razão (devolver 3 P · defeito · Produção; abater 10% B · atraso → divergência · Comercial):
 *     devolução  P 300,00 → conta devolucao_vendas     · abate do cliente
 *     abatimento B  50,00 → conta abatimento_concedido · abate do cliente
 *     Σ abate do cliente 300,00 + 50,00 = 350,00 = total da ocorrência
 *     cancelar: 2 estornos (−300,00 e −50,00) → Σ do razão 0,00 · estoque P volta a 20
 *     refazer 2 K em garantia: retrabalho_garantia → perda_qualidade, valor 0,00, não abate do cliente
 *
 *   UC-FSELO-01/02 e UC-DVOC-32 · caminho SEM escolha financeira (API, tela antiga), devolução gravada
 *     antes de 2026-12-10 (drrRegimeAntigo): o Financeiro ainda abate sozinho, e a baixa leva a origem. Com a escolha "abater" isso mudou em 2026-12-09
 *     (decisão do Luiz): ver UC-FSELO-03.
 *   UC-FSELO-01 · título T 1.600,00, sem escolha: a mesma ocorrência de 350,00
 *     T 1.600,00 − 350,00 = 1.250,00 · baixa(s) com devolucao_ocorrencia_id = a ocorrência,
 *     observação "DV-…" · selo do título: 350,00 · cancelar: T volta a 1.600,00 e o estorno da
 *     baixa leva a mesma ocorrência
 *   UC-FSELO-02 · baixa comum de 100,00 no caixa antes (T 1.600,00 → 1.500,00), depois devolver 3 P
 *     sem escolha: T 1.500,00 − 300,00 = 1.200,00 · a baixa comum segue sem origem; o selo só
 *     traz a ocorrência (300,00)
 *   UC-FSELO-03 · (2026-12-09) a mesma ocorrência de 350,00 com a escolha "abater":
 *     T 1.600,00 NÃO muda (nenhuma baixa) · nota de entrada → parcela a pagar PD 350,00, com o selo
 *     da devolução · o Financeiro agrupa T + PD: +1.600,00 − 350,00 = +1.250,00 → parcela nova G
 *     a receber 1.250,00 · T aberto 0 e PD aberto 0 (agrupadas), valor_total 1.600,00 e 350,00
 *     intactos · a composição guarda os dois · desfazer: T 1.600,00 e PD 350,00 de volta, G cancelada
 *   UC-FAGR-01 · pela tela (POST /financeiro/unificado/bulk, ação agrupar): sem a permissão
 *     financeiro.titulo.agrupar → 403 · uma parcela da empresa 99 no pedido → 422 e nada muda ·
 *     cliente diferente → 422 · desfazer um agrupamento de outra empresa → 404
 *
 * Não roda local (proibicoes.md: Pest só no CI). Lane: domain-pest.yml (MySQL, descobre a pasta).
 */
uses(DatabaseTransactions::class);

function drrVersao(): string
{
    $manifest = public_path('build-inertia/manifest.json');

    return file_exists($manifest) ? md5_file($manifest) : '1';
}

function drrJson(): array
{
    return ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
}

function drrUsuario(int $bizId, array $permissoes): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => 'DRR Rastro',
        'username' => 'drr_' . uniqid(),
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

function drrComo(object $test, User $user): void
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

function drrPagina(object $test, string $url, array $extra = []): array
{
    $res = $test->withHeaders(array_merge([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => drrVersao(),
        'X-Requested-With' => 'XMLHttpRequest',
    ], $extra))->get($url);
    $res->assertStatus(200);

    return json_decode($res->getContent(), true);
}

function drrDetalhe(object $t, int $id): ?array
{
    return drrPagina($t, "/vendas/devolucoes?ver={$id}", [
        'X-Inertia-Partial-Data' => 'detalhe',
        'X-Inertia-Partial-Component' => 'SellReturn/Ocorrencias/Index',
    ])['props']['detalhe'] ?? null;
}

function drrLinha(object $t, \Tests\Support\EstoqueProduto $p, float $qtd, float $preco): int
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

function drrConcluir(object $t, array $itens, array $extra = []): \Illuminate\Testing\TestResponse
{
    return $t->withHeaders(drrJson())->post(
        "/vendas/devolucoes/venda/{$t->venda['transaction_id']}/concluir",
        array_merge(['itens' => $itens], $extra)
    );
}

function drrDevolver(int $linha, float $qtd, string $causa, string $motivo = 'defeito'): array
{
    return ['sell_line_id' => $linha, 'resolucao' => 'devolver', 'quantidade' => $qtd, 'motivo' => $motivo, 'causa' => $causa];
}

function drrAbater(int $linha, float $percentual, string $causa, string $motivo = 'divergencia'): array
{
    return ['sell_line_id' => $linha, 'resolucao' => 'abater', 'percentual' => $percentual, 'motivo' => $motivo, 'causa' => $causa];
}

/** Estoque e devolvido de cada linha, e o sell_return da venda do 98. */
function drrRetrato(object $t): array
{
    $sr = DB::table('transactions')->where('business_id', $t->bizId)->where('type', 'sell_return')
        ->where('return_parent_id', $t->venda['transaction_id'])->value('final_total');
    $devolvido = fn (int $linha) => round((float) DB::table('transaction_sell_lines')->where('id', $linha)->value('quantity_returned'), 4);

    return [
        'estoque' => [
            'P' => EstoqueFixture::currentStock($t->p, 0, $t->loc),
            'B' => EstoqueFixture::currentStock($t->b, 0, $t->loc),
            'K' => EstoqueFixture::currentStock($t->k, 0, $t->loc),
        ],
        'devolvido' => ['P' => $devolvido($t->linhaP), 'B' => $devolvido($t->linhaB), 'K' => $devolvido($t->linhaK)],
        'sell_return_total' => $sr === null ? null : round((float) $sr, 2),
    ];
}

function drrRetratoCom(object $t, array $estoque = [], array $devolvido = [], ?float $sellReturn = null): array
{
    $r = $t->antes;
    $r['estoque'] = array_merge($r['estoque'], $estoque);
    $r['devolvido'] = array_merge($r['devolvido'], $devolvido);
    $r['sell_return_total'] = $sellReturn;

    return $r;
}

/** Linhas do razão da ocorrência, na ordem em que foram gravadas. */
function drrRazao(object $t, int $ocorrenciaId): \Illuminate\Support\Collection
{
    return DB::table('devolucao_lancamentos')->where('business_id', $t->bizId)->where('ocorrencia_id', $ocorrenciaId)->orderBy('id')->get();
}

function drrExigeFinanceiro(): void
{
    if (! Schema::hasTable('fin_titulos') || ! Schema::hasColumn('fin_titulo_baixas', 'devolucao_ocorrencia_id')
        || ! class_exists(\Modules\Financeiro\Services\DevolucaoVendaTituloService::class)) {
        test()->markTestSkipped('Módulo Financeiro ausente nesta lane (fin_titulo_baixas.devolucao_ocorrencia_id).');
    }
}

/** Devolução gravada ANTES de 2026-12-10: sem escolha, o Financeiro ainda abate a parcela da venda.
 * A regra nova (parcela a pagar, decisão do Luiz) está em DevolucaoSemEscolhaAPagarContratoTest. */
function drrRegimeAntigo(): void
{
    config(['financeiro.devolucao_a_pagar_desde' => '2999-01-01']);
}

function drrExigeRefacao(): void
{
    if (! Schema::hasTable('pcp_ordens') || ! Schema::hasColumn('pcp_ordens', 'devolucao_item_id')
        || ! class_exists(\Modules\Producao\Services\OsDeRetrabalho::class)) {
        test()->markTestSkipped('Produção com a OS de retrabalho ausente nesta lane (pcp_ordens.devolucao_item_id).');
    }
}

/** A venda vira "a prazo" com um título a receber de 1.600,00 em aberto. */
function drrTitulo(object $t, float $valor = 1600.00): int
{
    DB::table('transactions')->where('id', $t->venda['transaction_id'])->update(['payment_status' => 'due']);

    return (int) DB::table('fin_titulos')->insertGetId([
        'business_id' => $t->bizId,
        'numero' => 'DRR-' . substr(uniqid(), -8),
        'tipo' => 'receber',
        'status' => 'aberto',
        'cliente_id' => $t->cliente,
        'valor_total' => $valor,
        'valor_aberto' => $valor,
        'moeda' => 'BRL',
        'emissao' => Carbon::today()->toDateString(),
        'vencimento' => Carbon::today()->addDays(30)->toDateString(),
        'competencia_mes' => Carbon::today()->format('Y-m'),
        'origem' => 'venda',
        'origem_id' => $t->venda['transaction_id'],
        'parcela_numero' => 1,
        'parcela_total' => 1,
        'created_by' => $t->usuario->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function drrAberto(object $t, int $tituloId): float
{
    return round((float) DB::table('fin_titulos')->where('business_id', $t->bizId)->where('id', $tituloId)->value('valor_aberto'), 2);
}

/**
 * O selo do título como a lista do Financeiro monta (UnificadoController: as ocorrências das
 * baixas da empresa `$comoBiz` e o selo de cada uma), sem passar pela tela inteira.
 *
 * @return list<array{ocorrencia_id:int, numero:string, valor:float, resumo:string, link:string}>
 */
function drrSelos(int $tituloId, int $comoBiz): array
{
    $controller = app(\Modules\Financeiro\Http\Controllers\UnificadoController::class);
    $titulo = \Modules\Financeiro\Models\Titulo::query()->withoutGlobalScopes()
        ->with(['baixas' => fn ($q) => $q->withoutGlobalScopes()->orderByDesc('data_baixa')])
        ->findOrFail($tituloId);
    $ocorrencias = (new ReflectionMethod($controller, 'ocorrenciasDasBaixas'))->invoke($controller, $comoBiz, collect([$titulo]));

    return (new ReflectionMethod($controller, 'selosDeDevolucao'))->invoke($controller, $titulo, $ocorrencias);
}

function drrExigeAgrupamento(): void
{
    drrExigeFinanceiro();
    if (! class_exists(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class) || ! Schema::hasTable('fin_titulo_agrupamentos')) {
        test()->markTestSkipped('Agrupamento de parcelas ausente nesta lane.');
    }
}

/** O que a lista do Financeiro manda para o drawer: o selo da parcela a pagar da devolução. */
function drrParcelaDeDevolucao(int $tituloId): ?array
{
    $controller = app(\Modules\Financeiro\Http\Controllers\UnificadoController::class);
    $titulo = \Modules\Financeiro\Models\Titulo::query()->withoutGlobalScopes()->findOrFail($tituloId);

    return (new ReflectionMethod($controller, 'parcelaDeDevolucao'))->invoke($controller, $titulo, (array) ($titulo->metadata ?? []));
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
    if (! Schema::hasColumn('devolucao_ocorrencia_itens', 'parte') || ! Schema::hasColumn('devolucao_ocorrencia_itens', 'causa')) {
        $this->markTestSkipped('Migração dos pontos do Wagner ausente (devolucao_ocorrencia_itens.parte/causa).');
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
    $this->linhaB = drrLinha($this, $this->b, 1.0, 500.00);
    $this->linhaK = drrLinha($this, $this->k, 4.0, 25.00);
    $this->usuario = drrUsuario($this->bizId, ['access_sell_return', 'access_all_locations', 'sell.payments']);
    $this->cliente = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->bizId, 'type' => 'customer', 'name' => 'DRR Cliente ' . uniqid(),
        'contact_id' => 'DRR-' . uniqid(), 'balance' => '0.0000', 'is_default' => 0,
        'created_by' => $this->usuario->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('transactions')->where('id', $this->venda['transaction_id'])->update([
        'invoice_no' => 'DRR-' . uniqid(), 'contact_id' => $this->cliente,
        'total_before_tax' => 1600.00, 'final_total' => 1600.00,
    ]);

    // ── tenant 99 (vítima): uma ocorrência com uma linha no razão dela ──
    $this->locOutro = EstoqueFixture::locationId($this->outroBizId);
    $this->r = EstoqueFixture::singleProduct($this->outroBizId);
    EstoqueFixture::setStock($this->r, 0, $this->locOutro, 9.0);
    $this->vendaOutro = EstoqueFixture::saleWithLine($this->r, 0, $this->locOutro, 3.0, 40.00);
    $this->ocorrenciaOutro = app(OcorrenciaDevolucaoVenda::class)->criarRascunho(
        $this->outroBizId,
        $this->vendaOutro['transaction_id'],
        [['sell_line_id' => $this->vendaOutro['sell_line_id'], 'quantidade' => 1, 'motivo' => 'defeito', 'causa' => 'producao']],
        ['created_by' => EstoqueFixture::userId($this->outroBizId)]
    );
    DB::table('devolucao_lancamentos')->insert([
        'business_id' => $this->outroBizId, 'ocorrencia_id' => $this->ocorrenciaOutro->id,
        'transaction_sell_line_id' => $this->vendaOutro['sell_line_id'], 'parte' => 1, 'efeito' => 'devolucao',
        'motivo' => 'defeito', 'causa' => 'producao', 'quantidade' => 1, 'valor' => 40.00, 'conta' => 'devolucao_vendas',
        'abate_cliente' => true, 'data' => Carbon::today()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    drrComo($this, $this->usuario);

    // ANTES — medido, não assumido.
    $this->antes = [
        'estoque' => ['P' => 20.0, 'B' => 5.0, 'K' => 10.0],
        'devolvido' => ['P' => 0.0, 'B' => 0.0, 'K' => 0.0],
        'sell_return_total' => null,
    ];
    expect(drrRetrato($this))->toBe($this->antes)
        ->and(DB::table('devolucao_lancamentos')->where('business_id', $this->bizId)->count())->toBe(0);
});

// ── Partes por item ─────────────────────────────────────────────────────────────────────────

it('UC-DVREG-19 [V0][E0] devolver 3 e abater 10% no mesmo item: 300,00 + 70,00 (10% das 7 que ficam) = 370,00', function () {
    // A tela de registro traz a lista de causas (a tela exige uma por parte).
    $props = drrPagina($this, "/vendas/devolucoes/venda/{$this->venda['transaction_id']}")['props'];
    expect(collect($props['causas'])->pluck('valor')->all())->toBe(['producao', 'arte', 'comercial', 'transporte', 'cliente', 'nao_serviu', 'arrependimento']); // as duas últimas: UC-VLOJ-719

    $oc = drrConcluir($this, [drrDevolver($this->linhaP, 3, 'producao'), drrAbater($this->linhaP, 10, 'comercial')])
        ->assertOk()->json('ocorrencia');

    // Caminho (a) — a conta à mão · caminho (b) — o que o servidor gravou.
    $devolucao = round(3 * 100.00, 2);
    $abatimento = round((10 - 3) * 100.00 * 0.10, 2);
    expect($devolucao)->toBe(300.0)->and($abatimento)->toBe(70.0)
        ->and((float) $oc['total'])->toBe(round($devolucao + $abatimento, 2))
        ->and((float) $oc['abatimento'])->toBe($abatimento);

    $itens = DB::table('devolucao_ocorrencia_itens')->where('business_id', $this->bizId)->where('ocorrencia_id', $oc['id'])->orderBy('parte')->get();
    expect($itens)->toHaveCount(2)
        ->and($itens->pluck('transaction_sell_line_id')->map(fn ($v) => (int) $v)->unique()->all())->toBe([$this->linhaP])
        ->and($itens->pluck('parte')->map(fn ($v) => (int) $v)->all())->toBe([1, 2])
        ->and($itens->pluck('resolucao')->all())->toBe(['devolver', 'abater'])
        ->and($itens->pluck('causa')->all())->toBe(['producao', 'comercial'])
        ->and(round((float) $itens[0]->total, 2))->toBe(300.0)
        ->and(round((float) $itens[1]->quantidade, 4))->toBe(7.0)
        ->and(round((float) $itens[1]->total, 2))->toBe(70.0);
    expect(drrRetrato($this))->toBe(drrRetratoCom($this, ['P' => 23.0], ['P' => 3.0], 370.0));

    // Dois abatimentos no banner, na mesma ocorrência: o segundo vale sobre o que sobrou do primeiro.
    $oc2 = drrConcluir($this, [drrAbater($this->linhaB, 40, 'arte'), drrAbater($this->linhaB, 10, 'comercial')])
        ->assertOk()->json('ocorrencia');
    $primeiro = round(500.00 * 0.40, 2);
    $segundo = round((500.00 - $primeiro) * 0.10, 2);
    expect($primeiro)->toBe(200.0)->and($segundo)->toBe(30.0)
        ->and((float) $oc2['total'])->toBe(230.0);
    $totais = DB::table('devolucao_ocorrencia_itens')->where('business_id', $this->bizId)->where('ocorrencia_id', $oc2['id'])
        ->orderBy('parte')->pluck('total')->map(fn ($v) => round((float) $v, 2))->all();
    expect($totais)->toBe([200.0, 30.0])
        ->and(drrRetrato($this))->toBe(drrRetratoCom($this, ['P' => 23.0], ['P' => 3.0], 600.0));
});

it('UC-DVREG-19 [V0] partes acima do saldo, abatimento sem nada com o cliente e causa fora da lista: 422, nada muda', function () {
    $r = drrConcluir($this, [drrDevolver($this->linhaP, 6, 'producao'), drrDevolver($this->linhaP, 5, 'transporte')])->assertStatus(422);
    expect((string) $r->json('mensagem'))->toContain('As partes deste item passam do saldo');

    drrConcluir($this, [drrDevolver($this->linhaP, 10, 'producao'), drrAbater($this->linhaP, 10, 'comercial')])
        ->assertStatus(422)
        ->assertJsonFragment(['mensagem' => 'Todo o saldo deste item volta nesta ocorrência: não sobra nada com o cliente para abater.']);

    drrConcluir($this, [drrDevolver($this->linhaP, 1, 'chuva')])->assertStatus(422);

    expect(drrRetrato($this))->toBe($this->antes)
        ->and(DevolucaoOcorrencia::withoutGlobalScopes()->where('business_id', $this->bizId)
            ->where('origem_transaction_id', $this->venda['transaction_id'])->count())->toBe(0)
        ->and(DB::table('devolucao_lancamentos')->where('business_id', $this->bizId)->count())->toBe(0);
});

// ── Razão ───────────────────────────────────────────────────────────────────────────────────

it('UC-DVREG-20 [V0][E0] razão: devolução 300,00 + abatimento 50,00 = 350,00 = total; cancelar estorna e zera', function () {
    $oc = drrConcluir($this, [drrDevolver($this->linhaP, 3, 'producao'), drrAbater($this->linhaB, 10, 'comercial')])
        ->assertOk()->json('ocorrencia');

    $razao = drrRazao($this, (int) $oc['id']);
    expect($razao)->toHaveCount(2);
    $porEfeito = $razao->keyBy('efeito');
    expect((string) $porEfeito['devolucao']->conta)->toBe('devolucao_vendas')
        ->and(round((float) $porEfeito['devolucao']->valor, 2))->toBe(300.0)
        ->and((string) $porEfeito['devolucao']->causa)->toBe('producao')
        ->and((string) $porEfeito['devolucao']->motivo)->toBe('defeito')
        ->and((int) $porEfeito['devolucao']->transaction_sell_line_id)->toBe($this->linhaP)
        ->and((string) $porEfeito['abatimento']->conta)->toBe('abatimento_concedido')
        ->and(round((float) $porEfeito['abatimento']->valor, 2))->toBe(50.0)
        ->and((string) $porEfeito['abatimento']->causa)->toBe('comercial')
        ->and((int) $porEfeito['abatimento']->transaction_sell_line_id)->toBe($this->linhaB);

    // Caminho (a) — a conta à mão · caminho (b) — a soma do razão · caminho (c) — o total gravado.
    $abateCliente = round((float) $razao->where('abate_cliente', 1)->sum('valor'), 2);
    expect(round(300.00 + 50.00, 2))->toBe(350.0)
        ->and($abateCliente)->toBe(350.0)
        ->and((float) $oc['total'])->toBe($abateCliente);

    // Idempotente: lançar de novo não duplica.
    $o = DevolucaoOcorrencia::withoutGlobalScopes()->findOrFail($oc['id']);
    app(RazaoDaDevolucao::class)->lancarEfetivacao($this->bizId, $o, $this->usuario->id);
    expect(drrRazao($this, (int) $oc['id']))->toHaveCount(2);

    // Cancelar: um estorno por linha, ligado à original; o saldo do razão volta a zero.
    $this->withHeaders(drrJson())->post("/vendas/devolucoes/{$oc['id']}/cancelar", ['motivo' => 'lançada errado'])->assertOk();
    $depois = drrRazao($this, (int) $oc['id']);
    $estornos = $depois->whereNotNull('estorno_de_id');
    expect($depois)->toHaveCount(4)
        ->and($estornos)->toHaveCount(2)
        ->and($estornos->pluck('estorno_de_id')->map(fn ($v) => (int) $v)->sort()->values()->all())
            ->toBe($razao->pluck('id')->map(fn ($v) => (int) $v)->sort()->values()->all())
        ->and(round((float) $estornos->sum('valor'), 2))->toBe(-350.0)
        ->and(round((float) $depois->sum('valor'), 2))->toBe(0.0)
        ->and(drrRetrato($this))->toBe($this->antes);
});

it('UC-DVREG-20 [E0] refazer em garantia entra no razão em perda de qualidade, valor 0, sem abater do cliente', function () {
    drrExigeRefacao();

    $oc = drrConcluir($this, [
        drrDevolver($this->linhaP, 3, 'producao'),
        ['sell_line_id' => $this->linhaK, 'resolucao' => 'refazer', 'quantidade' => 2, 'motivo' => 'defeito', 'causa' => 'producao'],
    ], ['refacao_tipo' => 'garantia', 'refacao_motivo' => 'Defeito de impressão'])->assertOk()->json('ocorrencia');

    $porEfeito = drrRazao($this, (int) $oc['id'])->keyBy('efeito');
    expect($porEfeito->keys()->sort()->values()->all())->toBe(['devolucao', 'retrabalho_garantia'])
        ->and((string) $porEfeito['retrabalho_garantia']->conta)->toBe('perda_qualidade')
        ->and(round((float) $porEfeito['retrabalho_garantia']->valor, 2))->toBe(0.0)
        ->and((int) $porEfeito['retrabalho_garantia']->abate_cliente)->toBe(0)
        ->and(round((float) $porEfeito['retrabalho_garantia']->quantidade, 4))->toBe(2.0)
        // Só a devolução abate do cliente: 3 × 100,00 = 300,00 = total.
        ->and((float) $oc['total'])->toBe(300.0)
        ->and(drrRetrato($this))->toBe(drrRetratoCom($this, ['P' => 23.0], ['P' => 3.0], 300.0));
});

// ── Gaveta: aba Rastro ──────────────────────────────────────────────────────────────────────

it('UC-DVOC-32 [V0] a gaveta traz o rastro: efeitos com conta, baixa no Financeiro (sem escolha) e total por causa', function () {
    drrExigeFinanceiro();
    drrRegimeAntigo();
    $titulo = drrTitulo($this);

    // Sem escolha financeira (API, tela antiga): o Financeiro ainda abate sozinho, com a origem.
    $oc = drrConcluir($this, [drrDevolver($this->linhaP, 3, 'producao'), drrAbater($this->linhaB, 10, 'comercial')])
        ->assertOk()->json('ocorrencia');

    $detalhe = drrDetalhe($this, (int) $oc['id']);
    expect($detalhe)->not->toBeNull();
    $rastro = $detalhe['rastro'];
    expect($rastro['do_razao'])->toBeTrue()
        ->and($rastro['linhas'])->toHaveCount(2);
    $linhas = collect($rastro['linhas'])->keyBy('efeito');
    expect($linhas['devolucao']['conta'])->toBe('Devolução de vendas')
        ->and((float) $linhas['devolucao']['valor'])->toBe(300.0)
        ->and($linhas['devolucao']['causa'])->toBe('Produção')
        ->and($linhas['abatimento']['conta'])->toBe('Abatimento concedido')
        ->and((float) $linhas['abatimento']['valor'])->toBe(50.0)
        ->and($linhas['abatimento']['causa'])->toBe('Comercial');

    // Total por causa: Produção 300,00 devolvidos · Comercial 50,00 abatidos.
    $porCausa = collect($rastro['por_causa'])->keyBy('causa');
    expect((float) $porCausa['Produção']['devolvido'])->toBe(300.0)
        ->and((float) $porCausa['Comercial']['abatido'])->toBe(50.0);

    // A conta fecha: o que abate do cliente = total da ocorrência = o que foi baixado no título.
    expect((float) $rastro['totais']['abate_cliente'])->toBe(350.0)
        ->and((float) $rastro['totais']['ocorrencia'])->toBe(350.0)
        ->and($rastro['totais']['confere'])->toBeTrue()
        ->and((float) $rastro['totais']['baixado'])->toBe(350.0)
        ->and(round(1600.00 - (float) $rastro['totais']['baixado'], 2))->toBe(drrAberto($this, $titulo));
    $numeroTitulo = (string) DB::table('fin_titulos')->where('id', $titulo)->value('numero');
    expect(collect($rastro['baixas'])->pluck('titulo')->unique()->values()->all())->toBe([$numeroTitulo]);

    // Cada item mostra a parte e a causa.
    $itens = collect($detalhe['itens']);
    expect($itens->pluck('causa')->sort()->values()->all())->toBe(['Comercial', 'Produção'])
        ->and($itens->pluck('parte')->unique()->values()->all())->toBe([1]);
});

it('UC-DVOC-33 [T0] o rastro da ocorrência do 99 não aparece para o 98', function () {
    $idAlheio = (int) $this->ocorrenciaOutro->id;
    // PRÉ-CONDIÇÃO: a ocorrência do 99 existe e tem razão (senão o teste passa no vácuo).
    expect(DB::table('devolucao_lancamentos')->where('business_id', $this->outroBizId)->where('ocorrencia_id', $idAlheio)->count())
        ->toBeGreaterThan(0);

    expect(drrDetalhe($this, $idAlheio))->toBeNull();
    // O razão lido pela empresa 98 não traz linha da ocorrência do 99.
    $o = DevolucaoOcorrencia::withoutGlobalScopes()->findOrFail($idAlheio);
    $rastro = app(RazaoDaDevolucao::class)->rastro($this->bizId, $o);
    expect($rastro['do_razao'])->toBeFalse()
        ->and($rastro['baixas'])->toBe([])
        ->and(DB::table('devolucao_lancamentos')->where('business_id', $this->bizId)->count())->toBe(0);
});

// ── Financeiro: baixa com origem e selo ────────────────────────────────────────────────────

it('UC-FSELO-01 [V0] sem escolha, a baixa da devolução leva a ocorrência; o título mostra o selo; cancelar estorna com a mesma origem', function () {
    drrExigeFinanceiro();
    drrRegimeAntigo();
    $titulo = drrTitulo($this);
    expect(drrAberto($this, $titulo))->toBe(1600.0);

    $oc = drrConcluir($this, [drrDevolver($this->linhaP, 3, 'producao'), drrAbater($this->linhaB, 10, 'comercial')])
        ->assertOk()->json('ocorrencia');

    // Caminho (a) — a conta à mão · caminho (b) — o aberto do título · caminho (c) — as baixas.
    $baixas = DB::table('fin_titulo_baixas')->where('business_id', $this->bizId)->where('titulo_id', $titulo)->get();
    expect(round(1600.00 - 350.00, 2))->toBe(1250.0)
        ->and(drrAberto($this, $titulo))->toBe(1250.0)
        ->and(round((float) $baixas->sum('valor_baixa'), 2))->toBe(350.0)
        ->and($baixas->pluck('devolucao_ocorrencia_id')->map(fn ($v) => (int) $v)->unique()->values()->all())->toBe([(int) $oc['id']]);
    $numero = (string) $oc['numero'];
    foreach ($baixas as $b) {
        expect((string) $b->observacoes)->toStartWith($numero . ' · ')
            ->and((string) $b->observacoes)->toContain('abatimento 10%')
            ->and((string) $b->observacoes)->toContain('(Comercial)');
    }

    // O selo do título (o que a lista do Financeiro manda para o drawer).
    $selos = drrSelos($titulo, $this->bizId);
    expect($selos)->toHaveCount(1)
        ->and($selos[0]['ocorrencia_id'])->toBe((int) $oc['id'])
        ->and($selos[0]['numero'])->toBe($numero)
        ->and((float) $selos[0]['valor'])->toBe(350.0)
        ->and($selos[0]['link'])->toBe('/vendas/devolucoes?ver=' . $oc['id']);
    // Tier 0: lido como empresa 99, o título do 98 não traz selo.
    expect(drrSelos($titulo, $this->outroBizId))->toBe([]);

    // Cancelar: o título volta a 1.600,00 e o estorno leva a mesma ocorrência.
    $this->withHeaders(drrJson())->post("/vendas/devolucoes/{$oc['id']}/cancelar", ['motivo' => 'lançada errado'])->assertOk();
    $depois = DB::table('fin_titulo_baixas')->where('business_id', $this->bizId)->where('titulo_id', $titulo)->get();
    $estornos = $depois->whereNotNull('estorno_de_id');
    expect(drrAberto($this, $titulo))->toBe(1600.0)
        ->and($estornos->count())->toBeGreaterThan(0)
        ->and($estornos->pluck('devolucao_ocorrencia_id')->map(fn ($v) => (int) $v)->unique()->values()->all())->toBe([(int) $oc['id']])
        ->and(round((float) $depois->sum('valor_baixa'), 2))->toBe(0.0)
        ->and(drrRetrato($this))->toBe($this->antes);
});

it('UC-FSELO-02 baixa feita fora da devolução fica sem origem; o selo só traz a ocorrência', function () {
    drrExigeFinanceiro();
    drrRegimeAntigo();
    $titulo = drrTitulo($this);

    // Uma baixa comum no caixa, antes (como as baixas antigas: sem origem).
    $comum = (int) DB::table('fin_titulo_baixas')->insertGetId([
        'business_id' => $this->bizId, 'titulo_id' => $titulo, 'conta_bancaria_id' => null,
        'valor_baixa' => 100.00, 'data_baixa' => Carbon::today()->toDateString(), 'meio_pagamento' => 'dinheiro',
        'idempotency_key' => 'drr-' . uniqid(), 'observacoes' => 'Recebido no caixa',
        'created_by' => $this->usuario->id, 'created_at' => now(),
    ]);
    DB::table('fin_titulos')->where('id', $titulo)->update(['valor_aberto' => 1500.00, 'status' => 'parcial']);

    // A origem fora de um lote não faz nada.
    FinanceiroDaDevolucao::origemDaBaixa(999999, 'não pode grudar em nada');

    $oc = drrConcluir($this, [drrDevolver($this->linhaP, 3, 'producao')])
        ->assertOk()->json('ocorrencia');

    // 1.500,00 − 300,00 = 1.200,00.
    expect(round(1500.00 - 300.00, 2))->toBe(1200.0)
        ->and(drrAberto($this, $titulo))->toBe(1200.0);
    $b = DB::table('fin_titulo_baixas')->where('id', $comum)->first();
    expect($b->devolucao_ocorrencia_id)->toBeNull()
        ->and((string) $b->observacoes)->toBe('Recebido no caixa')
        ->and(DB::table('fin_titulo_baixas')->where('business_id', $this->bizId)->where('devolucao_ocorrencia_id', 999999)->count())->toBe(0);

    $selos = drrSelos($titulo, $this->bizId);
    expect($selos)->toHaveCount(1)
        ->and($selos[0]['ocorrencia_id'])->toBe((int) $oc['id'])
        ->and((float) $selos[0]['valor'])->toBe(300.0);
});

// ── 2026-12-09 · abater = parcela a pagar + agrupamento no Financeiro (decisão do Luiz) ─────

it('UC-FSELO-03 UC-DVREG-26 [V0] abater: parcela a pagar 350,00 com selo, agrupada sozinha 1.600,00 − 350,00 = 1.250,00; desfazer volta', function () {
    drrExigeAgrupamento();
    $titulo = drrTitulo($this);
    expect(drrAberto($this, $titulo))->toBe(1600.0);

    $oc = drrConcluir($this, [drrDevolver($this->linhaP, 3, 'producao'), drrAbater($this->linhaB, 10, 'comercial')],
        ['financeiro' => ['opcao' => 'abater']])->assertOk()->json('ocorrencia');

    // A parcela da venda não leva baixa de devolução (sem selo): só a compensação do agrupamento.
    expect(drrSelos($titulo, $this->bizId))->toBe([]);
    // A nota de entrada vira a parcela a pagar de 350,00 = 300,00 + 50,00, com o selo da devolução.
    $pd = DB::table('fin_titulos')->where('business_id', $this->bizId)->where('origem_chave', 'devolucao_venda:' . $oc['id'])->first();
    expect($pd)->not->toBeNull()
        ->and($pd->tipo)->toBe('pagar')
        ->and(round((float) $pd->valor_total, 2))->toBe(round(300.00 + 50.00, 2));
    $selo = drrParcelaDeDevolucao((int) $pd->id);
    expect($selo['ocorrencia_id'])->toBe((int) $oc['id'])
        ->and($selo['numero'])->toBe((string) $oc['numero'])
        ->and($selo['link'])->toBe('/vendas/devolucoes?ver=' . $oc['id']);
    // O título da venda não ganha esse selo (só a parcela a pagar).
    expect(drrParcelaDeDevolucao($titulo))->toBeNull();
    expect(drrRetrato($this))->toBe(drrRetratoCom($this, ['P' => 23.0], ['P' => 3.0], 350.0));

    // Decisão 4 (2026-12-10): o recebimento já agrupou T + PD sozinho.
    $servico = app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class);
    $grupo = $servico->doTitulo($this->bizId, (int) $pd->id);
    $g = ['agrupamento_id' => $grupo['id'], 'numero' => $grupo['numero'], 'saldo' => $grupo['saldo'], 'titulo_id' => $grupo['titulo_id']];
    $novo = DB::table('fin_titulos')->where('business_id', $this->bizId)->where('id', $g['titulo_id'])->first();
    // Caminho (a) conta à mão · (b) parcela nova · (c) saldo do grupo.
    expect(round(1600.00 - 350.00, 2))->toBe(1250.0)
        ->and(round((float) $novo->valor_total, 2))->toBe(1250.0)
        ->and($g['saldo'])->toBe(1250.0)
        ->and($novo->tipo)->toBe('receber')
        ->and((string) $novo->origem_chave)->toBe('agrupamento:' . $g['agrupamento_id']);
    // As originais: valor de sempre, aberto 0 pela baixa de compensação "Agrupada em G-…".
    expect(drrAberto($this, $titulo))->toBe(0.0)
        ->and(drrAberto($this, (int) $pd->id))->toBe(0.0)
        ->and(round((float) DB::table('fin_titulos')->where('id', $titulo)->value('valor_total'), 2))->toBe(1600.0)
        ->and(round((float) DB::table('fin_titulos')->where('id', $pd->id)->value('valor_total'), 2))->toBe(350.0);
    $baixa = DB::table('fin_titulo_baixas')->where('business_id', $this->bizId)->where('titulo_id', $titulo)->first();
    expect((string) $baixa->meio_pagamento)->toBe('compensacao')
        ->and($baixa->conta_bancaria_id)->toBeNull()
        ->and((string) $baixa->observacoes)->toStartWith('Agrupada em ' . $g['numero']);
    // A composição: o drawer de cada uma mostra o grupo e as duas parcelas.
    $porTitulo = $servico->dosTitulos($this->bizId, [$titulo, (int) $pd->id, (int) $novo->id]);
    expect($porTitulo[$titulo]['papel'])->toBe('origem')
        ->and($porTitulo[(int) $novo->id]['papel'])->toBe('resultado')
        ->and(collect($porTitulo[$titulo]['itens'])->map(fn ($i) => [$i['tipo'], $i['valor']])->all())
            ->toBe([['receber', 1600.0], ['pagar', 350.0]]);
    // Tier 0: lido como 99, nada.
    expect($servico->dosTitulos($this->outroBizId, [$titulo, (int) $pd->id]))->toBe([]);
    // A gaveta da devolução mostra que a parcela foi agrupada.
    $escolha = drrDetalhe($this, (int) $oc['id'])['financeiro']['escolha'];
    expect($escolha['modelo'])->toBe('agrupar')
        ->and($escolha['agrupamento']['numero'])->toBe($g['numero'])
        ->and((float) $escolha['agrupamento']['saldo'])->toBe(1250.0);

    // Desfazer: estornos (nada apagado), T 1.600,00 e PD 350,00 de volta, G cancelada.
    $servico->desfazer($this->bizId, $g['agrupamento_id'], (int) $this->usuario->id, 'agrupado errado');
    expect(drrAberto($this, $titulo))->toBe(1600.0)
        ->and(drrAberto($this, (int) $pd->id))->toBe(350.0)
        ->and(DB::table('fin_titulos')->where('id', $novo->id)->value('status'))->toBe('cancelado')
        ->and(DB::table('fin_titulo_baixas')->where('business_id', $this->bizId)->whereIn('titulo_id', [$titulo, (int) $pd->id])->whereNotNull('estorno_de_id')->count())->toBe(2)
        ->and($servico->dosTitulos($this->bizId, [$titulo, (int) $pd->id]))->toBe([]);
});

it('UC-FAGR-01 [T0] agrupar pela tela: sem permissão 403; parcela de outra empresa ou de outro cliente 422 e nada muda', function () {
    drrExigeAgrupamento();
    if (! \Illuminate\Support\Facades\Route::has('financeiro.unificado.bulk')) {
        $this->markTestSkipped('Rotas do Financeiro ausentes nesta lane.');
    }
    $titulo = drrTitulo($this);
    $oc = drrConcluir($this, [drrDevolver($this->linhaP, 3, 'producao')], ['financeiro' => ['opcao' => 'abater']])
        ->assertOk()->json('ocorrencia');
    $pd = (int) DB::table('fin_titulos')->where('business_id', $this->bizId)->where('origem_chave', 'devolucao_venda:' . $oc['id'])->value('id');
    expect($pd)->toBeGreaterThan(0);
    // Decisão 4: o recebimento agrupou sozinho; o Financeiro desfaz para agrupar pela tela.
    $servico = app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class);
    $servico->desfazer($this->bizId, (int) $servico->doTitulo($this->bizId, $pd)['id'], (int) $this->usuario->id, 'agrupar pela tela');
    $grupos = fn () => DB::table('fin_titulo_agrupamentos')->where('business_id', $this->bizId)->count();
    $antes = $grupos();

    // Sem a permissão: 403 e nada muda.
    $this->withHeaders(drrJson())->post('/financeiro/unificado/bulk', ['action' => 'agrupar', 'ids' => [$titulo, $pd]])->assertForbidden();
    expect($grupos())->toBe($antes)->and(drrAberto($this, $titulo))->toBe(1600.0);

    $comPermissao = drrUsuario($this->bizId, ['access_sell_return', 'access_all_locations', 'financeiro.dashboard.view', 'financeiro.titulo.agrupar']);
    drrComo($this, $comPermissao);

    // Uma parcela da empresa 99 no pedido: o pedido inteiro é recusado.
    $alheio = (int) DB::table('fin_titulos')->insertGetId([
        'business_id' => $this->outroBizId, 'numero' => 'DRR99-' . substr(uniqid(), -8), 'tipo' => 'receber', 'status' => 'aberto',
        'valor_total' => 10.00, 'valor_aberto' => 10.00, 'moeda' => 'BRL', 'emissao' => Carbon::today()->toDateString(),
        'vencimento' => Carbon::today()->addDays(30)->toDateString(), 'competencia_mes' => Carbon::today()->format('Y-m'),
        'origem' => 'manual', 'created_by' => $this->usuario->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->withHeaders(drrJson())->post('/financeiro/unificado/bulk', ['action' => 'agrupar', 'ids' => [$titulo, $pd, $alheio]])->assertStatus(422);
    expect($grupos())->toBe($antes)
        ->and(drrAberto($this, $titulo))->toBe(1600.0)
        ->and(round((float) DB::table('fin_titulos')->where('id', $alheio)->value('valor_aberto'), 2))->toBe(10.0);

    // Outro cliente: recusado.
    $outroCliente = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->bizId, 'type' => 'customer', 'name' => 'DRR Outro ' . uniqid(),
        'contact_id' => 'DRRO-' . uniqid(), 'balance' => '0.0000', 'is_default' => 0,
        'created_by' => $this->usuario->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('fin_titulos')->where('id', $pd)->update(['cliente_id' => $outroCliente]);
    $this->withHeaders(drrJson())->post('/financeiro/unificado/bulk', ['action' => 'agrupar', 'ids' => [$titulo, $pd]])
        ->assertStatus(422)->assertJsonPath('errors.ids.0', fn ($m) => str_contains($m, 'mesmo cliente'));
    expect($grupos())->toBe($antes);
    DB::table('fin_titulos')->where('id', $pd)->update(['cliente_id' => $this->cliente]);

    // Agora certo: agrupa (302 de volta para a tela) e a parcela nova é 1.600,00 − 300,00 = 1.300,00.
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->post('/financeiro/unificado/bulk', ['action' => 'agrupar', 'ids' => [$titulo, $pd]])->assertRedirect();
    $grupo = DB::table('fin_titulo_agrupamentos')->where('business_id', $this->bizId)->orderByDesc('id')->first();
    expect(round((float) $grupo->saldo, 2))->toBe(round(1600.00 - 300.00, 2));

    // Desfazer um agrupamento de outra empresa: 404, o grupo do 98 continua ativo.
    drrComo($this, drrUsuario($this->outroBizId, ['financeiro.dashboard.view', 'financeiro.titulo.agrupar']));
    $this->withHeaders(drrJson())->post("/financeiro/unificado/agrupamentos/{$grupo->id}/desfazer", ['motivo' => 'tentativa'])->assertNotFound();
    expect(DB::table('fin_titulo_agrupamentos')->where('id', $grupo->id)->value('desfeito_em'))->toBeNull();
});
