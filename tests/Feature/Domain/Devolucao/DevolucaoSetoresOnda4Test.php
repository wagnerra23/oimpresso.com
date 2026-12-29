<?php

// @covers-us US-SELL-066

declare(strict_types=1);

use App\Domain\Devolucao\Services\PrazoDaTroca;
use App\Domain\Devolucao\Services\RefacaoDaDevolucao;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\EstoqueFixture;

/**
 * Devolução V3.2 · ONDA 4 · O QUE A COMPARAÇÃO PEDIU (2026-12-09) — Financeiro, comissão e setores:
 *
 *   DRE: a devolução cai em "(−) Deduções" e a parcela do agrupamento não conta de novo .......... UC-DRE-09
 *   Fluxo realizado: compensação não é dinheiro; baixa estornada sai junto com o estorno .......... UC-FLXR-01
 *   Comissão: o abatimento sai da base, como a devolução ........................................ UC-COM-05
 *   Prazo da troca por desistência: fora do prazo só o administrador; defeito não tem prazo ...... UC-DVREG-21 · UC-DVDES-05
 *   Refazer pelo módulo do setor: venda de OS da Oficina abre OS de garantia lá ................... UC-DVREG-22 · UC-DVOC-34
 *   A tela de registrar traz o cliente e o prazo da troca (abrir a venda da troca no caixa) ....... UC-DVREG-23
 *
 * Tenants: 98 (dono) × 99 (vítima). Nunca biz=4. Nada aqui faz backfill: as regras novas são de
 * leitura (DRE, fluxo, comissão) ou valem para o que for concluído daqui em diante.
 *
 * REGRA MESTRE — CONTA À MÃO (independente do código):
 *
 *   tenant 98 · venda V (sem nota, cliente C, vendedor U) com 2 linhas, preço sem imposto:
 *     P placas 10 un × 100,00 = 1.000,00 · B banner 1 un × 500,00 = 500,00 · total 1.500,00
 *     título a receber T 1.500,00 no plano 3.1.01.001 (Receita de vendas), competência do mês
 *
 *   UC-DRE-09 · devolver 2 P (200,00) + abater 10% B (50,00) com a escolha "abater":
 *     parcela a pagar PD 250,00 no plano 3.1.02.001 (Devoluções) · agrupa sozinho T + PD → G 1.250,00
 *     DRE do mês:          ANTES (sem a regra)      DEPOIS
 *       receita bruta      1.500,00 + 1.250,00      1.500,00   (G fica de fora)
 *       (−) deduções       0,00 (PD em "a classificar")  −250,00
 *       receita líquida    2.750,00                  1.250,00 = 1.500,00 − 250,00
 *
 *   UC-FLXR-01 · com o agrupamento acima e o cliente pagando G em dinheiro (1.250,00):
 *     baixas: T 1.500,00 compensação · PD 250,00 compensação · G 1.250,00 dinheiro
 *     realizado do mês: entradas 1.250,00 (só o dinheiro) · saídas 0,00
 *     baixa de 100,00 em dinheiro num título do 98, estornada (−100,00): some do realizado
 *     baixa de 70,00 em dinheiro no 99: não aparece no 98 (Tier 0)
 *
 *   UC-COM-05 · comissão do vendedor U, mesma venda:
 *     antes de tudo: 10 × 100,00 + 1 × 500,00 = 1.500,00
 *     depois de devolver 2 P e abater 10% B: (10 − 2) × 100,00 + 1 × 500,00 − 50,00 = 1.250,00
 *
 *   UC-DVREG-21 · prazo da troca 7 dias, venda de 10 dias atrás:
 *     desistência, usuário comum → 422 e nada muda · defeito → conclui · administrador → conclui
 *
 * Não roda local (proibicoes.md: Pest só no CI). Lane: domain-pest.yml (MySQL, descobre a pasta).
 */
uses(DatabaseTransactions::class);

function dstJson(): array
{
    return ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
}

function dstUsuario(int $bizId, array $permissoes, bool $admin = false): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => 'DST Setores',
        'username' => 'dst_' . uniqid(),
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
    if ($admin) {
        $user->assignRole(Role::firstOrCreate(['name' => 'Admin#' . $bizId, 'guard_name' => 'web'], ['business_id' => $bizId]));
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function dstComo(object $test, User $user): void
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

function dstConcluir(object $t, array $itens, array $extra = []): \Illuminate\Testing\TestResponse
{
    return $t->withHeaders(dstJson())->post(
        "/vendas/devolucoes/venda/{$t->venda['transaction_id']}/concluir",
        array_merge(['itens' => $itens], $extra)
    );
}

function dstDevolver(int $linha, float $qtd, string $motivo = 'defeito'): array
{
    return ['sell_line_id' => $linha, 'resolucao' => 'devolver', 'quantidade' => $qtd, 'motivo' => $motivo, 'causa' => 'producao'];
}

function dstAbater(int $linha, float $percentual): array
{
    return ['sell_line_id' => $linha, 'resolucao' => 'abater', 'percentual' => $percentual, 'motivo' => 'divergencia', 'causa' => 'comercial'];
}

function dstExigeFinanceiro(): void
{
    if (! Schema::hasTable('fin_titulos') || ! Schema::hasTable('fin_planos_conta') || ! Schema::hasTable('fin_titulo_agrupamentos')
        || ! class_exists(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)) {
        test()->markTestSkipped('Financeiro com agrupamento ausente nesta lane.');
    }
}

/** O plano da empresa com esse código (o tenant semeado pode já ter o plano padrão). */
function dstPlano(int $bizId, string $codigo, string $nome): int
{
    $existente = DB::table('fin_planos_conta')->where('business_id', $bizId)->where('codigo', $codigo)->whereNull('deleted_at')->value('id');
    if ($existente !== null) {
        DB::table('fin_planos_conta')->where('id', $existente)->update(['ativo' => true, 'aceita_lancamento' => true]);

        return (int) $existente;
    }

    return (int) DB::table('fin_planos_conta')->insertGetId([
        'business_id' => $bizId, 'codigo' => $codigo, 'nome' => $nome, 'tipo' => 'receita', 'nivel' => 4,
        'natureza' => 'credito', 'aceita_lancamento' => true, 'protegido' => false, 'ativo' => true,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Título a receber T da venda, no plano de receita. Fora da venda: origem manual (a chave
 * única é empresa + origem + origem_id + parcela). */
function dstTitulo(object $t, float $valor, int $planoId, bool $daVenda = true): int
{
    DB::table('transactions')->where('id', $t->venda['transaction_id'])->update(['payment_status' => 'due']);

    return (int) DB::table('fin_titulos')->insertGetId([
        'business_id' => $t->bizId, 'numero' => 'DST-' . substr(uniqid(), -8), 'tipo' => 'receber', 'status' => 'aberto',
        'cliente_id' => $t->cliente, 'valor_total' => $valor, 'valor_aberto' => $valor, 'moeda' => 'BRL',
        'emissao' => Carbon::today()->toDateString(), 'vencimento' => Carbon::today()->addDays(30)->toDateString(),
        'competencia_mes' => Carbon::today()->format('Y-m'), 'origem' => $daVenda ? 'venda' : 'manual', 'origem_id' => $daVenda ? $t->venda['transaction_id'] : null,
        'parcela_numero' => 1, 'parcela_total' => 1, 'plano_conta_id' => $planoId,
        'created_by' => $t->usuario->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function dstBaixa(int $bizId, int $tituloId, float $valor, string $meio, int $userId, ?int $estornoDe = null): int
{
    return (int) DB::table('fin_titulo_baixas')->insertGetId([
        'business_id' => $bizId, 'titulo_id' => $tituloId, 'valor_baixa' => $valor,
        'data_baixa' => Carbon::today()->toDateString(), 'meio_pagamento' => $meio,
        'idempotency_key' => 'dst_' . uniqid(), 'estorno_de_id' => $estornoDe,
        'created_by' => $userId, 'created_at' => now(),
    ]);
}

/** Linha "h" do DRE pelo rótulo. */
function dstLinhaDre(array $dre, string $rotulo): float
{
    foreach ($dre['linhas'] as $l) {
        if (($l['type'] ?? '') === 'h' && ($l['label'] ?? '') === $rotulo) {
            return (float) $l['v'];
        }
    }

    throw new RuntimeException("Linha {$rotulo} não está no DRE.");
}

function dstMesRealizado(array $fluxo): array
{
    return collect($fluxo['meses'])->firstWhere('mes', Carbon::today()->format('Y-m'));
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente — roda na lane MySQL (domain-pest).');
    }
    foreach (['devolucao_ocorrencias', 'devolucao_ocorrencia_itens', 'users'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $this->markTestSkipped("Tabela {$tabela} ausente — roda na lane MySQL com as migrations.");
        }
    }
    if (! Schema::hasColumn('devolucao_ocorrencias', 'refacao_os_modulo')) {
        $this->markTestSkipped('Migração do refazer pelo setor ausente (devolucao_ocorrencias.refacao_os_modulo).');
    }

    Storage::fake();
    config(['nfebrasil.devolucao_pela_venda' => false, 'nfebrasil.devolucao_pela_venda_business_ids' => [],
        'fiscal.nota_credito' => false, 'fiscal.nota_credito_business_ids' => [], 'fiscal.devolucao_nfce' => false]);

    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBizId = (int) $this->seededSupportClientTenant()->id;
    // PRÉ-CONDIÇÃO: duas empresas DISTINTAS (senão o Tier 0 é tautológico).
    expect($this->outroBizId)->not->toBe($this->bizId);
    DB::table('business')->where('id', $this->bizId)->update(['transaction_edit_days' => null]);

    $this->loc = EstoqueFixture::locationId($this->bizId);
    $this->p = EstoqueFixture::singleProduct($this->bizId);
    $this->b = EstoqueFixture::singleProduct($this->bizId);
    EstoqueFixture::setStock($this->p, 0, $this->loc, 20.0);
    EstoqueFixture::setStock($this->b, 0, $this->loc, 5.0);
    $this->venda = EstoqueFixture::saleWithLine($this->p, 0, $this->loc, 10.0, 100.00);
    $this->linhaP = (int) $this->venda['sell_line_id'];
    $this->linhaB = (int) DB::table('transaction_sell_lines')->insertGetId([
        'transaction_id' => $this->venda['transaction_id'], 'product_id' => $this->b->productId,
        'variation_id' => $this->b->variations[0]['variation_id'], 'quantity' => 1.0, 'quantity_returned' => 0,
        'unit_price' => 500.00, 'unit_price_inc_tax' => 500.00, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->usuario = dstUsuario($this->bizId, ['access_sell_return', 'access_all_locations', 'sell.payments']);
    $this->cliente = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->bizId, 'type' => 'customer', 'name' => 'DST Cliente ' . uniqid(),
        'contact_id' => 'DST-' . uniqid(), 'balance' => '0.0000', 'is_default' => 0,
        'created_by' => $this->usuario->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('transactions')->where('id', $this->venda['transaction_id'])->update([
        'invoice_no' => 'DST-' . uniqid(), 'contact_id' => $this->cliente, 'status' => 'final',
        'commission_agent' => $this->usuario->id, 'total_before_tax' => 1500.00, 'final_total' => 1500.00,
    ]);

    dstComo($this, $this->usuario);
});

// ── DRE ─────────────────────────────────────────────────────────────────────────────────────

it('UC-DRE-09 [V0] devolução em Deduções e parcela do agrupamento fora: 1.500,00 − 250,00 = 1.250,00 de receita líquida', function () {
    dstExigeFinanceiro();
    $receita = dstPlano($this->bizId, '3.1.01.001', 'Receita de vendas');
    dstPlano($this->bizId, '3.1.02.001', '(-) Devoluções e Cancelamentos');
    $antes = app(\Modules\Financeiro\Services\DreService::class)->montar($this->bizId, 'mes', Carbon::today()->format('Y-m'));
    $this->dreAntes = ['bruta' => dstLinhaDre($antes, 'Receita operacional bruta'), 'deducoes' => dstLinhaDre($antes, '(−) Deduções'), 'rl' => (float) $antes['meta']['base_rl']];
    $titulo = dstTitulo($this, 1500.00, $receita);

    $oc = dstConcluir($this, [dstDevolver($this->linhaP, 2), dstAbater($this->linhaB, 10)], ['financeiro' => ['opcao' => 'abater']])
        ->assertOk()->json('ocorrencia');
    $pd = DB::table('fin_titulos')->where('business_id', $this->bizId)->where('origem_chave', 'devolucao_venda:' . $oc['id'])->first();
    // Conta à mão: 2 × 100,00 + 10% × 500,00 = 250,00, no plano de Deduções.
    expect(round((float) $pd->valor_total, 2))->toBe(round(2 * 100.00 + 0.10 * 500.00, 2))
        ->and((int) $pd->plano_conta_id)->toBe((int) app(\Modules\Financeiro\Services\ParcelaDeDevolucaoAPagar::class)->contaDeDeducao($this->bizId));
    $plano = DB::table('fin_planos_conta')->where('business_id', $this->bizId)->where('id', $pd->plano_conta_id)->first();
    expect($plano->dre_linha === 'deducoes' || ($plano->dre_linha === null && str_starts_with((string) $plano->codigo, '3.1.02.')))->toBeTrue();

    // Decisão 4 (2026-12-10): o recebimento já agrupou T + PD sozinho.
    $g = app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)->doTitulo($this->bizId, (int) $pd->id);
    expect($g['saldo'])->toBe(1250.0);

    $dre = app(\Modules\Financeiro\Services\DreService::class)->montar($this->bizId, 'mes', Carbon::today()->format('Y-m'));
    // Caminho (a) conta à mão · (b) linhas do DRE · (c) base da receita líquida. Medido como
    // diferença sobre o que o tenant semeado já tiver no mês.
    $bruta = dstLinhaDre($dre, 'Receita operacional bruta') - $this->dreAntes['bruta'];
    $deducoes = dstLinhaDre($dre, '(−) Deduções') - $this->dreAntes['deducoes'];
    expect(round($bruta, 2))->toBe(1500.0)
        ->and(round($deducoes, 2))->toBe(-250.0)
        ->and(round((float) $dre['meta']['base_rl'] - $this->dreAntes['rl'], 2))->toBe(round(1500.00 - 250.00, 2));
    // Tier 0: o DRE do 99 não vê nada do 98.
    $dreOutro = app(\Modules\Financeiro\Services\DreService::class)->montar($this->outroBizId, 'mes', Carbon::today()->format('Y-m'));
    expect(dstLinhaDre($dreOutro, '(−) Deduções'))->not->toBe(-250.0);
});

// ── Fluxo realizado ─────────────────────────────────────────────────────────────────────────

it('UC-FLXR-01 [V0][T0] realizado conta só dinheiro: compensação fora, baixa estornada fora, nada do 99', function () {
    dstExigeFinanceiro();
    $receita = dstPlano($this->bizId, '3.1.01.001', 'Receita de vendas');
    $servico = app(\Modules\Financeiro\Services\FluxoRealizadoService::class);
    $antes = dstMesRealizado($servico->buscar($this->bizId, 1));

    $titulo = dstTitulo($this, 1500.00, $receita);
    $oc = dstConcluir($this, [dstDevolver($this->linhaP, 2), dstAbater($this->linhaB, 10)], ['financeiro' => ['opcao' => 'abater']])
        ->assertOk()->json('ocorrencia');
    $pd = (int) DB::table('fin_titulos')->where('business_id', $this->bizId)->where('origem_chave', 'devolucao_venda:' . $oc['id'])->value('id');
    // Decisão 4 (2026-12-10): o recebimento já agrupou T + PD sozinho.
    $g = app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)->doTitulo($this->bizId, $pd);
    // O cliente paga G em dinheiro.
    dstBaixa($this->bizId, (int) $g['titulo_id'], 1250.00, 'dinheiro', (int) $this->usuario->id);
    // Uma baixa de 100,00 em dinheiro, estornada (−100,00).
    $extra = dstTitulo($this, 100.00, $receita, daVenda: false);
    $b = dstBaixa($this->bizId, $extra, 100.00, 'dinheiro', (int) $this->usuario->id);
    dstBaixa($this->bizId, $extra, -100.00, 'dinheiro', (int) $this->usuario->id, $b);
    // Uma baixa do 99, que o 98 não pode ver.
    $outroUser = EstoqueFixture::userId($this->outroBizId);
    $t99 = (int) DB::table('fin_titulos')->insertGetId([
        'business_id' => $this->outroBizId, 'numero' => 'DST99-' . substr(uniqid(), -6), 'tipo' => 'receber', 'status' => 'aberto',
        'valor_total' => 70.00, 'valor_aberto' => 70.00, 'moeda' => 'BRL', 'emissao' => Carbon::today()->toDateString(),
        'vencimento' => Carbon::today()->toDateString(), 'competencia_mes' => Carbon::today()->format('Y-m'), 'origem' => 'manual',
        'parcela_numero' => 1, 'parcela_total' => 1, 'created_by' => $outroUser, 'created_at' => now(), 'updated_at' => now(),
    ]);
    dstBaixa($this->outroBizId, $t99, 70.00, 'dinheiro', $outroUser);

    $depois = dstMesRealizado($servico->buscar($this->bizId, 1));
    // Conta à mão: só os 1.250,00 em dinheiro entram; 1.500,00 e 250,00 de compensação, o par
    // 100,00/−100,00 e os 70,00 do 99 ficam de fora.
    expect(round($depois['entradas'] - $antes['entradas'], 2))->toBe(1250.0)
        ->and(round($depois['saidas'] - $antes['saidas'], 2))->toBe(0.0);
});

// ── Comissão ────────────────────────────────────────────────────────────────────────────────

it('UC-COM-05 [V0] o abatimento sai da base da comissão: 1.500,00 → (8 × 100,00) + 500,00 − 50,00 = 1.250,00', function () {
    $util = app(\App\Utils\TransactionUtil::class);
    $hoje = Carbon::today()->toDateString();
    $base = fn () => round((float) $util->getTotalSellCommission($this->bizId, $hoje, $hoje, null, $this->usuario->id)['total_sales_with_commission'], 2);
    DB::table('transactions')->where('id', $this->venda['transaction_id'])->update(['transaction_date' => now()]);
    expect($base())->toBe(round(10 * 100.00 + 1 * 500.00, 2));

    dstConcluir($this, [dstDevolver($this->linhaP, 2), dstAbater($this->linhaB, 10)], ['financeiro' => ['opcao' => 'credito']])->assertOk();

    expect($base())->toBe(round((10 - 2) * 100.00 + 1 * 500.00 - 0.10 * 500.00, 2));
    // Tier 0: a mesma consulta no 99 não enxerga a venda do 98.
    expect(round((float) $util->getTotalSellCommission($this->outroBizId, $hoje, $hoje, null, $this->usuario->id)['total_sales_with_commission'], 2))->toBe(0.0);
});

// ── Prazo da troca ──────────────────────────────────────────────────────────────────────────

it('UC-DVREG-21 · UC-DVDES-05 [E0] troca por desistência fora do prazo: 422 para o usuário comum; defeito passa; administrador conclui', function () {
    app(PrazoDaTroca::class)->salvar($this->bizId, 7);
    DB::table('transactions')->where('id', $this->venda['transaction_id'])->update(['transaction_date' => now()->subDays(10)]);
    $estoque = fn () => EstoqueFixture::currentStock($this->p, 0, $this->loc);
    expect($estoque())->toBe(20.0);

    // Usuário comum, desistência, 10 dias > 7: recusa e nada muda.
    dstConcluir($this, [dstDevolver($this->linhaP, 1, 'desistencia')], ['financeiro' => ['opcao' => 'credito']])
        ->assertStatus(422)->assertJsonPath('mensagem', fn ($m) => str_contains((string) $m, 'até 7 dias da venda'));
    expect($estoque())->toBe(20.0)
        ->and(DB::table('devolucao_ocorrencias')->where('business_id', $this->bizId)->where('origem_transaction_id', $this->venda['transaction_id'])->count())->toBe(0);

    // Defeito não tem prazo de loja: conclui (20 + 1 = 21).
    dstConcluir($this, [dstDevolver($this->linhaP, 1, 'defeito')], ['financeiro' => ['opcao' => 'credito']])->assertOk();
    expect($estoque())->toBe(21.0);

    // Administrador da empresa: a desistência fora do prazo passa (21 + 1 = 22).
    dstComo($this, dstUsuario($this->bizId, ['access_sell_return', 'access_all_locations', 'sell.payments'], admin: true));
    dstConcluir($this, [dstDevolver($this->linhaP, 1, 'desistencia')], ['financeiro' => ['opcao' => 'credito']])->assertOk();
    expect($estoque())->toBe(22.0);

    // Tier 0: o prazo é da empresa; a 99 segue sem prazo.
    expect(app(PrazoDaTroca::class)->dias($this->outroBizId))->toBeNull();
});

// ── Refazer pelo módulo do setor ────────────────────────────────────────────────────────────

it('UC-DVREG-22 · UC-DVOC-34 [E0][T0] venda de OS da Oficina: refazer abre OS de garantia na Oficina, ligada à original, e não na Produção', function () {
    if (! class_exists(\Modules\OficinaAuto\Services\OsDeGarantiaDaDevolucao::class)
        || ! app(\Modules\OficinaAuto\Services\OsDeGarantiaDaDevolucao::class)->disponivel()) {
        $this->markTestSkipped('Oficina com a OS de garantia da devolução ausente nesta lane.');
    }
    // A venda V veio da OS O da Oficina (a OS concluída gera a venda e guarda o transaction_id).
    $veiculo = \Modules\OficinaAuto\Entities\Vehicle::withoutGlobalScopes()->create([ // SUPERADMIN: fixture em tenant explícito
        'business_id' => $this->bizId, 'contact_id' => $this->cliente, 'plate' => 'DST' . random_int(1000, 9999), 'vehicle_type' => 'caminhao',
    ]);
    $origem = (int) \Modules\OficinaAuto\Entities\ServiceOrder::withoutGlobalScopes()->create([ // SUPERADMIN: fixture em tenant explícito
        'business_id' => $this->bizId, 'vehicle_id' => $veiculo->id, 'contact_id' => $this->cliente, 'order_type' => 'mecanica',
        'status' => 'entregue', 'transaction_id' => $this->venda['transaction_id'], 'entered_at' => now()->subDays(10), 'completed_at' => now()->subDays(8),
    ])->id;

    $refacao = app(RefacaoDaDevolucao::class);
    expect($refacao->situacaoDaVenda($this->bizId, (int) $this->venda['transaction_id']))->toBe(['disponivel' => true, 'setor' => 'Oficina']);

    $oc = dstConcluir($this, [['sell_line_id' => $this->linhaB, 'resolucao' => 'refazer', 'quantidade' => 1, 'motivo' => 'defeito', 'causa' => 'producao']], [
        'refacao_tipo' => 'garantia', 'refacao_motivo' => 'Defeito de produção',
    ])->assertOk()->json('ocorrencia');

    $gravada = DB::table('devolucao_ocorrencias')->where('business_id', $this->bizId)->where('id', $oc['id'])->first();
    expect($gravada->refacao_os_modulo)->toBe('oficina')
        ->and($gravada->refacao_os_id)->not->toBeNull();
    $nova = DB::table('service_orders')->where('business_id', $this->bizId)->where('id', $gravada->refacao_os_id)->first();
    expect((int) $nova->garantia_de_id)->toBe($origem)
        ->and((int) $nova->devolucao_ocorrencia_id)->toBe((int) $oc['id']);
    // Nenhuma OS da Produção para o item.
    expect(DB::table('devolucao_ocorrencia_itens')->where('business_id', $this->bizId)->where('ocorrencia_id', $oc['id'])->whereNotNull('ordem_id')->count())->toBe(0);
    // Tier 0: lida como 99, a venda do 98 não tem setor.
    expect($refacao->setorDaVenda($this->outroBizId, (int) $this->venda['transaction_id']))->toBeNull();
});

// ── Troca no balcão ─────────────────────────────────────────────────────────────────────────

it('UC-DVREG-23 a tela de registrar traz o cliente da venda e o prazo da troca; vencido só quando passa do prazo', function () {
    $pagina = function () {
        $manifest = public_path('build-inertia/manifest.json');
        $res = $this->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => file_exists($manifest) ? md5_file($manifest) : '1',
            'X-Requested-With' => 'XMLHttpRequest',
        ])->get("/vendas/devolucoes/venda/{$this->venda['transaction_id']}");
        $res->assertStatus(200);

        return json_decode($res->getContent(), true)['props']['troca'];
    };

    // Sem prazo configurado: nunca vencido; o cliente vai para a venda da troca.
    $troca = $pagina();
    expect($troca['contact_id'])->toBe($this->cliente)
        ->and($troca['dias'])->toBeNull()
        ->and($troca['vencido'])->toBeFalse()
        ->and($troca['pode_fora_do_prazo'])->toBeFalse()
        ->and($troca['motivos_com_prazo'])->toBe(['desistencia']);

    // Prazo 7, venda de 10 dias: vencido (10 > 7).
    app(PrazoDaTroca::class)->salvar($this->bizId, 7);
    DB::table('transactions')->where('id', $this->venda['transaction_id'])->update(['transaction_date' => now()->subDays(10)]);
    $troca = $pagina();
    expect($troca['dias'])->toBe(7)
        ->and($troca['dias_da_venda'])->toBe(10)
        ->and($troca['vencido'])->toBeTrue();

    // Venda de 7 dias: ainda no prazo (7 ≤ 7).
    DB::table('transactions')->where('id', $this->venda['transaction_id'])->update(['transaction_date' => now()->subDays(7)]);
    expect($pagina()['vencido'])->toBeFalse();
});

it('UC-DVREG-23 a venda da troca abre no balcão só com o caixa aberto; senão em /sells/create; sem poder vender, não abre', function () {
    $url = function (array $permissoes, ?int $caixaNaEmpresa) {
        $user = dstUsuario($this->bizId, array_merge(['access_sell_return', 'access_all_locations'], $permissoes));
        if ($caixaNaEmpresa !== null) {
            DB::table('cash_registers')->insert([
                'business_id' => $caixaNaEmpresa, 'user_id' => $user->id, 'status' => 'open',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        dstComo($this, $user);
        $manifest = public_path('build-inertia/manifest.json');
        $res = $this->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => file_exists($manifest) ? md5_file($manifest) : '1',
            'X-Requested-With' => 'XMLHttpRequest',
        ])->get("/vendas/devolucoes/venda/{$this->venda['transaction_id']}");
        $res->assertStatus(200);

        return json_decode($res->getContent(), true)['props']['troca']['venda_url'];
    };

    expect($url(['sell.create', 'direct_sell.access'], $this->bizId))->toBe('/pos/create')
        ->and($url(['sell.create', 'direct_sell.access'], null))->toBe('/sells/create')
        // Tier 0: caixa aberto noutra empresa não conta.
        ->and($url(['sell.create', 'direct_sell.access'], $this->outroBizId))->toBe('/sells/create')
        ->and($url(['sell.create'], null))->toBeNull()
        ->and($url([], null))->toBeNull();
});

it('UC-DVREG-28 a lista de vendas diz se o usuário pode devolver; sem a permissão o registro é 403', function () {
    $linha = function (array $permissoes) {
        dstComo($this, dstUsuario($this->bizId, array_merge(['direct_sell.view', 'access_all_locations'], $permissoes)));
        $res = $this->withHeaders(dstJson())->get('/sells-list-json?per_page=100');
        $res->assertStatus(200);

        return collect($res->json('data'))->firstWhere('id', (int) $this->venda['transaction_id']);
    };

    expect($linha(['access_sell_return'])['pode_devolver'])->toBeTrue()
        ->and($linha(['access_own_sell_return'])['pode_devolver'])->toBeTrue()
        ->and($linha([])['pode_devolver'])->toBeFalse();

    // Ainda como quem não pode: a rota recusa e nada é gravado.
    $antes = DB::table('devolucao_ocorrencias')->where('business_id', $this->bizId)->count();
    dstConcluir($this, [dstDevolver($this->linhaP, 1)])->assertStatus(403);
    expect(DB::table('devolucao_ocorrencias')->where('business_id', $this->bizId)->count())->toBe($antes);
});
