<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SoComTodasAsContas;
use App\Services\Acesso\RegrasDaEmpresa;
use App\Services\Sells\SellsCockpitAggregator;
use App\Support\Plataforma\PlanoDaJana;
use App\Transaction;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\Titulo;
use Modules\Forja\Services\Motor\ResponsaveisDoMotor;
use Modules\Jana\Services\AcaoHitlService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\CenarioDoDinheiro;
use Tests\Support\EstoqueFixture;
use Tests\Support\PessoaLimitada;

uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

/**
 * US-FIN-102 · conserto do filtro por loja: a conferência das cobranças, a trilha de auditoria, a área do financeiro e os
 * relatórios da integração são de quem vê a empresa inteira. Na Jana, a dívida é a que a pessoa vê.
 *
 * @covers-us US-FIN-102
 */
beforeEach(function () {
    $this->travelTo('2031-04-15 10:00:00');
    $this->prepararDinheiro();
    $this->permissoes = ['financeiro.access', 'financeiro.dashboard.view', 'financeiro.contas_receber.view', 'customer.view', 'customer.update', 'auditoria.view', 'asset.view'];
    $this->pessoa = fn (array $mais = ['access_all_locations']): User => $this->usuarioComPermissoes([...$this->permissoes, ...$mais], $this->seededTenant());
    $this->eu = ($this->pessoa)();
    $this->outra = EstoqueFixture::locationId($this->biz, '-TE-'.uniqid());
    $this->venda = $this->transacao('sell', 777, ['location_id' => $this->outra]);
    $this->titulo = (int) $this->tituloDe($this->venda)->id;
    DB::table('fin_titulos')->where('id', $this->titulo)->update(['vencimento' => '2029-02-10']); // vencido há mais de um ano: vai para a conferência
    /** Quem vê a empresa inteira: a pessoa com todas as lojas, a administradora sem nada marcado e a superadmin. */
    $this->inteiras = function (): array {
        $admin = $this->usuarioComPermissoes([], $this->seededTenant());
        $admin->assignRole(Role::firstOrCreate(['name' => 'Admin#'.$this->biz, 'business_id' => $this->biz, 'guard_name' => 'web'], ['is_default' => 0]));

        return ['todas as lojas' => $this->eu, 'administradora' => User::findOrFail($admin->id), 'superadmin' => $this->usuarioComPermissoes(['superadmin'], $this->seededTenant())];
    };
    $this->parte = function (User $u, string $url, string $tela, string $prop) {
        $r = $this->como($u)->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
            'X-Inertia-Partial-Component' => $tela, 'X-Inertia-Partial-Data' => $prop]);
        $this->flushHeaders();

        return $r;
    };
    foreach (['projectmgmt_version', 'auditoria_version', 'assetmanagement_version'] as $instalado) { // sem isto o menu não pergunta aos módulos
        DB::table('system')->updateOrInsert(['key' => $instalado], ['value' => '1.0']);
    }
    /** Os endereços que o menu da pessoa mostra, dos que interessam aqui. @return list<string> */
    $this->menu = function (User $u): array {
        $shell = json_encode(data_get($this->como($u)->get('/home')->assertOk()->viewData('page'), 'props.shell'), JSON_UNESCAPED_SLASHES);

        return array_values(array_filter(['/forja/motor/conferencia', '/auditoria'], fn (string $x) => str_contains((string) $shell, $x.'"') || str_contains((string) $shell, $x.'?')));
    };
    /** O celular do cliente e quantas contas já foram marcadas: o que as ações da conferência gravam. */
    $this->gravado = fn (): array => [(string) DB::table('contacts')->where('id', $this->venda->contact_id)->value('mobile'), DB::table('forja_motor_conferencias')->where('business_id', $this->biz)->count()];
});
afterEach(fn () => $this->travelBack());

it('US-FIN-102 · conserto do filtro por loja · conferência das cobranças', function (string $tipo) {
    $acoes = ["/forja/motor/conferencia/{$this->titulo}" => ['motivo' => 'vencido_ha_mais_de_um_ano'], "/forja/motor/conferencia/{$this->titulo}/celular" => ['celular' => '(48) 99999-1234'],
        '/forja/motor/valor-pendente/1/confirmar' => [], '/forja/motor/valor-pendente/1/recusar' => []];
    foreach (($this->inteiras)() as $quem => $u) {
        expect([$quem, $this->como($u)->get('/forja/motor/conferencia')->status()])->toBe([$quem, 200]);
    }
    expect(($this->menu)($this->eu))->toContain('/forja/motor/conferencia');

    $u = PessoaLimitada::limitar(($this->pessoa)([]), $tipo);
    $antes = ($this->gravado)();
    expect($this->como($u)->get('/forja/motor/conferencia')->status())->toBe(403)->and(($this->menu)($u))->not->toContain('/forja/motor/conferencia');
    foreach ($acoes as $url => $corpo) {
        $r = $this->como($u)->postJson($url, $corpo);
        expect([$url, $r->status(), $r->json('message')])->toBe([$url, 403, SoComTodasAsContas::AVISO]);
    }
    expect(($this->gravado)())->toBe($antes);
    // A mesma ação, de quem vê a empresa inteira, grava como sempre.
    $url = array_keys($acoes)[1];
    expect($this->como($this->eu)->postJson($url, $acoes[$url])->status())->toBeLessThan(400)->and(($this->gravado)()[0])->not->toBe($antes[0]);
})->with(PessoaLimitada::TIPOS);

it('US-FIN-102 · conserto do filtro por loja · trilha de auditoria', function (string $tipo) {
    $linha = (int) DB::table('activity_log')->insertGetId(['log_name' => 'default', 'description' => 'linha-da-trilha', 'event' => 'updated', 'subject_type' => Transaction::class, 'subject_id' => $this->venda->id,
        'business_id' => $this->biz, 'properties' => json_encode(['attributes' => ['final_total' => '777.0000']]), 'created_at' => now(), 'updated_at' => now()]);
    $ve = fn (User $u): array => [
        'lista' => ($r = ($this->parte)($u, '/auditoria', 'Auditoria/Index', 'activities'))->status() === 200 ? in_array($linha, array_column($r->json('props.activities.data'), 'id'), true) : $r->status(),
        'detalhe' => ($r = ($this->parte)($u, "/auditoria/{$linha}", 'Auditoria/Detail', 'activity'))->status() === 200 ? $r->json('props.activity.id') === $linha : $r->status(),
        'planilha' => ($r = $this->como($u)->postJson('/auditoria/exportar', ['format' => 'csv', 'event' => 'updated', 'motivo' => 'Conferência do mês']))->getStatusCode() === 200 ? str_contains($r->streamedContent(), 'linha-da-trilha') : $r->status(),
    ];
    foreach (($this->inteiras)() as $quem => $u) {
        expect([$quem, $ve($u)])->toBe([$quem, ['lista' => true, 'detalhe' => true, 'planilha' => true]]);
    }
    expect(($this->menu)($this->eu))->toContain('/auditoria');

    $u = $tipo === 'conferir_loja' ? tap(($this->pessoa)([]), fn (User $x) => $x->givePermissionTo(Permission::findOrCreate('location.'.$this->local, 'web'))) : PessoaLimitada::limitar(($this->pessoa)([]), $tipo);
    if ($tipo === 'conferir_loja') {
        expect($ve($u))->toBe(['lista' => true, 'detalhe' => true, 'planilha' => true]); // com a regra desligada, nada muda
        app(RegrasDaEmpresa::class)->salvar($this->biz, ['conferir_loja' => true]);
    }
    expect($ve($u))->toBe(['lista' => 403, 'detalhe' => 403, 'planilha' => 403])->and(($this->menu)($u))->not->toContain('/auditoria');
    foreach (($this->inteiras)() as $quem => $x) {
        expect([$quem, $ve($x)['lista']])->toBe([$quem, true]);
    }
})->with([...PessoaLimitada::TIPOS, 'conferir_loja']);

it('US-FIN-102 · conserto do filtro por loja · Ações da Jana e os agregados que elas leem', function (string $tipo) {
    $jana = ['jana.access', 'jana.acoes.aprovar', 'access_all_locations'];
    $eu = ($this->pessoa)($jana);
    $loja = EstoqueFixture::locationId($this->biz, '-TJ-'.uniqid());
    $u = $tipo === 'conferir_loja' ? tap(($this->pessoa)(['jana.access', 'jana.acoes.aprovar']), fn (User $x) => $x->givePermissionTo(Permission::findOrCreate('location.'.$loja, 'web')))
        : PessoaLimitada::limitar(($this->pessoa)(['jana.access', 'jana.acoes.aprovar']), $tipo);
    $tipo === 'conferir_loja' && app(RegrasDaEmpresa::class)->salvar($this->biz, ['conferir_loja' => true]);
    // Uma vencida que a pessoa vê (100) e uma que ela não vê, a maior da empresa. O vencido usa o dia de verdade do banco.
    $nome = fn (string $n): int => tap($this->novoContato('customer'), fn (int $c) => DB::table('contacts')->where('id', $c)->update(['name' => $n, 'supplier_business_name' => null]));
    $dela = $this->transacao('sell', 100, ['contact_id' => $nome('Cliente dela TE'), 'transaction_date' => '2025-01-10 10:00:00', 'location_id' => ['centro' => $this->local, 'conferir_loja' => $loja][$tipo] ?? (int) $u->permitted_locations($this->biz)[0]]);
    $this->transacao('sell', 7777777, ['contact_id' => $nome('Cliente de fora TE'), 'transaction_date' => '2025-01-10 10:00:00', 'location_id' => $this->outra]);
    $tipo === 'centro' && DB::table('fin_titulos')->where('id', $this->tituloDe($dela)->id)->update(['created_by' => $u->id]);

    $acoes = fn (User $x) => collect(data_get($this->como($x)->get('/ia/acoes')->assertOk()->viewData('page'), 'props.acoes'))->keyBy('key');
    $texto = fn ($a) => json_encode($a->all(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    // Os agregados, lidos como a pessoa: o pedido monta a sessão dela, e o serviço roda na mesma sessão.
    $agregados = function (User $x): array {
        $this->como($x)->get('/ia/acoes')->assertOk();
        $svc = app(SellsCockpitAggregator::class);

        return ['insightsAggregates' => $svc->buildInsightsAggregates($this->biz), 'sellKpis' => $svc->buildSellKpis($this->biz, dividaDaPessoa: true)];
    };
    expect($texto($acoes($eu)))->toContain('Cliente de fora TE')->toContain('7.777.777,00')->and($agregados($eu)['insightsAggregates']['topDevedor']['name'])->toBe('Cliente de fora TE');
    $this->como($eu)->post('/ia/acoes/negociar-top/aprovar')->assertRedirect(); // o recibo guarda o nome e o valor

    $dela = $acoes($u);
    expect($dela['negociar-top']['previa'])->toContain('Cliente dela TE')->toContain(' 100,00')->and($dela['regua-whatsapp']['contexto'])->toEqual(['overdueCount' => 1, 'overdueValue' => 100])
        ->and($dela['preventivo-pendentes']['previa'])->toContain(' 100,00')->and($dela['negociar-top']['recibo']['previa'])->toBe(AcaoHitlService::RECIBO_DE_OUTRA)->and($dela['negociar-top']['recibo']['contexto'])->toBe([])
        ->and($texto($dela))->not->toContain('Cliente de fora TE');
    expect($this->como($u)->getJson('/ia/acoes/negociar-top/previa')->assertOk()->json('previa'))->toContain('Cliente dela TE');
    $p = $agregados($u);
    expect($p['insightsAggregates']['topDevedor'])->toEqual(['name' => 'Cliente dela TE', 'total' => 100])->and((float) $p['insightsAggregates']['totalAReceber'])->toBe(100.0)
        ->and((float) array_sum($p['insightsAggregates']['ageingBuckets']))->toBe(100.0)->and([$p['sellKpis']['due'], $p['sellKpis']['overdue']])->toBe([1, 1]);

    // Quem aprovou lê o próprio recibo, e quem vê tudo segue lendo todos.
    $this->travel(1)->minutes();
    $this->como($u)->post('/ia/acoes/negociar-top/aprovar')->assertRedirect();
    expect($acoes($u)['negociar-top']['recibo']['previa'])->toContain('Cliente dela TE')->and($acoes($eu)['negociar-top']['recibo']['previa'])->toContain('Cliente dela TE');
})->with([...PessoaLimitada::TIPOS, 'conferir_loja']);

it('US-FIN-102 · conserto do filtro por loja · o que vence, na tela inicial', function (string $tipo) {
    $ver = ['dashboard.data', 'sell.view', 'direct_sell.view', 'purchase.view'];
    $eu = ($this->pessoa)([...$ver, 'access_all_locations']);
    $u = PessoaLimitada::limitar(($this->pessoa)($ver), $tipo);
    $loja = $tipo === 'loja' ? (int) $u->permitted_locations($this->biz)[0] : $this->local;
    $notas = [];
    foreach (['sell' => 'invoice_no', 'purchase' => 'ref_no'] as $t => $coluna) {
        $notas[$t] = [];
        foreach ([$loja, $this->outra] as $i => $onde) {
            $x = $this->transacao($t, 100 + $i, ['location_id' => $onde, 'transaction_date' => '2025-01-10 10:00:00']);
            $tipo === 'centro' && $i === 0 && DB::table('fin_titulos')->where('id', $this->tituloDe($x)->id)->update(['created_by' => $u->id]);
            $notas[$t][] = $x->{$coluna};
        }
    }
    $ve = function (User $x) use ($notas): array {
        $saida = [];
        foreach (['sell' => ['venc-venda', '/home/sales-payment-dues'], 'purchase' => ['venc-compra', '/home/purchase-payment-dues']] as $t => [$aba, $url]) {
            $grade = ($this->parte)($x, "/home?aba={$aba}", 'Home/Index', 'grade')->assertOk()->getContent();
            $lista = $this->como($x)->get($url, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent();
            $this->flushHeaders();
            foreach ([$grade, $lista] as $corpo) {
                $saida[] = array_map(fn (string $n) => str_contains($corpo, $n), $notas[$t]);
            }
        }

        return $saida;
    };
    expect($ve($eu))->toBe(array_fill(0, 4, [true, true]))->and($ve($u))->toBe(array_fill(0, 4, [true, false]));
})->with(PessoaLimitada::TIPOS);

it('US-FIN-102 · conserto do filtro por loja · clientes e fornecedores, no relatório', function (string $tipo) {
    $eu = ($this->pessoa)(['contacts_report.view', 'access_all_locations']);
    $u = PessoaLimitada::limitar(($this->pessoa)(['contacts_report.view']), $tipo);
    $contato = $this->novoContato('customer');
    $loja = $tipo === 'loja' ? (int) $u->permitted_locations($this->biz)[0] : $this->local;
    [$dela] = [$this->transacao('sell', 100, ['contact_id' => $contato, 'location_id' => $loja]), $this->transacao('sell', 777, ['contact_id' => $contato, 'location_id' => $this->outra])];
    $tipo === 'centro' && DB::table('fin_titulos')->where('id', $this->tituloDe($dela)->id)->update(['created_by' => $u->id]);
    $deve = function (User $x) use ($contato): float {
        $linha = $this->como($x)->get("/reports/customer-supplier?draw=1&start=0&length=-1&contact_id={$contato}", ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data.0.due');
        $this->flushHeaders();

        return (float) (preg_match('/data-orig-value="([\d.]+)"/', (string) $linha, $m) ? $m[1] : 0);
    };
    expect($deve($eu))->toBe(877.0)->and($deve($u))->toBe(100.0);
})->with(PessoaLimitada::TIPOS);

it('US-FIN-102 · conserto do filtro por loja · integração por token', function (string $tipo) {
    $pacote = Mockery::mock(App\Utils\ModuleUtil::class)->makePartial();
    $pacote->shouldReceive('isSubscribed', 'hasThePermissionInSubscription')->andReturn(true);
    app()->instance(App\Utils\ModuleUtil::class, $pacote);
    $permissoes = ['profit_loss_report.view', 'recurringbilling.access', 'recurringbilling.invoices.view'];
    $ler = function (User $u): array {
        app('auth')->forgetGuards();
        Laravel\Passport\Passport::actingAs(User::findOrFail($u->id), [], 'api');

        return array_map(fn (string $x) => ($r = $this->getJson("/connector/api/{$x}"))->status() === 403 ? $r->json('message') : $r->status(), ['profit-loss-report', 'mensalidade/contratos', 'mensalidade/faturas']);
    };
    $inteira = ($this->pessoa)([...$permissoes, 'access_all_locations']);
    $u = ($this->pessoa)($permissoes);
    expect($ler($inteira))->toBe([200, 200, 200]);
    $u = PessoaLimitada::limitar($u, $tipo);
    expect($ler($u))->toBe(array_fill(0, 3, SoComTodasAsContas::AVISO))->and($ler($inteira))->toBe([200, 200, 200])->and($ler(($this->inteiras)()['administradora']))->toBe([200, 200, 200]);
})->with(PessoaLimitada::TIPOS);

it('US-FIN-102 · conserto do filtro por loja · área do financeiro nas Decisões do dia', function (string $tipo) {
    app()->instance(PlanoDaJana::class, new class extends PlanoDaJana
    {
        public function __construct() {}

        public function ehPro(int $businessId): bool
        {
            return true;
        }
    });
    $areas = app(ResponsaveisDoMotor::class);
    $u = ($this->pessoa)([]);
    $cartao = fn (User $quem): int => $this->como($quem)->getJson("/forja/motor/titulo/{$this->titulo}/cartao")->status();
    foreach (['financeiro', 'comercial'] as $area) {
        $areas->definir($this->biz, $area, (int) $u->id, (int) $this->eu->id);
    }
    expect($areas->areasDe($this->biz, (int) $u->id))->toBe(['comercial', 'financeiro'])->and($cartao($u))->toBe(200);

    // Limitada depois de escolhida: a área do financeiro volta ao dono, e as outras seguem com ela.
    $u = PessoaLimitada::limitar($u, $tipo);
    expect($cartao($u))->toBe(403);
    expect($areas->areasDe($this->biz, (int) $u->id))->toBe(['comercial'])
        ->and(array_filter($areas->lista($this->biz)))->toBe(['comercial' => (int) $u->id])
        ->and(fn () => $areas->definir($this->biz, 'financeiro', (int) $u->id, (int) $this->eu->id))->toThrow(InvalidArgumentException::class, 'Escolha alguém que veja todas as contas da empresa.')
        ->and($cartao(($this->inteiras)()['administradora']))->toBe(200);
    $areas->definir($this->biz, 'financeiro', (int) $this->eu->id, (int) $this->eu->id);
    expect($areas->areasDe($this->biz, (int) $this->eu->id))->toBe(['financeiro']);
})->with(PessoaLimitada::TIPOS);
