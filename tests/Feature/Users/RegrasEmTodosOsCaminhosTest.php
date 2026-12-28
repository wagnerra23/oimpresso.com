<?php
// @covers-us US-USER-004

declare(strict_types=1);

use App\Http\Middleware\SomenteLeituraSemAssinatura;
use App\Services\Acesso\ConflitosDeFuncao;
use App\Services\Acesso\RegrasDaEmpresa;
use App\Services\Acesso\SeloDaAuditoria;
use App\Services\Acesso\Substituicao;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\TokenPassport;

/**
 * As regras de Segurança valem em todos os endereços do mesmo assunto, e não só na tela principal dele.
 * Empresa de teste 98 x cliente fictício 99 (ADR 0358). Cada caso confere antes que, desligada, nada muda.
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('users', 'is_cmmsn_agnt') || ! Schema::hasTable('acesso_regras')) {
        $this->markTestSkipped('Schema MySQL com as tabelas de acesso ausente — rode com DB_CONNECTION=mysql.');
    }
    Cache::flush();
    $this->seededTenant();
    DB::table('business')->where('id', 98)->update(['is_active' => 1]);
    $this->regras = app(RegrasDaEmpresa::class);
    $this->withoutVite();
});

/** @param  array<int, string>  $permissoes */
function tcPessoa(array $permissoes, ?int $loja = null, bool $admin = false): User
{
    $u = User::factory()->create(['business_id' => 98, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user', 'first_name' => 'Pessoa', 'last_name' => 'De Teste',
        'email' => 'tc'.uniqid().'@exemplo.test', 'username' => 'tc'.uniqid(), 'password' => Hash::make('Senha-atual-1')]);
    foreach ($permissoes as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $u->assignRole($admin ? Role::firstOrCreate(['name' => 'Admin#98', 'guard_name' => 'web'], ['business_id' => 98])
        : Role::create(['name' => 'Tc'.uniqid().'#98', 'business_id' => 98, 'guard_name' => 'web'])->syncPermissions($permissoes));
    $u->givePermissionTo(Permission::findOrCreate($loja === null ? 'access_all_locations' : 'location.'.$loja, 'web'));

    return User::findOrFail($u->id);
}

function tcLoja(): int
{
    return (int) DB::table('business_locations')->insertGetId(['business_id' => 98, 'name' => 'Loja '.uniqid(), 'country' => 'Brasil', 'state' => 'SC', 'city' => 'Tubarão', 'zip_code' => '88700000',
        'invoice_scheme_id' => DB::table('invoice_schemes')->insertGetId(['business_id' => 98, 'name' => 'E'.uniqid(), 'scheme_type' => 'blank']),
        'invoice_layout_id' => DB::table('invoice_layouts')->insertGetId(['business_id' => 98, 'name' => 'L'.uniqid()]), 'is_active' => 1]);
}

function tcContato(User $dono, string $tipo = 'customer'): int
{
    return (int) DB::table('contacts')->insertGetId(['business_id' => 98, 'type' => $tipo, 'name' => 'Contato '.uniqid(), 'mobile' => '48900000000', 'contact_id' => 'T'.uniqid(),
        'created_by' => $dono->id, 'contact_status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
}

function tcLancamento(int $loja, int $contato, User $quem, string $tipo = 'sell', float $valor = 100): int
{
    return (int) DB::table('transactions')->insertGetId(['business_id' => 98, 'location_id' => $loja, 'type' => $tipo, 'status' => $tipo === 'purchase' ? 'received' : 'final', 'payment_status' => 'due',
        'contact_id' => $contato, 'invoice_no' => 'T'.uniqid(), 'transaction_date' => now(), 'final_total' => $valor, 'total_before_tax' => $valor, 'is_direct_sale' => 1,
        'created_by' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);
}

/** Uma linha com o que a tabela exige, preenchido com valor neutro. */
function tcLinha(string $tabela, array $campos): int
{
    $campos += ['business_id' => 98];
    foreach (DB::select('SHOW COLUMNS FROM `'.$tabela.'`') as $col) {
        if ($col->Null === 'NO' && $col->Default === null && $col->Extra === '' && ! array_key_exists($col->Field, $campos)) {
            $campos[$col->Field] = match (true) {
                str_contains($col->Type, 'date') || str_contains($col->Type, 'timestamp') => '2026-01-01',
                str_starts_with($col->Type, 'enum') => explode("'", $col->Type)[1],
                str_contains($col->Type, 'json') => '{}',
                preg_match('/char\((\d+)/', $col->Type, $m) === 1 => substr(uniqid().uniqid(), -min(26, (int) $m[1])),
                default => 1,
            };
        }
    }
    DB::statement('SET FOREIGN_KEY_CHECKS = 0');
    $id = (int) DB::table($tabela)->insertGetId($campos);
    DB::statement('SET FOREIGN_KEY_CHECKS = 1');

    return $id;
}

function tcEntrar($teste, User $u): void
{
    app()->forgetScopedInstances();
    app('auth')->forgetGuards();
    $teste->actingAs($u);
    session(['user.business_id' => 98, 'user.id' => $u->id, 'user' => ['id' => $u->id, 'business_id' => 98], 'business.id' => 98]);
}

function tcPlano(string $fim, array $modulos = []): void
{
    DB::table('system')->updateOrInsert(['key' => 'superadmin_version'], ['value' => '1.0']);
    DB::table('subscriptions')->where('business_id', 98)->delete();
    $pacote = DB::table('packages')->value('id') ?? DB::table('packages')->insertGetId(['name' => 'P', 'description' => 'P', 'location_count' => 0, 'user_count' => 0, 'product_count' => 0,
        'invoice_count' => 0, 'interval' => 'months', 'interval_count' => 1, 'trial_days' => 0, 'price' => 10, 'created_by' => 1, 'sort_order' => 1, 'is_active' => 1, 'custom_permissions' => '']);
    DB::table('subscriptions')->insert(['business_id' => 98, 'package_id' => $pacote, 'start_date' => now()->subMonths(2)->toDateString(), 'end_date' => $fim, 'package_price' => 10,
        'package_details' => json_encode(['name' => 'Plano'] + $modulos), 'created_id' => 1, 'paid_via' => 'offline', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
    Cache::flush();
    app()->forgetInstance(App\Contracts\Acesso\PlanoDaEmpresa::class);
}

it('UC-SEGU-34 todo endereço de venda, compra e ordem com número segue a loja da pessoa', function () {
    [$minha, $outra] = [tcLoja(), tcLoja()];
    $quem = tcPessoa(['sell.view', 'sell.update', 'direct_sell.view', 'purchase.view', 'purchase.update', 'producao.access', 'account.access', 'send_notification'], $minha);
    $cliente = tcContato($quem);
    $id = ['sell' => tcLancamento($outra, $cliente, $quem), 'purchase' => tcLancamento($outra, $cliente, $quem, 'purchase')];
    $aqui = tcLancamento($minha, $cliente, $quem);
    $daVenda = ['transaction_id' => $id['sell']];
    $id += ['nota' => tcLinha('nfe_emissoes', $daVenda), 'servico' => tcLinha('nfse_emissoes', $daVenda), 'recebida' => tcLinha('nfe_dfe_recebidos', ['transaction_id' => $id['purchase']]),
        'rascunho' => tcLinha('nfe_rascunhos', ['location_id' => $outra]), 'producao' => tcLinha('pcp_ordens', $daVenda), 'grafica' => tcLinha('comvis_os', $daVenda),
        'proposta' => tcLinha('compras_propostas_preco', ['transaction_id' => $id['purchase']]), 'cotacao' => tcLinha('compras_cotacoes', ['location_id' => $outra]),
        'caixa' => tcLinha('cash_registers', ['location_id' => $outra, 'user_id' => $quem->id])];
    // Começo do endereço => que lançamento o número é. Fica fora o que não leva número de lançamento e o que tem conferência própria.
    $assuntos = ['sells/' => 'sell', 'api/sells/' => 'sell', 'vendas/{venda}/' => 'sell', 'producao/vendas/' => 'sell', 'pos/' => 'sell', 'nfe-brasil/transactions/' => 'sell', 'nfe-brasil/api/transactions/' => 'sell',
        'fiscal/acoes/venda-devolucao/' => 'sell', 'repair/repair/' => 'sell', 'repair/print-label/' => 'sell', 'repair/print-repair/' => 'sell', 'repair/edit-repair/' => 'sell',
        'purchases/' => 'purchase', 'purchase-order/' => 'purchase', 'purchase-requisition/' => 'purchase', 'purchase-return/edit/' => 'purchase', 'compras/{id}/' => 'purchase', 'expenses/' => 'purchase',
        'stock-adjustments/' => 'purchase', 'stock-transfers/' => 'purchase', 'manufacturing/production/' => 'purchase', 'crm/order-request/' => 'sell',
        'fiscal/nfe/' => 'nota', 'fiscal/acoes/nfe/' => 'nota', 'nfse/transactions/' => 'sell', 'nfse/{nfse}' => 'servico', 'fiscal/dfe/' => 'recebida', 'fiscal/acoes/dfe/' => 'recebida', 'nfe-brasil/manifestacao/' => 'recebida',
        'fiscal/rascunhos/' => 'rascunho', 'producao/ordens/' => 'producao', 'producao/os/' => 'grafica', 'comunicacao-visual/ordens/' => 'grafica', 'comunicacao-visual/api/os/' => 'grafica',
        'compras/propostas-preco/' => 'proposta', 'compras/cotacoes/' => 'cotacao', 'financeiro/caixa/' => 'caixa', 'cash-register/' => 'caixa'];
    $fora = '#^(sells/(create-v3|pos)/|stock-adjustments/remove-expired-stock|expenses/import|purchase-order/get-|expenses/media)#';
    $enderecos = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), '{') && preg_match($fora, $r->uri()) !== 1)
        ->flatMap(fn ($r) => collect($assuntos)->filter(fn ($t, $c) => str_starts_with($r->uri(), $c))->map(fn ($t) => [$r->methods()[0], '/'.preg_replace('/\{[^}]+\}/', (string) $id[$t], str_replace('{acao}', 'confirmar', $r->uri()))])->values()->take(1))
        ->unique(fn ($e) => implode(' ', $e))->values();
    expect($enderecos->count())->toBeGreaterThan(120);

    $this->regras->salvar(98, ['conferir_loja' => true]);
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class); // três voltas nos mesmos endereços
    $abriu = [];
    foreach ($enderecos as [$metodo, $url]) {
        tcEntrar($this, $quem);
        // O campo do aviso não muda nada fora do endereço dos avisos.
        foreach ([$url, $url.'?template_for=new_booking', $url.'?template_for=send_ledger'] as $u) {
            $r = $this->json($metodo, $u);
            if ($r->getStatusCode() !== 403) {
                $abriu[] = "{$metodo} {$u} = {$r->getStatusCode()}";
            }
        }
    }
    expect($abriu)->toBe([]);
    tcEntrar($this, $quem);
    $this->getJson("/nfse/emitir?transaction_id={$id['sell']}")->assertForbidden();
    $this->postJson('/nfse/emitir', ['transaction_id' => $id['sell']])->assertForbidden();
    $this->postJson('/fiscal/acoes/dfe/lote', ['ids' => [$id['recebida']], 'acao' => 'cienciar'])->assertForbidden();
    // A oficina que produz para outra loja abre a ordem dela, e a nota sem venda segue a loja em que saiu.
    $aviso = 'Este lançamento é de uma loja que você não acessa.';
    DB::table('comvis_os')->where('id', $id['grafica'])->update(['producao_location_id' => $minha]);
    $solta = tcLinha('nfe_emissoes', ['location_id' => $outra]);
    expect($this->getJson("/comunicacao-visual/ordens/{$id['grafica']}")->json('message'))->not->toBe($aviso)
        ->and($this->getJson("/fiscal/nfe/{$solta}/detalhe")->json('message'))->toBe($aviso);
    DB::table('nfe_emissoes')->where('id', $solta)->update(['location_id' => $minha]);
    expect($this->getJson("/fiscal/nfe/{$solta}/detalhe")->json('message'))->not->toBe($aviso);

    // Pelo número no corpo, e o aviso ao cliente. A reserva de mesa não é lançamento.
    tcEntrar($this, $quem);
    $this->postJson('/notification/send', ['transaction_id' => $id['sell'], 'template_for' => 'new_sale'])->assertForbidden();
    $this->getJson("/notification/get-template/{$id['sell']}/new_sale")->assertForbidden();
    $produto = (int) DB::table('products')->insertGetId(['business_id' => 98, 'name' => 'Peça', 'type' => 'single', 'tax_type' => 'inclusive', 'sku' => uniqid(), 'created_by' => $quem->id]);
    $grade = (int) DB::table('product_variations')->insertGetId(['product_id' => $produto, 'name' => 'DUMMY', 'is_dummy' => 1]);
    $variacao = (int) DB::table('variations')->insertGetId(['name' => 'DUMMY', 'product_id' => $produto, 'sub_sku' => uniqid(), 'product_variation_id' => $grade]);
    $linha = (int) DB::table('purchase_lines')->insertGetId(['transaction_id' => $id['purchase'], 'product_id' => $produto, 'variation_id' => $variacao, 'quantity' => 1, 'purchase_price' => 1, 'purchase_price_inc_tax' => 1]);
    $this->getJson("/stock-adjustments/remove-expired-stock/{$linha}")->assertForbidden();
    expect($this->getJson("/notification/get-template/{$cliente}/send_ledger")->getStatusCode())->not->toBe(403)
        ->and($this->getJson("/sells/{$aqui}/faturar-receber")->getStatusCode())->toBe(200);
});

it('UC-SEGU-34 balanço, caixa do dia, contatos e a API do contato somam só a loja da pessoa', function () {
    [$minha, $outra] = [tcLoja(), tcLoja()];
    $quem = tcPessoa(['account.access', 'customer.view', 'supplier.view', 'sell.view', 'direct_sell.view', 'view_cash_register'], $minha);
    [$cliente, $fornecedor] = [tcContato($quem), tcContato($quem, 'supplier')];
    tcLancamento($minha, $cliente, $quem);
    $la = tcLancamento($outra, $cliente, $quem, valor: 900);
    tcLancamento($minha, $fornecedor, $quem, 'purchase', 50);
    tcLancamento($outra, $fornecedor, $quem, 'purchase', 700);
    $token = TokenPassport::emitir($quem);
    $ler = function () use ($quem, $cliente, $fornecedor, $la, $token): array {
        tcEntrar($this, $quem);
        $folha = $this->get('/account/balance-sheet', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json();
        $prova = $this->get('/account/trial-balance', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json();
        $util = app(\App\Utils\ContactUtil::class);
        $caixa = $this->get('/vendas/caixa', ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
            'X-Inertia-Partial-Component' => 'Sells/Caixa/Index', 'X-Inertia-Partial-Data' => 'totalDia'])->assertOk()->json('props.totalDia');
        $lista = (string) $this->getJson('/cliente?q=Contato')->getContent();
        $fala = [(float) $folha['customer_due'], (float) $folha['supplier_due'], (float) $prova['customer_due'], (float) $prova['supplier_due'], (float) $caixa,
            (float) $util->getContactQuery(98, 'customer', [$cliente])->first()->total_invoice, (float) $util->getContactQuery(98, 'supplier', [$fornecedor])->first()->total_purchase,
            str_contains($lista, (string) DB::table('transactions')->where('id', $la)->value('invoice_no'))];
        app('auth')->forgetGuards();

        return [...$fala, (float) TokenPassport::json($this, $token, 'GET', '/connector/api/contactapi/'.$cliente)->assertOk()->json('data.0.total_invoice')];
    };

    $antes = $ler();
    expect($antes[5])->toBe(1000.0)->and($antes[6])->toBe(750.0)->and($antes[8])->toBe(1000.0);
    $this->regras->salvar(98, ['conferir_loja' => true]);
    $depois = $ler();
    expect($depois)->toBe([100.0, 50.0, 100.0, 50.0, 100.0, 100.0, 50.0, false, 100.0]);
});

it('UC-SEGU-34 as notas, o caixa do turno, o painel do aplicativo e a oficina mostram só a loja da pessoa', function () {
    [$minha, $outra] = [tcLoja(), tcLoja()];
    $quem = tcPessoa(['fiscal.access', 'fiscal.nfe.view', 'fiscal.nfse.view', 'fiscal.nfe.acoes', 'fiscal.dfe.view', 'fiscal.dfe.manage', 'fiscal.sped.view', 'view_cash_register', 'dashboard.data', 'financeiro.access', 'repair.view', 'sell.view'], $minha);
    foreach (['fiscal', 'financeiro', 'repair', 'nfse'] as $m) {
        DB::table('system')->updateOrInsert(['key' => $m.'_version'], ['value' => '1.0']);
    }
    tcPlano(now()->addYear()->toDateString(), ['fiscal_module' => 1, 'financeiro_module' => 1, 'repair_module' => 1, 'nfse_module' => 1]);
    $cliente = tcContato($quem);
    [$aqui, $la] = [tcLancamento($minha, $cliente, $quem), tcLancamento($outra, $cliente, $quem)];
    $nota = fn (array $x) => tcLinha('nfe_emissoes', $x + ['modelo' => '55', 'serie' => 1, 'numero' => random_int(1000, 99999999), 'status' => 'autorizada', 'valor_total' => 10, 'emitido_em' => now(), 'created_at' => now()]);
    foreach (['nfe_eventos', 'nfe_emissoes', 'nfse_emissoes', 'nfe_dfe_recebidos', 'cash_registers', 'repair_job_sheets'] as $t) {
        DB::table($t)->where('business_id', 98)->delete();
    }
    $situacao = tcLinha('repair_statuses', ['name' => 'Recebido', 'sort_order' => 1]);
    $daqui = $nota(['transaction_id' => $aqui]);
    $dela = $nota(['transaction_id' => $la]);
    $nota([]); // sem venda e sem loja continua à vista
    $nota(['location_id' => $outra]);
    foreach ([$daqui, $dela] as $n) {
        tcLinha('nfe_eventos', ['emissao_id' => $n, 'tipo' => '110110', 'payload_json' => null, 'created_at' => now()]);
    }
    foreach ([$aqui, $la] as $t) {
        tcLinha('nfse_emissoes', ['transaction_id' => $t, 'status' => 'emitida', 'valor_servicos' => 5, 'created_at' => now()]);
        tcLinha('nfe_dfe_recebidos', ['transaction_id' => $t, 'status_manifestacao' => 'pendente', 'data_emissao' => now()]);
    }
    foreach ([$minha, $outra] as $l) {
        tcLinha('cash_registers', ['location_id' => $l, 'user_id' => $quem->id, 'status' => 'close', 'closing_amount' => 50, 'created_at' => now()]);
        tcLinha('repair_job_sheets', ['location_id' => $l, 'contact_id' => $cliente, 'status_id' => $situacao, 'created_by' => $quem->id, 'created_at' => now()]);
    }
    $token = TokenPassport::emitir($quem);
    $tela = function (string $url, string $componente, string $props) use ($quem): array {
        tcEntrar($this, $quem);

        return (array) $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
            'X-Inertia-Partial-Component' => $componente, 'X-Inertia-Partial-Data' => $props])->assertOk()->json('props');
    };
    $ler = function () use ($tela, $token): array {
        $nfe = $tela('/fiscal/nfe', 'Fiscal/Nfe', 'counts,rows');
        $caixa = $tela('/financeiro/caixa', 'Financeiro/Caixa/Index', 'caixas,stats');
        app('auth')->forgetGuards();
        $app = TokenPassport::json($this, $token, 'GET', '/api/app/fiscal')->assertOk()->json('contadores.todos');

        return ['nfe' => $nfe['counts']['total'], 'linhas' => count($nfe['rows']['data'] ?? $nfe['rows']), 'cockpit' => $tela('/fiscal', 'Fiscal/Cockpit', 'kpis')['kpis']['emitidas'],
            'nfse' => $tela('/fiscal/nfse', 'Fiscal/Nfse', 'counts')['counts']['total'], 'dfe' => $tela('/fiscal/dfe', 'Fiscal/Dfe', 'counts')['counts']['total'],
            'eventos' => $tela('/fiscal/eventos', 'Fiscal/Eventos', 'counts')['counts']['total'], 'caixas' => count($caixa['caixas']), 'fechado' => (float) $caixa['stats']['soma_fechamentos'], 'app' => $app,
            'oficina' => $tela('/repair/producao-oficina', 'Repair/ProducaoOficina/Index', 'totals')['totals']['os']];
    };
    $painel = fn () => TokenPassport::json($this, $token, 'GET', '/api/app/dashboard')->assertOk()->json('kpis.a_receber');

    expect($ler())->toBe(['nfe' => 4, 'linhas' => 4, 'cockpit' => 4, 'nfse' => 2, 'dfe' => 2, 'eventos' => 2, 'caixas' => 2, 'fechado' => 100.0, 'app' => 6, 'oficina' => 2]);
    expect($painel())->not->toBeNull();
    tcEntrar($this, $quem);
    expect($this->getJson('/fiscal/contabilidade/resumo')->getStatusCode())->not->toBe(403);

    $this->regras->salvar(98, ['conferir_loja' => true]);
    expect($ler())->toBe(['nfe' => 2, 'linhas' => 2, 'cockpit' => 2, 'nfse' => 1, 'dfe' => 1, 'eventos' => 1, 'caixas' => 1, 'fechado' => 50.0, 'app' => 3, 'oficina' => 1]);
    expect($painel())->toBeNull(); // o Financeiro só separa por loja com a função dele
    // Fechamento fiscal é da empresa inteira: pela metade sairia errado.
    tcEntrar($this, $quem);
    foreach (['/fiscal/contabilidade/resumo', '/fiscal/contabilidade/relatorio', '/fiscal/sped', '/fiscal/sped/icms-ipi/2026/11'] as $url) {
        $this->getJson($url)->assertForbidden();
    }
    // Gravar continua vendo a empresa inteira, para o número da nota não se repetir.
    app()->instance('request', \Illuminate\Http\Request::create('/nfe-brasil/emissoes', 'POST'));
    expect(\Modules\NfeBrasil\Models\NfeEmissao::where('business_id', 98)->count())->toBe(4);
});

it('UC-SEGU-34 a despesa que se repete, no aplicativo, segue a loja da pessoa', function () {
    [$minha, $outra] = [tcLoja(), tcLoja()];
    $quem = tcPessoa(['financeiro.access', 'expense.edit', 'all_expense.access'], $minha);
    $la = tcLancamento($outra, tcContato($quem, 'supplier'), $quem, 'expense');
    DB::table('transactions')->where('id', $la)->update(['is_recurring' => 1, 'recur_interval' => 1, 'recur_interval_type' => 'months']);
    tcPlano(now()->addYear()->toDateString(), ['financeiro_module' => 1]);
    $token = TokenPassport::emitir($quem);
    $numero = (new ReflectionClassConstant(\App\Http\Controllers\Api\App\FinanceiroRecorrenciasController::class, 'ID_DESPESA'))->getValue() + $la;
    $parar = fn () => TokenPassport::json($this, $token, 'POST', "/api/app/financeiro/recorrencias/{$numero}/interromper");

    $this->regras->salvar(98, ['conferir_loja' => true]);
    $parar()->assertNotFound();
    expect(DB::table('transactions')->where('id', $la)->value('recur_stopped_on'))->toBeNull();
    $this->regras->salvar(98, ['conferir_loja' => false]);
    $parar()->assertOk();
});

it('UC-SEGU-34 a ordem da oficina segue a unidade dela, na tela e no aplicativo', function () {
    if (! Schema::hasTable('oficina_os_fichas')) {
        $this->markTestSkipped('Tabela da oficina ausente.');
    }
    [$minha, $outra] = [tcLoja(), tcLoja()];
    $quem = tcPessoa(['oficina_auto.access', 'oficina_auto.service_orders.view', 'oficinaauto.view'], $minha);
    $carro = (int) DB::table('vehicles')->insertGetId(['business_id' => 98, 'plate' => 'TST'.random_int(1000, 9999), 'created_at' => now(), 'updated_at' => now()]);
    $ordem = function (int $loja) use ($carro): int {
        $os = (int) DB::table('service_orders')->insertGetId(['business_id' => 98, 'vehicle_id' => $carro, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('oficina_os_fichas')->insert(['business_id' => 98, 'service_order_id' => $os, 'location_id' => $loja, 'created_at' => now(), 'updated_at' => now()]);

        return $os;
    };
    [$aqui, $la] = [$ordem($minha), $ordem($outra)];
    $this->regras->salvar(98, ['conferir_loja' => true]);
    $aviso = 'Este lançamento é de uma loja que você não acessa.';
    $token = TokenPassport::emitir($quem);
    expect(TokenPassport::json($this, $token, 'GET', "/api/app/os/{$la}")->json('message'))->toBe($aviso)
        ->and(TokenPassport::json($this, $token, 'GET', "/api/app/os/{$aqui}")->json('message'))->not->toBe($aviso);
    $abriu = [];
    foreach (Route::getRoutes()->getRoutes() as $r) {
        // Item ou foto que não existe responde 404 antes; o começo do endereço, que é o que se confere, é o mesmo.
        if (preg_match('#^oficina-auto/(ordens-servico|service-orders)/\{order\}[^{]*$#', $r->uri()) === 1) {
            tcEntrar($this, $quem);
            $url = '/'.str_replace('{order}', (string) $la, $r->uri());
            if ($this->json($r->methods()[0], $url)->json('message') !== $aviso) {
                $abriu[] = $r->methods()[0].' '.$url;
            }
        }
    }
    expect($abriu)->toBe([]);
    tcEntrar($this, $quem);
    expect($this->getJson("/oficina-auto/ordens-servico/{$aqui}")->json('message'))->not->toBe($aviso);
});

it('UC-SEGU-36 separar tarefas vale também quando a função muda no meio da substituição', function () {
    $quem = tcPessoa(['product.view']);
    $titular = tcPessoa(['sell.view']);
    $this->regras->salvar(98, ['separar_tarefas' => true]);
    expect(app(Substituicao::class)->definir($quem, $titular, now()->addDays(5)->toDateString(), 98))->toBeNull();
    foreach (['supplier.create', 'purchase.payments'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $quem->roles->first()->givePermissionTo('supplier.create');
    $titular->roles->first()->givePermissionTo('purchase.payments');
    $pode = function (string $p) use ($quem): bool {
        app()->forgetScopedInstances();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $u = User::findOrFail($quem->id);

        return Gate::forUser($u)->allows($p) && $u->hasAnyPermission([$p]);
    };

    expect($pode('supplier.create'))->toBeTrue()->and($pode('sell.view'))->toBeTrue()->and($pode('purchase.payments'))->toBeFalse();
    app()->forgetScopedInstances();
    expect(app(Substituicao::class)->daEmpresa(98)[0]['sem'])->toBe(['Cadastra fornecedor e paga conta'])
        ->and(collect(app(ConflitosDeFuncao::class)->daEmpresa(98))->pluck('id'))->not->toContain($quem->id);

    // Sem a regra nada é segurado, e o quadro mostra quem acumula por estar no lugar de outro.
    $this->regras->salvar(98, ['separar_tarefas' => false]);
    expect($pode('purchase.payments'))->toBeTrue();
    $linha = collect(app(ConflitosDeFuncao::class)->daEmpresa(98))->firstWhere('id', $quem->id);
    expect($linha['riscos'])->toBe(['Cadastra fornecedor e paga conta'])->and($linha['funcoes'])->toContain('no lugar de Pessoa De Teste');
});

it('UC-SAMA-12 nenhum endereço que grava por GET fica fora da lista, e bater o ponto não para', function () {
    // Gravam só o que é da própria leitura: contador, marca de lido, preferência, situação conferida lá fora.
    $deLeitura = ['forja/', 'ia/', 'kb/', 'auth/', 'invoice/', 'quote/', 'loja/', 'business/settings', 'arquivos/', 'medicina/verificar/', 'nfe-brasil/contador/', 'comunicacao-visual/', 'producao/ordens',
        'atendimento', 'associacoes/', 'subscription/', 'assinaturas/', 'financeiro/unificado', 'fiscal/acoes/', 'api/'];
    $grava = '/->(save|update|delete|forceDelete|insert|insertGetId|updateOrInsert|updateOrCreate|firstOrCreate|increment|decrement)\(|::(create|updateOrCreate|insert)\(/';
    $sem = [];
    foreach (Route::getRoutes()->getRoutes() as $r) {
        $acao = explode('@', ltrim($r->getActionName(), '\\'));
        if (! in_array('GET', $r->methods(), true) || in_array('POST', $r->methods(), true) || $acao[0] === 'Closure' || ! class_exists($acao[0]) || ! method_exists($acao[0], $acao[1] ?? '__invoke')
            || \Illuminate\Support\Str::startsWith($r->uri(), $deLeitura)) {
            continue;
        }
        $m = new ReflectionMethod($acao[0], $acao[1] ?? '__invoke');
        $corpo = str_contains((string) $m->getFileName(), '/vendor/') ? '' : implode('', array_slice(file((string) $m->getFileName()), $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1));
        $corpo = (string) preg_replace('#^\s*(//|\*).*$#m', '', $corpo);
        $url = (string) preg_replace('/\{[^}]+\}/', '1', $r->uri());
        if (preg_match($grava, $corpo) === 1 && ! \Illuminate\Support\Str::is(SomenteLeituraSemAssinatura::GRAVAM_POR_GET, $url)) {
            $sem[] = $r->uri();
        }
    }
    expect($sem)->toBe([]);

    $quem = tcPessoa([], admin: true);
    tcPlano(now()->subDays(3)->toDateString(), ['ponto_module' => 1]);
    $this->regras->salvar(98, ['somente_leitura_vencido' => true]);
    app()->forgetInstance(App\Contracts\Acesso\PlanoDaEmpresa::class);
    $token = TokenPassport::emitir($quem);
    $parou = fn (string $m, string $url) => TokenPassport::json($this, $token, $m, $url)->json('message') === SomenteLeituraSemAssinatura::PLANO_VENCIDO;
    expect($parou('POST', '/ponto/api/marcar'))->toBeFalse()->and($parou('POST', '/ponto/api/intercorrencias'))->toBeTrue()
        ->and($parou('POST', '/api/fiscal/vendas/1/nota'))->toBeTrue()->and($parou('GET', '/ponto/api/me'))->toBeFalse()
        ->and($parou('POST', '/connector/api/contactapi'))->toBeTrue();
    // O programa instalado grava com o usuário da empresa e não para no meio.
    $doPrograma = collect(Route::getRoutes()->getRoutes())->first(fn ($r) => str_starts_with((string) $r->getName(), 'connector.delphi.') && in_array('POST', $r->methods(), true));
    expect($doPrograma)->not->toBeNull()->and($parou('POST', '/'.preg_replace('/\{[^}]+\}/', '1', $doPrograma->uri())))->toBeFalse();
});

it('UC-SANEG-21 o módulo fora do plano não abre pelo aplicativo nem por outro sistema', function () {
    $quem = tcPessoa([], admin: true);
    $token = TokenPassport::emitir($quem);
    $enderecos = [['GET', '/ponto/api/me'], ['POST', '/ponto/api/marcar'], ['GET', '/api/app/ponto/aprovacoes'], ['GET', '/api/app/financeiro'], ['GET', '/api/app/veiculos'], ['GET', '/api/fiscal/notas']];
    $aviso = fn (array $e) => TokenPassport::json($this, $token, $e[0], $e[1])->json('message') === 'Este módulo não faz parte do plano da empresa.';
    tcPlano(now()->addYear()->toDateString());
    expect(array_filter($enderecos, $aviso))->toBe([]);

    $this->regras->salvar(98, ['conferir_modulos_do_plano' => true]);
    expect(array_filter($enderecos, $aviso))->toBe($enderecos)->and($aviso(['GET', '/api/app/produtos']))->toBeFalse();

    tcPlano(now()->addYear()->toDateString(), ['ponto_module' => 1, 'financeiro_module' => 1, 'oficina_auto_module' => 1, 'fiscal_module' => 1]);
    expect(array_filter($enderecos, $aviso))->toBe([]);

    // O que a API atende por outro módulo pede os dois.
    $crm = [['GET', '/connector/api/crm/follow-ups'], ['POST', '/connector/api/crm/follow-ups'], ['GET', '/connector/api/crm/leads'], ['POST', '/connector/api/crm/call-logs']];
    foreach ([[], ['connector_module' => 1], ['crm_module' => 1]] as $modulos) {
        tcPlano(now()->addYear()->toDateString(), $modulos);
        expect(array_filter($crm, $aviso))->toBe($crm);
    }
    tcPlano(now()->addYear()->toDateString(), ['connector_module' => 1, 'crm_module' => 1]);
    expect(array_filter($crm, $aviso))->toBe([]);
});

it('UC-SEGU-27 selo que falta no banco aparece pela lista guardada fora dele', function () {
    $lista = sys_get_temp_dir().'/testemunho-'.uniqid().'/lista.ndjson';
    config(['acesso.testemunho_da_auditoria' => $lista]);
    DB::table('acesso_selos')->delete();
    DB::table('activity_log')->delete();
    $linha = fn (string $d, int $dias) => DB::table('activity_log')->insert(['log_name' => 'default', 'description' => $d, 'business_id' => 98, 'properties' => '{}', 'created_at' => now()->subDays($dias), 'updated_at' => now()]);
    $selo = app(SeloDaAuditoria::class);
    $linha('primeira', 3);
    $selo->selar();
    $linha('segunda', 2);
    $selo->selar();
    expect($selo->conferir())->toMatchArray(['ok' => true, 'trechos' => 2, 'testemunhados' => 2])->and(file($lista))->toHaveCount(2);

    // Conteúdo apagado a pedido refaz o selo e continua valendo.
    $selo->apagarConteudo(fn ($q) => $q->where('description', 'primeira'));
    expect($selo->conferir())->toMatchArray(['ok' => true, 'testemunhados' => 2]);

    $ultimo = DB::table('acesso_selos')->orderByDesc('id')->first();
    DB::table('activity_log')->where('description', 'segunda')->delete();
    DB::table('acesso_selos')->where('id', $ultimo->id)->delete();
    $r = $selo->conferir();
    expect($r['ok'])->toBeFalse()->and($r['problemas'][0])->toMatchArray(['de' => (int) $ultimo->de_id, 'linhas' => 1, 'achadas' => 0]);
    $this->artisan('auditoria', ['acao' => 'conferir'])->assertFailed();

    // Depois de voltar uma cópia do banco, quem cuida do servidor registra, e a conferência volta a valer.
    $this->artisan('auditoria', ['acao' => 'banco-voltou'])->assertExitCode(2);
    $this->artisan('auditoria', ['acao' => 'banco-voltou', '--motivo' => 'Cópia de ontem restaurada'])->expectsOutputToContain('Cópia de ontem restaurada')->assertSuccessful();
    $linha('terceira', 2);
    $selo->selar();
    expect($selo->conferir())->toMatchArray(['ok' => true, 'trechos' => 2, 'testemunhados' => 2]);

    // Selo que se diz refeito sem o sistema ter refeito, ou com outra quantidade de linhas, acusa.
    $s = DB::table('acesso_selos')->orderByDesc('id')->first();
    DB::table('acesso_selos')->where('id', $s->id)->update(['selo_original' => $s->selo]);
    expect($selo->conferir()['ok'])->toBeFalse();
    DB::table('acesso_selos')->where('id', $s->id)->update(['selo_original' => null]);
    expect($selo->conferir()['ok'])->toBeTrue();

    // Linha cortada por falta de espaço volta na próxima vez, sem estragar a seguinte.
    $linhas = file($lista);
    file_put_contents($lista, substr(implode('', $linhas), 0, -20));
    $linha('quarta', 1);
    $selo->selar();
    expect($selo->conferir())->toMatchArray(['ok' => true, 'trechos' => 3, 'testemunhados' => 3]);

    // Arquivo que sumiu é avisado, também depois de o sistema fazer outro.
    unlink($lista);
    expect($selo->conferir())->toMatchArray(['ok' => false, 'problemas' => []])->and($selo->conferir()['lista'])->toContain('sumiu');
    \App\Services\Acesso\TestemunhoDoSelo::anotar();
    expect($selo->conferir())->toMatchArray(['ok' => false, 'testemunhados' => 3])->and($selo->conferir()['lista'])->toContain('refeita em');
    $this->artisan('auditoria', ['acao' => 'banco-voltou', '--motivo' => 'Disco trocado e lista perdida'])->assertSuccessful();
    unlink($lista);
    rmdir(dirname($lista));
});
