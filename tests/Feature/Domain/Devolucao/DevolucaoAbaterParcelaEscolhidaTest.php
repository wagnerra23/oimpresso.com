<?php

// @covers-us US-SELL-066

declare(strict_types=1);

use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Devolução · DECISÃO 8 (Luiz, 2026-12-10) — venda/obra faturada em várias parcelas: no "abater",
 * quem registra escolhe de qual parcela a receber sai o abatimento; a próxima em aberto já vem
 * marcada (UC-MM-03). Com a regra do Luiz (2026-12-09) o abatimento é uma parcela A PAGAR que o
 * Financeiro agrupa com a parcela a receber: a escolha define COM QUAL parcela ela agrupa e o
 * VENCIMENTO dela (o da parcela escolhida, nunca antes de hoje). Só devolução nova: "abater"
 * gravado antes segue como foi gravado (vence hoje, agrupa com todas as abertas).
 *
 * Tenants: 98 (dono) × 99 (vítima). Nunca biz=4.
 *
 * REGRA MESTRE — CONTA À MÃO (independente do código):
 *
 *   tenant 98 · venda V de 5 un × 10,00 = 50,00 · estoque 5 · cliente C
 *   parcelas: P1 10,00 QUITADA (aberto 0) · P2 20,00 vence em 30 dias · P3 20,00 vence em 60 dias
 *   a receber em aberto: 0 + 20,00 + 20,00 = 40,00
 *   devolver 1 un = 1 × 10,00 = 10,00 · estoque 5 + 1 = 6 · "abater"
 *
 *   padrão (próxima em aberto = P2): PD 10,00 a pagar, vence em 30 dias, agrupar com [P2]
 *     decisão 4 (UC-DVREG-26): o recebimento já agrupa P2 + PD sozinho: +20,00 − 10,00 = +10,00 → G 10,00 a receber, vence em 30 dias
 *     o cliente deve P3 20,00 + G 10,00 = 30,00 = 40,00 − 10,00
 *   troca para P3: PD 10,00 vence em 60 dias, agrupa sozinho com P3
 *     P3 + PD: +20,00 − 10,00 = +10,00 → G 10,00 vence em 60 dias · deve P2 20 + G 10 = 30,00
 *   P1 (quitada) escolhida: 422, nada gravado (estoque 5, sem PD, sem sell_return)
 *   parcela da empresa 99 ou de outra venda do 98 escolhida: 422, nada gravado, a do 99 intacta
 *
 * Não roda local (proibicoes.md: Pest só no CI). Lane: domain-pest.yml (MySQL, descobre a pasta).
 */
uses(DatabaseTransactions::class);

function dapUsuario(int $bizId, array $permissoes): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => 'DAP Devolucao',
        'username' => 'dap_' . uniqid(),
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

function dapComo(object $test, User $user): void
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
}

function dapConcluir(object $t, ?int $parcelaId, array $extra = []): \Illuminate\Testing\TestResponse
{
    $financeiro = ['opcao' => 'abater'];
    if ($parcelaId !== null) {
        $financeiro['parcela_titulo_id'] = $parcelaId;
    }

    return $t->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->post("/vendas/devolucoes/venda/{$t->venda['transaction_id']}/concluir", array_merge([
            'itens' => [['sell_line_id' => $t->venda['sell_line_id'], 'quantidade' => 1, 'motivo' => 'desistencia']],
            'financeiro' => $financeiro,
        ], $extra));
}

/** Uma parcela a receber (aberta, ou quitada com `$aberto = 0`). */
function dapParcela(int $bizId, int $vendaId, ?int $clienteId, int $userId, int $n, float $valor, float $aberto, int $venceEmDias): int
{
    return (int) DB::table('fin_titulos')->insertGetId([
        'business_id' => $bizId,
        'numero' => 'DAP' . $n . '-' . substr(uniqid(), -8),
        'tipo' => 'receber',
        'status' => $aberto > 0 ? 'aberto' : 'quitado',
        'cliente_id' => $clienteId,
        'valor_total' => $valor,
        'valor_aberto' => $aberto,
        'moeda' => 'BRL',
        'emissao' => Carbon::today()->toDateString(),
        'vencimento' => Carbon::today()->addDays($venceEmDias)->toDateString(),
        'competencia_mes' => Carbon::today()->format('Y-m'),
        'origem' => 'venda',
        'origem_id' => $vendaId,
        'parcela_numero' => $n,
        'parcela_total' => 3,
        'created_by' => $userId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/** @return array<int, float> aberto de cada parcela, por id */
function dapAbertos(int $bizId, array $ids): array
{
    $abertos = [];
    foreach ($ids as $id) {
        $abertos[$id] = round((float) DB::table('fin_titulos')->where('business_id', $bizId)->where('id', $id)->value('valor_aberto'), 2);
    }

    return $abertos;
}

/** Caminho (b) da prova dupla: soma a receber em aberto da venda, direto no banco. */
function dapAReceber(object $t): float
{
    return round((float) DB::table('fin_titulos')
        ->where('business_id', $t->bizId)->where('tipo', 'receber')
        ->where('origem', 'venda')->where('origem_id', $t->venda['transaction_id'])
        ->where('status', '!=', 'cancelado')->whereNull('deleted_at')
        ->sum('valor_aberto'), 2);
}

function dapParcelaAPagar(object $t, int $ocorrenciaId): ?object
{
    return DB::table('fin_titulos')->where('business_id', $t->bizId)->where('origem_chave', 'devolucao_venda:' . $ocorrenciaId)->first();
}

function dapNumero(object $t, int $id): string
{
    return (string) DB::table('fin_titulos')->where('business_id', $t->bizId)->where('id', $id)->value('numero');
}

function dapNadaGravado(object $t): void
{
    expect(EstoqueFixture::currentStock($t->p, 0, $t->loc))->toBe(5.0)
        ->and(DB::table('transactions')->where('business_id', $t->bizId)->where('type', 'sell_return')->where('return_parent_id', $t->venda['transaction_id'])->exists())->toBeFalse()
        ->and(DB::table('fin_titulos')->where('business_id', $t->bizId)->where('tipo', 'pagar')->where('origem_chave', 'like', 'devolucao_venda:%')->where('cliente_id', $t->cliente)->exists())->toBeFalse()
        ->and(dapAbertos($t->bizId, [$t->p1, $t->p2, $t->p3]))->toBe([$t->p1 => 0.0, $t->p2 => 20.0, $t->p3 => 20.0]);
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente — roda na lane MySQL (domain-pest).');
    }
    foreach (['devolucao_ocorrencias', 'devolucao_ocorrencia_itens', 'users', 'fin_titulos', 'fin_titulo_agrupamentos'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $this->markTestSkipped("Tabela {$tabela} ausente — roda na lane MySQL com as migrations.");
        }
    }
    if (! class_exists(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)) {
        $this->markTestSkipped('Agrupamento de parcelas ausente nesta lane.');
    }

    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBizId = (int) $this->seededSupportClientTenant()->id;
    // PRÉ-CONDIÇÃO: duas empresas DISTINTAS (senão o [T0] é tautológico).
    expect($this->outroBizId)->not->toBe($this->bizId);
    DB::table('business')->where('id', $this->bizId)->update(['transaction_edit_days' => null]);

    // ── tenant 98 ──
    $this->loc = EstoqueFixture::locationId($this->bizId);
    $this->p = EstoqueFixture::singleProduct($this->bizId);
    EstoqueFixture::setStock($this->p, 0, $this->loc, 5.0);
    $this->venda = EstoqueFixture::saleWithLine($this->p, 0, $this->loc, 5.0, 10.00);
    $this->usuario = dapUsuario($this->bizId, ['access_sell_return', 'access_all_locations', 'sell.payments']);
    $this->cliente = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->bizId, 'type' => 'customer', 'name' => 'DAP Cliente ' . uniqid(),
        'contact_id' => 'DAP-' . uniqid(), 'balance' => '0.0000', 'is_default' => 0,
        'created_by' => $this->usuario->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('transactions')->where('id', $this->venda['transaction_id'])->update([
        'invoice_no' => 'DAP-' . uniqid(), 'contact_id' => $this->cliente, 'payment_status' => 'partial',
    ]);
    $vid = (int) $this->venda['transaction_id'];
    $uid = (int) $this->usuario->id;
    $this->p1 = dapParcela($this->bizId, $vid, $this->cliente, $uid, 1, 10.00, 0.00, -30);
    $this->p2 = dapParcela($this->bizId, $vid, $this->cliente, $uid, 2, 20.00, 20.00, 30);
    $this->p3 = dapParcela($this->bizId, $vid, $this->cliente, $uid, 3, 20.00, 20.00, 60);

    // ── tenant 99 (vítima): uma venda com parcela a receber ──
    $locOutro = EstoqueFixture::locationId($this->outroBizId);
    $r = EstoqueFixture::singleProduct($this->outroBizId);
    EstoqueFixture::setStock($r, 0, $locOutro, 9.0);
    $vendaOutro = EstoqueFixture::saleWithLine($r, 0, $locOutro, 3.0, 40.00);
    $this->parcelaOutro = dapParcela($this->outroBizId, (int) $vendaOutro['transaction_id'], null, EstoqueFixture::userId($this->outroBizId), 1, 120.00, 120.00, 30);

    dapComo($this, $this->usuario);

    // ANTES — medido, não assumido.
    expect(dapAReceber($this))->toBe(40.0)
        ->and(EstoqueFixture::currentStock($this->p, 0, $this->loc))->toBe(5.0);
});

it('UC-MM-03 UC-DVREG-26 [V0] sem escolher, o abatimento sai da próxima parcela em aberto (P2): PD 10,00 vence com P2 e agrupa sozinha só com ela; P2 + PD = 10,00 a receber', function () {
    $oc = dapConcluir($this, null)->assertOk()->json('ocorrencia');

    $pd = dapParcelaAPagar($this, (int) $oc['id']);
    expect($pd)->not->toBeNull()
        ->and($pd->tipo)->toBe('pagar')
        ->and(round((float) $pd->valor_total, 2))->toBe(10.0)
        ->and((string) $pd->vencimento)->toBe(Carbon::today()->addDays(30)->toDateString());
    $o = DevolucaoOcorrencia::withoutGlobalScopes()->findOrFail($oc['id']);
    expect((int) $o->financeiro_dados['parcela_titulo_id'])->toBe($this->p2)
        ->and($o->financeiro_dados['agrupar_com'])->toBe([dapNumero($this, $this->p2)]);
    // Estoque 5 + 1 = 6. Decisão 4 (UC-DVREG-26): o recebimento já agrupa P2 + PD sozinho:
    // +20,00 − 10,00 = +10,00, vencendo com P2. P3 não muda.
    expect(EstoqueFixture::currentStock($this->p, 0, $this->loc))->toBe(6.0);
    $g = app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)->doTitulo($this->bizId, (int) $pd->id);
    expect($g)->not->toBeNull()
        ->and($g['saldo'])->toBe(10.0)
        ->and($o->financeiro_dados['agrupado_em'])->toBe($g['numero'])
        ->and(dapAbertos($this->bizId, [$this->p1, $this->p2, $this->p3]))->toBe([$this->p1 => 0.0, $this->p2 => 0.0, $this->p3 => 20.0]);
    $novo = DB::table('fin_titulos')->where('business_id', $this->bizId)->where('id', $g['titulo_id'])->first();
    expect($novo->tipo)->toBe('receber')
        ->and(round((float) $novo->valor_aberto, 2))->toBe(10.0)
        ->and((string) $novo->vencimento)->toBe(Carbon::today()->addDays(30)->toDateString());
    // Prova dupla: P3 20,00 + G 10,00 = 30,00 = 40,00 − 10,00.
    expect(round(dapAReceber($this) + (float) $novo->valor_aberto, 2))->toBe(round(40.00 - 10.00, 2));
});

it('UC-MM-03 UC-DVREG-26 [V0] trocar para P3: PD 10,00 vence com P3 (60 dias) e agrupa só com P3; P2 fica como está', function () {
    $oc = dapConcluir($this, $this->p3)->assertOk()->json('ocorrencia');

    $pd = dapParcelaAPagar($this, (int) $oc['id']);
    expect(round((float) $pd->valor_total, 2))->toBe(10.0)
        ->and((string) $pd->vencimento)->toBe(Carbon::today()->addDays(60)->toDateString());
    $o = DevolucaoOcorrencia::withoutGlobalScopes()->findOrFail($oc['id']);
    expect((int) $o->financeiro_dados['parcela_titulo_id'])->toBe($this->p3)
        ->and($o->financeiro_dados['agrupar_com'])->toBe([dapNumero($this, $this->p3)]);

    // Decisão 4 (UC-DVREG-26): agrupada sozinha com P3 no recebimento.
    $g = app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)->doTitulo($this->bizId, (int) $pd->id);
    expect($g)->not->toBeNull()
        ->and($g['saldo'])->toBe(10.0)
        ->and(dapAbertos($this->bizId, [$this->p3]))->toBe([$this->p3 => 0.0]);
    $novo = DB::table('fin_titulos')->where('business_id', $this->bizId)->where('id', $g['titulo_id'])->first();
    expect((string) $novo->vencimento)->toBe(Carbon::today()->addDays(60)->toDateString())
        ->and(dapAbertos($this->bizId, [$this->p2]))->toBe([$this->p2 => 20.0]);
    // Prova dupla: P2 20,00 + G 10,00 = 30,00 = 40,00 − 10,00.
    expect(round(dapAReceber($this) + (float) $novo->valor_aberto, 2))->toBe(round(40.00 - 10.00, 2));
});

it('UC-MM-03 parcela quitada não serve: a tela a mostra paga (aberto 0) e escolher P1 é recusado sem gravar nada', function () {
    $s = $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => file_exists(public_path('build-inertia/manifest.json')) ? md5_file(public_path('build-inertia/manifest.json')) : '1',
        'X-Requested-With' => 'XMLHttpRequest',
    ])->get("/vendas/devolucoes/venda/{$this->venda['transaction_id']}")->assertOk()->json('props.financeiro');
    $abertas = collect($s['parcelas'])->filter(fn ($p) => (float) $p['aberto'] > 0.005)->pluck('titulo_id')->all();
    expect($abertas)->toBe([$this->p2, $this->p3]);

    dapConcluir($this, $this->p1)->assertStatus(422)->assertJsonFragment(['mensagem' => 'A parcela escolhida não está em aberto nesta venda.']);
    dapNadaGravado($this);
});

it('UC-MM-03 [T0] parcela da empresa 99 ou de outra venda do 98: recusado, nada gravado, a do 99 intacta', function () {
    dapConcluir($this, $this->parcelaOutro)->assertStatus(422);
    dapNadaGravado($this);
    expect(dapAbertos($this->outroBizId, [$this->parcelaOutro]))->toBe([$this->parcelaOutro => 120.0]);

    $outraVenda = EstoqueFixture::saleWithLine($this->p, 0, $this->loc, 1.0, 10.00);
    $alheia = dapParcela($this->bizId, (int) $outraVenda['transaction_id'], $this->cliente, (int) $this->usuario->id, 1, 10.00, 10.00, 15);
    dapConcluir($this, $alheia)->assertStatus(422);
    expect(dapAbertos($this->bizId, [$alheia]))->toBe([$alheia => 10.0])
        ->and(DB::table('transactions')->where('business_id', $this->bizId)->where('type', 'sell_return')->where('return_parent_id', $this->venda['transaction_id'])->exists())->toBeFalse();
});

it('UC-MM-03 escolhida P2 e paga antes do recebimento: ao receber vai para a próxima em aberto (P3)', function () {
    $oc = dapConcluir($this, $this->p2, ['receber_agora' => false])->assertOk()->json('ocorrencia');
    expect($oc['estado'])->toBe('aguardando_recebimento');
    DB::table('fin_titulos')->where('business_id', $this->bizId)->where('id', $this->p2)->update(['valor_aberto' => 0, 'status' => 'quitado']);

    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->post("/vendas/devolucoes/{$oc['id']}/receber")->assertOk();

    $pd = dapParcelaAPagar($this, (int) $oc['id']);
    expect((string) $pd->vencimento)->toBe(Carbon::today()->addDays(60)->toDateString());
    $o = DevolucaoOcorrencia::withoutGlobalScopes()->findOrFail($oc['id']);
    expect((int) $o->financeiro_dados['parcela_titulo_id'])->toBe($this->p3)
        ->and($o->financeiro_dados['agrupar_com'])->toBe([dapNumero($this, $this->p3)]);
});

it('UC-MM-03 "abater" gravado antes da decisão 8 (sem parcela escolhida) segue como foi gravado: vence hoje e agrupa com todas as abertas', function () {
    $oc = dapConcluir($this, null, ['receber_agora' => false])->assertOk()->json('ocorrencia');
    // Simula a ocorrência gravada antes: a escolha sem a parcela.
    $dados = (array) DevolucaoOcorrencia::withoutGlobalScopes()->findOrFail($oc['id'])->financeiro_dados;
    unset($dados['parcela_titulo_id'], $dados['parcela_numero'], $dados['parcela_vencimento'], $dados['agrupar_sozinho']);
    DB::table('devolucao_ocorrencias')->where('business_id', $this->bizId)->where('id', $oc['id'])->update(['financeiro_dados' => json_encode($dados)]);

    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->post("/vendas/devolucoes/{$oc['id']}/receber")->assertOk();

    $pd = dapParcelaAPagar($this, (int) $oc['id']);
    expect((string) $pd->vencimento)->toBe(Carbon::today()->toDateString())
        ->and(round((float) $pd->valor_total, 2))->toBe(10.0);
    $o = DevolucaoOcorrencia::withoutGlobalScopes()->findOrFail($oc['id']);
    expect($o->financeiro_dados)->not->toHaveKey('parcela_titulo_id')
        ->and($o->financeiro_dados['agrupar_com'])->toBe([dapNumero($this, $this->p2), dapNumero($this, $this->p3)]);
});
