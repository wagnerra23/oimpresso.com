<?php

// @covers-us US-SELL-066

declare(strict_types=1);

use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Services\BackfillOcorrenciasLegado;
use App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Contrato HTTP das telas de ocorrências de devolução de venda (ADR 0465, onda 1, passo 3):
 *
 *   GET    /vendas/devolucoes                         → SellReturn/Ocorrencias/Index   (UC-DVOC-*)
 *   GET    /vendas/devolucoes/venda/{venda}           → SellReturn/Ocorrencias/Registrar (UC-DVREG-*)
 *   POST   /vendas/devolucoes/venda/{venda}/rascunho|concluir
 *   POST   /vendas/devolucoes/{id}/confirmar|receber|cancelar · DELETE /vendas/devolucoes/{id}
 *   GET|PUT /vendas/devolucoes/configuracao           → SellReturn/Ocorrencias/Destinos (UC-DVDES-*)
 *
 * Tenants: 98 (dono) × 99 (vítima). Nunca biz=4.
 *
 * REGRA MESTRE — CONTA À MÃO (independente do código):
 *
 *   tenant 98 · produto P · local L (venda) e local A ("avarias") · estoque L 5 · A 0
 *   venda V de 5 un × 10,00 = 50,00, sem imposto e sem desconto
 *
 *   concluir 2 un, mercadoria na mão (UC-DVREG-04):
 *     total = 2 × 10,00 = 20,00 · estoque L 5 + 2 = 7 · devolvido 2 · sell_return 20,00
 *   depois, a tela mostra o saldo 5 − 2 = 3 e "já voltou 2 na DV-xxxx" (UC-DVREG-01)
 *   cancelar essa ocorrência (UC-DVOC-07): estoque 7 − 2 = 5 · devolvido 0 · sem sell_return = o ANTES
 *
 *   concluir 2 un SEM a mercadoria (UC-DVREG-05): aguardando · estoque 5 · devolvido 0 ·
 *     reservado 2 · saldo 3; receber pela gaveta (UC-DVOC-06): estoque 7 · devolvido 2 · sell_return 20,00
 *
 *   rascunho de 3 un (UC-DVREG-03): total 30,00 · estoque 5 · devolvido 0 · reservado 0 · saldo 5;
 *     salvar de novo com 1 un: o MESMO número, total 10,00, um item só
 *
 *   pedir 6 un (saldo 5) → 422, nada muda (UC-DVREG-06)
 *
 *   tenant 99 · venda W de 3 un × 40,00, estoque 9 · nada do 98 toca o 99, e o 98 não vê o 99
 *
 * Depois de cada gravação, R2 e R3 conferem sem divergência (BackfillOcorrenciasLegado::verificar).
 *
 * Não roda local (proibicoes.md: Pest só no CI). Lane: domain-pest.yml (MySQL, descobre a pasta).
 */
uses(DatabaseTransactions::class);

function dvtVersao(): string
{
    $manifest = public_path('build-inertia/manifest.json');

    return file_exists($manifest) ? md5_file($manifest) : '1';
}

/** Headers que o cliente Inertia manda de verdade. */
function dvtInertia(array $extra = []): array
{
    return array_merge([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => dvtVersao(),
        'X-Requested-With' => 'XMLHttpRequest',
    ], $extra);
}

/** Headers do fetch JSON das telas. */
function dvtJson(): array
{
    return ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
}

function dvtUsuario(int $bizId, array $permissoes): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => 'DVT Devolucao',
        'username' => 'dvt_' . uniqid(),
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

function dvtSessao(User $user): array
{
    return [
        'user' => ['id' => $user->id, 'business_id' => (int) $user->business_id],
        'business' => [
            'id' => (int) $user->business_id,
            'date_format' => 'd/m/Y',
            'time_format' => 24,
            'currency_precision' => 2,
            'quantity_precision' => 2,
        ],
        'currency' => ['thousand_separator' => '.', 'decimal_separator' => ',', 'symbol' => 'R$', 'code' => 'BRL'],
    ];
}

function dvtComo(object $test, User $user): void
{
    $test->actingAs($user)->withSession(dvtSessao($user));
}

/** Página Inertia (JSON) de um GET. */
function dvtPagina(object $test, string $url, array $extra = []): array
{
    $res = $test->withHeaders(dvtInertia($extra))->get($url);
    $res->assertStatus(200);

    return json_decode($res->getContent(), true);
}

/** O que a REGRA MESTRE vigia na venda do 98. */
function dvtRetrato(object $t): array
{
    $sr = DB::table('transactions')->where('business_id', $t->bizId)->where('type', 'sell_return')
        ->where('return_parent_id', $t->venda['transaction_id'])->value('final_total');

    return [
        'estoque' => EstoqueFixture::currentStock($t->p, 0, $t->loc),
        'devolvido' => round((float) DB::table('transaction_sell_lines')->where('id', $t->venda['sell_line_id'])->value('quantity_returned'), 4),
        'sell_return_total' => $sr === null ? null : round((float) $sr, 2),
    ];
}

function dvtRetratoVitima(object $t): array
{
    return [
        'estoque' => EstoqueFixture::currentStock($t->r, 0, $t->locOutro),
        'devolvido' => (float) DB::table('transaction_sell_lines')->where('id', $t->vendaOutro['sell_line_id'])->value('quantity_returned'),
        'ocorrencias' => DB::table('devolucao_ocorrencias')->where('business_id', $t->outroBizId)->count(),
        'regras' => DB::table('devolucao_motivo_destinos')->where('business_id', $t->outroBizId)->count(),
    ];
}

function dvtSemDivergencia(object $t): void
{
    $divergencias = array_values(array_filter(
        app(BackfillOcorrenciasLegado::class)->verificar($t->bizId),
        fn ($d) => $d['venda_id'] === $t->venda['transaction_id']
    ));
    expect($divergencias)->toBe([]);
}

function dvtPedido(object $t, float $qtd, array $extra = []): array
{
    return array_merge([
        'itens' => [['sell_line_id' => $t->venda['sell_line_id'], 'quantidade' => $qtd, 'motivo' => 'desistencia']],
    ], $extra);
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente — roda na lane MySQL (domain-pest).');
    }
    foreach (['devolucao_ocorrencias', 'devolucao_ocorrencia_itens', 'devolucao_motivo_destinos', 'users'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $this->markTestSkipped("Tabela {$tabela} ausente — roda na lane MySQL com as migrations.");
        }
    }

    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBizId = (int) $this->seededSupportClientTenant()->id;
    // PRÉ-CONDIÇÃO: duas empresas DISTINTAS (senão o [T0] é tautológico).
    expect($this->outroBizId)->not->toBe($this->bizId);

    // ── tenant 98 ──
    $this->loc = EstoqueFixture::locationId($this->bizId);
    $this->locAvarias = EstoqueFixture::locationId($this->bizId, '-AVARIAS');
    $this->p = EstoqueFixture::singleProduct($this->bizId);
    EstoqueFixture::setStock($this->p, 0, $this->loc, 5.0);
    EstoqueFixture::setStock($this->p, 0, $this->locAvarias, 0.0);
    $this->venda = EstoqueFixture::saleWithLine($this->p, 0, $this->loc, 5.0, 10.00);
    DB::table('transactions')->where('id', $this->venda['transaction_id'])->update(['invoice_no' => 'DVT-' . uniqid()]);

    // ── tenant 99 (vítima) ──
    $this->locOutro = EstoqueFixture::locationId($this->outroBizId);
    $this->r = EstoqueFixture::singleProduct($this->outroBizId);
    EstoqueFixture::setStock($this->r, 0, $this->locOutro, 9.0);
    $this->vendaOutro = EstoqueFixture::saleWithLine($this->r, 0, $this->locOutro, 3.0, 40.00);
    $this->ocorrenciaOutro = app(OcorrenciaDevolucaoVenda::class)->criarRascunho(
        $this->outroBizId,
        $this->vendaOutro['transaction_id'],
        [['sell_line_id' => $this->vendaOutro['sell_line_id'], 'quantidade' => 1]],
        ['created_by' => EstoqueFixture::userId($this->outroBizId)]
    );

    $this->usuario = dvtUsuario($this->bizId, ['access_sell_return', 'access_all_locations']);
    dvtComo($this, $this->usuario);

    // ANTES — medido, não assumido.
    $this->antes = ['estoque' => 5.0, 'devolvido' => 0.0, 'sell_return_total' => null];
    expect(dvtRetrato($this))->toBe($this->antes);
    $this->vitima = dvtRetratoVitima($this);
    expect($this->vitima['ocorrencias'])->toBe(1);
});

// ── Lista ───────────────────────────────────────────────────────────────────────────────────

it('UC-DVOC-01 a visita Inertia recebe a lista com abas por estado, KPIs e a ocorrência registrada', function () {
    $this->withHeaders(dvtJson())->post("/vendas/devolucoes/venda/{$this->venda['transaction_id']}/concluir", dvtPedido($this, 2))->assertOk();

    $page = dvtPagina($this, '/vendas/devolucoes');
    expect($page['component'])->toBe('SellReturn/Ocorrencias/Index');

    $abas = collect($page['props']['abas'])->keyBy('estado');
    expect($abas->keys()->all())->toContain('rascunho', 'aguardando_recebimento', 'concluida', 'cancelada')
        ->and($abas['concluida']['n'])->toBe(1)
        ->and($abas['rascunho']['n'])->toBe(0);
    expect($page['props']['kpis']['em_andamento'])->toBe(0)
        ->and((float) $page['props']['kpis']['valor_mes'])->toBe(20.0);

    $linhas = $page['props']['ocorrencias']['data'];
    expect($linhas)->toHaveCount(1)
        ->and($linhas[0]['estado'])->toBe('concluida')
        ->and((float) $linhas[0]['total'])->toBe(20.0)
        ->and($linhas[0]['numero'])->toStartWith('DV-')
        ->and($linhas[0]['motivo'])->toBe('Desistência do cliente');
});

it('UC-DVOC-02 [T0] ocorrência de outra empresa não aparece, não abre na gaveta e não aceita ação', function () {
    $idAlheio = (int) $this->ocorrenciaOutro->id;
    // PRÉ-CONDIÇÃO ANTI-VÁCUO: ela existe, no 99, em rascunho.
    expect((int) DB::table('devolucao_ocorrencias')->where('id', $idAlheio)->value('business_id'))->toBe($this->outroBizId);

    $page = dvtPagina($this, "/vendas/devolucoes?ver={$idAlheio}");
    expect($page['props']['ocorrencias']['data'])->toBe([])
        ->and($page['props']['detalhe'])->toBeNull();

    $this->withHeaders(dvtJson())->post("/vendas/devolucoes/{$idAlheio}/confirmar")->assertNotFound();
    $this->withHeaders(dvtJson())->post("/vendas/devolucoes/{$idAlheio}/receber")->assertNotFound();
    $this->withHeaders(dvtJson())->post("/vendas/devolucoes/{$idAlheio}/cancelar", ['motivo' => 'teste alheio'])->assertNotFound();
    $this->withHeaders(dvtJson())->delete("/vendas/devolucoes/{$idAlheio}")->assertNotFound();

    expect(DB::table('devolucao_ocorrencias')->where('id', $idAlheio)->value('estado'))->toBe(DevolucaoOcorrencia::ESTADO_RASCUNHO);
    expect(dvtRetratoVitima($this))->toBe($this->vitima);
});

it('UC-DVOC-03 sem permissão de devolução a lista, o registro e a configuração devolvem 403', function () {
    $sem = dvtUsuario($this->bizId, ['access_all_locations']);
    dvtComo($this, $sem);

    $this->withHeaders(dvtInertia())->get('/vendas/devolucoes')->assertForbidden();
    $this->withHeaders(dvtInertia())->get("/vendas/devolucoes/venda/{$this->venda['transaction_id']}")->assertForbidden();
    $this->withHeaders(dvtJson())->post("/vendas/devolucoes/venda/{$this->venda['transaction_id']}/concluir", dvtPedido($this, 1))->assertForbidden();
    $this->withHeaders(dvtInertia())->get('/vendas/devolucoes/configuracao')->assertForbidden();
    expect(dvtRetrato($this))->toBe($this->antes);
});

it('UC-DVOC-04 a aba filtra pelo estado e a busca pelo número', function () {
    $this->withHeaders(dvtJson())->post("/vendas/devolucoes/venda/{$this->venda['transaction_id']}/rascunho", dvtPedido($this, 1))->assertOk();
    $concluida = $this->withHeaders(dvtJson())->post("/vendas/devolucoes/venda/{$this->venda['transaction_id']}/concluir", dvtPedido($this, 2))->assertOk()->json('ocorrencia');

    $rascunhos = dvtPagina($this, '/vendas/devolucoes?estado=rascunho')['props']['ocorrencias']['data'];
    expect(collect($rascunhos)->pluck('estado')->unique()->all())->toBe(['rascunho']);

    $busca = dvtPagina($this, '/vendas/devolucoes?q=' . urlencode($concluida['numero']))['props']['ocorrencias']['data'];
    expect(collect($busca)->pluck('id')->all())->toBe([$concluida['id']]);
});

it('UC-DVOC-05 a gaveta traz itens com motivo e destino e as ações do estado', function () {
    $oc = $this->withHeaders(dvtJson())->post("/vendas/devolucoes/venda/{$this->venda['transaction_id']}/concluir", dvtPedido($this, 2, [
        'receber_agora' => false,
        'itens' => [['sell_line_id' => $this->venda['sell_line_id'], 'quantidade' => 2, 'motivo' => 'defeito', 'destino_tipo' => 'estoque', 'destino_location_id' => $this->locAvarias]],
    ]))->assertOk()->json('ocorrencia');

    $detalhe = dvtPagina($this, "/vendas/devolucoes?ver={$oc['id']}", [
        'X-Inertia-Partial-Data' => 'detalhe',
        'X-Inertia-Partial-Component' => 'SellReturn/Ocorrencias/Index',
    ])['props']['detalhe'];

    expect($detalhe['numero'])->toBe($oc['numero'])
        ->and($detalhe['estado'])->toBe('aguardando_recebimento')
        ->and($detalhe['itens'])->toHaveCount(1)
        ->and((float) $detalhe['itens'][0]['quantidade'])->toBe(2.0)
        ->and($detalhe['itens'][0]['motivo'])->toBe('Defeito de fabricação')
        ->and($detalhe['itens'][0]['destino_tipo'])->toBe('estoque')
        ->and($detalhe['acoes'])->toBe(['continuar' => false, 'excluir' => false, 'receber' => true, 'cancelar' => true]);
});

it('UC-DVOC-06 [V0][E0] receber pela gaveta efetiva a ocorrência que aguardava: estoque 5 → 7, devolvido 2, sell_return 20,00', function () {
    $oc = $this->withHeaders(dvtJson())->post("/vendas/devolucoes/venda/{$this->venda['transaction_id']}/concluir", dvtPedido($this, 2, ['receber_agora' => false]))
        ->assertOk()->json('ocorrencia');
    expect($oc['estado'])->toBe('aguardando_recebimento');
    expect(dvtRetrato($this))->toBe($this->antes);

    $this->withHeaders(dvtJson())->post("/vendas/devolucoes/{$oc['id']}/receber")->assertOk()->assertJsonPath('ocorrencia.estado', 'concluida');

    expect(dvtRetrato($this))->toBe(['estoque' => 7.0, 'devolvido' => 2.0, 'sell_return_total' => 20.0]);
    dvtSemDivergencia($this);
    expect(dvtRetratoVitima($this))->toBe($this->vitima);
});

it('UC-DVOC-07 [V0][E0] cancelar exige o motivo e desfaz a devolução recebida: volta exatamente ao ANTES', function () {
    $oc = $this->withHeaders(dvtJson())->post("/vendas/devolucoes/venda/{$this->venda['transaction_id']}/concluir", dvtPedido($this, 2))
        ->assertOk()->json('ocorrencia');
    expect(dvtRetrato($this))->toBe(['estoque' => 7.0, 'devolvido' => 2.0, 'sell_return_total' => 20.0]);

    $this->withHeaders(dvtJson())->post("/vendas/devolucoes/{$oc['id']}/cancelar", [])->assertStatus(422);
    expect(dvtRetrato($this)['devolvido'])->toBe(2.0);

    $this->withHeaders(dvtJson())->post("/vendas/devolucoes/{$oc['id']}/cancelar", ['motivo' => 'lançada na venda errada'])
        ->assertOk()->assertJsonPath('ocorrencia.estado', 'cancelada');

    expect(dvtRetrato($this))->toBe($this->antes);
    dvtSemDivergencia($this);
});

it('UC-DVOC-08 exclui rascunho; ocorrência recebida não se exclui (422), cancela-se', function () {
    $rascunho = $this->withHeaders(dvtJson())->post("/vendas/devolucoes/venda/{$this->venda['transaction_id']}/rascunho", dvtPedido($this, 1))->assertOk()->json('ocorrencia');
    $this->withHeaders(dvtJson())->delete("/vendas/devolucoes/{$rascunho['id']}")->assertOk();
    expect(DB::table('devolucao_ocorrencias')->where('id', $rascunho['id'])->exists())->toBeFalse()
        ->and(DB::table('devolucao_ocorrencia_itens')->where('ocorrencia_id', $rascunho['id'])->exists())->toBeFalse();

    $recebida = $this->withHeaders(dvtJson())->post("/vendas/devolucoes/venda/{$this->venda['transaction_id']}/concluir", dvtPedido($this, 1))->assertOk()->json('ocorrencia');
    $this->withHeaders(dvtJson())->delete("/vendas/devolucoes/{$recebida['id']}")->assertStatus(422);
    expect(DB::table('devolucao_ocorrencias')->where('id', $recebida['id'])->value('estado'))->toBe('concluida');
    expect(dvtRetrato($this))->toBe(['estoque' => 6.0, 'devolvido' => 1.0, 'sell_return_total' => 10.0]);
});

it('UC-DVOC-09 quem só tem access_own_sell_return vê e mexe só nas ocorrências que criou', function () {
    $minha = $this->withHeaders(dvtJson())->post("/vendas/devolucoes/venda/{$this->venda['transaction_id']}/rascunho", dvtPedido($this, 1))->assertOk()->json('ocorrencia');

    $proprio = dvtUsuario($this->bizId, ['access_own_sell_return', 'access_all_locations']);
    dvtComo($this, $proprio);

    expect(dvtPagina($this, '/vendas/devolucoes')['props']['ocorrencias']['data'])->toBe([]);
    $this->withHeaders(dvtJson())->delete("/vendas/devolucoes/{$minha['id']}")->assertNotFound();
    expect(DB::table('devolucao_ocorrencias')->where('id', $minha['id'])->exists())->toBeTrue();

    $dele = $this->withHeaders(dvtJson())->post("/vendas/devolucoes/venda/{$this->venda['transaction_id']}/rascunho", dvtPedido($this, 1))->assertOk()->json('ocorrencia');
    expect(collect(dvtPagina($this, '/vendas/devolucoes')['props']['ocorrencias']['data'])->pluck('id')->all())->toBe([$dele['id']]);
});

// ── Registro ────────────────────────────────────────────────────────────────────────────────

it('UC-DVREG-01 o registro mostra o saldo por linha e "já voltou N na DV-x"', function () {
    $oc = $this->withHeaders(dvtJson())->post("/vendas/devolucoes/venda/{$this->venda['transaction_id']}/concluir", dvtPedido($this, 2))->assertOk()->json('ocorrencia');

    $page = dvtPagina($this, "/vendas/devolucoes/venda/{$this->venda['transaction_id']}");
    expect($page['component'])->toBe('SellReturn/Ocorrencias/Registrar');

    $linha = $page['props']['venda']['linhas'][0];
    expect((int) $linha['sell_line_id'])->toBe($this->venda['sell_line_id'])
        ->and((float) $linha['vendida'])->toBe(5.0)
        ->and((float) $linha['devolvida'])->toBe(2.0)
        ->and((float) $linha['reservada'])->toBe(0.0)
        ->and((float) $linha['saldo'])->toBe(3.0)
        ->and((float) $linha['preco_unitario'])->toBe(10.0)
        ->and($linha['ocorrencias'])->toHaveCount(1)
        ->and($linha['ocorrencias'][0]['numero'])->toBe($oc['numero'])
        ->and((float) $linha['ocorrencias'][0]['quantidade'])->toBe(2.0);

    // Motivos com o depósito da empresa: personalizado → perdas (padrão), os demais → local da venda.
    $motivos = collect($page['props']['motivos'])->keyBy('codigo');
    expect($motivos->keys()->all())->toBe(['defeito', 'fornecedor', 'divergencia', 'personalizado', 'desistencia', 'recusa'])
        ->and($motivos['personalizado']['destino_tipo'])->toBe('perda')
        ->and($motivos['defeito']['destino_location_id'])->toBeNull();
    expect(collect($page['props']['locais'])->pluck('id')->all())->toContain($this->loc, $this->locAvarias)
        ->not->toContain($this->locOutro);
});

it('UC-DVREG-02 [T0] venda de outra empresa: 404 na tela e no POST, e nada gravado', function () {
    $alheia = $this->vendaOutro['transaction_id'];
    expect((int) DB::table('transactions')->where('id', $alheia)->value('business_id'))->toBe($this->outroBizId);

    $this->withHeaders(dvtInertia())->get("/vendas/devolucoes/venda/{$alheia}")->assertNotFound();
    $pedido = ['itens' => [['sell_line_id' => $this->vendaOutro['sell_line_id'], 'quantidade' => 1]]];
    $this->withHeaders(dvtJson())->post("/vendas/devolucoes/venda/{$alheia}/rascunho", $pedido)->assertNotFound();
    $this->withHeaders(dvtJson())->post("/vendas/devolucoes/venda/{$alheia}/concluir", $pedido)->assertNotFound();

    // Linha alheia numa venda própria também não passa.
    $this->withHeaders(dvtJson())->post("/vendas/devolucoes/venda/{$this->venda['transaction_id']}/concluir", $pedido)->assertStatus(422);

    // Retomar o rascunho alheio pela venda própria: 404.
    $this->withHeaders(dvtInertia())->get("/vendas/devolucoes/venda/{$this->venda['transaction_id']}?rascunho={$this->ocorrenciaOutro->id}")->assertNotFound();

    expect(dvtRetratoVitima($this))->toBe($this->vitima);
    expect(dvtRetrato($this))->toBe($this->antes);
    expect(DB::table('devolucao_ocorrencias')->where('business_id', $this->bizId)->count())->toBe(0);
});

it('UC-DVREG-03 [V0][E0] o rascunho fica no servidor, não mexe em estoque nem valor e mantém o número ao salvar de novo', function () {
    $r1 = $this->withHeaders(dvtJson())->post("/vendas/devolucoes/venda/{$this->venda['transaction_id']}/rascunho", dvtPedido($this, 3))
        ->assertOk()->json('ocorrencia');
    expect($r1['estado'])->toBe('rascunho')->and((float) $r1['total'])->toBe(30.0);
    expect(dvtRetrato($this))->toBe($this->antes);

    // Rascunho não reserva: o saldo segue 5.
    $linha = dvtPagina($this, "/vendas/devolucoes/venda/{$this->venda['transaction_id']}")['props']['venda']['linhas'][0];
    expect((float) $linha['saldo'])->toBe(5.0)->and($linha['ocorrencias'])->toBe([]);

    $r2 = $this->withHeaders(dvtJson())->post("/vendas/devolucoes/venda/{$this->venda['transaction_id']}/rascunho", dvtPedido($this, 1, ['rascunho_id' => $r1['id']]))
        ->assertOk()->json('ocorrencia');
    expect($r2['id'])->toBe($r1['id'])
        ->and($r2['numero'])->toBe($r1['numero'])
        ->and((float) $r2['total'])->toBe(10.0);
    expect(DB::table('devolucao_ocorrencia_itens')->where('ocorrencia_id', $r1['id'])->count())->toBe(1)
        ->and((float) DB::table('devolucao_ocorrencia_itens')->where('ocorrencia_id', $r1['id'])->value('quantidade'))->toBe(1.0);

    // ?rascunho= retoma os itens salvos.
    $rascunho = dvtPagina($this, "/vendas/devolucoes/venda/{$this->venda['transaction_id']}?rascunho={$r1['id']}")['props']['rascunho'];
    expect($rascunho['numero'])->toBe($r1['numero'])
        ->and($rascunho['itens'])->toHaveCount(1)
        ->and((float) $rascunho['itens'][0]['quantidade'])->toBe(1.0)
        ->and($rascunho['itens'][0]['motivo'])->toBe('desistencia');

    expect(dvtRetrato($this))->toBe($this->antes);
});

it('UC-DVREG-04 [V0][E0] concluir com a mercadoria na mão: 2 × 10,00 = 20,00, estoque 5 → 7, devolvido 2', function () {
    $oc = $this->withHeaders(dvtJson())->post("/vendas/devolucoes/venda/{$this->venda['transaction_id']}/concluir", dvtPedido($this, 2))
        ->assertOk()->json('ocorrencia');

    expect($oc['estado'])->toBe('concluida')->and((float) $oc['total'])->toBe(20.0);
    expect(dvtRetrato($this))->toBe(['estoque' => 7.0, 'devolvido' => 2.0, 'sell_return_total' => 20.0]);
    expect((int) DB::table('devolucao_ocorrencias')->where('id', $oc['id'])->value('created_by'))->toBe((int) $this->usuario->id)
        ->and(DB::table('devolucao_ocorrencias')->where('id', $oc['id'])->value('canal'))->toBe('tela');
    dvtSemDivergencia($this);
    expect(dvtRetratoVitima($this))->toBe($this->vitima);
});

it('UC-DVREG-05 [E0] concluir sem a mercadoria: fica aguardando, reserva o saldo e não mexe no estoque', function () {
    $oc = $this->withHeaders(dvtJson())->post("/vendas/devolucoes/venda/{$this->venda['transaction_id']}/concluir", dvtPedido($this, 2, ['receber_agora' => false]))
        ->assertOk()->json('ocorrencia');
    expect($oc['estado'])->toBe('aguardando_recebimento');
    expect(dvtRetrato($this))->toBe($this->antes);

    $linha = dvtPagina($this, "/vendas/devolucoes/venda/{$this->venda['transaction_id']}")['props']['venda']['linhas'][0];
    expect((float) $linha['reservada'])->toBe(2.0)
        ->and((float) $linha['saldo'])->toBe(3.0)
        ->and($linha['ocorrencias'][0]['estado'])->toBe('aguardando_recebimento');
});

it('UC-DVREG-06 [E0] passar do saldo é recusado com 422 e nada muda', function () {
    $this->withHeaders(dvtJson())->post("/vendas/devolucoes/venda/{$this->venda['transaction_id']}/concluir", dvtPedido($this, 6))
        ->assertStatus(422)->assertJsonStructure(['mensagem']);

    expect(dvtRetrato($this))->toBe($this->antes);
    // A tentativa recusada não deixa rascunho para trás (a transação inteira volta).
    expect(DB::table('devolucao_ocorrencias')->where('business_id', $this->bizId)->count())->toBe(0);
});

it('UC-DVREG-07 motivo e depósito por item: perdas fica gravada no item; motivo desconhecido é recusado', function () {
    $oc = $this->withHeaders(dvtJson())->post("/vendas/devolucoes/venda/{$this->venda['transaction_id']}/rascunho", [
        'itens' => [['sell_line_id' => $this->venda['sell_line_id'], 'quantidade' => 1, 'motivo' => 'personalizado', 'destino_tipo' => 'perda']],
    ])->assertOk()->json('ocorrencia');
    $item = DB::table('devolucao_ocorrencia_itens')->where('ocorrencia_id', $oc['id'])->first();
    expect($item->motivo)->toBe('personalizado')
        ->and($item->destino_tipo)->toBe('perda')
        ->and((int) $item->destino_location_id)->toBe($this->loc);

    $this->withHeaders(dvtJson())->post("/vendas/devolucoes/venda/{$this->venda['transaction_id']}/rascunho", [
        'itens' => [['sell_line_id' => $this->venda['sell_line_id'], 'quantidade' => 1, 'motivo' => 'texto livre']],
    ])->assertStatus(422);
    expect(dvtRetrato($this))->toBe($this->antes);
});

it('UC-DVREG-08 [T0] depósito de outra empresa é recusado e nada é gravado', function () {
    $this->withHeaders(dvtJson())->post("/vendas/devolucoes/venda/{$this->venda['transaction_id']}/concluir", [
        'itens' => [['sell_line_id' => $this->venda['sell_line_id'], 'quantidade' => 1, 'destino_tipo' => 'estoque', 'destino_location_id' => $this->locOutro]],
    ])->assertStatus(422);

    expect(dvtRetrato($this))->toBe($this->antes);
    expect(DB::table('devolucao_ocorrencias')->where('business_id', $this->bizId)->count())->toBe(0);
    expect(dvtRetratoVitima($this))->toBe($this->vitima);
});

// ── Configuração "motivo → depósito" ────────────────────────────────────────────────────────

it('UC-DVDES-01 a configuração lista os 6 motivos e exige business_settings.access', function () {
    $semConfig = $this->usuario; // só access_sell_return
    $this->withHeaders(dvtInertia())->get('/vendas/devolucoes/configuracao')->assertForbidden();
    $this->withHeaders(dvtJson())->put('/vendas/devolucoes/configuracao', ['regras' => [['motivo' => 'defeito', 'destino_tipo' => 'perda']]])->assertForbidden();
    expect(DB::table('devolucao_motivo_destinos')->where('business_id', $this->bizId)->count())->toBe(0);
    expect($semConfig->can('business_settings.access'))->toBeFalse();

    $admin = dvtUsuario($this->bizId, ['access_sell_return', 'business_settings.access', 'access_all_locations']);
    dvtComo($this, $admin);
    $page = dvtPagina($this, '/vendas/devolucoes/configuracao');
    expect($page['component'])->toBe('SellReturn/Ocorrencias/Destinos')
        ->and(collect($page['props']['motivos'])->pluck('codigo')->all())->toBe(['defeito', 'fornecedor', 'divergencia', 'personalizado', 'desistencia', 'recusa']);
});

it('UC-DVDES-02 salvar "defeito → avarias" grava a regra e o registro passa a sugerir esse depósito', function () {
    $admin = dvtUsuario($this->bizId, ['access_sell_return', 'business_settings.access', 'access_all_locations']);
    dvtComo($this, $admin);

    $this->withHeaders(dvtJson())->put('/vendas/devolucoes/configuracao', ['regras' => [
        ['motivo' => 'defeito', 'destino_tipo' => 'estoque', 'destino_location_id' => $this->locAvarias],
    ]])->assertOk();

    $regra = DB::table('devolucao_motivo_destinos')->where('business_id', $this->bizId)->where('motivo', 'defeito')->first();
    expect($regra->destino_tipo)->toBe('estoque')->and((int) $regra->destino_location_id)->toBe($this->locAvarias);

    $motivos = collect(dvtPagina($this, "/vendas/devolucoes/venda/{$this->venda['transaction_id']}")['props']['motivos'])->keyBy('codigo');
    expect((int) $motivos['defeito']['destino_location_id'])->toBe($this->locAvarias);

    // Item com o motivo e sem destino no pedido: o servidor aplica a regra da empresa.
    $oc = $this->withHeaders(dvtJson())->post("/vendas/devolucoes/venda/{$this->venda['transaction_id']}/rascunho", [
        'itens' => [['sell_line_id' => $this->venda['sell_line_id'], 'quantidade' => 1, 'motivo' => 'defeito']],
    ])->assertOk()->json('ocorrencia');
    expect((int) DB::table('devolucao_ocorrencia_itens')->where('ocorrencia_id', $oc['id'])->value('destino_location_id'))->toBe($this->locAvarias);
    expect(dvtRetrato($this))->toBe($this->antes);
    expect(dvtRetratoVitima($this))->toBe($this->vitima);
});

it('UC-DVDES-03 [T0] local de outra empresa na configuração é recusado e nada é gravado', function () {
    $admin = dvtUsuario($this->bizId, ['access_sell_return', 'business_settings.access', 'access_all_locations']);
    dvtComo($this, $admin);

    $this->withHeaders(dvtJson())->put('/vendas/devolucoes/configuracao', ['regras' => [
        ['motivo' => 'divergencia', 'destino_tipo' => 'estoque', 'destino_location_id' => $this->loc],
        ['motivo' => 'defeito', 'destino_tipo' => 'estoque', 'destino_location_id' => $this->locOutro],
    ]])->assertStatus(422);

    // A transação inteira volta: nem a regra válida fica.
    expect(DB::table('devolucao_motivo_destinos')->where('business_id', $this->bizId)->count())->toBe(0);
    expect(dvtRetratoVitima($this))->toBe($this->vitima);
});
