<?php

declare(strict_types=1);

use App\Domain\Devolucao\Exceptions\ConsignacaoRecusada;
use App\Http\Middleware\SoComTodasAsContas;
use App\Services\Loja\BloqueioPorAtraso;
use App\Services\Loja\Condicional;
use App\Services\Loja\RecebimentoDaDivida;
use App\Services\Loja\RegrasDaLoja;
use App\Services\Pessoas\LojasDaPessoa;
use App\Transaction;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Support\CenarioDoDinheiro;
use Tests\Support\EstoqueFixture;
use Tests\Support\PessoaLimitada;

uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

/** US-FIN-102 · conserto do filtro por loja fora do Financeiro: assinaturas e dívida do cliente. As outras áreas têm o teste no arquivo delas. */
beforeEach(function () {
    $this->travelTo('2031-04-15 10:00:00');
    $this->prepararDinheiro();
    $this->tudo = Permission::query()->where('guard_name', 'web')->where('name', 'not like', 'location.%')->whereNotIn('name', ['superadmin', 'access_all_locations'])->pluck('name')
        ->merge(['recurringbilling.access', 'recurringbilling.invoices.view', 'financeiro.access', 'sell.view', 'customer.view'])->unique()->values()->all();
    $this->eu = $this->usuarioComPermissoes([...$this->tudo, 'access_all_locations'], $this->seededTenant());
    $this->outraLoja = EstoqueFixture::locationId($this->biz, '-FT-'.uniqid());
    $this->limitada = fn (string $tipo): User => PessoaLimitada::limitar($this->usuarioComPermissoes($this->tudo, $this->seededTenant()), $tipo);
    /** Duas vendas a prazo do mesmo cliente: a que a pessoa vê (100) e a que ela não vê (777). @return array{Transaction, Transaction} */
    $this->vendas = function (User $u, string $tipo): array {
        $loja = $tipo === 'loja' ? (int) $u->permitted_locations($this->biz)[0] : $this->local;
        $v = [$this->transacao('sell', 100, ['location_id' => $loja, 'transaction_date' => '2031-01-10 10:00:00']), $this->transacao('sell', 777, ['location_id' => $this->outraLoja, 'transaction_date' => '2031-01-10 10:00:00'])];
        foreach ($v as $i => $x) {
            DB::table('fin_titulos')->where('id', $this->tituloDe($x)->id)->update(['vencimento' => '2031-02-10'] + ($tipo === 'centro' && $i === 0 ? ['created_by' => $u->id] : []));
        }

        return $v;
    };
});
afterEach(fn () => $this->travelBack());

it('US-FIN-102 · conserto do filtro por loja · assinaturas', function (string $tipo) {
    $versao = (string) app(App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $kpis = function (User $quem) use ($versao) {
        $r = $this->como($quem)->get('/recurring-billing', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => $versao, 'X-Inertia-Partial-Component' => 'RecurringBilling/Index', 'X-Inertia-Partial-Data' => 'kpis'])->assertOk()->json('props.kpis');
        $this->flushHeaders();

        return $r;
    };
    $telas = ['/recurring-billing/contratos', '/recurring-billing/faturas'];
    expect($kpis($this->eu))->toBeArray()->not->toBeEmpty();
    foreach ($telas as $url) {
        expect([$url, $this->como($this->eu)->get($url)->status()])->toBe([$url, 200]);
    }
    $u = ($this->limitada)($tipo);
    expect($kpis($u))->toBeNull();
    foreach ($telas as $url) {
        $this->como($u)->getJson($url)->assertForbidden()->assertJsonPath('message', SoComTodasAsContas::AVISO);
    }
    $this->como($u)->postJson('/recurring-billing/contratos/custo')->assertForbidden()->assertJsonPath('message', SoComTodasAsContas::AVISO);
    // Quem vê tudo segue vendo depois que a função foi ligada para a outra pessoa.
    expect($kpis($this->eu))->toBeArray()->and($this->como($this->eu)->get('/recurring-billing/contratos')->status())->toBe(200);
})->with(PessoaLimitada::TIPOS);

it('US-FIN-102 · conserto do filtro por loja · contratos, ficha da Jana e menu', function (string $tipo) {
    $versao = (string) app(App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $assinatura = DB::table('rb_subscriptions')->insertGetId(['business_id' => $this->biz, 'contact_id' => $this->contato, 'plan_id' => null, 'status' => 'active', 'start_date' => '2030-01-10', 'next_due_date' => '2031-05-10', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('rb_invoices')->insert(['business_id' => $this->biz, 'subscription_id' => $assinatura, 'contact_id' => $this->contato, 'numero_documento' => 'FPL-'.uniqid(), 'valor' => 150, 'status' => 'paid', 'vencimento' => '2031-03-10', 'pago_em' => '2031-03-10 10:00:00', 'created_at' => now(), 'updated_at' => now()]);
    $contrato = function (User $quem) use ($versao, $assinatura): array {
        $r = $this->como($quem)->get('/recurring-billing', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => $versao, 'X-Inertia-Partial-Component' => 'RecurringBilling/Index', 'X-Inertia-Partial-Data' => 'subscriptions'])->assertOk()->json('props.subscriptions.data');
        $this->flushHeaders();

        return collect($r)->firstWhere('id', $assinatura);
    };
    $pagos = fn (User $quem) => Arr::only($contrato($quem), ['paid', 'missed', 'ltv', 'historico']);
    $campos = fn (User $quem) => array_column(app(Modules\RecurringBilling\Services\Jana\MensalidadesAoLado::class)->ficha($quem, $this->biz, 203103)->campos, 'rotulo');
    $u = ($this->limitada)($tipo);
    expect($pagos($u))->toEqualCanonicalizing(['paid' => null, 'missed' => null, 'ltv' => null, 'historico' => null])->and($contrato($u))->toHaveKey('cobra')
        ->and($pagos($this->eu)['historico'])->toBeArray()->and($pagos($this->eu)['ltv'])->not->toBeNull()
        ->and($campos($u))->toBe(['Assinaturas ativas', 'Assinaturas sem nota configurada'])->and($campos($this->eu))->toContain('Faturas pagas', 'Faturas em aberto', 'Faturas vencidas');
})->with(PessoaLimitada::TIPOS);

it('US-FIN-102 · conserto do filtro por loja · dívida do cliente', function (string $tipo) {
    $u = ($this->limitada)($tipo);
    [$dela, $outra] = ($this->vendas)($u, $tipo);
    $soma = fn () => (float) DB::table('transactions')->where('business_id', $this->biz)->whereIn('id', [$dela->id, $outra->id])->whereRaw(LojasDaPessoa::sql())->sum('final_total');
    $cliente = (int) $dela->contact_id;
    $deve = fn () => app(RecebimentoDaDivida::class)->resumo($this->biz, $cliente, '2031-04-15');
    $ve = fn () => [$soma(), LojasDaPessoa::limitada(), LojasDaPessoa::foraDaDivida($dela), LojasDaPessoa::foraDaDivida($outra)];

    $this->como($this->eu);
    $antes = $deve();
    expect($ve())->toBe([877.0, false, false, false])->and((float) $antes['total'])->toBe(877.0);
    $this->como($u);
    expect($ve())->toBe([100.0, true, false, true])->and((float) $deve()['total'])->toBe(100.0);
    // Com multa e juros no balcão a dívida é lida parcela a parcela: o limite é o mesmo.
    app(RegrasDaLoja::class)->definir($this->biz, 'juros_no_crediario', true);
    expect((float) $deve()['total'])->toBe(100.0);
    $this->como($this->eu);
    expect((float) $deve()['total'])->toBe(877.0);
    app(RegrasDaLoja::class)->definir($this->biz, 'juros_no_crediario', false);
    $this->como($u);
    $receber = fn (Transaction $v) => $this->post('/payments', ['transaction_id' => $v->id, 'amount' => '10,00', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')]);
    // Da mesma loja, ela recebe a venda que abriu, mesmo fora da dívida que vê. De outra loja, não.
    $tipo === 'loja' ? $receber($outra)->assertForbidden() : $receber($outra)->assertSessionHasNoErrors();
    expect($this->pago($outra))->toBe($tipo === 'loja' ? 0.0 : 10.0);
    DB::table('transaction_payments')->where('transaction_id', $outra->id)->delete();
    $this->como($this->eu);
    expect($deve())->toEqual($antes);
})->with(PessoaLimitada::TIPOS);

it('US-FIN-102 · conserto do filtro por loja · recusa', function (string $tipo) {
    $u = ($this->limitada)($tipo);
    [, $outra] = ($this->vendas)($u, $tipo);
    $cliente = (int) $outra->contact_id;
    app(RegrasDaLoja::class)->definir($this->biz, 'bloqueio_por_atraso', 14);
    $atraso = fn () => app(BloqueioPorAtraso::class)->recusa($this->biz, ['status' => 'final', 'contact_id' => $cliente, 'final_total' => '100', 'payment' => [['amount' => '0', 'method' => 'cash']]]);
    $limite = function () use ($cliente): string {
        try {
            app(Condicional::class)->conferirAcerto($this->biz, $cliente, 50.0, 0.0);
        } catch (ConsignacaoRecusada $e) {
            return $e->getMessage();
        }

        return '';
    };
    DB::table('contacts')->where('id', $cliente)->update(['credit_limit' => 10]);
    $this->como($this->eu);
    expect($atraso())->toContain('877,00 vencido')->and($limite())->toContain('já deve')->toContain('877,00');
    // A regra segue recusando pela dívida inteira; o valor dela não aparece.
    $this->como($u);
    expect($atraso())->toContain('64 dias')->not->toContain('877')->and($limite())->toContain('passa do limite')->not->toContain('877');
})->with(PessoaLimitada::TIPOS);

it('US-FIN-102 · conserto do filtro por loja · contas fixas no aplicativo', function (string $tipo) {
    if (! file_exists(storage_path('oauth-public.key'))) {
        Illuminate\Support\Facades\Artisan::call('passport:keys', ['--force' => true]);
    }
    $u = ($this->limitada)($tipo);
    $loja = $tipo === 'loja' ? (int) $u->permitted_locations($this->biz)[0] : $this->local;
    $fixa = ['is_recurring' => 1, 'recur_interval' => 1, 'recur_interval_type' => 'months'];
    $dela = $this->transacao('expense', 100, $fixa + ['location_id' => $loja, 'created_by' => $u->id]);
    $outra = $this->transacao('expense', 777, $fixa + ['location_id' => $this->outraLoja]);
    $ve = function (User $quem) use ($dela, $outra): array {
        Laravel\Passport\Passport::actingAs($quem);
        $ids = array_column( $this->getJson('/api/app/financeiro/recorrencias')->assertOk()->json('itens'), 'id');

        return array_map(fn ($t) => in_array(App\Http\Controllers\Api\App\FinanceiroRecorrenciasController::ID_DESPESA + $t->id, $ids, true), [$dela, $outra]);
    };
    expect($ve($this->eu))->toBe([true, true])->and($ve($u))->toBe([true, false]);
})->with(PessoaLimitada::TIPOS);

it('US-FIN-102 · conserto do filtro por loja · conta na trilha de auditoria', function (string $tipo) {
    $u = PessoaLimitada::limitar($this->usuarioComPermissoes(array_values(array_diff($this->tudo, ['view_purchase_price', ...App\Services\Estoque\CustoSoParaQuemVe::PAGA])), $this->seededTenant()), $tipo);
    app(App\Services\Suprimentos\RegrasDeSuprimentos::class)->definir($this->biz, 'custo_so_para_quem_ve', true);
    $linhas = array_map(fn (Transaction $v) => (int) DB::table('activity_log')->insertGetId(['log_name' => 'default', 'description' => 'updated', 'event' => 'updated', 'subject_type' => Modules\Financeiro\Models\Titulo::class,
        'subject_id' => $this->tituloDe($v)->id, 'business_id' => $this->biz, 'properties' => json_encode(['attributes' => ['valor_total' => (string) (float) $v->final_total]]), 'created_at' => now(), 'updated_at' => now()]), ($this->vendas)($u, $tipo));
    $this->como(User::findOrFail($u->id));
    $ler = fn (int $id) => json_encode(app(Modules\Auditoria\Services\AuditEntryService::class)->find($this->biz, $id)->properties);
    expect($ler($linhas[0]))->toContain('100')->and($ler($linhas[1]))->not->toContain('777');
})->with(PessoaLimitada::TIPOS);
