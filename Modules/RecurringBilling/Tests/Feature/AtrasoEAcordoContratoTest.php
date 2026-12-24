<?php

declare(strict_types=1);

// @covers-us US-RB-072

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\RecurringBilling\Events\InvoicePaid;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Services\AcordoDeDivida;
use Modules\RecurringBilling\Services\BloqueioPorAtraso;
use Modules\RecurringBilling\Services\FaturaEmAberto;
use Modules\RecurringBilling\Services\NumerosDosContratos;
use Modules\RecurringBilling\Services\RotinaDosContratos;
use Modules\RecurringBilling\Tests\Feature\Concerns\ContratoFicticio;

uses(Tests\TestCase::class, DatabaseTransactions::class, ContratoFicticio::class);

/** UC-RBCTR-15..17 e 23 — atraso, bloqueio, acordo e encargos. A empresa do cliente é o tenant 99, achada pelo CNPJ fictício. */
beforeEach(function () {
    $this->prepararCarteira();
    $this->cnpj = '11.222.333/0001-81'; // pii-allowlist — CNPJ fictício de documentação
    DB::table('business')->where('id', $this->vizinho)->update(['cnpj' => $this->cnpj, 'officeimpresso_bloqueado' => 0]);
    config(['officeimpresso.mensalidade_business_id' => $this->biz]);
    $this->devedor = fn (string $desde) => tap($this->contrato(['contact_id' => $this->cliente(['tax_number' => '11222333000181'])]), fn ($s) => $this->fatura($s, $desde));
    $this->bloqueada = fn (): bool => (bool) DB::table('business')->where('id', $this->vizinho)->value('officeimpresso_bloqueado');
    $this->pagar = function ($s): void {
        foreach (Invoice::query()->where('subscription_id', $s->id)->emAtraso()->get() as $f) {
            $f->update(['status' => 'paid', 'pago_em' => now()]);
            event(new InvoicePaid(businessId: $this->biz, invoiceRef: $f->numero_documento, valor: (float) $f->valor, paidAt: now()->toDateString()));
        }
    };
});
afterEach(fn () => Carbon::setTestNow());

it('UC-RBCTR-15 · passou do prazo bloqueia; dentro do prazo não; pagou, desbloqueia na hora', function () {
    $this->ligar(['bloqueio'], ['dias_para_bloquear' => 15]);
    $s = ($this->devedor)('2030-12-26');
    $rotina = app(RotinaDosContratos::class);
    // A tela avisa a data em que a rotina vai mesmo bloquear.
    expect(app(\Modules\RecurringBilling\Services\BloqueioPorAtraso::class)->lista($this->biz)[0]['bloqueia_em'])->toBe('2031-01-11');
    expect($rotina->rodar($this->biz)['bloqueados'])->toBe(0)->and(($this->bloqueada)())->toBeFalse();
    Carbon::setTestNow('2031-01-11 09:00:00');
    expect($rotina->rodar($this->biz)['bloqueados'])->toBe(1)->and(($this->bloqueada)())->toBeTrue()
        ->and($rotina->rodar($this->biz)['bloqueados'])->toBe(0);
    ($this->pagar)($s);
    expect(($this->bloqueada)())->toBeFalse()->and(DB::table('rb_bloqueios')->where('business_id', $this->biz)->value('liberado_por'))->toBe('pagamento');
});

it('UC-RBCTR-15 · desligada, em outra empresa, sem CNPJ ou bloqueada à mão: não mexe', function () {
    ($this->devedor)('2030-10-01');
    $b = app(BloqueioPorAtraso::class);
    expect($b->rodar($this->biz))->toBe(['bloqueados' => 0, 'liberados' => 0]);

    // Uma empresa comum do oimpresso não alcança a licença de ninguém, mesmo com a função ligada.
    config(['officeimpresso.mensalidade_business_id' => 1]);
    $this->ligar(['bloqueio']);
    expect($b->rodar($this->biz)['bloqueados'])->toBe(0)->and(($this->bloqueada)())->toBeFalse();

    config(['officeimpresso.mensalidade_business_id' => $this->biz]);
    DB::table('business')->where('id', $this->vizinho)->update(['officeimpresso_bloqueado' => 1]);
    expect($b->rodar($this->biz))->toBe(['bloqueados' => 0, 'liberados' => 0])->and(($this->bloqueada)())->toBeTrue()
        ->and(collect($b->lista($this->biz))->pluck('situacao')->all())->toBe(['bloqueado_a_mao']);

    DB::table('business')->where('id', $this->vizinho)->update(['cnpj' => null, 'officeimpresso_bloqueado' => 0]);
    expect($b->rodar($this->biz)['bloqueados'])->toBe(0)->and(collect($b->lista($this->biz))->pluck('situacao')->all())->toBe(['sem_empresa']);
});

it('UC-RBCTR-15 · desbloqueio de confiança vale poucos dias, uma vez por atraso, e bloqueia de novo', function () {
    $this->ligar(['bloqueio'], ['dias_para_bloquear' => 15, 'dias_de_confianca' => 3]);
    $s = ($this->devedor)('2030-12-01');
    $b = app(BloqueioPorAtraso::class);
    $b->rodar($this->biz);
    expect($b->confiar($this->biz, (int) $s->contact_id, 'Fulano'))->toBe('2031-01-13')->and(($this->bloqueada)())->toBeFalse();
    Carbon::setTestNow('2031-01-13 09:00:00');
    expect($b->rodar($this->biz)['bloqueados'])->toBe(0);
    Carbon::setTestNow('2031-01-14 09:00:00');
    expect($b->rodar($this->biz)['bloqueados'])->toBe(1)->and(($this->bloqueada)())->toBeTrue()
        ->and(fn () => $b->confiar($this->biz, (int) $s->contact_id, 'Fulano'))->toThrow(DomainException::class, 'já teve');
});

it('UC-RBCTR-16 · multa e juros do atraso entram na próxima fatura, uma vez', function () {
    $this->ligar(['encargos', 'itens'], ['multa_percentual' => 2, 'juros_ao_mes' => 1]);
    $s = $this->contrato();
    $id = $this->fatura($s, '2030-12-26', ['valor' => '300.00']);
    // 15 dias: 2% de 300 = 6,00; 1% ao mês × 15/30 = 1,50.
    expect(app(FaturaEmAberto::class)->encargos($this->biz, Invoice::query()->findOrFail($id)))->toBe(['dias' => 15, 'multa' => 600, 'juros' => 150, 'total' => 750]);
    ($this->pagar)($s);
    $f = Invoice::query()->findOrFail($id);
    event(new InvoicePaid(businessId: $this->biz, invoiceRef: $f->numero_documento, valor: 300.0, paidAt: '2031-01-10'));
    $this->gerar('2031-01-20');
    expect($this->faturas($s)[1])->toBe(['2031-01-20', '107.50']);
});

it('UC-RBCTR-16 · pago em dia, ou com a função desligada, não tem encargo', function () {
    $s = $this->contrato();
    $f = Invoice::query()->findOrFail($this->fatura($s, '2030-12-26'));
    expect(app(FaturaEmAberto::class)->encargos($this->biz, $f)['total'])->toBe(0);
    $this->ligar(['encargos']);
    expect(app(FaturaEmAberto::class)->encargos($this->biz, $f, Carbon::parse('2030-12-26'))['total'])->toBe(0);
});

it('UC-RBCTR-17 · acordo junta as vencidas em parcelas que somam o total, cancela as originais e desbloqueia', function () {
    config(['recurringbilling.titulo_no_financeiro' => true, 'app.saas_owner_business_id' => 1]);
    $this->ligar(['acordo', 'bloqueio', 'encargos'], ['multa_percentual' => 2, 'juros_ao_mes' => 0]);
    $s = ($this->devedor)('2030-10-20');
    $f1 = (int) DB::table('rb_invoices')->where('subscription_id', $s->id)->value('id');
    $f2 = $this->fatura($s, '2030-11-20');
    app(BloqueioPorAtraso::class)->rodar($this->biz);
    $a = app(AcordoDeDivida::class);
    $previa = $a->simular($this->biz, [$f1, $f2], 3, '2031-01-31', 10.0);
    // 200,00 + 2% = 204,00 - 10% = 183,60 em 3: 61,20 cada.
    expect($previa)->toMatchArray(['divida' => 20000, 'encargos' => 400, 'desconto' => 2040, 'total' => 18360])
        ->and($previa['parcelas'])->toBe([['vencimento' => '2031-01-31', 'centavos' => 6120], ['vencimento' => '2031-02-28', 'centavos' => 6120], ['vencimento' => '2031-03-31', 'centavos' => 6120]]);
    expect($a->fechar($this->biz, [$f1, $f2], 3, '2031-01-31', 10.0, $this->usuario)['nao_canceladas'])->toBe([])
        ->and($this->faturas($s))->toBe([['2031-01-31', '61.20'], ['2031-02-28', '61.20'], ['2031-03-31', '61.20']])
        ->and(DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'recurring')->where('status', '!=', 'cancelado')->sum('valor_total'))->toEqual(183.60);
    app(RotinaDosContratos::class)->rodar($this->biz);
    expect(($this->bloqueada)())->toBeFalse()
        ->and(fn () => $a->fechar($this->biz, [$f1, $f2], 2, '2031-01-31'))->toThrow(DomainException::class);
    // A parcela do acordo não segura a mensalidade do mesmo mês.
    $this->gerar('2031-01-20');
    expect($this->faturas($s)[0])->toBe(['2031-01-20', '100.00']);
});

it('UC-RBCTR-17 · parcela vencida além do prazo quebra o acordo: o que falta volta como dívida antiga', function () {
    $this->ligar(['acordo'], ['dias_para_quebrar_acordo' => 5]);
    $s = ($this->devedor)('2030-10-20');
    $f = (int) DB::table('rb_invoices')->where('subscription_id', $s->id)->value('id');
    app(AcordoDeDivida::class)->fechar($this->biz, [$f], 2, '2031-01-15');
    DB::table('rb_invoices')->where('numero_documento', 'like', 'AC-%-1')->where('business_id', $this->biz)->update(['status' => 'paid', 'pago_em' => '2031-01-15']);
    $rotina = app(RotinaDosContratos::class);
    Carbon::setTestNow('2031-02-20 09:00:00');
    expect($rotina->rodar($this->biz)['acordos_quebrados'])->toBe(0);
    Carbon::setTestNow('2031-02-21 09:00:00');
    expect($rotina->rodar($this->biz)['acordos_quebrados'])->toBe(1)->and($rotina->rodar($this->biz)['acordos_quebrados'])->toBe(0)
        ->and($this->faturas($s))->toBe([['2030-10-20', '50.00'], ['2031-01-15', '50.00']])
        ->and(DB::table('rb_acordos')->where('business_id', $this->biz)->value('status'))->toBe('quebrado');
});

it('UC-RBCTR-17 · acordo pago até o fim fica cumprido; de dois clientes ou de fatura em dia é recusado', function () {
    $this->ligar(['acordo']);
    $s = ($this->devedor)('2030-10-20');
    $f = (int) DB::table('rb_invoices')->where('subscription_id', $s->id)->value('id');
    $a = app(AcordoDeDivida::class);
    $outro = $this->fatura($this->contrato(), '2030-10-20');
    $emDia = $this->fatura($s, '2031-01-20');
    foreach ([[$f, $outro], [$f, $emDia], []] as $ids) {
        expect(fn () => $a->simular($this->biz, $ids, 2, '2031-01-15'))->toThrow(DomainException::class);
    }
    expect(fn () => $a->simular($this->vizinho, [$f], 2, '2031-01-15'))->toThrow(DomainException::class);
    $a->fechar($this->biz, [$f], 1, '2031-01-15');
    DB::table('rb_invoices')->where('metadata->tipo', 'acordo')->where('business_id', $this->biz)->update(['status' => 'paid']);
    expect(app(RotinaDosContratos::class)->rodar($this->biz)['acordos_cumpridos'])->toBe(1);
});

it('UC-RBCTR-23 · quem deve, quanto, desde quando, por faixa de dias, só desta empresa', function () {
    $a = $this->contrato(['contact_id' => $this->cliente(['name' => 'Ana ficticia'])]);
    $b = $this->contrato(['contact_id' => $this->cliente(['name' => 'Beto ficticio'])]);
    $this->fatura($a, '2031-01-05');
    $this->fatura($a, '2030-10-01', ['valor' => '50.00']);
    $this->fatura($b, '2030-12-01', ['valor' => '70.00']);
    $this->fatura($b, '2031-01-10');
    $this->fatura($b, '2030-12-02', ['status' => 'paid']);
    $this->fatura($this->contrato([], $this->vizinho), '2030-10-01');
    $r = app(NumerosDosContratos::class)->atrasados($this->biz, Carbon::today());
    expect(array_map(fn ($c) => [$c['cliente'], $c['desde'], $c['dias'], $c['centavos']], $r['clientes']))->toBe([['Ana ficticia', '2030-10-01', 101, 15000], ['Beto ficticio', '2030-12-01', 40, 7000]])
        ->and($r['faixas']['31 a 60'])->toBe(['clientes' => 1, 'centavos' => 7000])->and($r['faixas']['mais de 90'])->toBe(['clientes' => 1, 'centavos' => 15000]);
});
