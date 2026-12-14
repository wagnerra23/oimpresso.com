<?php

declare(strict_types=1);
// @covers-us US-ASSOC-024
// Cobre UC-ASSOCI-11..18 (Modules/Associacoes/Resources/js/Pages/Associacoes/Associadas.casos.md). ADR 0470.

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\MensalidadesDaAssociada;
use Modules\Financeiro\Contracts\CriaTituloAReceber;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Mensalidade das associadas — UM sistema financeiro (ADR 0470): plano e assinatura na Cobrança
 * Recorrente, título no Financeiro da própria empresa. Cada associação é uma empresa (D0): a 98
 * e a 99 são duas associações, cada uma com a sua ficha (ADR 0358). Valores e celulares fictícios.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é a de MySQL.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('assoc_associacoes', 'mensalidade_valor')
        || ! Schema::hasTable('rb_subscriptions') || ! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('Exige MySQL com as migrations de Associacoes, RecurringBilling e Financeiro (ADR 0358).');
    }
    if (! app()->bound(CriaTituloAReceber::class)) {
        $this->markTestSkipped('Exige o Financeiro ativo (porta CriaTituloAReceber).');
    }
    $this->t98 = $this->seededTenant();
    $this->t99 = $this->seededSupportClientTenant();
    $this->b98 = (int) $this->t98->id;
    $this->b99 = (int) $this->t99->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    // SUPERADMIN: a ficha de cada empresa-associação, gravada direto na empresa do teste.
    $this->a98 = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b98, 'nome' => 'Associação Mensal 98 '.uniqid(), 'cidade' => 'Cidade Fixture', 'mensalidade_valor' => 30, 'mensalidade_dia' => 10]);
    // SUPERADMIN: idem, na 99, sem valor de mensalidade.
    $this->a99 = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b99, 'nome' => 'Associação Mensal 99 '.uniqid(), 'cidade' => 'Cidade Fixture']);
    $perms = [AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR];
    $this->editor98 = $this->usuarioComPermissoes($perms, $this->t98);
    $this->editor99 = $this->usuarioComPermissoes($perms, $this->t99);
});

function assocmComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

function assocmContato(int $biz, int $criadoPor, string $prefixo = 'Associada Mensal'): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => $prefixo.' '.uniqid(),
        'mobile' => '4890'.str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT),
        'contact_status' => 'active', 'created_by' => $criadoPor, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function assocmAssociada(int $biz, int $associacaoId, int $criadoPor, string $situacao = 'ativa'): Associada
{
    // SUPERADMIN: fixture direto no banco, sem passar pela rota.
    return Associada::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associacao_id' => $associacaoId, 'contact_id' => assocmContato($biz, $criadoPor),
        'entrou_em' => now()->subMonths(3)->toDateString(), 'situacao' => $situacao,
    ]);
}

/** Títulos de mensalidade do contato no Financeiro (origem recurring:<fatura>). */
function assocmTitulos(int $biz, int $contactId): \Illuminate\Support\Collection
{
    return DB::table('fin_titulos')->where('business_id', $biz)->where('cliente_id', $contactId)
        ->where('origem_chave', 'like', 'recurring:%')->whereNull('deleted_at')->get();
}

function assocmLista($t, array $query = []): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $versao,
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'Associacoes/Associadas',
        'X-Inertia-Partial-Data' => 'associadas',
    ])->get('/associacoes/associadas'.($query ? '?'.http_build_query($query) : ''));
    $r->assertOk();

    return (array) $r->json('props.associadas');
}

it('UC-ASSOCI-11 · a ficha da associação guarda valor e dia da mensalidade; dia fora de 1 a 28 é recusado', function () {
    assocmComo($this, $this->editor99);
    $base = ['nome' => $this->a99->nome, 'cidade' => 'Cidade Fixture', 'situacao' => 'ativa'];

    $this->put('/associacoes/'.$this->a99->id, $base + ['mensalidade_valor' => 25.5, 'mensalidade_dia' => 5])->assertSessionHasNoErrors();
    expect((float) $this->a99->fresh()->mensalidade_valor)->toBe(25.5)->and($this->a99->fresh()->mensalidade_dia)->toBe(5);

    $this->put('/associacoes/'.$this->a99->id, $base + ['mensalidade_valor' => 25.5, 'mensalidade_dia' => 31])->assertSessionHasErrors('mensalidade_dia');
    $this->put('/associacoes/'.$this->a99->id, $base + ['mensalidade_valor' => -1, 'mensalidade_dia' => 5])->assertSessionHasErrors('mensalidade_valor');
});

it('UC-ASSOCI-12 · gerar mensalidade cria plano e assinatura na Cobrança Recorrente e o título no Financeiro da própria empresa', function () {
    $associada = assocmAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    assocmComo($this, $this->editor98);

    $this->post("/associacoes/associadas/{$associada->id}/mensalidade")->assertSessionHasNoErrors();

    $plano = DB::table('rb_plans')->where('business_id', $this->b98)->where('slug', 'mensalidade-associacao-'.$this->a98->id)->first();
    expect($plano)->not->toBeNull()->and($plano->name)->toStartWith('Mensalidade ')->and((float) $plano->valor)->toBe(30.0);
    expect(DB::table('rb_subscriptions')->where('business_id', $this->b98)->where('plan_id', $plano->id)->where('contact_id', $associada->contact_id)->count())->toBe(1);

    $titulos = assocmTitulos($this->b98, (int) $associada->contact_id);
    expect($titulos)->toHaveCount(1)
        ->and((float) $titulos[0]->valor_total)->toBe(30.0)
        ->and($titulos[0]->tipo)->toBe('receber')
        ->and((int) Illuminate\Support\Carbon::parse($titulos[0]->vencimento)->day)->toBe(10);
    // Sem centro de custo por associação: o Financeiro da empresa já é o caixa dela (ADR 0470 D0).
    expect(DB::table('fin_titulo_rateios')->where('titulo_id', $titulos[0]->id)->count())->toBe(0);

    // Gerar de novo não duplica nada: mesmo plano, mesma assinatura, mesmo título.
    $this->post("/associacoes/associadas/{$associada->id}/mensalidade")->assertSessionHasNoErrors();
    expect(DB::table('rb_plans')->where('business_id', $this->b98)->where('slug', 'mensalidade-associacao-'.$this->a98->id)->count())->toBe(1)
        ->and(DB::table('rb_subscriptions')->where('business_id', $this->b98)->where('contact_id', $associada->contact_id)->count())->toBe(1)
        ->and(assocmTitulos($this->b98, (int) $associada->contact_id))->toHaveCount(1);
});
it('UC-ASSOCI-13 · a lista mostra em dia, atrasada (meses) e sem mensalidade, e filtra as inadimplentes', function () {
    $atrasada = assocmAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    $emDia = assocmAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    $sem = assocmAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    $servico = app(MensalidadesDaAssociada::class);
    assocmComo($this, $this->editor98);
    $servico->gerar($atrasada);
    $servico->gerar($emDia);
    // A mensalidade dela venceu e não foi paga.
    DB::table('fin_titulos')->where('business_id', $this->b98)->where('cliente_id', $atrasada->contact_id)
        ->where('origem_chave', 'like', 'recurring:%')->update(['vencimento' => now()->subDays(40)->toDateString()]);

    expect($servico->situacao($atrasada))->toBe(['situacao' => 'atrasada', 'meses' => 1])
        ->and($servico->situacao($emDia))->toBe(['situacao' => 'em_dia', 'meses' => 0])
        ->and($servico->situacao($sem))->toBe(['situacao' => 'sem_mensalidade', 'meses' => 0]);

    $lista = collect(assocmLista($this));
    expect($lista->firstWhere('id', (int) $atrasada->id)['mensalidade'])->toBe(['situacao' => 'atrasada', 'meses' => 1]);
    expect(collect(assocmLista($this, ['mensalidade' => 'inadimplentes']))->pluck('id')->all())->toBe([(int) $atrasada->id]);
});

it('UC-ASSOCI-14 · sem valor na ficha ou associada desligada: recusa e nada nasce', function () {
    assocmComo($this, $this->editor99);
    $semValor = assocmAssociada($this->b99, (int) $this->a99->id, (int) $this->editor99->id);
    $this->post("/associacoes/associadas/{$semValor->id}/mensalidade")->assertSessionHasErrors('mensalidade');

    assocmComo($this, $this->editor98);
    $desligada = assocmAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id, 'desligada');
    $this->post("/associacoes/associadas/{$desligada->id}/mensalidade")->assertSessionHasErrors('mensalidade');

    foreach ([[$this->b99, $semValor], [$this->b98, $desligada]] as [$biz, $x]) {
        expect(DB::table('rb_subscriptions')->where('contact_id', $x->contact_id)->count())->toBe(0)
            ->and(assocmTitulos($biz, (int) $x->contact_id))->toHaveCount(0);
    }
});

it('UC-ASSOCI-15 · a associação 99 não gera nem lê a mensalidade de associada da 98, e cada empresa só vê as suas', function () {
    $da98 = assocmAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    assocmComo($this, $this->editor98);
    app(MensalidadesDaAssociada::class)->gerar($da98);

    assocmComo($this, $this->editor99);
    $this->post("/associacoes/associadas/{$da98->id}/mensalidade")->assertNotFound();
    $this->get("/associacoes/associadas/{$da98->id}/mensalidade")->assertNotFound();
    expect(collect(assocmLista($this))->pluck('id')->all())->not->toContain((int) $da98->id);

    expect(DB::table('rb_plans')->where('business_id', $this->b99)->where('slug', 'like', 'mensalidade-associacao-%')->count())->toBe(0)
        ->and(DB::table('fin_titulos')->where('business_id', $this->b99)->where('cliente_id', $da98->contact_id)->count())->toBe(0)
        ->and(DB::table('rb_subscriptions')->where('contact_id', $da98->contact_id)->where('business_id', $this->b98)->count())->toBe(1);
});

it('UC-ASSOCI-16 · a ficha da associada lê situação, histórico e o link do Financeiro pela busca existente', function () {
    $associada = assocmAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    assocmComo($this, $this->editor98);
    $this->post("/associacoes/associadas/{$associada->id}/mensalidade")->assertSessionHasNoErrors();

    $r = $this->getJson("/associacoes/associadas/{$associada->id}/mensalidade")->assertOk();
    $nome = (string) DB::table('contacts')->where('id', $associada->contact_id)->value('name');
    expect($r->json('situacao'))->toBe('em_dia')
        ->and($r->json('historico'))->toHaveCount(1)
        ->and($r->json('historico.0.situacao'))->toBe('aberta')
        ->and($r->json('historico.0.valor'))->toEqual(30.0)
        ->and($r->json('financeiro_url'))->toBe('/financeiro/unificado?'.http_build_query(['lente' => 'receber', 'busca' => $nome]));
    // A busca do Financeiro acha o título pelo nome dela (cliente_descricao).
    expect(DB::table('fin_titulos')->where('business_id', $this->b98)->where('cliente_descricao', 'like', '%'.$nome.'%')->count())->toBe(1);
});

it('UC-ASSOCI-17 · com a flag desligada, assinatura que não é mensalidade continua sem título; a mensalidade lança (opção a)', function () {
    config(['recurringbilling.titulo_no_financeiro' => false]);
    assocmComo($this, $this->editor98);
    $associada = assocmAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    $outro = assocmContato($this->b98, (int) $this->editor98->id, 'Cliente Comum');

    // SUPERADMIN: plano comum da Cobrança Recorrente, sem nada de mensalidade, na empresa do teste.
    $plano = Modules\RecurringBilling\Models\Plan::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'slug' => 'plano-comum-'.uniqid(), 'name' => 'Plano Comum Fixture',
        'valor' => 50, 'ciclo' => 'mensal', 'trial_days' => 0, 'ativo' => true,
    ]);
    // SUPERADMIN: assinatura comum, na empresa do teste.
    $sub = Modules\RecurringBilling\Models\Subscription::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'plan_id' => $plano->id, 'contact_id' => $outro, 'status' => 'active',
        'start_date' => now()->toDateString(), 'next_due_date' => now()->toDateString(),
        'billing_anchor_date' => now()->toDateString(), 'payment_method' => 'pix', 'metadata' => [],
    ]);
    app(Modules\RecurringBilling\Services\InvoiceGeneratorService::class)->run($this->b98, now()->toDateString(), false, 0, [(int) $sub->id]);

    $fatura = DB::table('rb_invoices')->where('business_id', $this->b98)->where('subscription_id', $sub->id)->first();
    expect($fatura)->not->toBeNull();
    expect(DB::table('fin_titulos')->where('business_id', $this->b98)->where('origem_chave', 'recurring:'.$fatura->id)->count())->toBe(0)
        ->and(assocmTitulos($this->b98, $outro))->toHaveCount(0);

    // Controle positivo, mesma flag desligada: a mensalidade lança o título.
    app(MensalidadesDaAssociada::class)->gerar($associada);
    expect(assocmTitulos($this->b98, (int) $associada->contact_id))->toHaveCount(1);
});
it('UC-ASSOCI-18 · a página da associada (dossiê do paciente) traz a aba Mensalidade e a lista traz a contagem para os KPIs', function () {
    $associada = assocmAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    assocmComo($this, $this->editor98);
    app(MensalidadesDaAssociada::class)->gerar($associada);
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    $props = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao, 'X-Requested-With' => 'XMLHttpRequest'])
        ->get("/associacoes/associadas/{$associada->id}/dossie")->assertOk()->json('props');
    expect($props['mensalidade']['situacao'])->toBe('em_dia')
        ->and($props['mensalidade']['historico'])->toHaveCount(1)
        ->and($props['mensalidade']['financeiro_url'])->toStartWith('/financeiro/unificado?')
        ->and($props)->toHaveKey('portal');

    $c = $this->withHeaders([
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao, 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'Associacoes/Associadas', 'X-Inertia-Partial-Data' => 'contagem_mensalidade',
    ])->get('/associacoes/associadas?mensalidade=inadimplentes')->assertOk()->json('props.contagem_mensalidade');
    expect($c['todas'])->toBeGreaterThanOrEqual(1)->and($c['em_dia'])->toBeGreaterThanOrEqual(1);
});
/**
 * Reprodução determinística da mensalidade em dobro (CI 2026-12-06, run 47683419919).
 *
 * `gerar()` fatura quando o próximo vencimento está a até ANTECEDENCIA_DIAS (35) de hoje. A 1ª
 * chamada fatura o vencimento do mês e avança a assinatura um ciclo; a 2ª olha o vencimento SEGUINTE.
 * Com dia 10 num mês de 31 dias, de 6 a 10 o vencimento seguinte cai a ≤ 35 dias (06/12 → 10/01 =
 * 35), e a 2ª chamada fatura o mês seguinte: 2 faturas, 2 títulos. Antes do dia 6 (05/12 → 10/01 =
 * 36) não fatura — por isso a lane passou em 05/12 e caiu em 06/12. Não é intermitente: depende do
 * dia do calendário. Fuso da app (America/Sao_Paulo), o mesmo que `Carbon::today()` usa.
 */
function assocmGerarDuasVezesEm(string $instante, $t): int
{
    \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse($instante, config('app.timezone')));
    try {
        $associada = assocmAssociada($t->b98, (int) $t->a98->id, (int) $t->editor98->id);
        assocmComo($t, $t->editor98);
        $servico = app(MensalidadesDaAssociada::class);
        $servico->gerar($associada);
        $servico->gerar($associada);

        return assocmTitulos($t->b98, (int) $associada->contact_id)->count();
    } finally {
        \Illuminate\Support\Carbon::setTestNow();
    }
}

it('UC-ASSOCI-12 · gerar duas vezes em 06/12 (vencimento seguinte a 35 dias) não cria a mensalidade do mês seguinte', function () {
    expect(assocmGerarDuasVezesEm('2026-12-06 15:18:00', $this))->toBe(1);
});

it('UC-ASSOCI-12 · controle: gerar duas vezes em 05/12 (vencimento seguinte a 36 dias) mantém um título', function () {
    expect(assocmGerarDuasVezesEm('2026-12-05 15:18:00', $this))->toBe(1);
});
