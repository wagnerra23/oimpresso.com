<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Tests\Support;

use App\Transaction;
use App\User;
use App\Utils\ModuleUtil;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Sleep;
use Mockery;
use Modules\Financeiro\Services\TituloAutoService;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\ReconciliarCobrancaService;
use Tests\TestCase;

/**
 * Empresa fictícia 98 (vizinha 99) com banco falso, para os testes da US-FIN-097: conta, venda, cobrança e o
 * aviso de pago. Hoje é 15/06/2031. Nada sai para fora: pedido sem resposta combinada derruba o teste.
 */
final class CobrancaFicticia
{
    public readonly int $biz;

    public readonly int $vizinha;

    public readonly User $pessoa;

    public readonly int $contato;

    public function __construct(TestCase $t)
    {
        $t->travelTo('2031-06-15 09:00:00');
        Sleep::fake();
        Mail::fake();
        Notification::fake();
        Http::preventStrayRequests();
        $empresa = $t->seededTenant();
        $this->biz = (int) $empresa->id;
        $this->vizinha = (int) $t->seededSupportClientTenant()->id;
        config([
            'app.saas_owner_business_id' => 1,
            'paymentgateway.lancar_pagamento_na_venda' => true,
            'recurringbilling.titulo_no_financeiro' => true,
            'inertia.ssr.enabled' => false, // a página é conferida pelos dados, sem o servidor de desenho
        ]);
        $pacote = Mockery::mock(ModuleUtil::class)->makePartial();
        $pacote->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
        app()->instance(ModuleUtil::class, $pacote);
        $this->pessoa = $t->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.contas_receber.view',
            'financeiro.contas_receber.baixar', 'recurringbilling.access', 'recurringbilling.subscriptions.manage',
            'recurringbilling.invoices.charge'], $empresa);
        $this->contato = (int) DB::table('contacts')->insertGetId([
            'business_id' => $this->biz, 'type' => 'customer', 'name' => 'Cliente fictício '.uniqid(), 'mobile' => '',
            'email' => 'cof'.uniqid().'@example.test', 'contact_id' => 'COF-'.uniqid(), 'tax_number' => '1'.random_int(1000000000, 9999999999),
            'address_line_1' => 'Rua Ficticia 1', 'zip_code' => '88700000', 'city' => 'Tubarao', 'state' => 'SC',
            'created_by' => $this->pessoa->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('payment_gateway_credentials')->where('business_id', $this->biz)->update(['ativo' => false]);
        DB::table('fin_contas_bancarias')->where('business_id', $this->biz)
            ->update(['ativo_para_boleto' => false, 'payment_gateway_credential_id' => null]);
    }

    /** @return array<string, int> a sessão de quem usa a tela */
    public function sessao(): array
    {
        return ['user.business_id' => $this->biz, 'business.id' => $this->biz];
    }

    public function credencial(string $banco, ?int $biz = null): PaymentGatewayCredential
    {
        $biz ??= $this->biz;
        $cred = PaymentGatewayCredential::withoutGlobalScopes()->updateOrCreate(
            ['business_id' => $biz, 'gateway_key' => $banco, 'ambiente' => 'sandbox'],
            ['ativo' => true, 'nome_display' => 'Teste '.$banco, 'config_json' => ['client_id' => 'fake', 'client_secret' => 'fake',
                'api_key' => 'fake', 'secret_key' => 'fake', 'webhook_token' => 'tok', 'webhook_secret' => 'seg']],
        );
        $account = (int) DB::table('accounts')->insertGetId(['business_id' => $biz, 'name' => 'Conta '.uniqid(), 'account_number' => 'COF',
            'created_by' => $this->pessoa->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('payment_gateway_credentials')->where('id', $cred->id)->update(['conta_bancaria_id' => $account]);
        DB::table('fin_contas_bancarias')->insert(['business_id' => $biz, 'account_id' => $account, 'banco_codigo' => '077', 'agencia' => '0001',
            'carteira' => '112', 'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist: fixture
            'beneficiario_razao_social' => 'Teste', 'ativo_para_boleto' => true, 'payment_gateway_credential_id' => $cred->id,
            'created_at' => now(), 'updated_at' => now()]);

        return $cred->refresh();
    }

    public function contaBancaria(PaymentGatewayCredential $cred): int
    {
        return (int) DB::table('fin_contas_bancarias')->where('payment_gateway_credential_id', $cred->id)->value('id');
    }

    /** @param array<string, mixed> $extra */
    public function titulo(string $valor, array $extra = []): int
    {
        return (int) DB::table('fin_titulos')->insertGetId(array_merge([
            'business_id' => $this->biz, 'numero' => 'COF'.substr(uniqid(), -9), 'tipo' => 'receber', 'status' => 'aberto',
            'cliente_id' => $this->contato, 'cliente_descricao' => 'Cliente fictício', 'valor_total' => $valor, 'valor_aberto' => $valor,
            'moeda' => 'BRL', 'emissao' => '2031-06-01', 'vencimento' => '2031-06-10', 'competencia_mes' => '2031-06',
            'origem' => 'manual', 'created_by' => $this->pessoa->id, 'created_at' => now(), 'updated_at' => now(),
        ], $extra));
    }

    /** @return array{0: int, 1: int} a venda final a receber e a conta dela no Financeiro */
    public function venda(string $total): array
    {
        $venda = (int) DB::table('transactions')->insertGetId([
            'business_id' => $this->biz, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'contact_id' => $this->contato,
            'invoice_no' => 'COF-'.uniqid(), 'transaction_date' => now(), 'total_before_tax' => $total, 'final_total' => $total,
            'created_by' => $this->pessoa->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $titulo = app(TituloAutoService::class)->sincronizarDeVenda(Transaction::withoutGlobalScopes()->findOrFail($venda));

        return [$venda, (int) $titulo?->getKey()];
    }

    /** @param array<string, mixed> $extra */
    public function cobranca(PaymentGatewayCredential $cred, ?string $origem, ?int $origemId, int $centavos, array $extra = []): Cobranca
    {
        return Cobranca::withoutGlobalScopes()->findOrFail(DB::table('cobrancas')->insertGetId(array_merge([
            'business_id' => $this->biz, 'payment_gateway_credential_id' => $cred->id, 'gateway_external_id' => 'ext-'.uniqid(),
            'tipo' => 'boleto', 'status' => 'emitida', 'valor_centavos' => $centavos, 'vencimento' => '2031-06-10', 'contact_id' => $this->contato,
            'descricao' => 'Teste', 'origem_type' => $origem, 'origem_id' => $origemId, 'idempotency_key' => uniqid('cof-', true),
            'created_at' => now(), 'updated_at' => now(),
        ], $extra)));
    }

    /** O banco avisou: o caminho único por onde todo aviso passa, sem sessão. */
    public function pagar(Cobranca $c, int $centavos, string $em = '2031-06-15'): void
    {
        session()->flush();
        app(ReconciliarCobrancaService::class)->marcarPaga($c, $this->biz, $centavos, new DateTimeImmutable($em), 'boleto');
    }

    public function conta(int $titulo): object
    {
        return DB::table('fin_titulos')->where('id', $titulo)->first();
    }

    /** Dinheiro que entrou nas contas dadas: principal + juros + multa − desconto. @param list<int> $titulos */
    public function recebido(array $titulos): float
    {
        return (float) DB::table('fin_titulo_baixas')->where('business_id', $this->biz)->whereIn('titulo_id', $titulos)
            ->selectRaw('COALESCE(SUM(valor_baixa + juros + multa - desconto), 0) AS r')->value('r');
    }

    public function pendencia(int $cobranca): ?object
    {
        return DB::table('fin_pagamentos_sem_destino')->where('business_id', $this->biz)->where('cobranca_id', $cobranca)->first();
    }

    public function situacaoDaVenda(int $venda): string
    {
        return (string) DB::table('transactions')->where('id', $venda)->value('payment_status');
    }
}
