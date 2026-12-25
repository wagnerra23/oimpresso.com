<?php

// @covers-us US-SELL-063

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * Contrato da tela Caixa do dia (`GET /vendas/caixa` → `SellController@inertiaCaixa`).
 *
 * UCs: resources/js/Pages/Sells/Caixa/Index.casos.md (UC-SCAIXA-01..09).
 * Os UC foram derivados do CÓDIGO atual — decisão [W] 2026-09-23: "o caixa segue o código
 * atual". O charter foi reconciliado no mesmo trabalho.
 *
 * Tenants: 98 (canônico de teste, ADR 0358) × 99 (adversário, `seededSupportClientTenant()`,
 * criado se faltar — o [T0] NUNCA vira skip por ausência do 99). Nunca biz=4.
 *
 * REGRA MESTRE valor: este teste NÃO muda cálculo nenhum. Todo valor esperado é derivado à
 * mão da fixture abaixo, num dia isolado (2031-03-17) para não somar dado de outros testes:
 *
 *   tenant 98 · dia D
 *     V1 balcão  final 100.00 · pagamentos: dinheiro 60.00 + cartão 40.00
 *                              + troco dinheiro 5.00 com is_return=1 (NÃO conta)
 *     V2 oficina final  50.00 · os_ref OS-7001 · pagamento: dinheiro 50.00
 *     V3 balcão  draft 999.00 (NÃO conta: status != final)
 *   tenant 98 · dia D-1
 *     V4 balcão  final  30.00 · dinheiro 30.00 (só aparece com ?date=D-1)
 *   tenant 99 · dia D
 *     VX oficina final 70000.00 · os_ref OS-9999 · dinheiro 70000.00 (NUNCA aparece no 98)
 *
 *   ⇒ em D, tenant 98: totalDia 150.00 · countDia 2
 *                      dinheiro: 2 vendas · 110.00  |  cartão: 1 venda · 40.00
 *                      balcão: 1 · 100.00  |  oficina: 1 · 50.00 · refs [V2/OS-7001]
 *
 * Não roda local (proibicoes.md: Pest só no CT 100 / CI). Lane: sells-pest.yml (MySQL).
 */
uses(DatabaseTransactions::class);

const SCAIXA_DIA = '2031-03-17';
const SCAIXA_DIA_ANTERIOR = '2031-03-16';

/** Versão Inertia igual à do servidor — evita o 409 antes de o controller rodar. */
function scaixaInertiaVersion(): string
{
    $manifest = public_path('build-inertia/manifest.json');

    return file_exists($manifest) ? md5_file($manifest) : '1';
}

/** GET pelo caminho que o browser usa (Inertia manda X-Inertia E X-Requested-With). */
function scaixaGet(object $test, array $query = [])
{
    $url = '/vendas/caixa' . ($query === [] ? '' : '?' . http_build_query($query));

    // withHeaders() acumula dentro do teste: sem limpar, o header de partial reload de um
    // pedido anterior transforma este 1º load num pedido parcial (sem caixaAberto etc.).
    $test->flushHeaders();

    return $test->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => scaixaInertiaVersion(),
        'X-Requested-With' => 'XMLHttpRequest',
    ])->get($url);
}

/** As agregações do dia são deferidas no grupo 'dia' (UC-SCAIXA-15). */
const SCAIXA_PROPS_DIA = ['porFormaPagamento', 'porOrigem', 'totalDia', 'countDia', 'aReceberDia'];

/** Página do 1º load, com pré-condição anti-vácuo: a tela certa renderizou. */
function scaixaPagina(object $test, array $query = []): array
{
    $response = scaixaGet($test, $query);
    $response->assertStatus(200);
    $page = json_decode($response->getContent(), true);

    expect($page['component'] ?? null)->toBe('Sells/Caixa/Index');

    return $page;
}

/**
 * Props como o browser termina com elas: 1º load + o pedido das deferidas do dia,
 * que é o que o <Deferred> faz. Anti-vácuo: as chaves vêm na 2ª resposta.
 */
function scaixaProps(object $test, array $query = []): array
{
    $props = scaixaPagina($test, $query)['props'];

    $url = '/vendas/caixa' . ($query === [] ? '' : '?' . http_build_query($query));
    $test->flushHeaders();
    $r = $test->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => scaixaInertiaVersion(),
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'Sells/Caixa/Index',
        'X-Inertia-Partial-Data' => implode(',', SCAIXA_PROPS_DIA),
    ])->get($url);
    $r->assertStatus(200);
    $dia = json_decode($r->getContent(), true)['props'];
    foreach (SCAIXA_PROPS_DIA as $k) {
        expect(array_key_exists($k, $dia))->toBeTrue();
    }

    return array_merge($props, array_intersect_key($dia, array_flip(SCAIXA_PROPS_DIA)));
}

function scaixaVenda(int $bizId, int $userId, string $dia, float $total, string $status = 'final', string $source = 'balcao', ?string $osRef = null): int
{
    return DB::table('transactions')->insertGetId([
        'business_id' => $bizId,
        'created_by' => $userId,
        'type' => 'sell',
        'status' => $status,
        'payment_status' => 'paid',
        'invoice_no' => 'SCX-' . uniqid(),
        'transaction_date' => $dia . ' 10:00:00',
        'total_before_tax' => $total,
        'final_total' => $total,
        'source' => $source,
        'os_ref' => $osRef,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function scaixaPagamento(int $vendaId, int $bizId, int $userId, float $valor, string $metodo, int $isReturn = 0): void
{
    DB::table('transaction_payments')->insert([
        'transaction_id' => $vendaId,
        'business_id' => $bizId,
        'amount' => $valor,
        'method' => $metodo,
        'is_return' => $isReturn,
        'paid_on' => now(),
        'created_by' => $userId,
        'payment_ref_no' => 'SCX-' . uniqid(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/** Linha de uma coleção pelo campo-chave (forma de pagamento ou origem). */
function scaixaLinha(array $linhas, string $campo, string $valor): ?array
{
    foreach ($linhas as $l) {
        if (($l[$campo] ?? null) === $valor) {
            return $l;
        }
    }

    return null;
}

function scaixaUsuario(int $bizId, array $permissoes): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => 'SCX Caixa',
        'username' => 'scx_' . uniqid(),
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

function scaixaLogin(object $test, User $user): void
{
    $test->actingAs($user);
    session(['user.business_id' => (int) $user->business_id, 'user.id' => $user->id]);
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: requer schema MySQL UltimatePOS (ADR 0101).');
    }
    foreach (['transactions', 'transaction_payments', 'cash_registers', 'business', 'users'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema UltimatePOS ausente ({$t}) — roda na lane MySQL / CT 100.");
        }
    }
    if (! Schema::hasColumn('transactions', 'os_ref')) {
        $this->markTestSkipped('Migration 2026_05_25 (source/os_ref) não rodou.');
    }

    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBizId = (int) $this->seededSupportClientTenant()->id; // cria o 99 se faltar

    // PRÉ-CONDIÇÃO: os dois papéis são empresas DISTINTAS (senão o [T0] é tautológico).
    expect($this->outroBizId)->not->toBe($this->bizId);

    // Acesso a todas as lojas: a tela segue a loja do usuário desde UC-VLOJ-32 (o recorte está em CaixaPorLojaTest).
    $this->user = scaixaUsuario($this->bizId, ['direct_sell.view', 'access_all_locations']);
    $uid = $this->user->id;

    $this->v1 = scaixaVenda($this->bizId, $uid, SCAIXA_DIA, 100.00);
    scaixaPagamento($this->v1, $this->bizId, $uid, 60.00, 'cash');
    scaixaPagamento($this->v1, $this->bizId, $uid, 40.00, 'card');
    scaixaPagamento($this->v1, $this->bizId, $uid, 5.00, 'cash', 1);

    $this->v2 = scaixaVenda($this->bizId, $uid, SCAIXA_DIA, 50.00, 'final', 'oficina', 'OS-7001');
    scaixaPagamento($this->v2, $this->bizId, $uid, 50.00, 'cash');

    scaixaVenda($this->bizId, $uid, SCAIXA_DIA, 999.00, 'draft');

    $v4 = scaixaVenda($this->bizId, $uid, SCAIXA_DIA_ANTERIOR, 30.00);
    scaixaPagamento($v4, $this->bizId, $uid, 30.00, 'cash');

    $this->vx = scaixaVenda($this->outroBizId, $uid, SCAIXA_DIA, 70000.00, 'final', 'oficina', 'OS-9999');
    scaixaPagamento($this->vx, $this->outroBizId, $uid, 70000.00, 'cash');

    scaixaLogin($this, $this->user);
});

it('UC-SCAIXA-01 [V0] faturado do dia soma só vendas finais do dia', function () {
    $p = scaixaProps($this, ['date' => SCAIXA_DIA]);

    expect(round((float) $p['totalDia'], 2))->toBe(150.0);
    expect((int) $p['countDia'])->toBe(2);
    expect($p['dateSelected'])->toBe(SCAIXA_DIA);
});

it('UC-SCAIXA-02 [T0] venda de outro business não entra em nenhum agregado', function () {
    // PRÉ-CONDIÇÃO ANTI-VÁCUO: a venda alheia existe no mesmo dia.
    expect(DB::table('transactions')->where('id', $this->vx)->where('business_id', $this->outroBizId)->exists())->toBeTrue();

    $p = scaixaProps($this, ['date' => SCAIXA_DIA]);

    expect(round((float) $p['totalDia'], 2))->toBe(150.0);
    expect((int) $p['countDia'])->toBe(2);

    $dinheiro = scaixaLinha($p['porFormaPagamento'], 'key', 'cash');
    expect($dinheiro)->not->toBeNull();
    expect(round((float) $dinheiro['total'], 2))->toBe(110.0);

    $oficina = scaixaLinha($p['porOrigem'], 'source', 'oficina');
    expect($oficina)->not->toBeNull();
    expect((int) $oficina['count'])->toBe(1);
    expect(round((float) $oficina['total'], 2))->toBe(50.0);

    $refIds = array_map(fn ($r) => (int) $r['id'], $oficina['refs']);
    expect(in_array($this->vx, $refIds, true))->toBeFalse();
});

it('UC-SCAIXA-15 as agregações do dia não vêm no 1º load: chegam deferidas no grupo dia', function () {
    $page = scaixaPagina($this, ['date' => SCAIXA_DIA]);

    foreach (SCAIXA_PROPS_DIA as $k) {
        expect(array_key_exists($k, $page['props']))->toBeFalse();
    }
    $grupo = $page['deferredProps']['dia'] ?? [];
    sort($grupo);
    $esperado = SCAIXA_PROPS_DIA;
    sort($esperado);
    expect($grupo)->toBe($esperado);

    // E chegam com o mesmo número de UC-SCAIXA-01 (anti-vácuo do pedido deferido).
    $p = scaixaProps($this, ['date' => SCAIXA_DIA]);
    expect(round((float) $p['totalDia'], 2))->toBe(150.0);
    expect((int) $p['countDia'])->toBe(2);
});

it('UC-SCAIXA-03 sem permissão de venda a tela devolve 403', function () {
    $semPermissao = scaixaUsuario($this->bizId, []);
    scaixaLogin($this, $semPermissao);

    scaixaGet($this, ['date' => SCAIXA_DIA])->assertStatus(403);
});

it('UC-SCAIXA-04 a data escolhida muda o dia; sem data o dia é hoje', function () {
    $anterior = scaixaProps($this, ['date' => SCAIXA_DIA_ANTERIOR]);
    expect(round((float) $anterior['totalDia'], 2))->toBe(30.0);
    expect((int) $anterior['countDia'])->toBe(1);
    expect($anterior['dateSelected'])->toBe(SCAIXA_DIA_ANTERIOR);

    $semData = scaixaProps($this);
    expect($semData['dateSelected'])->toBe(now()->format('Y-m-d'));
});

it('UC-SCAIXA-05 [V0] por forma de pagamento conta vendas e soma valor sem o troco', function () {
    $p = scaixaProps($this, ['date' => SCAIXA_DIA]);

    $dinheiro = scaixaLinha($p['porFormaPagamento'], 'key', 'cash');
    $cartao = scaixaLinha($p['porFormaPagamento'], 'key', 'card');
    expect($dinheiro)->not->toBeNull();
    expect($cartao)->not->toBeNull();

    // dinheiro = 60 (V1) + 50 (V2); o troco de 5.00 (is_return=1) fica fora.
    expect((int) $dinheiro['count'])->toBe(2);
    expect(round((float) $dinheiro['total'], 2))->toBe(110.0);
    expect($dinheiro['label'])->toBe('Dinheiro');

    expect((int) $cartao['count'])->toBe(1);
    expect(round((float) $cartao['total'], 2))->toBe(40.0);
    expect($cartao['label'])->toBe('Cartão');
});

it('UC-SCAIXA-21 [V0] [T0] a venda a prazo aparece como a receber e as formas fecham com o faturado', function () {
    // Fiado de 120,00 com 20,00 de entrada: faltam 100,00. A venda fiada da vizinha (99) não entra.
    $fiado = scaixaVenda($this->bizId, $this->user->id, SCAIXA_DIA, 120.00);
    scaixaPagamento($fiado, $this->bizId, $this->user->id, 20.00, 'custom_pay_1');
    scaixaVenda($this->outroBizId, $this->user->id, SCAIXA_DIA, 900.00);
    DB::table('business')->where('id', $this->bizId)->update(['custom_labels' => json_encode(['payments' => ['custom_pay_1' => 'Pix da loja']])]);

    $p = scaixaProps($this, ['date' => SCAIXA_DIA]);
    expect(round((float) $p['aReceberDia'], 2))->toBe(100.0)
        ->and(round(array_sum(array_column($p['porFormaPagamento'], 'total')) + $p['aReceberDia'], 2))->toBe(round((float) $p['totalDia'], 2))
        ->and(scaixaLinha($p['porFormaPagamento'], 'key', 'custom_pay_1')['label'])->toBe('Pix da loja');
});

it('UC-SCAIXA-22 [T0] o turno abre na própria tela, com as lojas da pessoa', function () {
    expect(scaixaPagina($this)['props']['permissions']['open'])->toBeFalse();

    $vendedora = scaixaUsuario($this->bizId, ['direct_sell.view', 'sell.create', 'access_all_locations']);
    scaixaLogin($this, $vendedora);
    $props = scaixaPagina($this)['props'];
    $daEmpresa = DB::table('business_locations')->where('business_id', $this->bizId)->pluck('id')->map(fn ($i) => (int) $i)->all();
    expect($props['permissions']['open'])->toBeTrue()
        ->and(array_diff(array_column($props['locais'], 'id'), $daEmpresa))->toBe([]);

    // Quem vê o Caixa do dia abre nele; o reparo e quem não o vê seguem na tela antiga.
    $this->flushHeaders();
    $this->get('/cash-register/create')->assertRedirect('/vendas/caixa');
    $this->get('/cash-register/create?sub_type=repair')->assertOk()->assertViewIs('cash_register.create');
});

it('UC-SCAIXA-06 por origem separa balcão e oficina e entrega o id que abre a venda da OS', function () {
    $p = scaixaProps($this, ['date' => SCAIXA_DIA]);

    expect(count($p['porOrigem']))->toBe(2);

    $balcao = scaixaLinha($p['porOrigem'], 'source', 'balcao');
    $oficina = scaixaLinha($p['porOrigem'], 'source', 'oficina');
    expect($balcao)->not->toBeNull();
    expect($oficina)->not->toBeNull();

    expect((int) $balcao['count'])->toBe(1);
    expect(round((float) $balcao['total'], 2))->toBe(100.0);
    expect($oficina['label'])->toBe('Oficina');

    // O id da ref é o que o link ↗ #OS usa em /sells?open=<id>.
    expect(count($oficina['refs']))->toBe(1);
    expect((int) $oficina['refs'][0]['id'])->toBe($this->v2);
    expect($oficina['refs'][0]['os_ref'])->toBe('OS-7001');
});

it('UC-SCAIXA-07 [T0] caixa aberto é o do próprio usuário no próprio business', function () {
    $fechado = scaixaProps($this, ['date' => SCAIXA_DIA]);
    expect($fechado['caixaAberto'])->toBeFalse();
    expect($fechado['cashRegisterId'])->toBeNull();

    // Caixa aberto do mesmo user_id mas em OUTRO business: não pode acender.
    DB::table('cash_registers')->insert([
        'business_id' => $this->outroBizId, 'user_id' => $this->user->id, 'status' => 'open',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $aindaFechado = scaixaProps($this, ['date' => SCAIXA_DIA]);
    expect($aindaFechado['caixaAberto'])->toBeFalse();

    $regId = DB::table('cash_registers')->insertGetId([
        'business_id' => $this->bizId, 'user_id' => $this->user->id, 'status' => 'open',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $aberto = scaixaProps($this, ['date' => SCAIXA_DIA]);
    expect($aberto['caixaAberto'])->toBeTrue();
    expect((int) $aberto['cashRegisterId'])->toBe($regId);
});

it('UC-SCAIXA-08 o botão Fechar/Abrir caixa só existe com close_cash_register', function () {
    $sem = scaixaProps($this, ['date' => SCAIXA_DIA]);
    expect($sem['permissions']['close'])->toBeFalse();

    $fechador = scaixaUsuario($this->bizId, ['direct_sell.view', 'close_cash_register']);
    scaixaLogin($this, $fechador);

    $com = scaixaProps($this, ['date' => SCAIXA_DIA]);
    expect($com['permissions']['close'])->toBeTrue();
});

it('UC-SCAIXA-09 Imprimir Z aponta para uma rota registrada do caixa legado', function () {
    $rota = app('router')->getRoutes()->match(
        \Illuminate\Http\Request::create('/cash-register/register-details', 'GET')
    );

    expect($rota->getActionName())->toBe('App\Http\Controllers\CashRegisterController@getRegisterDetails');
});

// ─────────────────────────────────────────────────────────────────────────────
// Thread 07 venda-menu — movimentos do turno (UC-SCAIXA-10..12, prop deferida `turno`).
//
// REGRA MESTRE valor — DUPLA PROVA: (a) o payload é comparado com
// CashRegisterUtil::getRegisterDetails($id), o MESMO método do Blade
// cash_register/payment_details; (b) e com a conta à mão abaixo.
//
//   turno aberto do usuário no 98 (cash_register_transactions gravadas como o
//   CashRegisterUtil grava — troco de venda é credit NEGATIVO, addSellPayments):
//     initial cash +100.00 · sell cash +60.00 (V1) · sell cash −5.00 (troco V1)
//     sell card +40.00 (V1) · sell cash +50.00 (V2) · expense cash 20.00 (debit)
//     refund cash 10.00 (debit, V1)
//   ⇒ troco inicial 100.00 · dinheiro: vendas 105.00 (60 − 5 + 50) · despesas 20.00 · devoluções 10.00
//     cartão: vendas 40.00 · total vendas 135.00 (60 − 5 + 40 + 50 − 10) · despesas 20.00
//     devoluções 10.00 · 7 movimentos · 2 formas (as zeradas não vêm)
//   turno do mesmo usuário no 99: initial cash 70000.00 (NUNCA aparece no 98)
// ─────────────────────────────────────────────────────────────────────────────

function scaixaTurno(int $bizId, int $userId, array $movs): int
{
    $regId = DB::table('cash_registers')->insertGetId([
        'business_id' => $bizId, 'user_id' => $userId, 'status' => 'open',
        'created_at' => now()->subHour(), 'updated_at' => now()->subHour(),
    ]);
    foreach ($movs as [$tipo, $forma, $sentido, $valor, $vendaId]) {
        DB::table('cash_register_transactions')->insert([
            'cash_register_id' => $regId, 'transaction_type' => $tipo, 'pay_method' => $forma,
            'type' => $sentido, 'amount' => $valor, 'transaction_id' => $vendaId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    return $regId;
}

function scaixaTurnoFixture(object $t): int
{
    return scaixaTurno($t->bizId, $t->user->id, [
        ['initial', 'cash', 'credit', 100.00, null],
        ['sell', 'cash', 'credit', 60.00, $t->v1],
        ['sell', 'cash', 'credit', -5.00, $t->v1],
        ['sell', 'card', 'credit', 40.00, $t->v1],
        ['sell', 'cash', 'credit', 50.00, $t->v2],
        ['expense', 'cash', 'debit', 20.00, null],
        ['refund', 'cash', 'debit', 10.00, $t->v1],
    ]);
}

/** A prop `turno` é deferida: só vem num partial reload por header. */
function scaixaTurnoProp(object $test): ?array
{
    $test->flushHeaders();
    $r = $test->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => scaixaInertiaVersion(),
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'Sells/Caixa/Index',
        'X-Inertia-Partial-Data' => 'turno',
    ])->get('/vendas/caixa?date=' . SCAIXA_DIA);
    $r->assertStatus(200);
    $page = json_decode($r->getContent(), true);
    // anti-vácuo: a chave veio (null é resposta; ausência seria o defer não resolvido).
    expect(array_key_exists('turno', $page['props']))->toBeTrue();

    return scaixaValoresComoDecimal($page['props']['turno']);
}

/**
 * O JSON não distingue 100 de 100.0: o valor redondo chega como inteiro e o
 * `toBe(100.0)` estrito reprovaria um valor CERTO. Converte para float todo
 * número que não é identificador, para a comparação medir o valor, não o tipo.
 */
function scaixaValoresComoDecimal(mixed $v, string $chave = ''): mixed
{
    if (is_array($v)) {
        $out = [];
        foreach ($v as $k => $item) {
            $out[$k] = scaixaValoresComoDecimal($item, (string) $k);
        }

        return $out;
    }
    if (is_int($v) && ! preg_match('/(^id$|Id$)/', $chave)) {
        return (float) $v;
    }

    return $v;
}

it('UC-SCAIXA-10 [V0] movimentos e totais do turno batem com o caminho do Blade e com a conta à mão', function () {
    $regId = scaixaTurnoFixture($this);
    $turno = scaixaTurnoProp($this);

    expect($turno)->not->toBeNull();
    expect((int) $turno['id'])->toBe($regId);

    // (a) caminho do Blade: CashRegisterUtil::getRegisterDetails
    $blade = app(\App\Utils\CashRegisterUtil::class)->getRegisterDetails($regId);
    expect($turno['trocoInicial'])->toBe(round((float) $blade->cash_in_hand, 2));
    expect($turno['totalVendas'])->toBe(round((float) $blade->total_sale, 2));
    expect($turno['totalDespesas'])->toBe(round((float) $blade->total_expense, 2));
    expect($turno['totalDevolucoes'])->toBe(round((float) $blade->total_refund, 2));

    // (b) conta à mão (cabeçalho do bloco)
    expect($turno['trocoInicial'])->toBe(100.0);
    expect($turno['totalVendas'])->toBe(135.0);
    expect($turno['totalDespesas'])->toBe(20.0);
    expect($turno['totalDevolucoes'])->toBe(10.0);

    expect(count($turno['porForma']))->toBe(2);
    $dinheiro = scaixaLinha($turno['porForma'], 'key', 'cash');
    $cartao = scaixaLinha($turno['porForma'], 'key', 'card');
    expect($dinheiro['vendas'])->toBe(round((float) $blade->total_cash, 2));
    expect($dinheiro['vendas'])->toBe(105.0);
    expect($dinheiro['despesas'])->toBe(20.0);
    expect($dinheiro['devolucoes'])->toBe(10.0);
    expect($dinheiro['label'])->toBe('Dinheiro');
    expect($cartao['vendas'])->toBe(round((float) $blade->total_card, 2));
    expect($cartao['vendas'])->toBe(40.0);

    expect(count($turno['movimentos']))->toBe(7);
    expect($turno['movimentos'][0]['tipo'])->toBe('refund');
    expect($turno['movimentos'][0]['sentido'])->toBe('debit');
    expect((int) $turno['movimentos'][0]['vendaId'])->toBe($this->v1);
});

it('UC-SCAIXA-11 [T0] turno de outro business nunca aparece, nem os movimentos dele', function () {
    $alheio = scaixaTurno($this->outroBizId, $this->user->id, [['initial', 'cash', 'credit', 70000.00, null]]);

    // Só o turno do 99 aberto (mesmo user_id): no 98 não há turno.
    expect(scaixaTurnoProp($this))->toBeNull();

    $regId = scaixaTurnoFixture($this);
    $turno = scaixaTurnoProp($this);
    expect((int) $turno['id'])->toBe($regId);
    expect((int) $turno['id'])->not->toBe($alheio);
    expect($turno['trocoInicial'])->toBe(100.0);
    expect(count($turno['movimentos']))->toBe(7);
    foreach ($turno['movimentos'] as $m) {
        expect($m['valor'])->not->toBe(70000.0);
    }
});

it('UC-SCAIXA-12 sem caixa aberto o turno vem vazio', function () {
    expect(scaixaTurnoProp($this))->toBeNull();
});

// ─────────────────────────────────────────────────────────────────────────────
// Thread 07 venda-menu, PR 2 — conferência física (UC-SCAIXA-13..14).
//
// REGRA MESTRE valor — DUPLA PROVA do esperado em dinheiro:
//   (a) expressão do close_register_modal.blade.php sobre getRegisterDetails:
//       cash_in_hand + total_cash − total_cash_refund − total_cash_expense
//   (b) conta à mão na fixture do turno: 100 + 105 − 10 − 20 = 175.00
// Contado 170,00 ⇒ diferença −5,00 (front, só exibida: 17000 − 17500 = −500 centavos).
// Gravação pelo POST /cash-register/close-register que já existe (num_uf("170,00") = 170).
// ─────────────────────────────────────────────────────────────────────────────

it('UC-SCAIXA-13 [V0] esperado em dinheiro é a expressão do modal de fechamento do Blade', function () {
    $regId = scaixaTurnoFixture($this);
    $turno = scaixaTurnoProp($this);

    $d = app(\App\Utils\CashRegisterUtil::class)->getRegisterDetails($regId);
    $blade = round((float) $d->cash_in_hand + (float) $d->total_cash
        - (float) $d->total_cash_refund - (float) $d->total_cash_expense, 2);

    expect($turno['esperadoDinheiro'])->toBe($blade);
    expect($turno['esperadoDinheiro'])->toBe(175.0);
    expect((int) $turno['cartoes'])->toBe(1);
    expect((int) $turno['cheques'])->toBe(0);
    expect((int) $turno['userId'])->toBe($this->user->id);
});

it('UC-SCAIXA-14 [V0] [T0] fechar com a contagem grava pelo caminho legado e só o turno do próprio business', function () {
    $fechador = scaixaUsuario($this->bizId, ['direct_sell.view', 'close_cash_register']);
    scaixaLogin($this, $fechador);
    $this->user = $fechador;
    $regId = scaixaTurnoFixture($this);
    $alheio = scaixaTurno($this->outroBizId, $fechador->id, [['initial', 'cash', 'credit', 70000.00, null]]);

    // Payload idêntico ao que ConferenciaFisica envia (Index.tsx).
    $this->post('/cash-register/close-register', [
        'user_id' => $fechador->id,
        'closing_amount' => '170,00',
        'total_card_slips' => 1,
        'total_cheques' => 0,
        'closing_note' => 'falta 5,00 na gaveta',
    ])->assertStatus(302);

    $reg = DB::table('cash_registers')->where('id', $regId)->first();
    expect($reg->status)->toBe('close');
    expect(round((float) $reg->closing_amount, 2))->toBe(170.0);
    expect((int) $reg->total_card_slips)->toBe(1);
    expect($reg->closing_note)->toBe('falta 5,00 na gaveta');

    $outro = DB::table('cash_registers')->where('id', $alheio)->first();
    expect($outro->status)->toBe('open');
    expect(round((float) $outro->closing_amount, 2))->toBe(0.0);

    // Depois de fechar, a tela não tem mais turno.
    expect(scaixaTurnoProp($this))->toBeNull();
});
