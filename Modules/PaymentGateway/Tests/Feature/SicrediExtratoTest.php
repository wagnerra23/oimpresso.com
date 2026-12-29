<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Http\Controllers\ConciliacaoController;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Drivers\SicrediApiDriver;
use Modules\RecurringBilling\Jobs\SyncBankStatementsJob;
use Modules\RecurringBilling\Services\Banking\Drivers\SicrediStatementDriver;
use Tests\Support\WithSeededTenant;

/**
 * Boletos liquidados do Sicredi entram em `fin_extrato_lancamentos`, a tabela que a Conciliação
 * do Financeiro lê, pelo mesmo `SyncBankStatementsJob` diário do Inter, do C6 e da Cora.
 *
 * Valor (regra mestre — dupla prova): o Sicredi manda `valorLiquidado` em REAIS, como número ou
 * texto. Caminho (a): a linha gravada (`tipo` + `valor`). Caminho (b): o valor com sinal que a
 * própria Conciliação monta (`normalizeApi`). Boleto de 1500,00 pago com juros por 1530,75 →
 * +1530.75; boleto pago por "320,40" → +320.40. Tudo é entrada: a API de Cobrança não traz saída.
 *
 * Tenant 98 (ADR 0358); adversário 99. Nunca biz=4, nunca biz=1.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('fin_extrato_lancamentos')) {
        $this->markTestSkipped('Schema MySQL ausente — roda na lane do PaymentGateway.');
    }
    try {
        $this->biz = (int) $this->seededTenant()->id;
        $this->outra = (int) $this->seededSupportClientTenant()->id;
    } catch (\Throwable $e) {
        $this->markTestSkipped('Tenant de teste ausente: ' . $e->getMessage());
    }

    $this->config = [
        'x_api_key' => 'chave-teste', 'codigo_acesso' => 'teste123',
        'cooperativa' => '6789', 'posto' => '03', 'codigo_beneficiario' => '12345',
    ];

    $this->contaSicredi = function (int $biz, string $ambiente = 'production'): int {
        $accountId = DB::table('accounts')->insertGetId([
            'business_id' => $biz, 'name' => 'PEST-SICREDI-' . uniqid(), 'account_number' => '748',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        PaymentGatewayCredential::withoutGlobalScopes()->create([
            'business_id' => $biz, 'gateway_key' => 'sicredi_api', 'ambiente' => $ambiente, 'ativo' => true,
            'nome_display' => "Sicredi {$ambiente}", 'conta_bancaria_id' => $accountId,
            'config_json' => $this->config,
        ]);

        return (int) DB::table('fin_contas_bancarias')->insertGetId([
            'business_id' => $biz, 'account_id' => $accountId, 'banco_codigo' => '748',
            'agencia' => '6789', 'carteira' => '1',
            'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist — CNPJ fixture de teste (nao-PII real)
            'beneficiario_razao_social' => 'Teste Sicredi',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    };

    $u = (string) random_int(100000, 999999);
    $this->pagoComJuros = ['nossoNumero' => "261{$u}", 'seuNumero' => 'A1', 'dataPagamento' => '2027-01-11',
        'valor' => 1500.00, 'valorLiquidado' => 1530.75, 'jurosLiquido' => 30.75, 'tipoLiquidacao' => 'COMPE'];
    // Pix de sábado, informado pelo Sicredi no dia útil seguinte: vale a dataPagamento.
    $this->pixSabado = ['nossoNumero' => "262{$u}", 'seuNumero' => 'A2', 'dataPagamento' => '2027-01-09',
        'valor' => '320,40', 'valorLiquidado' => '320,40', 'tipoLiquidacao' => 'PIX'];

    $this->fakeSicredi = fn (array $items) => Http::fake([
        '*/auth/openapi/token'                         => Http::response(['access_token' => 'sicredi-jwt'], 200),
        '*/cobranca/boleto/v1/boletos/liquidados/dia*' => Http::response(['items' => $items, 'hasNext' => false], 200),
    ]);
});

function sicrediValorNaConciliacao(int $linhaId): float
{
    $linha = DB::table('fin_extrato_lancamentos')->where('id', $linhaId)->first();
    $ref = new ReflectionMethod(ConciliacaoController::class, 'normalizeApi');
    $ref->setAccessible(true);

    return (float) $ref->invoke(new ConciliacaoController(), $linha)['valor'];
}

it('o sync diário grava os boletos liquidados do Sicredi como entrada, em reais, lidos igual pela Conciliação, sem duplicar', function () {
    $conta = ($this->contaSicredi)($this->biz);
    // A mesma resposta para todos os dias consultados: o mesmo boleto não pode virar duas linhas.
    ($this->fakeSicredi)([$this->pagoComJuros, $this->pixSabado]);

    (new SyncBankStatementsJob($conta))->handle();
    (new SyncBankStatementsJob($conta))->handle(); // re-sync: mesmas chaves, nada novo

    $linhas = DB::table('fin_extrato_lancamentos')->where('conta_bancaria_id', $conta)->orderBy('data')->get();
    expect($linhas)->toHaveCount(2);

    [$pix, $compe] = [$linhas[0], $linhas[1]];
    // Caminho (a): o que foi gravado.
    expect($compe->tipo)->toBe('C')->and((float) $compe->valor)->toBe(1530.75)->and($compe->data)->toBe('2027-01-11')
        ->and($compe->idempotency_key)->toBe("sicredi:{$this->pagoComJuros['nossoNumero']}:2027-01-11");
    expect($pix->tipo)->toBe('C')->and((float) $pix->valor)->toBe(320.40)->and($pix->data)->toBe('2027-01-09')
        ->and($pix->descricao)->toContain('PIX');
    // Caminho (b): o valor com sinal que a tela de Conciliação monta.
    expect(sicrediValorNaConciliacao((int) $compe->id))->toBe(1530.75)
        ->and(sicrediValorNaConciliacao((int) $pix->id))->toBe(320.40);
});

it('credencial de homologação não alimenta o extrato da conta', function () {
    $conta = ($this->contaSicredi)($this->biz, 'sandbox');
    ($this->fakeSicredi)([$this->pagoComJuros]);

    (new SyncBankStatementsJob($conta))->handle();

    expect(DB::table('fin_extrato_lancamentos')->where('conta_bancaria_id', $conta)->count())->toBe(0);
    Http::assertNothingSent();
});

it('consulta cada dia no formato DD/MM/AAAA, com os dados da conta, e segue as páginas enquanto hasNext', function () {
    ($this->contaSicredi)($this->biz);
    $cred = PaymentGatewayCredential::withoutGlobalScopes()->where('business_id', $this->biz)->where('gateway_key', 'sicredi_api')->sole();
    Http::fake([
        '*/auth/openapi/token' => Http::response(['access_token' => 'sicredi-jwt'], 200),
        '*/cobranca/boleto/v1/boletos/liquidados/dia*' => Http::sequence()
            ->push(['items' => [$this->pagoComJuros], 'hasNext' => true], 200)
            ->push(['items' => [$this->pixSabado], 'hasNext' => 'false'], 200),
    ]);

    $itens = app(SicrediApiDriver::class)->liquidados($cred, new DateTimeImmutable('2027-01-11'), new DateTimeImmutable('2027-01-11'));

    expect($itens)->toHaveCount(2);
    $consultas = collect(Http::recorded())->map(fn ($p) => $p[0])
        ->filter(fn (HttpRequest $r) => str_contains($r->url(), '/liquidados/dia'))
        ->values();
    expect($consultas)->toHaveCount(2)
        ->and($consultas[0]->url())->toStartWith('https://api-parceiro.sicredi.com.br/cobranca/boleto/v1/boletos/liquidados/dia')
        ->and($consultas[0]['dia'])->toBe('11/01/2027')
        ->and($consultas[0]['codigoBeneficiario'])->toBe('12345')
        ->and($consultas[0]->hasHeader('cooperativa', '6789'))->toBeTrue()
        ->and($consultas[0]->hasHeader('posto', '03'))->toBeTrue()
        ->and(isset($consultas[0]['pagina']))->toBeFalse()
        ->and((int) $consultas[1]['pagina'])->toBe(1);
});

it('converte o valor em reais vindo como número ou texto', function () {
    expect(SicrediStatementDriver::reais(1530.75))->toBe(1530.75)
        ->and(SicrediStatementDriver::reais('150.50'))->toBe(150.5)
        ->and(SicrediStatementDriver::reais('1.234,56'))->toBe(1234.56)
        ->and(SicrediStatementDriver::reais('320,40'))->toBe(320.4)
        ->and(SicrediStatementDriver::reais(100))->toBe(100.0)
        ->and(SicrediStatementDriver::reais('abc'))->toBe(0.0);
});

it('[T0] o sync de uma conta da empresa 98 grava só nela, com o business_id dela', function () {
    $c98 = ($this->contaSicredi)($this->biz);
    $c99 = ($this->contaSicredi)($this->outra);
    ($this->fakeSicredi)([$this->pagoComJuros]);

    (new SyncBankStatementsJob($c98))->handle();

    expect((int) DB::table('fin_extrato_lancamentos')->where('conta_bancaria_id', $c98)->value('business_id'))->toBe($this->biz)
        ->and(DB::table('fin_extrato_lancamentos')->where('conta_bancaria_id', $c99)->count())->toBe(0);
});
