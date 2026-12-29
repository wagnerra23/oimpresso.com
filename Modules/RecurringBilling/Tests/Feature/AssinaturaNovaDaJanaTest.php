<?php

declare(strict_types=1);

// @covers-uc UC-JUNICA-83 — a mensalidade pedida na conversa vira rascunho de assinatura, aberto no drawer ao lado.

use App\Contracts\Jana\MensalidadeParaCriar;
use App\Utils\ModuleUtil;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Services\Modulos\FichasAoLado;
use Modules\RecurringBilling\Http\Controllers\RecurringBillingController;
use Modules\RecurringBilling\Http\Requests\StoreAssinaturaRequest;
use Modules\RecurringBilling\Repositories\SubscriptionRepository;
use Modules\RecurringBilling\Services\Jana\AssinaturaNovaDaJana;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * "Cria a mensalidade do Cliente X de 150 todo dia 10 com nota de serviço 17.14": a Jana guarda um RASCUNHO e o
 * drawer "Nova assinatura" abre preenchido (prop `rascunhoAssinatura`, nos nomes do StoreAssinaturaRequest). A Jana
 * nunca grava a assinatura: quem salva é a pessoa, pelo store de sempre, que fecha o rascunho.
 *
 * Conta à mão: hoje 15/06/2031, "todo dia 10" → próxima cobrança 10/07/2031; "dia 20" → 20/06/2031; "dia 31" →
 * 30/06/2031 (junho tem 30). Valor "150,00" e 150 dão 150.0; "1.500,00" é ambíguo e volta como pergunta.
 * Tenant 98 contra o 99 (ADR 0358). ⚠️ SKIP fora do MySQL: leia as assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Schema real do RecurringBilling e da Jana (MySQL).');
    }
    if (! Schema::hasTable('jana_rascunhos')) {
        $this->markTestSkipped('jana_rascunhos ausente — rode migrate.');
    }
    $this->travelTo('2031-06-15 09:00:00');
    $this->biz = (int) $this->seededTenant()->id;
    $this->vizinho = (int) $this->seededSupportClientTenant()->id;
    $this->pacote = [$this->biz => true, $this->vizinho => true];
    $this->partialMock(ModuleUtil::class)
        ->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $permissao = null, ...$resto) => $this->pacote[(int) $biz] ?? false);
    $perms = ['recurringbilling.access', 'recurringbilling.subscriptions.manage'];
    $this->u98 = $this->usuarioComPermissoes($perms, $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes($perms, $this->seededSupportClientTenant());
    $this->nome = 'Mensalista Jana '.uniqid();
    $this->cliente = anjContato($this->biz, $this->nome);
});

function anjContato(int $biz, string $nome): int
{
    $owner = (int) DB::table('business')->where('id', $biz)->value('owner_id');

    return (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => $nome,
        'mobile' => '', 'contact_id' => 'ANJ-'.uniqid(), 'created_by' => $owner, 'created_at' => now(), 'updated_at' => now()]);
}

function anjComoEmpresa($user): void
{
    test()->actingAs($user);
    session(['user.business_id' => (int) $user->business_id, 'user.id' => $user->id, 'business.id' => (int) $user->business_id]);
}

function anjPedido(string $cliente, array $extra = []): array
{
    return array_replace(['cliente' => $cliente, 'valor' => '150,00', 'dia' => 10,
        'nota' => ['tipo' => 'nfse', 'servico' => ' 17.14 ', 'descricao' => 'Mensalidade {mes}/{ano}']], $extra);
}

it('UC-JUNICA-83 [T0]: guarda o rascunho com os números da conta à mão, sem criar assinatura', function () {
    $antes = DB::table('rb_subscriptions')->where('business_id', $this->biz)->count();

    $r = app(MensalidadeParaCriar::class)->guardar($this->u98, $this->biz, anjPedido($this->nome));

    expect($r['ok'])->toBeTrue()
        ->and($r['tipo'])->toBe(AssinaturaNovaDaJana::TIPO)
        ->and($r['resumo'])->toContain('Próxima cobrança: 10/07/2031');
    expect(app(AssinaturaNovaDaJana::class)->paraTela($this->biz, (int) $this->u98->id, $r['id']))->toBe([
        'id' => $r['id'],
        'contact_id' => $this->cliente,
        'contact_name' => $this->nome,
        'plan_id' => null,
        'valor' => 150.0,
        'ciclo' => 'mensal',
        'data_proxima_cobranca' => '2031-07-10',
        'gateway' => 'inter',
        'forma_pagamento' => 'boleto',
        'descricao' => null,
        'nota' => ['tipo' => 'nfse', 'servico' => '17.14', 'descricao' => 'Mensalidade {mes}/{ano}'],
    ]);
    // Nada gravado: a assinatura só nasce no Salvar do drawer.
    expect(DB::table('rb_subscriptions')->where('business_id', $this->biz)->count())->toBe($antes);
});

it('UC-JUNICA-83: valor e data por dois caminhos; número ambíguo e nota sem serviço voltam como pergunta', function () {
    $svc = app(AssinaturaNovaDaJana::class);
    $hoje = CarbonImmutable::parse('2031-06-15');

    expect([AssinaturaNovaDaJana::valor('150,00'), AssinaturaNovaDaJana::valor(150), AssinaturaNovaDaJana::valor('150.5')])
        ->toBe([150.0, 150.0, 150.5])
        ->and(AssinaturaNovaDaJana::valor('1.500,00'))->toBeNull()
        ->and(AssinaturaNovaDaJana::valor('0'))->toBeNull()
        ->and(AssinaturaNovaDaJana::proximoDia(15, $hoje)->toDateString())->toBe('2031-06-15')
        ->and(AssinaturaNovaDaJana::proximoDia(20, $hoje)->toDateString())->toBe('2031-06-20')
        ->and(AssinaturaNovaDaJana::proximoDia(10, $hoje)->toDateString())->toBe('2031-07-10')
        ->and(AssinaturaNovaDaJana::proximoDia(31, $hoje)->toDateString())->toBe('2031-06-30')
        ->and(AssinaturaNovaDaJana::proximoDia(31, CarbonImmutable::parse('2031-02-01'))->toDateString())->toBe('2031-02-28');

    $ambiguo = $svc->guardar($this->u98, $this->biz, anjPedido($this->nome, ['valor' => '1.500,00']));
    $semServico = $svc->guardar($this->u98, $this->biz, anjPedido($this->nome, ['nota' => ['tipo' => 'nfse']]));
    expect($ambiguo)->toBe(['ok' => false, 'pergunta' => 'Qual o valor da mensalidade? Escreva só o número, por exemplo 150,00.'])
        ->and($semServico)->toBe(['ok' => false, 'pergunta' => 'Informe o código do serviço para emitir NFS-e.'])
        ->and(DB::table('jana_rascunhos')->where('business_id', $this->biz)->where('user_id', $this->u98->id)->count())->toBe(0);
});

it('UC-JUNICA-83 [T0]: a 99 não acha o cliente da 98 nem abre o rascunho dela', function () {
    $svc = app(AssinaturaNovaDaJana::class);
    $r = $svc->guardar($this->u98, $this->biz, anjPedido($this->nome));

    expect($svc->guardar($this->u99, $this->vizinho, anjPedido($this->nome)))
        ->toBe(['ok' => false, 'pergunta' => "Não achei o cliente \"{$this->nome}\" no cadastro. Escreva o nome como está cadastrado."])
        ->and($svc->guardar($this->u99, $this->biz, anjPedido($this->nome)))
        ->toBe(['ok' => false, 'pergunta' => 'Você não tem permissão para criar mensalidade nesta empresa.'])
        ->and($svc->paraTela($this->vizinho, (int) $this->u99->id, $r['id']))->toBeNull()
        ->and($svc->paraTela($this->biz, (int) $this->u99->id, $r['id']))->toBeNull()
        ->and(app(FichasAoLado::class)->abrir($this->u99, $this->vizinho, AssinaturaNovaDaJana::TIPO, $r['id']))->toBeNull();
});

it('UC-JUNICA-83 [T0]: sem a permissão de criar assinatura ou sem o pacote, nada é guardado', function () {
    $semPermissao = $this->usuarioComPermissoes(['recurringbilling.access'], $this->seededTenant());
    $svc = app(AssinaturaNovaDaJana::class);

    expect($svc->guardar($semPermissao, $this->biz, anjPedido($this->nome))['ok'])->toBeFalse();
    $this->pacote[$this->biz] = false;
    expect($svc->guardar($this->u98, $this->biz, anjPedido($this->nome))['ok'])->toBeFalse()
        ->and(DB::table('jana_rascunhos')->where('business_id', $this->biz)->where('tipo', AssinaturaNovaDaJana::TIPO)
            ->whereIn('user_id', [$semPermissao->id, $this->u98->id])->count())->toBe(0);
});

it('UC-JUNICA-83: a ficha ao lado abre o drawer pelo rascunho, e a tela recebe a prop nos nomes do store', function () {
    $r = app(MensalidadeParaCriar::class)->guardar($this->u98, $this->biz, anjPedido($this->nome));

    $ficha = app(FichasAoLado::class)->abrir($this->u98, $this->biz, AssinaturaNovaDaJana::TIPO, $r['id']);
    expect($ficha->href)->toBe("/recurring-billing?rascunho={$r['id']}")
        ->and(array_column($ficha->campos, 'valor'))->toContain($this->nome, 'NFS-e · serviço 17.14', '10/07/2031');

    anjComoEmpresa($this->u98);
    $req = Request::create('/recurring-billing', 'GET', ['rascunho' => $r['id']]);
    $req->headers->set('X-Inertia', 'true');
    $req->setUserResolver(fn () => $this->u98);
    $props = (new RecurringBillingController(new SubscriptionRepository()))->index($req)->toResponse($req)->getData(true)['props'];

    // Pelo JSON da página, 150.0 chega como 150: mesma conta, por isso toEqual.
    expect($props['rascunhoAssinatura'])->toEqual(app(AssinaturaNovaDaJana::class)->paraTela($this->biz, (int) $this->u98->id, $r['id']))
        ->and($props['rascunhoAssinatura']['contact_id'])->toBe($this->cliente);
});

it('UC-JUNICA-83 [T0]: salvar a assinatura fecha o rascunho desta pessoa; o de outra pessoa fica aberto', function () {
    $svc = app(AssinaturaNovaDaJana::class);
    $meu = $svc->guardar($this->u98, $this->biz, anjPedido($this->nome));
    $outro = $this->usuarioComPermissoes(['recurringbilling.access', 'recurringbilling.subscriptions.manage'], $this->seededTenant());
    $alheio = $svc->guardar($outro, $this->biz, anjPedido($this->nome));

    anjComoEmpresa($this->u98);
    // O que o drawer manda no Salvar: a prop, menos o id e o nome.
    $dados = collect($svc->paraTela($this->biz, (int) $this->u98->id, $meu['id']))->except(['id', 'contact_name'])->all();
    foreach ([$meu['id'], $alheio['id']] as $id) {
        $req = StoreAssinaturaRequest::create('/recurring-billing', 'POST', $dados + ['rascunho_id' => $id]);
        $req->setUserResolver(fn () => $this->u98);
        $req->setRedirector(app('redirect'));
        $req->setContainer(app())->validateResolved();
        (new RecurringBillingController(new SubscriptionRepository()))->store($req);
    }

    expect(DB::table('jana_rascunhos')->where('id', $meu['id'])->value('estado'))->toBe('salvo')
        ->and(DB::table('jana_rascunhos')->where('id', $alheio['id'])->value('estado'))->toBe('aberto');
    $nova = DB::table('rb_subscriptions')->where('business_id', $this->biz)->where('contact_id', $this->cliente)->orderBy('id')->first();
    expect(json_decode((string) $nova->metadata, true)['nota'])->toBe(['tipo' => 'nfse', 'servico' => '17.14', 'descricao' => 'Mensalidade {mes}/{ano}'])
        ->and((float) json_decode((string) $nova->metadata, true)['valor'])->toBe(150.0)
        ->and($nova->next_due_date)->toStartWith('2031-07-10');
});

/** Conta a receber como o importador do Delphi grava (`metadata.legacy_source`), ou de outra origem. */
function anjTitulo(int $biz, int $cliente, string $vencimento, string $status = 'aberto', ?string $origem = 'wr-comercial-delphi'): void
{
    $owner = (int) DB::table('business')->where('id', $biz)->value('owner_id');
    DB::table('fin_titulos')->insert(['business_id' => $biz, 'numero' => 'ANJ-'.substr(uniqid(), -8), 'tipo' => 'receber',
        'status' => $status, 'cliente_id' => $cliente, 'valor_total' => 150, 'valor_aberto' => 150, 'emissao' => '2031-06-01',
        'vencimento' => $vencimento, 'competencia_mes' => substr($vencimento, 0, 7), 'origem' => 'manual',
        'metadata' => json_encode($origem === null ? [] : ['legacy_source' => $origem, 'legacy_id' => 'ANJ']),
        'created_by' => $owner, 'created_at' => now(), 'updated_at' => now()]);
}

it('UC-JUNICA-83 [T0]: mês que já tem conta do Delphi para o cliente é pulado, com aviso; nunca cobra o mesmo mês duas vezes', function () {
    if (! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('fin_titulos ausente.');
    }
    // Delphi já lançou julho e agosto/2031 para o cliente. Setembro tem um cancelado (não conta) e um título que não
    // veio do Delphi (não conta). E a 99 tem setembro com o MESMO id de cliente (não conta: outra empresa).
    anjTitulo($this->biz, $this->cliente, '2031-07-10');
    anjTitulo($this->biz, $this->cliente, '2031-08-05');
    anjTitulo($this->biz, $this->cliente, '2031-09-10', 'cancelado');
    anjTitulo($this->biz, $this->cliente, '2031-09-12', 'aberto', null);
    anjTitulo($this->vizinho, $this->cliente, '2031-09-15');

    $r = app(MensalidadeParaCriar::class)->guardar($this->u98, $this->biz, anjPedido($this->nome));

    expect($r['ok'])->toBeTrue()
        ->and($r['aviso'])->toBe('O cliente já tem cobrança do sistema antigo em 07/2031, 08/2031. Para não cobrar duas vezes o mesmo mês, a primeira cobrança ficou em 10/09/2031.')
        ->and($r['resumo'])->toContain('Próxima cobrança: 10/09/2031')
        ->and(app(AssinaturaNovaDaJana::class)->paraTela($this->biz, (int) $this->u98->id, $r['id'])['data_proxima_cobranca'])->toBe('2031-09-10');

    // Sem conta do Delphi no mês, não há aviso: a data é a da conta à mão.
    $livre = app(MensalidadeParaCriar::class)->guardar($this->u98, $this->biz, anjPedido($this->nome, ['dia' => 20]));
    expect($livre)->not->toHaveKey('aviso')
        ->and(app(AssinaturaNovaDaJana::class)->paraTela($this->biz, (int) $this->u98->id, $livre['id'])['data_proxima_cobranca'])->toBe('2031-06-20');
});
