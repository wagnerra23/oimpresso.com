<?php

declare(strict_types=1);

// @covers-uc UC-JUNICA-82 — a mensalidade vencida entra na cobrança da Jana pelo mesmo caminho dos títulos.

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\Fontes\CobrancaVencidosFonte;
use Modules\RecurringBilling\Services\InvoiceGeneratorService;

uses(Tests\TestCase::class);

/**
 * A fatura recorrente vencida chega ao assunto "Cobrança" da tela única SEM código novo: com
 * `recurringbilling.titulo_no_financeiro` ligado (só neste teste; em produção é decisão [W]), a fatura vira
 * título `recurring:{fatura}` (US-RB-058) e a fonte `cobrar_cliente` do motor, que lê títulos a receber
 * vencidos, já a cobra. Mensagem e 2ª via seguem no cartão de decisão, com o sim da pessoa.
 *
 * Conta à mão: assinatura de R$ 312,45 vencendo em 10/06/2031; no ciclo de 20/06/2031 o título está 10 dias
 * vencido → cartão "Cobrar <cliente>" com R$ 312,45 em jogo e o título dentro. Tenant 98, vizinho 99
 * (ADR 0358). Transação desfeita no fim.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Schema real do RecurringBilling, do Financeiro e do motor (MySQL).');
    }
    if (! Schema::hasColumn('fin_titulos', 'origem_chave')) {
        $this->markTestSkipped('fin_titulos.origem_chave ausente — rode migrate.');
    }

    DB::beginTransaction();
    $this->biz = (int) $this->seededTenant()->id;
    $this->vizinho = (int) $this->seededSupportClientTenant()->id;
    config(['recurringbilling.titulo_no_financeiro' => true, 'app.saas_owner_business_id' => 1]);
});

afterEach(function () {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

/** Assinatura mensal de R$ 312,45 vencendo em 2031-06-10, fatura gerada, cliente com celular fictício. Devolve [contato, fatura]. */
function fvcFaturaGerada(int $biz, string $celular = '11987654321'): array
{
    $autor = (int) DB::table('users')->where('business_id', $biz)->orderBy('id')->value('id');
    $contato = (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer',
        'name' => 'Mensalista '.uniqid(), 'mobile' => $celular, 'contact_id' => 'FVC-'.uniqid(),
        'created_by' => $autor, 'created_at' => now(), 'updated_at' => now()]);
    $sub = (int) DB::table('rb_subscriptions')->insertGetId(['business_id' => $biz, 'plan_id' => null,
        'contact_id' => $contato, 'status' => 'active', 'start_date' => '2031-05-10', 'next_due_date' => '2031-06-10',
        'billing_anchor_date' => '2031-06-10', 'metadata' => json_encode(['valor' => '312.45', 'ciclo' => 'mensal']),
        'created_at' => now(), 'updated_at' => now()]);
    app(InvoiceGeneratorService::class)->run($biz, '2031-06-10', false, 0, [$sub]);

    return [$contato, DB::table('rb_invoices')->where('business_id', $biz)->where('subscription_id', $sub)->first()];
}

/** @return list<Candidata> */
function fvcCobrancas(int $biz): array
{
    $ctx = new ContextoDoCiclo($biz, CarbonImmutable::parse('2031-06-20'), (array) config('projectmgmt.motor', []), null, 50000.0);

    return app(CobrancaVencidosFonte::class)->candidatas($ctx);
}

/** O cartão de cobrança do cliente, se houver. @param  list<Candidata>  $candidatas */
function fvcDoCliente(array $candidatas, int $contato): ?Candidata
{
    foreach ($candidatas as $c) {
        if (($c->explicacao['cliente_id'] ?? null) === $contato) {
            return $c;
        }
    }

    return null;
}

it('UC-JUNICA-82 [T0]: a fatura recorrente vencida vira cartão de cobrança do cliente, com o valor da fatura', function () {
    [$contato, $fatura] = fvcFaturaGerada($this->biz);
    $titulo = DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem_chave', 'recurring:'.$fatura->id)->first();

    $c = fvcDoCliente(fvcCobrancas($this->biz), $contato);

    expect($titulo)->not->toBeNull()
        ->and($c)->not->toBeNull()
        ->and($c->acaoTipo)->toBe('cobrar_cliente')
        ->and($c->assunto())->toBe('cliente:'.$contato)
        ->and(array_keys($c->explicacao['titulos']))->toBe([(int) $titulo->id])
        ->and((string) $fatura->valor)->toBe('312.45')       // caminho 1: a fatura
        ->and($c->rsEmJogo)->toBe(312.45)                    // caminho 2: o cartão
        ->and($c->explicacao['maior_atraso_dias'])->toBe(10);
});

it('UC-JUNICA-82 [T0]: a cobrança da empresa 99 não vê a mensalidade da 98', function () {
    [$contato] = fvcFaturaGerada($this->biz);

    expect(fvcCobrancas($this->biz))->not->toBe([])
        ->and(fvcDoCliente(fvcCobrancas($this->vizinho), $contato))->toBeNull();
});

it('UC-JUNICA-82: com a flag desligada (o padrão de produção) a fatura não vira título e não entra na cobrança', function () {
    config(['recurringbilling.titulo_no_financeiro' => false]);
    [$contato] = fvcFaturaGerada($this->biz);

    expect(fvcDoCliente(fvcCobrancas($this->biz), $contato))->toBeNull();
});

it('UC-JUNICA-82: mensalista sem celular fica na conferência das cobranças, como qualquer título', function () {
    [$contato, $fatura] = fvcFaturaGerada($this->biz, '');
    $titulo = (int) DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem_chave', 'recurring:'.$fatura->id)->value('id');

    expect(fvcDoCliente(fvcCobrancas($this->biz), $contato))->toBeNull()
        ->and(app(\Modules\Forja\Services\Motor\ConferenciaDeCobrancas::class)->idsBloqueados($this->biz, CarbonImmutable::parse('2031-06-20')))->toHaveKey($titulo);
});
