<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Business;
use App\User;
use Illuminate\Support\Facades\DB;

/**
 * Loja fictícia (98) e vizinha (99) para os casos de cliente que compra a prazo: venda, recebimento no
 * Financeiro, recebimento da dívida e devolução, sempre pelas rotas que as telas chamam.
 */
final class ClienteDaLojaFixture
{
    public Business $empresa;

    public Business $vizinha;

    public int $biz;

    public int $loc;

    public User $vendedora;

    public User $gerente;

    private EstoqueProduto $produto;

    private ?int $banco = null;

    public function __construct(private readonly object $t)
    {
        $this->empresa = $t->seededTenant();
        $this->vizinha = $t->seededSupportClientTenant();
        $this->biz = (int) $this->empresa->id;
        expect($this->biz)->toBe(98);
        $this->loc = EstoqueFixture::locationId($this->biz, '-VLOJ');
        $this->produto = EstoqueFixture::singleProduct($this->biz);
        $this->darEntrada(100);
        // Formas de pagamento habilitadas na loja: o reembolso ao cliente só oferece essas.
        DB::table('business_locations')->where('id', $this->loc)
            ->update(['default_payment_accounts' => json_encode(['cash' => ['is_enabled' => 1, 'account' => null]])]);
        $this->vendedora = $t->usuarioComPermissoes([
            'sell.create', 'sell.view', 'sell.update', 'direct_sell.view', 'direct_sell.update', 'sell.payments', 'access_sell_return', 'access_all_locations',
        ], $this->empresa);
        $this->gerente = $t->usuarioComPermissoes([
            'customer.create', 'customer.view', 'customer.update', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar',
            'commission_agent.view', 'sales_representative.view', 'access_all_locations',
        ], $this->empresa);
    }

    /** Estoque inicial com o lote que a venda consome (sem ele, a venda é recusada por falta de compra). */
    private function darEntrada(int $qtd): void
    {
        EstoqueFixture::setStock($this->produto, 0, $this->loc, $qtd);
        $entrada = (int) DB::table('transactions')->insertGetId([
            'business_id' => $this->biz, 'location_id' => $this->loc, 'type' => 'opening_stock', 'status' => 'received', 'payment_status' => 'paid',
            'transaction_date' => now()->subYears(3), 'final_total' => $qtd * 10, 'total_before_tax' => $qtd * 10,
            'created_by' => EstoqueFixture::userId($this->biz), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('purchase_lines')->insert([
            'transaction_id' => $entrada, 'product_id' => $this->produto->productId, 'variation_id' => $this->produto->variations[0]['variation_id'],
            'quantity' => $qtd, 'pp_without_discount' => 10, 'purchase_price' => 10, 'purchase_price_inc_tax' => 10, 'item_tax' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Entra como a pessoa, com a sessão que o login monta para uma empresa brasileira. */
    public function como(User $user): void
    {
        $business = Business::findOrFail($user->business_id);
        $business->date_format = 'd/m/Y';
        $business->time_format = 24;
        $this->t->flushHeaders();
        $this->t->actingAs($user);
        session([
            'user' => ['id' => (int) $user->id, 'business_id' => (int) $user->business_id], 'business' => $business,
            'currency' => ['id' => (int) $business->currency_id, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
        ]);
    }

    /** Administrador da empresa (papel `Admin#98`): a alçada de dono ou gerente. */
    public function admin(): User
    {
        $user = $this->t->usuarioComPermissoes([], $this->empresa);
        $papel = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Admin#'.$this->biz, 'guard_name' => 'web'], ['business_id' => $this->biz]);
        $user->assignRole($papel);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return User::findOrFail($user->id);
    }

    /** @param array<string, mixed> $extra */
    public function cliente(string $nome, array $extra = [], ?int $biz = null): int
    {
        return (int) DB::table('contacts')->insertGetId($extra + [
            'business_id' => $biz ?? $this->biz, 'type' => 'customer', 'name' => $nome, 'mobile' => '48900000000', 'contact_status' => 'active', 'is_customer' => 1,
            'contact_id' => 'VLOJ-'.uniqid(), 'created_by' => $this->gerente->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Venda de uma peça pela rota da tela, a prazo (30 dias) ou paga. Devolve o id, ou 0 se foi recusada.
     *
     * @param  array<string, float>  $pago  forma => valor
     * @param  array<string, mixed>  $extra
     */
    public function vender(int $cliente, float $valor, array $pago = [], array $extra = []): int
    {
        $antes = (int) DB::table('transactions')->max('id');
        $pagamentos = $pago === [] ? ['cash' => 0] : $pago;
        $this->t->post('/pos', $extra + [
            'location_id' => $this->loc, 'contact_id' => $cliente, 'transaction_date' => now()->format('d/m/Y H:i'), 'status' => 'final',
            'invoice_scheme_id' => null, 'invoice_no' => '', 'pay_term_number' => $pago === [] ? 30 : '', 'pay_term_type' => 'days', 'tax_rate_id' => null,
            'products' => [[
                'product_id' => $this->produto->productId, 'variation_id' => $this->produto->variations[0]['variation_id'], 'name' => 'Peça VLOJ',
                'quantity' => 1, 'unit_price' => $valor, 'unit_price_inc_tax' => $valor, 'item_tax' => 0, 'tax_id' => null,
                'line_discount_type' => 'fixed', 'line_discount_amount' => 0, 'enable_stock' => 1, 'product_type' => 'single',
            ]],
            'discount_type' => 'fixed', 'discount_amount' => 0, 'rp_redeemed' => 0, 'rp_redeemed_amount' => 0,
            'payment' => array_map(fn ($forma, $v) => ['method' => $forma, 'amount' => $v, 'paid_on' => '', 'account_id' => null, 'note' => ''],
                array_keys($pagamentos), array_values($pagamentos)),
            'is_direct_sale' => 1, 'commission_agent' => null, 'shipping_charges' => 0, 'final_total' => $valor,
        ]);

        return (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell')->where('id', '>', $antes)->value('id');
    }

    /** Venda a prazo que venceu há `$dias` dias (vendida 30 dias antes disso). */
    public function venderVencida(int $cliente, float $valor, int $dias): int
    {
        return $this->vender($cliente, $valor, [], ['transaction_date' => now()->subDays($dias + 30)->format('d/m/Y H:i')]);
    }

    /**
     * Divide a venda em parcelas a receber, como a Venda V3 faz ao gravar.
     *
     * @param  list<array{int, float}>  $parcelas  dias até vencer, valor
     */
    public function parcelar(int $venda, array $parcelas): void
    {
        app(\App\Services\Sells\PlanoDeParcelasDaVenda::class)->gravar(\App\Transaction::findOrFail($venda), array_map(fn (int $i, array $p) => [
            'numero' => $i + 1, 'valor' => $p[1], 'vencimento' => now()->addDays($p[0])->toDateString(), 'forma_pagamento' => 'boleto',
        ], array_keys($parcelas), $parcelas));
    }

    /** Recebe na tela do Financeiro, no título da venda. */
    public function receberNoFinanceiro(int $venda, float $valor): void
    {
        $this->como($this->gerente);
        $this->t->post('/financeiro/unificado/'.$this->titulo($venda)->id.'/baixar',
            ['valor_baixa' => $valor, 'meio_pagamento' => 'pix', 'conta_bancaria_id' => $this->contaBancaria()])->assertRedirect();
        $this->como($this->vendedora);
    }

    /** Paga uma conta (a parcela da devolução) na tela do Financeiro. */
    public function pagarNoFinanceiro(int $titulo, float $valor): void
    {
        $this->como($this->t->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.contas_pagar.pagar'], $this->empresa));
        $this->t->post("/financeiro/unificado/{$titulo}/baixar",
            ['valor_baixa' => $valor, 'meio_pagamento' => 'pix', 'conta_bancaria_id' => $this->contaBancaria()])->assertRedirect();
        $this->como($this->vendedora);
    }

    /** "Receber a dívida do cliente" (modal Pagar do contato). */
    public function receberDivida(int $cliente, string $valor, array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->t->post('/payments/pay-contact-due', $extra + [
            'contact_id' => $cliente, 'due_payment_type' => 'sell', 'amount' => $valor, 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i'),
        ]);
    }

    /** @param array<string, mixed>|null $financeiro escolha do que fazer com o valor */
    public function devolver(int $venda, ?array $financeiro = null): \Illuminate\Testing\TestResponse
    {
        $linha = (int) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->value('id');

        return $this->t->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post("/vendas/devolucoes/venda/{$venda}/concluir", ['itens' => [['sell_line_id' => $linha, 'quantidade' => 1, 'motivo' => 'desistencia']]]
                + ($financeiro === null ? [] : ['financeiro' => $financeiro]));
    }

    /** Devolve a venda inteira e paga ao cliente, em dinheiro, pela gaveta da devolução. */
    public function devolverEReembolsar(int $venda, string $data = ''): void
    {
        $this->devolver($venda)->assertOk();
        $ocorrencia = (int) DB::table('devolucao_ocorrencias')->where('business_id', $this->biz)->where('origem_transaction_id', $venda)->max('id');
        $this->t->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post("/vendas/devolucoes/{$ocorrencia}/reembolso", ['valor' => (float) DB::table('transactions')->where('id', $venda)->value('final_total'),
                'metodo' => 'cash', 'data' => $data ?: now()->toDateString(), 'conta_id' => null, 'observacao' => null])->assertOk();
    }

    public function titulo(int $venda): object
    {
        return DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'venda')->where('origem_id', $venda)
            ->whereNull('parcela_numero')->sole();
    }

    /** O que falta receber da venda pelos títulos vivos dela. */
    public function aberto(int $venda): float
    {
        return (float) DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'venda')->where('origem_id', $venda)
            ->whereIn('status', ['aberto', 'parcial'])->sum('valor_aberto');
    }

    public function situacao(int $venda): string
    {
        return (string) DB::table('transactions')->where('id', $venda)->value('payment_status');
    }

    public function contaBancaria(): int
    {
        if ($this->banco !== null) {
            return $this->banco;
        }
        $conta = (int) DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'Conta VLOJ', 'account_number' => '999',
            'created_by' => $this->gerente->id, 'created_at' => now(), 'updated_at' => now()]);

        return $this->banco = (int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => $this->biz, 'account_id' => $conta, 'banco_codigo' => '077',
            'agencia' => '0001', 'carteira' => '112', 'beneficiario_documento' => '00000000000000', 'beneficiario_razao_social' => 'Loja Fictícia VLOJ',
            'created_at' => now(), 'updated_at' => now()]);
    }
}
