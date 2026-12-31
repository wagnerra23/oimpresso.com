<?php

// @covers-us US-SELL-066
// @covers-us US-FIN-115

declare(strict_types=1);

use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda;
use App\Events\TransactionPaymentAdded;
use App\TransactionPayment;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Devolução V3.2 · ONDA 3 — "Vendas: financeiro da devolução". O que fazer com o valor de cada
 * ocorrência (FinanceiroDaDevolucao), na tela de registro, na gaveta e no Financeiro:
 *
 *   abater = parcela a pagar que o Financeiro agrupa com a da venda (2026-12-09) ... UC-FDEV-08/09
 *   "caixa fechado" não bloqueia mais o abater: a parcela da venda não muda ........ UC-FDEV-10
 *   crédito do cliente com validade (uso pelo que vence antes, vencimento) ......... UC-FDEV-11
 *   vale-troca (não vence) ........................................................ UC-FDEV-12
 *   parcela de devolução a pagar (forma e vencimento) .............................. UC-FDEV-13
 *   estorno na adquirente (só venda no cartão) ..................................... UC-FDEV-14
 *   cobrar normalmente (só venda sem nota) ......................................... UC-FDEV-15
 *   cancelar a ocorrência desfaz o que a escolha gravou, ou recusa (agrupada) ..... UC-FDEV-16
 *   reembolso ao cliente pela gaveta (o modal antigo foi aposentado) ............... UC-FDEV-17
 *   boleto da parcela agrupada: marcado e cancelado pelo botão ..................... UC-FDEV-18
 *   Tier 0: nada do 98 toca o 99 ................................................... UC-FDEV-19
 *   decisão 4: o abater agrupa sozinho; boleto trava; quitada; antiga; Tier 0 ...... UC-FDEV-20..24
 *   telas: registro (UC-DVREG-12), gaveta (UC-DVOC-27 reembolso, UC-DVOC-28 boleto), validade (UC-DVDES-04)
 *
 * Decisões do Luiz (2026-12-08): caixa fechado = prazo de edição da empresa
 * (`business.transaction_edit_days`); crédito com validade E vale-troca, as duas na tela; estorno =
 * registrar a autorização (sem mexer no caixa); boleto = avisar e botão.
 *
 * Decisão do Luiz (2026-12-09, PR #12132): a devolução NÃO abate a parcela original. A nota de
 * entrada gera uma parcela A PAGAR ao cliente e o Financeiro agrupa (+300,00 − 50,00 = +250,00).
 * UC-FDEV-08/09/10/16/18 foram reescritos para isso; a baixa automática da onda 3 só segue no caminho
 * sem escolha (tela antiga, API) e nas ocorrências "abater" gravadas antes.
 *
 * Decisão 4 do Luiz (2026-12-10): o "abater" escolhido daqui em diante AGRUPA SOZINHO no
 * recebimento — as parcelas a receber em aberto, da que vence antes, até cobrir o valor. A tela
 * mostra a prévia (UC-DVREG-26). Parcela com boleto registrado no banco trava: não agrupa e avisa
 * (UC-COB-08). Venda quitada: abater bloqueado. Escolha gravada antes: segue à mão.
 * UC-FDEV-08/09/10/16/18 foram reescritos para isso.
 *
 * Tenants: 98 (dono) × 99 (vítima). Nunca biz=4.
 *
 * REGRA MESTRE — CONTA À MÃO (independente do código):
 *
 *   tenant 98 · produto P · local L · estoque 5 · venda V de 5 un × 10,00 = 50,00 · cliente C
 *   cadastrado (saldo 0,00) · prazo de edição da empresa: sem limite (caixa aberto)
 *   devolver 2 un = 2 × 10,00 = 20,00 · estoque 5 + 2 = 7 · devolvido 2 · sell_return 20,00
 *
 *   UC-FDEV-08 · V a prazo em 3 parcelas abertas: P1 20,00 (vence em 30 dias) · P2 15,00 (60) ·
 *     P3 15,00 (90) = 50,00. "Abater" 20,00 (decisão 4, 2026-12-10):
 *       parcela a pagar PD 20,00 (compensação, vence com P1 — decisão 8) · a devolução fica paga pela PD: 20,00
 *       "other" PD-DV-x · agrupa sozinho P1 (a escolhida: a próxima em aberto) + PD:
 *       +20,00 − 20,00 = 0,00 → sem parcela nova · P1 0 · PD 0 · P2 15 · P3 15 não mexem
 *       o cliente deve 15,00 (P2) + 15,00 (P3) = 30,00 = 50,00 − 20,00
 *   UC-FDEV-09 · V com 35,00 pagos no caixa e 15,00 numa parcela P 15,00. "Abater" 20,00:
 *       PD 20,00 · sem crédito: saldo 0,00 · agrupa sozinho P + PD:
 *       +15,00 − 20,00 = −5,00 → parcela nova a pagar 5,00 ao cliente, vencendo com P (30 dias,
 *       decisão 8: a PD vence com a parcela escolhida) · P 0 · PD 0
 *   UC-FDEV-10 · prazo de edição 30 dias, venda de 40 dias atrás → caixa fechado: o abater SEGUE
 *       liberado · PD 20,00 · agrupa sozinho P1 + PD: +25,00 − 20,00 = +5,00 a receber, vencendo
 *       com P1 · P1 0 · P2 25,00 intacta · a receber P2 25,00 + G 5,00 = 30,00 · estoque 7
 *   UC-FDEV-11 · crédito 20,00 (saldo 0 → 20,00) · o cliente paga 8,00 com o saldo noutra venda:
 *       saldo 20,00 − 8,00 = 12,00 · usado 8,00 · no dia seguinte ao vencimento o que sobra sai:
 *       20,00 − 8,00 = 12,00 vencido · saldo 12,00 − 12,00 = 0,00 (a simulação não mexe)
 *   UC-FDEV-12 · vale-troca 20,00: saldo 0 → 20,00 e NÃO vence (nem 10 anos depois)
 *   UC-FDEV-13 · parcela a pagar 20,00, PIX, vencendo em 7 dias: título "pagar" 20,00 aberto 20,00 ·
 *       a devolução fica paga (20,00 "other") · parcelas da venda não mudam (50,00) · cancelar a
 *       ocorrência: título cancelado, estoque 7 → 5, sem sell_return
 *   UC-FDEV-14 · venda paga 50,00 no cartão: estorno 20,00 com autorização "AUT-123" → pagamento
 *       "card" 20,00 na devolução · estornável 50,00 − 20,00 = 30,00 · cancelar recusado (o
 *       dinheiro já voltou ao cliente). Venda sem cartão: estorno nem aparece e é recusado.
 *       Cartão de 10,00 só: estorno de 20,00 recusado (passa do cartão).
 *   UC-FDEV-15 · venda sem nota: "cobrar normalmente" → 20,00 "other" na devolução, parcelas 50,00
 *       intactas · com NF-e autorizada a opção some e o POST é recusado
 *   UC-FDEV-16 · "abater" 20,00 agrupa sozinho P1 (20,00) + PD (20,00) = saldo 0,00 (sem parcela nova):
 *       cancelar a ocorrência é recusado (agrupada) · desfazer: P1 0 → 20,00, PD 0 → 20,00 ·
 *       cancelar: PD cancelada, estoque 7 → 5, parcelas 20 + 15 + 15 = 50,00 · crédito 20,00 sem
 *       uso: cancelar tira do saldo (20,00 → 0) · crédito com 8,00 usados: recusado, saldo 12,00
 *   UC-FDEV-17 · sem parcela e sem escolha (caminho antigo): a pagar 20,00 · reembolso de 25,00
 *       recusado · 12,00 em dinheiro: a pagar 20,00 − 12,00 = 8,00 · mais 8,00: a pagar 0, "paid"
 *   UC-FDEV-18/21 · P1 com boleto de 20,00 (2000 centavos) registrado no banco: "abater" 20,00 NÃO
 *       agrupa sozinho (trava, UC-COB-08) · P1 20 · PD 20 · aviso "boleto registrado no banco" · o
 *       Financeiro agrupa P1 + PD: +20,00 − 20,00 = 0,00 → P1 aberto 0 ≠ 20,00 → marcada "boleto a
 *       reemitir" (20,00 → 0,00); o botão cancela o boleto antigo no banco (gateway falso), não há
 *       valor a cobrar em boleto, e a marca sai
 *
 * Depois de cada gravação o estoque segue a conta de cima. Não roda local (proibicoes.md: Pest só
 * no CI). Lane: domain-pest.yml (MySQL, descobre a pasta).
 */
uses(DatabaseTransactions::class);

function dfoVersao(): string
{
    $manifest = public_path('build-inertia/manifest.json');

    return file_exists($manifest) ? md5_file($manifest) : '1';
}

function dfoInertia(array $extra = []): array
{
    return array_merge([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => dfoVersao(),
        'X-Requested-With' => 'XMLHttpRequest',
    ], $extra);
}

function dfoJson(): array
{
    return ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
}

function dfoUsuario(int $bizId, array $permissoes): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => 'DFO Devolucao',
        'username' => 'dfo_' . uniqid(),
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

function dfoComo(object $test, User $user): void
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

function dfoPagina(object $test, string $url, array $extra = []): array
{
    $res = $test->withHeaders(dfoInertia($extra))->get($url);
    $res->assertStatus(200);

    return json_decode($res->getContent(), true);
}

function dfoDetalhe(object $t, int $id): ?array
{
    return dfoPagina($t, "/vendas/devolucoes?ver={$id}", [
        'X-Inertia-Partial-Data' => 'detalhe',
        'X-Inertia-Partial-Component' => 'SellReturn/Ocorrencias/Index',
    ])['props']['detalhe'];
}

/** O `financeiro` da tela de registro da venda do 98. */
function dfoSituacao(object $t): array
{
    return dfoPagina($t, "/vendas/devolucoes/venda/{$t->venda['transaction_id']}")['props']['financeiro'];
}

function dfoPedido(object $t, float $qtd, ?array $financeiro, array $extra = []): array
{
    $pedido = ['itens' => [['sell_line_id' => $t->venda['sell_line_id'], 'quantidade' => $qtd, 'motivo' => 'desistencia']]];
    if ($financeiro !== null) {
        $pedido['financeiro'] = $financeiro;
    }

    return array_merge($pedido, $extra);
}

function dfoConcluir(object $t, float $qtd, ?array $financeiro): \Illuminate\Testing\TestResponse
{
    return $t->withHeaders(dfoJson())->post("/vendas/devolucoes/venda/{$t->venda['transaction_id']}/concluir", dfoPedido($t, $qtd, $financeiro));
}

/** Uma parcela a receber da venda do 98, em aberto (sem baixa: aberto = total). */
function dfoParcela(object $t, int $n, int $de, float $valor, int $venceEmDias): int
{
    return (int) DB::table('fin_titulos')->insertGetId([
        'business_id' => $t->bizId,
        'numero' => 'DFO' . $n . '-' . substr(uniqid(), -8),
        'tipo' => 'receber',
        'status' => 'aberto',
        'cliente_id' => $t->cliente,
        'valor_total' => $valor,
        'valor_aberto' => $valor,
        'moeda' => 'BRL',
        'emissao' => Carbon::today()->toDateString(),
        'vencimento' => Carbon::today()->addDays($venceEmDias)->toDateString(),
        'competencia_mes' => Carbon::today()->format('Y-m'),
        'origem' => 'venda',
        'origem_id' => $t->venda['transaction_id'],
        'parcela_numero' => $n,
        'parcela_total' => $de,
        'created_by' => $t->usuario->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/** A venda vira "a prazo" (sem disparar o observer: as parcelas são as do teste). */
function dfoVendaAPrazo(object $t): void
{
    DB::table('transactions')->where('id', $t->venda['transaction_id'])->update(['payment_status' => 'due']);
}

/** @return array<int, float> aberto de cada parcela, por id */
function dfoAbertos(object $t, array $ids): array
{
    $abertos = [];
    foreach ($ids as $id) {
        $abertos[$id] = round((float) DB::table('fin_titulos')->where('business_id', $t->bizId)->where('id', $id)->value('valor_aberto'), 2);
    }

    return $abertos;
}

/** Caminho (b) da prova dupla: soma a receber em aberto da venda, direto no banco. */
function dfoAReceberDaVenda(object $t): float
{
    return round((float) DB::table('fin_titulos')
        ->where('business_id', $t->bizId)
        ->where('tipo', 'receber')
        ->where('origem', 'venda')
        ->where('origem_id', $t->venda['transaction_id'])
        ->where('status', '!=', 'cancelado')
        ->whereNull('deleted_at')
        ->sum('valor_aberto'), 2);
}

function dfoRetrato(object $t): array
{
    $sr = DB::table('transactions')->where('business_id', $t->bizId)->where('type', 'sell_return')
        ->where('return_parent_id', $t->venda['transaction_id'])->value('final_total');

    return [
        'estoque' => EstoqueFixture::currentStock($t->p, 0, $t->loc),
        'devolvido' => round((float) DB::table('transaction_sell_lines')->where('id', $t->venda['sell_line_id'])->value('quantity_returned'), 4),
        'sell_return_total' => $sr === null ? null : round((float) $sr, 2),
    ];
}

function dfoSaldo(object $t): string
{
    return (string) DB::table('contacts')->where('id', $t->cliente)->value('balance');
}

function dfoSellReturnId(object $t): int
{
    return (int) DB::table('transactions')->where('business_id', $t->bizId)->where('type', 'sell_return')
        ->where('return_parent_id', $t->venda['transaction_id'])->value('id');
}

/** Pagamentos da devolução da venda do 98: [método, valor, número]. */
function dfoPagamentos(object $t): array
{
    return DB::table('transaction_payments')->where('business_id', $t->bizId)->where('transaction_id', dfoSellReturnId($t))
        ->orderBy('id')->get(['method', 'amount', 'transaction_no'])
        ->map(fn ($p) => [(string) $p->method, round((float) $p->amount, 2), (string) $p->transaction_no])->all();
}

/** O cliente paga `$valor` com o saldo noutra venda (o que o caixa faz: "advance" + evento). */
function dfoUsarSaldo(object $t, float $valor): TransactionPayment
{
    $outraVenda = (int) DB::table('transactions')->insertGetId([
        'business_id' => $t->bizId, 'location_id' => $t->loc, 'type' => 'sell', 'status' => 'final',
        'payment_status' => 'paid', 'contact_id' => $t->cliente, 'transaction_date' => now(),
        'total_before_tax' => $valor, 'final_total' => $valor, 'created_by' => $t->usuario->id,
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $pagamento = TransactionPayment::create([
        'business_id' => $t->bizId,
        'transaction_id' => $outraVenda,
        'amount' => $valor,
        'method' => 'advance',
        'is_return' => 0,
        'paid_on' => now()->format('Y-m-d H:i:s'),
        'created_by' => $t->usuario->id,
        'payment_for' => $t->cliente,
    ]);
    event(new TransactionPaymentAdded($pagamento, ['transaction_type' => 'sell', 'amount' => $valor, 'method' => 'advance']));

    return $pagamento;
}

function dfoCredito(object $t, int $ocorrenciaId): ?object
{
    return DB::table('cliente_creditos')->where('business_id', $t->bizId)->where('ocorrencia_id', $ocorrenciaId)->orderByDesc('id')->first();
}

function dfoExigeFinanceiro(): void
{
    if (! Schema::hasTable('fin_titulos') || ! class_exists(\Modules\Financeiro\Services\DevolucaoVendaTituloService::class)) {
        test()->markTestSkipped('Módulo Financeiro ausente nesta lane (fin_titulos).');
    }
}

function dfoExigeAgrupamento(): void
{
    dfoExigeFinanceiro();
    if (! class_exists(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class) || ! Schema::hasTable('fin_titulo_agrupamentos')) {
        test()->markTestSkipped('Agrupamento de parcelas ausente nesta lane.');
    }
}

/** A parcela a pagar que a ocorrência gerou no Financeiro (`origem_chave = devolucao_venda:{id}`). */
function dfoParcelaAPagar(object $t, int $ocorrenciaId): ?object
{
    return DB::table('fin_titulos')->where('business_id', $t->bizId)->where('origem_chave', 'devolucao_venda:' . $ocorrenciaId)->first();
}

/**
 * Decisão 4 (2026-12-10): o agrupamento que o recebimento fez sozinho com o título `$tituloId`, no
 * formato do agrupar() (agrupamento_id, numero, saldo, titulo_id). Null se não agrupou.
 */
function dfoGrupo(object $t, int $tituloId): ?array
{
    $g = app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)->doTitulo($t->bizId, $tituloId);

    return $g === null ? null : ['agrupamento_id' => $g['id'], 'numero' => $g['numero'], 'saldo' => $g['saldo'], 'titulo_id' => $g['titulo_id']];
}

/** O Financeiro agrupa as parcelas (AgrupamentoDeTitulos), como o botão Agrupar da Visão Unificada. */
function dfoAgrupar(object $t, array $ids): array
{
    return app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)->agrupar($t->bizId, $ids, (int) $t->usuario->id);
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente — roda na lane MySQL (domain-pest).');
    }
    foreach (['devolucao_ocorrencias', 'devolucao_ocorrencia_itens', 'cliente_creditos', 'cliente_credito_usos', 'users'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $this->markTestSkipped("Tabela {$tabela} ausente — roda na lane MySQL com as migrations.");
        }
    }

    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBizId = (int) $this->seededSupportClientTenant()->id;
    // PRÉ-CONDIÇÃO: duas empresas DISTINTAS (senão o [T0] é tautológico).
    expect($this->outroBizId)->not->toBe($this->bizId);

    // Caixa aberto por padrão: sem limite de prazo de edição (UC-FDEV-10 fecha).
    DB::table('business')->where('id', $this->bizId)->update(['transaction_edit_days' => null]);

    // ── tenant 98 ──
    $this->loc = EstoqueFixture::locationId($this->bizId);
    $this->p = EstoqueFixture::singleProduct($this->bizId);
    EstoqueFixture::setStock($this->p, 0, $this->loc, 5.0);
    $this->venda = EstoqueFixture::saleWithLine($this->p, 0, $this->loc, 5.0, 10.00);
    $this->usuario = dfoUsuario($this->bizId, ['access_sell_return', 'access_all_locations', 'sell.payments']);
    $this->cliente = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->bizId, 'type' => 'customer', 'name' => 'DFO Cliente ' . uniqid(),
        'contact_id' => 'DFO-' . uniqid(), 'balance' => '0.0000', 'is_default' => 0,
        'created_by' => $this->usuario->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('transactions')->where('id', $this->venda['transaction_id'])->update([
        'invoice_no' => 'DFO-' . uniqid(), 'contact_id' => $this->cliente,
    ]);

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

    dfoComo($this, $this->usuario);

    // ANTES — medido, não assumido.
    $this->antes = ['estoque' => 5.0, 'devolvido' => 0.0, 'sell_return_total' => null];
    expect(dfoRetrato($this))->toBe($this->antes)
        ->and(dfoSaldo($this))->toBe('0.0000');
    $this->depois = ['estoque' => 7.0, 'devolvido' => 2.0, 'sell_return_total' => 20.0];
});

afterEach(function () {
    Carbon::setTestNow();
});

// ── Abater ──────────────────────────────────────────────────────────────────────────────────

it('UC-FDEV-08 UC-DVREG-12 UC-DVREG-26 [V0][E0] abater 20,00 gera parcela a pagar 20,00 e agrupa sozinho com a parcela mais próxima: P1 20,00 − 20,00 = 0,00; P2 e P3 não mudam', function () {
    dfoExigeAgrupamento();
    dfoVendaAPrazo($this);
    $p1 = dfoParcela($this, 1, 3, 20.00, 30);
    $p2 = dfoParcela($this, 2, 3, 15.00, 60);
    $p3 = dfoParcela($this, 3, 3, 15.00, 90);
    expect(dfoAReceberDaVenda($this))->toBe(50.0);

    // A tela de registro oferece abater e já o marca; "cobrar" não vem marcado.
    $s = dfoSituacao($this);
    $opcoes = collect($s['opcoes'])->keyBy('valor');
    expect($opcoes['abater']['bloqueio'])->toBeNull()
        ->and($opcoes['abater']['descricao'])->toContain('A parcela da venda não muda')
        ->and($s['padrao'])->toBe('abater')
        ->and((float) $s['em_aberto'])->toBe(50.0)
        ->and(collect($s['parcelas'])->pluck('titulo_id')->all())->toBe([$p1, $p2, $p3]);

    $oc = dfoConcluir($this, 2, ['opcao' => 'abater'])->assertOk()->json('ocorrencia');

    // A nota de entrada vira a parcela a pagar de 20,00, ligada à ocorrência. Decisão 8
    // (2026-12-10, UC-MM-03): vence com a próxima parcela em aberto (P1, 30 dias) e agrupa com ela.
    $pd = dfoParcelaAPagar($this, (int) $oc['id']);
    expect($pd)->not->toBeNull()
        ->and($pd->tipo)->toBe('pagar')
        ->and((int) $pd->cliente_id)->toBe($this->cliente)
        ->and(round((float) $pd->valor_total, 2))->toBe(20.0)
        ->and((string) $pd->forma_pagamento)->toBe('compensacao')
        ->and((string) $pd->vencimento)->toBe(Carbon::today()->addDays(30)->toDateString());
    // Decisão 4: agrupa sozinho P1 (a escolhida) + PD: +20,00 − 20,00 = 0,00,
    // sem parcela nova. Os valores de sempre ficam (valor_total); o aberto vai a 0 pela compensação.
    $g = dfoGrupo($this, (int) $pd->id);
    expect($g)->not->toBeNull()
        ->and($g['saldo'])->toBe(round(20.00 - 20.00, 2))
        ->and($g['titulo_id'])->toBeNull()
        ->and(dfoAbertos($this, [$p1, $p2, $p3, (int) $pd->id]))->toBe([$p1 => 0.0, $p2 => 15.0, $p3 => 15.0, (int) $pd->id => 0.0])
        ->and(round((float) DB::table('fin_titulos')->where('id', $p1)->value('valor_total'), 2))->toBe(20.0)
        ->and(DB::table('fin_titulo_baixas')->whereIn('titulo_id', [$p2, $p3])->count())->toBe(0);
    // Prova dupla: o cliente deve P2 15,00 + P3 15,00 = 30,00 = 50,00 − 20,00.
    expect(dfoAReceberDaVenda($this))->toBe(round(50.00 - 20.00, 2));
    expect(dfoPagamentos($this))->toBe([['other', 20.0, 'PD-' . $oc['numero']]])
        ->and(dfoSaldo($this))->toBe('0.0000')
        ->and(dfoCredito($this, (int) $oc['id']))->toBeNull();
    $o = DevolucaoOcorrencia::withoutGlobalScopes()->findOrFail($oc['id']);
    expect($o->financeiro_opcao)->toBe('abater')
        ->and($o->financeiro_dados['modelo'])->toBe('agrupar')
        ->and($o->financeiro_dados['agrupar_sozinho'])->toBeTrue()
        ->and((int) $o->financeiro_dados['parcela_titulo_id'])->toBe($p1)
        ->and($o->financeiro_dados['agrupado_em'])->toBe($g['numero'])
        ->and($o->financeiro_dados['agrupar_com'])->toBe([(string) DB::table('fin_titulos')->where('id', $p1)->value('numero')])
        ->and((int) $o->financeiro_titulo_id)->toBe((int) $pd->id);
    $d = dfoDetalhe($this, (int) $oc['id']);
    expect($d['financeiro']['escolha']['modelo'])->toBe('agrupar')
        ->and($d['financeiro']['escolha']['agrupamento']['numero'])->toBe($g['numero'])
        ->and((float) $d['financeiro']['escolha']['agrupamento']['saldo'])->toBe(0.0)
        ->and((float) $d['financeiro']['a_pagar_ao_cliente'])->toBe(0.0);
    expect(dfoRetrato($this))->toBe($this->depois);
});

it('UC-FDEV-09 UC-DVREG-26 [V0] abater mais que o aberto: parcela a pagar do valor inteiro; agrupada sozinha, sobra 5,00 a pagar ao cliente, vencendo com P', function () {
    dfoExigeAgrupamento();
    dfoVendaAPrazo($this);
    $p = dfoParcela($this, 1, 1, 15.00, 30);

    $oc = dfoConcluir($this, 2, ['opcao' => 'abater'])->assertOk()->json('ocorrencia');

    // 20,00 vira parcela a pagar inteira; sem crédito.
    $pd = dfoParcelaAPagar($this, (int) $oc['id']);
    expect(round((float) $pd->valor_total, 2))->toBe(20.0)
        ->and(dfoSaldo($this))->toBe('0.0000')
        ->and(dfoCredito($this, (int) $oc['id']))->toBeNull();

    // Agrupada sozinha P + PD: +15,00 − 20,00 = −5,00 → parcela nova a pagar 5,00, vencendo com P
    // (a PD vence com a parcela escolhida — decisão 8).
    $g = dfoGrupo($this, (int) $pd->id);
    $novo = DB::table('fin_titulos')->where('business_id', $this->bizId)->where('id', $g['titulo_id'])->first();
    expect($g['saldo'])->toBe(-5.0)
        ->and($novo->tipo)->toBe('pagar')
        ->and(round((float) $novo->valor_total, 2))->toBe(5.0)
        ->and(round(15.00 - 20.00, 2))->toBe(-1 * round((float) $novo->valor_total, 2))
        ->and((string) $novo->vencimento)->toBe(Carbon::today()->addDays(30)->toDateString())
        ->and(dfoAbertos($this, [$p, (int) $pd->id]))->toBe([$p => 0.0, (int) $pd->id => 0.0]);
    expect(dfoRetrato($this))->toBe($this->depois);
});

it('UC-FDEV-10 UC-DVREG-26 [V0][E0] caixa fechado não bloqueia o abater: agrupa sozinho P1 25,00 − 20,00 = 5,00 a receber; P2 não muda', function () {
    dfoExigeAgrupamento();
    dfoVendaAPrazo($this);
    $p1 = dfoParcela($this, 1, 2, 25.00, 30);
    $p2 = dfoParcela($this, 2, 2, 25.00, 60);
    DB::table('business')->where('id', $this->bizId)->update(['transaction_edit_days' => 30]);
    DB::table('transactions')->where('id', $this->venda['transaction_id'])->update(['transaction_date' => now()->subDays(40)]);

    $s = dfoSituacao($this);
    $abater = collect($s['opcoes'])->keyBy('valor')['abater'];
    expect($s['prazo']['aberto'])->toBeFalse()
        ->and((int) $s['prazo']['dias'])->toBe(30)
        ->and($abater['bloqueio'])->toBeNull()
        ->and($s['padrao'])->toBe('abater');

    $oc = dfoConcluir($this, 2, ['opcao' => 'abater'])->assertOk()->json('ocorrencia');

    $pd = dfoParcelaAPagar($this, (int) $oc['id']);
    $g = dfoGrupo($this, (int) $pd->id);
    $novo = DB::table('fin_titulos')->where('business_id', $this->bizId)->where('id', $g['titulo_id'])->first();
    // A parcela nova vence com P1 (a mais próxima); P1 mantém o valor de sempre, com aberto 0.
    expect(round((float) $pd->valor_total, 2))->toBe(20.0)
        ->and($g['saldo'])->toBe(round(25.00 - 20.00, 2))
        ->and($novo->tipo)->toBe('receber')
        ->and((string) $novo->vencimento)->toBe(Carbon::today()->addDays(30)->toDateString())
        ->and(dfoAbertos($this, [$p1, $p2]))->toBe([$p1 => 0.0, $p2 => 25.0])
        ->and(round((float) DB::table('fin_titulos')->where('id', $p1)->value('valor_total'), 2))->toBe(25.0);
    // Prova dupla: P2 25,00 + G 5,00 = 30,00 = 50,00 − 20,00.
    expect(round(dfoAReceberDaVenda($this) + (float) $novo->valor_aberto, 2))->toBe(round(50.00 - 20.00, 2));
    expect(dfoRetrato($this))->toBe($this->depois);
});

// ── Crédito e vale ──────────────────────────────────────────────────────────────────────────

it('UC-FDEV-11 [V0] crédito com validade: usar 8,00 consome o crédito; vencido, o resto (12,00) sai do saldo', function () {
    $oc = dfoConcluir($this, 2, ['opcao' => 'credito'])->assertOk()->json('ocorrencia');

    expect(dfoSaldo($this))->toBe('20.0000')
        ->and(dfoPagamentos($this))->toBe([['advance', 20.0, 'CR-' . $oc['numero']]]);
    $credito = dfoCredito($this, (int) $oc['id']);
    $venceEm = Carbon::today()->addMonthsNoOverflow(6)->toDateString();
    expect(round((float) $credito->valor, 2))->toBe(20.0)->and((string) $credito->vence_em)->toBe($venceEm);

    // O cliente paga 8,00 com o saldo noutra venda.
    dfoUsarSaldo($this, 8.00);
    expect(dfoSaldo($this))->toBe('12.0000')
        ->and(round((float) dfoCredito($this, (int) $oc['id'])->usado, 2))->toBe(8.0);

    // No próprio dia do vencimento ainda vale: nada vence.
    Carbon::setTestNow(Carbon::parse($venceEm)->setTime(3, 0));
    Artisan::call('devolucao:vencer-creditos', ['--business' => $this->bizId]);
    expect(dfoSaldo($this))->toBe('12.0000');

    // No dia seguinte: a simulação não mexe; a de verdade tira 20,00 − 8,00 = 12,00.
    Carbon::setTestNow(Carbon::parse($venceEm)->addDay()->setTime(3, 0));
    Artisan::call('devolucao:vencer-creditos', ['--business' => $this->bizId, '--dry-run' => true]);
    expect(dfoSaldo($this))->toBe('12.0000');
    Artisan::call('devolucao:vencer-creditos', ['--business' => $this->bizId]);
    $credito = dfoCredito($this, (int) $oc['id']);
    expect(dfoSaldo($this))->toBe('0.0000')
        ->and(round((float) $credito->vencido, 2))->toBe(12.0)
        ->and($credito->vencido_em)->not->toBeNull()
        ->and(round((float) $credito->valor - (float) $credito->usado - (float) $credito->vencido, 2))->toBe(0.0);
    // De novo: não vence duas vezes.
    Artisan::call('devolucao:vencer-creditos', ['--business' => $this->bizId]);
    expect(dfoSaldo($this))->toBe('0.0000');
    expect(dfoRetrato($this))->toBe($this->depois);
});

it('UC-FDEV-12 [V0] vale-troca vai para o saldo e não vence', function () {
    $oc = dfoConcluir($this, 2, ['opcao' => 'vale'])->assertOk()->json('ocorrencia');

    expect(dfoSaldo($this))->toBe('20.0000')
        ->and(dfoPagamentos($this))->toBe([['advance', 20.0, 'VT-' . $oc['numero']]])
        ->and(dfoCredito($this, (int) $oc['id']))->toBeNull();

    Carbon::setTestNow(Carbon::today()->addYears(10));
    Artisan::call('devolucao:vencer-creditos', ['--business' => $this->bizId]);
    expect(dfoSaldo($this))->toBe('20.0000');
    expect(dfoRetrato($this))->toBe($this->depois);
});

it('UC-FDEV-12 o Cliente padrão não tem crédito nem vale', function () {
    DB::table('contacts')->where('id', $this->cliente)->update(['is_default' => 1]);
    $opcoes = collect(dfoSituacao($this)['opcoes'])->keyBy('valor');
    expect($opcoes['credito']['bloqueio'])->not->toBeNull()
        ->and($opcoes['vale']['bloqueio'])->not->toBeNull();

    dfoConcluir($this, 2, ['opcao' => 'credito'])->assertStatus(422);
    expect(dfoRetrato($this))->toBe($this->antes)->and(dfoSaldo($this))->toBe('0.0000');
});

// ── Parcela a pagar ─────────────────────────────────────────────────────────────────────────

it('UC-FDEV-13 [V0][E0] parcela a pagar: título "pagar" de 20,00 no Financeiro; cancelar a ocorrência cancela o título', function () {
    dfoExigeFinanceiro();
    if (! class_exists(\Modules\Financeiro\Services\ParcelaDeDevolucaoAPagar::class)) {
        $this->markTestSkipped('ParcelaDeDevolucaoAPagar ausente.');
    }
    dfoVendaAPrazo($this);
    $p1 = dfoParcela($this, 1, 1, 50.00, 30);
    $vence = Carbon::today()->addDays(7)->toDateString();

    // Vencimento no passado é recusado e nada muda.
    dfoConcluir($this, 2, ['opcao' => 'parcela', 'forma' => 'pix', 'vencimento' => Carbon::yesterday()->toDateString()])->assertStatus(422);
    expect(dfoRetrato($this))->toBe($this->antes);

    $oc = dfoConcluir($this, 2, ['opcao' => 'parcela', 'forma' => 'pix', 'vencimento' => $vence])->assertOk()->json('ocorrencia');

    $titulo = DB::table('fin_titulos')->where('business_id', $this->bizId)->where('origem_chave', 'devolucao_venda:' . $oc['id'])->first();
    expect($titulo)->not->toBeNull()
        ->and($titulo->tipo)->toBe('pagar')
        ->and(round((float) $titulo->valor_total, 2))->toBe(20.0)
        ->and(round((float) $titulo->valor_aberto, 2))->toBe(20.0)
        ->and((string) $titulo->vencimento)->toBe($vence);
    // A devolução fica paga pela parcela (não abate a venda): parcelas a receber intactas.
    expect(dfoPagamentos($this))->toBe([['other', 20.0, 'PD-' . $oc['numero']]])
        ->and(dfoAbertos($this, [$p1]))->toBe([$p1 => 50.0])
        ->and(dfoAReceberDaVenda($this))->toBe(50.0);
    $d = dfoDetalhe($this, (int) $oc['id']);
    expect((int) $d['financeiro']['escolha']['titulo']['id'])->toBe((int) $titulo->id)
        ->and((float) $d['financeiro']['a_pagar_ao_cliente'])->toBe(0.0);
    expect(dfoRetrato($this))->toBe($this->depois);

    $this->withHeaders(dfoJson())->post("/vendas/devolucoes/{$oc['id']}/cancelar", ['motivo' => 'lançada errado'])->assertOk();
    expect(DB::table('fin_titulos')->where('id', $titulo->id)->value('status'))->toBe('cancelado')
        ->and(dfoAReceberDaVenda($this))->toBe(50.0);
    expect(dfoRetrato($this))->toBe($this->antes);
});

// ── Estorno e cobrar ────────────────────────────────────────────────────────────────────────

it('UC-FDEV-14 [V0] estorno na adquirente só com venda no cartão, até o valor do cartão; cancelar é recusado', function () {
    // Sem cartão: a opção não aparece e o POST é recusado.
    expect(collect(dfoSituacao($this)['opcoes'])->pluck('valor')->all())->not->toContain('estorno');
    dfoConcluir($this, 2, ['opcao' => 'estorno', 'autorizacao' => 'AUT-123'])->assertStatus(422);
    expect(dfoRetrato($this))->toBe($this->antes);

    // Cartão de 10,00 só: estorno de 20,00 passa do cartão.
    $cartao = (int) DB::table('transaction_payments')->insertGetId([
        'business_id' => $this->bizId, 'transaction_id' => $this->venda['transaction_id'], 'amount' => 10.00,
        'method' => 'card', 'is_return' => 0, 'paid_on' => now(), 'created_by' => $this->usuario->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    dfoConcluir($this, 2, ['opcao' => 'estorno', 'autorizacao' => 'AUT-123'])->assertStatus(422);
    expect(dfoRetrato($this))->toBe($this->antes);

    // Venda inteira no cartão (50,00).
    DB::table('transaction_payments')->where('id', $cartao)->update(['amount' => 50.00]);
    $s = dfoSituacao($this);
    expect((float) $s['cartao_estornavel'])->toBe(50.0)
        ->and(collect($s['opcoes'])->pluck('valor')->all())->toContain('estorno')
        ->and($s['padrao'])->not->toBe('estorno');
    // Sem autorização: recusado.
    dfoConcluir($this, 2, ['opcao' => 'estorno', 'autorizacao' => ''])->assertStatus(422);

    $oc = dfoConcluir($this, 2, ['opcao' => 'estorno', 'autorizacao' => 'AUT-123'])->assertOk()->json('ocorrencia');
    expect(dfoPagamentos($this))->toBe([['card', 20.0, 'ES-' . $oc['numero']]])
        ->and(DB::table('transaction_payments')->where('transaction_id', dfoSellReturnId($this))->value('card_transaction_number'))->toBe('AUT-123')
        ->and((float) dfoSituacao($this)['cartao_estornavel'])->toBe(30.0);

    $this->withHeaders(dfoJson())->post("/vendas/devolucoes/{$oc['id']}/cancelar", ['motivo' => 'teste'])->assertStatus(422);
    expect(DB::table('devolucao_ocorrencias')->where('id', $oc['id'])->value('estado'))->not->toBe('cancelada');
    expect(dfoRetrato($this))->toBe($this->depois);
});

it('UC-FDEV-15 [V0] cobrar normalmente só em venda sem nota: não mexe nas parcelas', function () {
    dfoExigeFinanceiro();
    dfoVendaAPrazo($this);
    $p1 = dfoParcela($this, 1, 1, 50.00, 30);

    $s = dfoSituacao($this);
    expect($s['sem_nota'])->toBeTrue()
        ->and(collect($s['opcoes'])->pluck('valor')->all())->toContain('cobrar')
        ->and($s['padrao'])->not->toBe('cobrar');

    $oc = dfoConcluir($this, 2, ['opcao' => 'cobrar'])->assertOk()->json('ocorrencia');
    expect(dfoPagamentos($this))->toBe([['other', 20.0, 'CN-' . $oc['numero']]])
        ->and(dfoAbertos($this, [$p1]))->toBe([$p1 => 50.0])
        ->and(dfoAReceberDaVenda($this))->toBe(50.0)
        ->and(dfoSaldo($this))->toBe('0.0000');
    expect(dfoRetrato($this))->toBe($this->depois);
});

it('UC-FDEV-15 com NF-e autorizada "cobrar normalmente" some e é recusado', function () {
    if (! Schema::hasTable('nfe_emissoes')) {
        $this->markTestSkipped('nfe_emissoes ausente.');
    }
    DB::table('nfe_emissoes')->insert([
        'business_id' => $this->bizId, 'transaction_id' => $this->venda['transaction_id'], 'modelo' => '55', 'serie' => '915',
        'numero' => 9_151_001, 'status' => 'autorizada', 'valor_total' => 50, 'emitido_em' => now(),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $s = dfoSituacao($this);
    expect($s['sem_nota'])->toBeFalse()
        ->and(collect($s['opcoes'])->pluck('valor')->all())->not->toContain('cobrar');

    dfoConcluir($this, 2, ['opcao' => 'cobrar'])->assertStatus(422);
    expect(dfoRetrato($this))->toBe($this->antes);
});

// ── Cancelar ────────────────────────────────────────────────────────────────────────────────

it('UC-FDEV-16 [V0][E0] abater agrupado: cancelar é recusado até o Financeiro desfazer o grupo; depois cancela a parcela a pagar', function () {
    dfoExigeAgrupamento();
    dfoVendaAPrazo($this);
    $p1 = dfoParcela($this, 1, 3, 20.00, 30);
    $p2 = dfoParcela($this, 2, 3, 15.00, 60);
    $p3 = dfoParcela($this, 3, 3, 15.00, 90);
    $oc = dfoConcluir($this, 2, ['opcao' => 'abater'])->assertOk()->json('ocorrencia');
    $pd = dfoParcelaAPagar($this, (int) $oc['id']);
    // Decisão 4: agrupada sozinha, +20,00 − 20,00 = 0,00: o grupo fecha as duas sem parcela nova.
    $g = dfoGrupo($this, (int) $pd->id);
    expect($g['saldo'])->toBe(0.0)->and($g['titulo_id'])->toBeNull()
        ->and(dfoAbertos($this, [$p1, (int) $pd->id]))->toBe([$p1 => 0.0, (int) $pd->id => 0.0]);

    $this->withHeaders(dfoJson())->post("/vendas/devolucoes/{$oc['id']}/cancelar", ['motivo' => 'lançada errado'])
        ->assertStatus(422)->assertJsonPath('mensagem', fn ($m) => str_contains($m, 'agrupada em ' . $g['numero']));
    expect(dfoRetrato($this))->toBe($this->depois);

    // O Financeiro desfaz: as baixas viram estornos (nada apagado) e tudo volta ao aberto de antes.
    app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)->desfazer($this->bizId, $g['agrupamento_id'], (int) $this->usuario->id, 'devolução lançada errado');
    expect(dfoAbertos($this, [$p1, (int) $pd->id]))->toBe([$p1 => 20.0, (int) $pd->id => 20.0])
        ->and(round((float) DB::table('fin_titulo_baixas')->where('business_id', $this->bizId)->where('titulo_id', $p1)->sum('valor_baixa'), 2))->toBe(0.0)
        ->and(DB::table('fin_titulo_baixas')->where('business_id', $this->bizId)->where('titulo_id', $p1)->count())->toBe(2);

    $this->withHeaders(dfoJson())->post("/vendas/devolucoes/{$oc['id']}/cancelar", ['motivo' => 'lançada errado'])->assertOk();
    expect(DB::table('fin_titulos')->where('id', $pd->id)->value('status'))->toBe('cancelado')
        ->and(dfoAbertos($this, [$p1, $p2, $p3]))->toBe([$p1 => 20.0, $p2 => 15.0, $p3 => 15.0])
        ->and(dfoAReceberDaVenda($this))->toBe(50.0);
    expect(dfoRetrato($this))->toBe($this->antes);
});

it('UC-FDEV-16 [V0] crédito sem uso: cancelar tira do saldo; crédito já usado: cancelar é recusado', function () {
    $oc = dfoConcluir($this, 2, ['opcao' => 'credito'])->assertOk()->json('ocorrencia');
    expect(dfoSaldo($this))->toBe('20.0000');

    $this->withHeaders(dfoJson())->post("/vendas/devolucoes/{$oc['id']}/cancelar", ['motivo' => 'refazer'])->assertOk();
    expect(dfoSaldo($this))->toBe('0.0000')
        ->and(dfoCredito($this, (int) $oc['id'])->cancelado_em)->not->toBeNull();
    expect(dfoRetrato($this))->toBe($this->antes);

    // De novo, agora usando 8,00 do crédito antes de cancelar.
    $oc2 = dfoConcluir($this, 2, ['opcao' => 'credito'])->assertOk()->json('ocorrencia');
    dfoUsarSaldo($this, 8.00);
    expect(dfoSaldo($this))->toBe('12.0000');

    $this->withHeaders(dfoJson())->post("/vendas/devolucoes/{$oc2['id']}/cancelar", ['motivo' => 'refazer'])
        ->assertStatus(422)->assertJsonPath('mensagem', fn ($m) => str_contains($m, 'usado'));
    expect(dfoSaldo($this))->toBe('12.0000')
        ->and(dfoCredito($this, (int) $oc2['id'])->cancelado_em)->toBeNull();
    expect(dfoRetrato($this))->toBe($this->depois);
});

// ── Reembolso pela gaveta ───────────────────────────────────────────────────────────────────

it('UC-FDEV-17 UC-DVOC-27 [V0] reembolso pela gaveta: até o que falta pagar ao cliente', function () {
    // As formas do reembolso são as habilitadas no local da venda (como no modal antigo).
    DB::table('business_locations')->where('id', $this->loc)->update([
        'default_payment_accounts' => json_encode(['cash' => ['is_enabled' => 1, 'account' => null], 'custom_pay_3' => ['is_enabled' => 1, 'account' => null]]),
    ]);
    DB::table('business')->where('id', DB::table('business_locations')->where('id', $this->loc)->value('business_id'))->update(['custom_labels' => null]);
    // Caminho antigo (sem escolha) e venda sem parcela: tudo fica a pagar ao cliente.
    $oc = dfoConcluir($this, 2, null)->assertOk()->json('ocorrencia');
    $d = dfoDetalhe($this, (int) $oc['id']);
    expect((float) $d['financeiro']['a_pagar_ao_cliente'])->toBe(20.0)
        ->and($d['financeiro']['escolha'])->toBeNull()
        ->and($d['acoes']['reembolsar'])->toBeTrue()
        ->and(collect($d['financeiro']['formas_reembolso'])->pluck('valor')->all())->toBe(['cash']); // UC-S19: a forma livre 3 sem nome não é oferecida

    $this->withHeaders(dfoJson())->post("/vendas/devolucoes/{$oc['id']}/reembolso", [
        'valor' => 25.00, 'metodo' => 'cash', 'data' => Carbon::today()->toDateString(),
    ])->assertStatus(422);
    expect(dfoPagamentos($this))->toBe([]);

    $this->withHeaders(dfoJson())->post("/vendas/devolucoes/{$oc['id']}/reembolso", [
        'valor' => 12.00, 'metodo' => 'cash', 'data' => Carbon::today()->toDateString(),
    ])->assertOk()->assertJsonPath('a_pagar_ao_cliente', fn ($v) => (float) $v === 8.0);
    $this->withHeaders(dfoJson())->post("/vendas/devolucoes/{$oc['id']}/reembolso", [
        'valor' => 8.00, 'metodo' => 'cash', 'data' => Carbon::today()->toDateString(),
    ])->assertOk();

    // 20,00 − 12,00 − 8,00 = 0,00 · a devolução está paga.
    expect(collect(dfoPagamentos($this))->map(fn ($p) => [$p[0], $p[1]])->all())->toBe([['cash', 12.0], ['cash', 8.0]])
        ->and(DB::table('transactions')->where('id', dfoSellReturnId($this))->value('payment_status'))->toBe('paid');
    $d = dfoDetalhe($this, (int) $oc['id']);
    expect((float) $d['financeiro']['a_pagar_ao_cliente'])->toBe(0.0)->and($d['acoes']['reembolsar'])->toBeFalse();
    expect(dfoRetrato($this))->toBe($this->depois);
});

it('UC-FDEV-17 sem a permissão de pagamento o reembolso é 403 e a gaveta não oferece', function () {
    $oc = dfoConcluir($this, 2, null)->assertOk()->json('ocorrencia');
    dfoComo($this, dfoUsuario($this->bizId, ['access_sell_return', 'access_all_locations']));

    expect(dfoDetalhe($this, (int) $oc['id'])['acoes']['reembolsar'])->toBeFalse();
    $this->withHeaders(dfoJson())->post("/vendas/devolucoes/{$oc['id']}/reembolso", [
        'valor' => 5.00, 'metodo' => 'cash', 'data' => Carbon::today()->toDateString(),
    ])->assertForbidden();
    expect(dfoPagamentos($this))->toBe([]);
});

it('UC-FDEV-17 o modal antigo "Pagar devolução" do contato leva para a gaveta e não grava', function () {
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->get("/payments/pay-contact-due/{$this->cliente}?type=sell_return")
        ->assertOk()->assertSee('/vendas/devolucoes', false);
});

// ── Boleto ──────────────────────────────────────────────────────────────────────────────────

it('UC-FDEV-18 UC-FDEV-21 UC-DVOC-28 UC-DVREG-26 parcela com boleto registrado não agrupa sozinha (avisa); agrupada pelo Financeiro fica marcada; o botão cancela o boleto antigo e tira a marca', function () {
    dfoExigeAgrupamento();
    if (! Schema::hasTable('cobrancas') || ! interface_exists(\Modules\PaymentGateway\Contracts\PaymentGatewayContract::class)) {
        $this->markTestSkipped('PaymentGateway ausente nesta lane.');
    }
    dfoVendaAPrazo($this);
    $p1 = dfoParcela($this, 1, 3, 20.00, 30);
    $p2 = dfoParcela($this, 2, 3, 15.00, 60);
    $p3 = dfoParcela($this, 3, 3, 15.00, 90);
    // A parcela mais próxima (P1, a que o agrupamento pegaria) tem boleto de 20,00 no banco.
    DB::table('cobrancas')->insert([
        'business_id' => $this->bizId, 'tipo' => 'boleto', 'status' => 'emitida', 'valor_centavos' => 2000,
        'vencimento' => Carbon::today()->addDays(30)->toDateString(), 'descricao' => 'Parcela 1',
        'idempotency_key' => 'dfo-' . uniqid(), 'origem_type' => 'fin_titulo', 'origem_id' => $p1,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    // A prévia da tela recebe a marca do boleto (é dela que sai o aviso).
    $parcelasDaTela = collect(dfoSituacao($this)['parcelas'])->keyBy('titulo_id');
    expect($parcelasDaTela[$p1]['boleto'])->toBeTrue()->and($parcelasDaTela[$p2]['boleto'])->toBeFalse();

    $oc = dfoConcluir($this, 2, ['opcao' => 'abater'])->assertOk()->json('ocorrencia');
    // Trava (UC-COB-08): não agrupa sozinho; nada muda nas parcelas e fica o aviso para o Financeiro.
    $pd = dfoParcelaAPagar($this, (int) $oc['id']);
    $meta = json_decode((string) DB::table('fin_titulos')->where('id', $p1)->value('metadata'), true) ?? [];
    $o = DevolucaoOcorrencia::withoutGlobalScopes()->findOrFail($oc['id']);
    expect(dfoAbertos($this, [$p1, $p2, $p3, (int) $pd->id]))->toBe([$p1 => 20.0, $p2 => 15.0, $p3 => 15.0, (int) $pd->id => 20.0])
        ->and(dfoGrupo($this, (int) $pd->id))->toBeNull()
        ->and($o->financeiro_dados)->not->toHaveKey('agrupado_em')
        ->and($o->financeiro_dados['agrupamento_pendente'])->toContain('boleto registrado no banco')
        ->and($meta)->not->toHaveKey('boleto_a_reemitir');

    // O Financeiro agrupa P1 + PD: P1 fica com aberto 0 ≠ boleto 20,00 → marcada.
    dfoAgrupar($this, [$p1, (int) $pd->id]);
    $meta = json_decode((string) DB::table('fin_titulos')->where('id', $p1)->value('metadata'), true);
    expect((float) $meta['boleto_a_reemitir']['valor_boleto'])->toBe(20.0)
        ->and((float) $meta['boleto_a_reemitir']['valor_aberto'])->toBe(0.0);
    $parcelas = collect(dfoDetalhe($this, (int) $oc['id'])['financeiro']['parcelas'])->keyBy('titulo_id');
    expect($parcelas[$p1]['boleto_a_reemitir'])->not->toBeNull()
        ->and($parcelas[$p2]['boleto_a_reemitir'])->toBeNull();

    // Gateway falso: o boleto antigo é cancelado no "banco" uma vez; não há valor a cobrar em boleto.
    $this->mock(\Modules\PaymentGateway\Contracts\PaymentGatewayContract::class, function ($m) {
        $m->shouldReceive('cancelar')->once();
        $m->shouldReceive('for')->never();
    });
    $this->withHeaders(dfoJson())->post("/vendas/devolucoes/{$oc['id']}/boleto/{$p1}")
        ->assertJsonPath('mensagem', fn ($msg) => str_contains($msg, 'Boleto antigo cancelado'));
    $meta = json_decode((string) DB::table('fin_titulos')->where('id', $p1)->value('metadata'), true);
    expect($meta)->not->toHaveKey('boleto_a_reemitir');
    // O valor da parcela não muda com o botão.
    expect(dfoAbertos($this, [$p1]))->toBe([$p1 => 0.0]);
});

it('UC-FDEV-18 [T0] reemitir com conta Inter: o boleto novo sai com o valor aberto e a chave "-r" conta só as cobranças do título nesta empresa', function () {
    dfoExigeFinanceiro();
    if (! Schema::hasTable('cobrancas') || ! Schema::hasTable('fin_contas_bancarias')
        || ! interface_exists(\Modules\PaymentGateway\Contracts\PaymentGatewayContract::class)) {
        $this->markTestSkipped('PaymentGateway ausente nesta lane.');
    }
    dfoVendaAPrazo($this);
    $p2 = dfoParcela($this, 2, 3, 15.00, 60);
    DB::table('fin_titulos')->where('id', $p2)->update(['valor_aberto' => 10.00]);

    $conta = (int) DB::table('accounts')->insertGetId([
        'business_id' => $this->bizId, 'name' => 'DFO Inter ' . uniqid(), 'account_number' => '077',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    // US-FIN-087: a conta sai de ContaBancaria::paraBoleto() (1ª ativa da empresa, qualquer banco),
    // não mais do filtro 077. Só a conta deste teste fica ativa, para o seed do 98 não concorrer.
    DB::table('fin_contas_bancarias')->where('business_id', $this->bizId)->update(['ativo_para_boleto' => false]);
    DB::table('fin_contas_bancarias')->insert([
        'business_id' => $this->bizId, 'account_id' => $conta, 'banco_codigo' => '077', 'agencia' => '0001',
        'carteira' => '112', 'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist — fixture
        'beneficiario_razao_social' => 'Teste', 'ativo_para_boleto' => true,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $cobranca = fn (int $biz, string $status) => (int) DB::table('cobrancas')->insertGetId([
        'business_id' => $biz, 'tipo' => 'boleto', 'status' => $status, 'valor_centavos' => 1500,
        'vencimento' => Carbon::today()->addDays(60)->toDateString(), 'descricao' => 'Parcela 2',
        'idempotency_key' => 'dfo-' . uniqid(), 'origem_type' => 'fin_titulo', 'origem_id' => $p2,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $cobranca($this->bizId, 'cancelada');            // 1ª emissão, já cancelada
    $antigo = $cobranca($this->bizId, 'emitida');    // 2ª emissão, a pagável
    // Outra empresa com o MESMO origem_id (ids de tabelas diferentes colidem): não pode contar.
    $cobranca($this->outroBizId, 'emitida');

    $capturado = null;
    $this->mock(\Modules\PaymentGateway\Contracts\PaymentGatewayContract::class, function ($m) use (&$capturado, $antigo) {
        $m->shouldReceive('cancelar')->once()->withArgs(fn ($c) => (int) $c->id === $antigo);
        $m->shouldReceive('for')->once()->andReturnSelf();
        $m->shouldReceive('emitirBoleto')->once()->andReturnUsing(function ($input) use (&$capturado) {
            $capturado = $input;

            return new \Modules\PaymentGateway\Dto\CobrancaEmitidaResult(
                cobrancaId: 0, gatewayExternalId: 'x', tipo: 'boleto', emitidaEm: new \DateTimeImmutable(),
                linhaDigitavel: '0000', nossoNumero: '1',
            );
        });
    });

    $r = app(\Modules\Financeiro\Services\ReemissaoBoletoDoTitulo::class)->reemitir($this->bizId, $p2);

    expect($r['ok'])->toBeTrue()
        ->and($capturado)->not->toBeNull()
        ->and($capturado->idempotencyKey)->toBe("fintitulo-{$p2}-r3")
        ->and($capturado->valorCentavos)->toBe(1000)
        ->and($capturado->businessId)->toBe($this->bizId);
    $meta = json_decode((string) DB::table('fin_titulos')->where('id', $p2)->value('metadata'), true);
    expect((int) $meta['boleto']['reemitido_de'])->toBe($antigo);
});

// ── Tier 0 ──────────────────────────────────────────────────────────────────────────────────

it('UC-FDEV-19 [T0] reembolso e boleto de outra empresa são 404; a escolha do 98 não toca o 99', function () {
    $idAlheio = (int) $this->ocorrenciaOutro->id;
    expect((int) DB::table('devolucao_ocorrencias')->where('id', $idAlheio)->value('business_id'))->toBe($this->outroBizId);
    $pagamentosOutro = DB::table('transaction_payments')->where('business_id', $this->outroBizId)->count();

    $this->withHeaders(dfoJson())->post("/vendas/devolucoes/{$idAlheio}/reembolso", [
        'valor' => 5.00, 'metodo' => 'cash', 'data' => Carbon::today()->toDateString(),
    ])->assertNotFound();
    $this->withHeaders(dfoJson())->post("/vendas/devolucoes/{$idAlheio}/boleto/1")->assertNotFound();

    // Boleto: título de outra empresa (ou de outra venda) pela ocorrência do 98 também é 404.
    $oc = dfoConcluir($this, 2, ['opcao' => 'vale'])->assertOk()->json('ocorrencia');
    if (Schema::hasTable('fin_titulos')) {
        $tituloAlheio = (int) DB::table('fin_titulos')->insertGetId([
            'business_id' => $this->outroBizId, 'numero' => 'DFOX-' . substr(uniqid(), -8), 'tipo' => 'receber',
            'status' => 'aberto', 'valor_total' => 40, 'valor_aberto' => 40, 'moeda' => 'BRL',
            'emissao' => Carbon::today()->toDateString(), 'vencimento' => Carbon::today()->addDays(30)->toDateString(),
            'competencia_mes' => Carbon::today()->format('Y-m'), 'origem' => 'venda', 'origem_id' => $this->vendaOutro['transaction_id'],
            'parcela_numero' => 1, 'parcela_total' => 1, 'created_by' => EstoqueFixture::userId($this->outroBizId),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->withHeaders(dfoJson())->post("/vendas/devolucoes/{$oc['id']}/boleto/{$tituloAlheio}")->assertNotFound();
        expect(round((float) DB::table('fin_titulos')->where('id', $tituloAlheio)->value('valor_aberto'), 2))->toBe(40.0);
    }

    // O vale do 98 foi para o cliente do 98; nada no 99.
    expect(dfoSaldo($this))->toBe('20.0000')
        ->and(DB::table('transaction_payments')->where('business_id', $this->outroBizId)->count())->toBe($pagamentosOutro)
        ->and(DB::table('cliente_creditos')->where('business_id', $this->outroBizId)->count())->toBe(0)
        ->and(DB::table('devolucao_ocorrencias')->where('id', $idAlheio)->value('estado'))->toBe(DevolucaoOcorrencia::ESTADO_RASCUNHO);
});

// ── Configuração ────────────────────────────────────────────────────────────────────────────

it('UC-DVDES-04 a validade do crédito (meses) é da empresa: 12 meses no 98 não muda o 99', function () {
    dfoComo($this, dfoUsuario($this->bizId, ['access_sell_return', 'access_all_locations', 'business_settings.access']));
    $page = dfoPagina($this, '/vendas/devolucoes/configuracao');
    expect((int) $page['props']['credito_meses'])->toBe(6);

    $regras = [['motivo' => 'desistencia', 'destino_tipo' => 'estoque', 'destino_location_id' => null]];
    $this->withHeaders(dfoJson())->put('/vendas/devolucoes/configuracao', ['regras' => $regras, 'credito_meses' => 61])->assertStatus(422);
    $this->withHeaders(dfoJson())->put('/vendas/devolucoes/configuracao', ['regras' => $regras, 'credito_meses' => 12])
        ->assertOk()->assertJsonPath('credito_meses', 12);

    $s = dfoSituacao($this);
    expect((int) $s['credito']['meses'])->toBe(12)
        ->and($s['credito']['vence_em'])->toBe(Carbon::today()->addMonthsNoOverflow(12)->toDateString());
    expect(app(\App\Domain\Devolucao\Services\CreditoDoCliente::class)->meses($this->outroBizId))->toBe(6);
});

// ── Decisão 4 (2026-12-10): o abater agrupa sozinho ─────────────────────────────────────────
//
// CONTA À MÃO · V 50,00 em P1 30,00 (vence em 30 dias) + P2 20,00 (60) · "abater" 2 un = 20,00:
//   parcelas da mais próxima até cobrir 20,00 → só P1 (30,00 ≥ 20,00)
//   G = +30,00 − 20,00 = +10,00 a receber, vencendo com P1 (30 dias) · P1 0 · PD 0 · P2 20,00
//   o cliente deve P2 20,00 + G 10,00 = 30,00 = 50,00 − 20,00

it('UC-FDEV-20 UC-DVREG-26 [V0][E0] parcela em aberto: agrupa sozinho P1 30,00 − 20,00 = 10,00 a receber, vencendo com P1', function () {
    dfoExigeAgrupamento();
    dfoVendaAPrazo($this);
    $p1 = dfoParcela($this, 1, 2, 30.00, 30);
    $p2 = dfoParcela($this, 2, 2, 20.00, 60);
    $n1 = (string) DB::table('fin_titulos')->where('id', $p1)->value('numero');

    // Sem escolher, o abatimento sai da próxima parcela em aberto (P1 — decisão 8) e agrupa com ela.

    $oc = dfoConcluir($this, 2, ['opcao' => 'abater'])->assertOk()->json('ocorrencia');

    $pd = dfoParcelaAPagar($this, (int) $oc['id']);
    $g = dfoGrupo($this, (int) $pd->id);
    $novo = DB::table('fin_titulos')->where('business_id', $this->bizId)->where('id', $g['titulo_id'])->first();
    // Caminho (a) conta à mão · (b) parcela nova · (c) saldo do grupo.
    expect(round(30.00 - 20.00, 2))->toBe(10.0)
        ->and(round((float) $novo->valor_total, 2))->toBe(10.0)
        ->and($g['saldo'])->toBe(10.0)
        ->and($novo->tipo)->toBe('receber')
        ->and((int) $novo->cliente_id)->toBe($this->cliente)
        ->and((string) $novo->vencimento)->toBe(Carbon::today()->addDays(30)->toDateString());
    expect(dfoAbertos($this, [$p1, $p2, (int) $pd->id]))->toBe([$p1 => 0.0, $p2 => 20.0, (int) $pd->id => 0.0])
        ->and(round(dfoAReceberDaVenda($this) + (float) $novo->valor_aberto, 2))->toBe(round(50.00 - 20.00, 2));
    $o = DevolucaoOcorrencia::withoutGlobalScopes()->findOrFail($oc['id']);
    expect($o->financeiro_dados['agrupado_em'])->toBe($g['numero'])
        ->and($o->financeiro_dados['agrupar_com'])->toBe([$n1])
        ->and($o->financeiro_dados)->not->toHaveKey('agrupamento_pendente');
    expect(dfoRetrato($this))->toBe($this->depois);
});

it('UC-FDEV-22 UC-DVREG-26 [V0] venda quitada: o abater continua bloqueado e nada muda', function () {
    dfoExigeAgrupamento();
    $p1 = dfoParcela($this, 1, 1, 50.00, 30);
    DB::table('fin_titulos')->where('id', $p1)->update(['valor_aberto' => 0, 'status' => 'quitado']);
    $grupos = DB::table('fin_titulo_agrupamentos')->where('business_id', $this->bizId)->count();

    $abater = collect(dfoSituacao($this)['opcoes'])->keyBy('valor')['abater'];
    expect($abater['bloqueio'])->toBe('Não há parcela em aberto.');

    dfoConcluir($this, 2, ['opcao' => 'abater'])->assertStatus(422);
    expect(dfoRetrato($this))->toBe($this->antes)
        ->and(dfoAbertos($this, [$p1]))->toBe([$p1 => 0.0])
        ->and(DB::table('fin_titulo_agrupamentos')->where('business_id', $this->bizId)->count())->toBe($grupos)
        ->and(dfoPagamentos($this))->toBe([]);
});

it('UC-FDEV-23 UC-DVREG-26 [V0] escolha gravada antes (sem agrupar_sozinho) segue à mão; a nova agrupa e não toca a antiga', function () {
    dfoExigeAgrupamento();
    dfoVendaAPrazo($this);
    $p1 = dfoParcela($this, 1, 2, 30.00, 30);
    $p2 = dfoParcela($this, 2, 2, 20.00, 60);
    $svc = app(OcorrenciaDevolucaoVenda::class);
    // Chamada direta ao serviço (fora de uma requisição): o número da devolução lê a sessão da requisição.
    request()->setLaravelSession(app('session')->driver());

    // Ocorrência registrada antes da decisão 4 (escolha "abater" sem o campo), recebida agora.
    $antiga = $svc->criarRascunho($this->bizId, $this->venda['transaction_id'],
        [['sell_line_id' => $this->venda['sell_line_id'], 'quantidade' => 2, 'motivo' => 'desistencia']],
        ['created_by' => (int) $this->usuario->id]);
    $svc->confirmar($this->bizId, (int) $antiga->id);
    DB::table('devolucao_ocorrencias')->where('business_id', $this->bizId)->where('id', $antiga->id)
        ->update(['financeiro_opcao' => 'abater', 'financeiro_dados' => json_encode(['valor' => 20.0])]);
    $svc->receber($this->bizId, (int) $antiga->id);

    $pdAntiga = dfoParcelaAPagar($this, (int) $antiga->id);
    expect(round((float) $pdAntiga->valor_total, 2))->toBe(20.0)
        ->and(dfoGrupo($this, (int) $pdAntiga->id))->toBeNull()
        ->and(dfoAbertos($this, [$p1, $p2, (int) $pdAntiga->id]))->toBe([$p1 => 30.0, $p2 => 20.0, (int) $pdAntiga->id => 20.0])
        ->and(DevolucaoOcorrencia::withoutGlobalScopes()->findOrFail($antiga->id)->financeiro_dados)->not->toHaveKey('agrupar_sozinho');

    // Uma nova (1 un = 10,00) agrupa sozinha P1 + PD nova: +30,00 − 10,00 = +20,00. A antiga não muda.
    $nova = dfoConcluir($this, 1, ['opcao' => 'abater'])->assertOk()->json('ocorrencia');
    $pdNova = dfoParcelaAPagar($this, (int) $nova['id']);
    $g = dfoGrupo($this, (int) $pdNova->id);
    expect(round((float) $pdNova->valor_total, 2))->toBe(10.0)
        ->and($g['saldo'])->toBe(round(30.00 - 10.00, 2))
        ->and(dfoGrupo($this, (int) $pdAntiga->id))->toBeNull()
        ->and(dfoAbertos($this, [$p1, $p2, (int) $pdAntiga->id]))->toBe([$p1 => 0.0, $p2 => 20.0, (int) $pdAntiga->id => 20.0]);
    expect(dfoRetrato($this))->toBe(['estoque' => 8.0, 'devolvido' => 3.0, 'sell_return_total' => 30.0]);
});

it('UC-FDEV-24 UC-DVREG-26 [T0] o agrupamento sozinho do 98 só junta parcelas do 98; nada do 99 muda', function () {
    dfoExigeAgrupamento();
    dfoVendaAPrazo($this);
    $p1 = dfoParcela($this, 1, 1, 50.00, 30);
    // Parcela do 99 vencendo ANTES (5 dias): se a busca vazasse de empresa, seria a escolhida.
    $t99 = (int) DB::table('fin_titulos')->insertGetId([
        'business_id' => $this->outroBizId, 'numero' => 'DFO99-' . substr(uniqid(), -8), 'tipo' => 'receber', 'status' => 'aberto',
        'cliente_id' => $this->cliente, 'valor_total' => 40.00, 'valor_aberto' => 40.00, 'moeda' => 'BRL',
        'emissao' => Carbon::today()->toDateString(), 'vencimento' => Carbon::today()->addDays(5)->toDateString(),
        'competencia_mes' => Carbon::today()->format('Y-m'), 'origem' => 'venda', 'origem_id' => $this->venda['transaction_id'],
        'parcela_numero' => 1, 'parcela_total' => 1, 'created_by' => $this->usuario->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $grupos99 = DB::table('fin_titulo_agrupamentos')->where('business_id', $this->outroBizId)->count();
    expect(collect(dfoSituacao($this)['parcelas'])->pluck('titulo_id')->all())->toBe([$p1]);

    $oc = dfoConcluir($this, 2, ['opcao' => 'abater'])->assertOk()->json('ocorrencia');

    $pd = dfoParcelaAPagar($this, (int) $oc['id']);
    $g = dfoGrupo($this, (int) $pd->id);
    $itens = DB::table('fin_titulo_agrupamento_itens')->where('agrupamento_id', $g['agrupamento_id'])->get();
    expect($g['saldo'])->toBe(round(50.00 - 20.00, 2))
        ->and($itens->pluck('titulo_id')->map(fn ($id) => (int) $id)->sort()->values()->all())->toBe(collect([$p1, (int) $pd->id])->sort()->values()->all())
        ->and($itens->pluck('business_id')->unique()->map(fn ($b) => (int) $b)->all())->toBe([$this->bizId])
        ->and(round((float) DB::table('fin_titulos')->where('id', $t99)->value('valor_aberto'), 2))->toBe(40.0)
        ->and(DB::table('fin_titulo_baixas')->where('titulo_id', $t99)->count())->toBe(0)
        ->and(DB::table('fin_titulo_agrupamentos')->where('business_id', $this->outroBizId)->count())->toBe($grupos99)
        ->and(app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)->dosTitulos($this->outroBizId, [$p1, (int) $pd->id]))->toBe([]);
    // A ocorrência do 99 continua rascunho, sem escolha.
    expect(DB::table('devolucao_ocorrencias')->where('id', $this->ocorrenciaOutro->id)->value('financeiro_opcao'))->toBeNull();
});

/** @return array{0: float, 1: string} o vendido do mês e os avisos do quadro "Resultado pelo vendido e pelo recebido" */
function dfoResultado(object $t): array
{
    $q = app(\Modules\Financeiro\Services\Rotinas\ResultadoRecebido::class)->doMes($t->bizId, now()->format('Y-m'));

    return [(float) strtr(collect($q['resumo'])->pluck(1, 0)['Resultado pelo vendido'], ['R$ ' => '', '.' => '', ',' => '.']), implode(' ', $q['avisos'])];
}

it('US-FIN-115 · UC-FROT-21 · o quadro do Resultado diz o devolvido que não sai do vendido, em cada escolha', function (?array $escolha, float $sai) {
    dfoExigeAgrupamento();
    if (in_array($escolha['opcao'] ?? null, ['abater', 'parcela', 'cobrar'], true)) {
        dfoVendaAPrazo($this);
        dfoParcela($this, 1, 1, 50.00, 30);
    }
    [$antes, $avisos] = dfoResultado($this);
    expect($avisos)->not->toContain('devolvidos');

    $oc = dfoConcluir($this, 2, $escolha)->assertOk()->json('ocorrencia');
    if ($escolha === null) {
        // Sem escolha há uma conta a pagar, que desconta. O reembolso a cancela pela parte paga.
        DB::table('business_locations')->where('id', $this->loc)->update(['default_payment_accounts' => json_encode(['cash' => ['is_enabled' => 1, 'account' => null]])]);
        $reembolsar = fn (float $v) => $this->withHeaders(dfoJson())->post("/vendas/devolucoes/{$oc['id']}/reembolso", ['valor' => $v, 'metodo' => 'cash', 'data' => Carbon::today()->toDateString()])->assertOk();
        [$vendido, $avisos] = dfoResultado($this);
        expect(round($vendido - $antes, 2))->toBe(-20.0)->and($avisos)->not->toContain('devolvidos');
        $reembolsar(12.00);
        [$vendido, $avisos] = dfoResultado($this);
        expect(round($vendido - $antes, 2))->toBe(-8.0)->and($avisos)->toContain('O vendido não desconta R$ 12,00 devolvidos de vendas do mês.');
        $reembolsar(8.00);
    }
    [$vendido, $avisos] = dfoResultado($this);
    expect(round($vendido - $antes, 2))->toBe($sai);
    $sai === 0.0 ? expect($avisos)->toContain('O vendido não desconta R$ 20,00 devolvidos de vendas do mês.') : expect($avisos)->not->toContain('devolvidos');
})->with([
    'reembolso' => [null, 0.0],
    'crédito' => [['opcao' => 'credito'], 0.0],
    'vale' => [['opcao' => 'vale'], 0.0],
    'cobrar' => [['opcao' => 'cobrar'], 0.0],
    'abater' => [['opcao' => 'abater'], -20.0],
    'parcela' => [fn () => ['opcao' => 'parcela', 'forma' => 'pix', 'vencimento' => Carbon::today()->addDays(7)->toDateString()], -20.0],
]);
