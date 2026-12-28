<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Transaction;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Cenário dos testes de receber e pagar (US-FIN-096): a empresa fictícia 98 com uma pessoa, um contato e uma conta
 * bancária, e os pedidos pelas rotas que as telas usam. Nada sai para fora.
 */
trait CenarioDoDinheiro
{
    public int $biz;

    public int $local;

    public int $contato;

    public User $eu;

    public function prepararDinheiro(): void
    {
        Mail::fake();
        Http::fake();
        Notification::fake();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->biz = (int) $this->seededTenant()->id;
        $this->local = EstoqueFixture::locationId($this->biz, '-CDD-'.uniqid());
        $this->eu = $this->usuarioComPermissoes(['sell.payments', 'purchase.payments', 'all_expense.access', 'expense.add', 'expense.edit',
            'edit_sell_payment', 'delete_sell_payment', 'edit_purchase_payment', 'delete_purchase_payment', 'sell.create', 'view_cash_register',
            'close_cash_register', 'access_all_locations', 'financeiro.dashboard.view', 'financeiro.contas_receber.view',
            'financeiro.contas_receber.baixar', 'financeiro.contas_pagar.view', 'financeiro.contas_pagar.pagar',
            'financeiro.lancamentos.create'], $this->seededTenant());
        DB::table('business')->where('id', $this->biz)->update(['date_format' => 'd/m/Y', 'time_format' => 24]);
        DB::table('currencies')->where('id', DB::table('business')->where('id', $this->biz)->value('currency_id'))
            ->update(['thousand_separator' => '.', 'decimal_separator' => ',']);
        $this->contato = $this->novoContato('customer');
        $conta = DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'CDD-'.uniqid(), 'account_number' => '998',
            'created_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('fin_contas_bancarias')->insert(['business_id' => $this->biz, 'account_id' => $conta, 'banco_codigo' => '077', 'agencia' => '0001',
            'carteira' => '112', 'beneficiario_documento' => '9'.str_pad((string) random_int(0, 10 ** 12), 13, '0'),
            'beneficiario_razao_social' => 'Teste CDD', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->eu);
    }

    public function novoContato(string $tipo): int
    {
        return (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => $tipo, 'name' => 'Contato CDD',
            'contact_id' => 'CDD-'.uniqid(), 'mobile' => '0', 'created_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Venda final, compra recebida ou despesa, a prazo de 30 dias. Gravar já cria o título, como na tela. */
    public function transacao(string $tipo, float $total, array $extra = []): Transaction
    {
        return Transaction::create($extra + ['business_id' => $this->biz, 'location_id' => $this->local, 'type' => $tipo,
            'status' => $tipo === 'purchase' ? 'received' : 'final', 'payment_status' => 'due', 'pay_term_number' => 30, 'pay_term_type' => 'days',
            'contact_id' => $this->contato, 'invoice_no' => 'CDD-'.Str::random(8), 'ref_no' => 'CDD-'.Str::random(8),
            'transaction_date' => now()->toDateTimeString(), 'total_before_tax' => $total, 'final_total' => $total, 'created_by' => $this->eu->id]);
    }

    /** Pedido novo, com a sessão montada do zero para a pessoa (a de outra ficaria valendo). */
    public function como(?User $quem = null): static
    {
        session()->forget(['user', 'business']);

        return $this->actingAs($quem ?? $this->eu);
    }

    public function pagarNaOrigem(Transaction $tx, string $valor, array $extra = []): TestResponse
    {
        return $this->como()->post('/payments', $extra + ['transaction_id' => $tx->id, 'amount' => $valor, 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')]);
    }

    public function pagarPelaFicha(string $tipo, string $valor, array $extra = []): TestResponse
    {
        return $this->como()->post('/payments/pay-contact-due', $extra + ['contact_id' => $this->contato, 'due_payment_type' => $tipo,
            'amount' => $valor, 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')]);
    }

    public function apagarPagamento(Transaction $tx, ?User $quem = null): TestResponse
    {
        $id = DB::table('transaction_payments')->where('transaction_id', $tx->id)->value('id');

        return $this->como($quem)->delete("/payments/{$id}", [], ['X-Requested-With' => 'XMLHttpRequest']);
    }

    public function baixarTitulo(int $tituloId, array $corpo = []): TestResponse
    {
        return $this->como()->post("/financeiro/unificado/{$tituloId}/baixar", $corpo + ['meio_pagamento' => 'pix', 'idempotency_key' => (string) Str::uuid()]);
    }

    /** @param list<int> $ids */
    public function agruparTitulos(array $ids): TestResponse
    {
        return $this->como()->post('/financeiro/unificado/bulk', ['action' => 'agrupar', 'ids' => $ids]);
    }

    /** A parcela nova do agrupamento em que o título entrou. */
    public function parcelaDoGrupo(int $tituloId): ?object
    {
        $id = DB::table('fin_titulo_agrupamento_itens as i')->join('fin_titulo_agrupamentos as g', 'g.id', '=', 'i.agrupamento_id')
            ->where('i.titulo_id', $tituloId)->orderByDesc('g.id')->value('g.titulo_id');

        return $id === null ? null : DB::table('fin_titulos')->find($id);
    }

    public function tituloDe(Transaction $tx): ?object
    {
        return DB::table('fin_titulos')->where('business_id', $tx->business_id)->where('origem_id', $tx->id)
            ->where('origem', ['sell' => 'venda', 'purchase' => 'compra', 'expense' => 'despesa'][$tx->type])->whereNull('parcela_numero')->first();
    }

    /**
     * Aberto e baixado do título com os que a baixa em partes separou dele: lido das linhas gravadas, sem passar pelo
     * serviço que os testes conferem.
     *
     * @return array{aberto: float, baixado: float}
     */
    public function familia(Transaction $tx): array
    {
        $ids = DB::table('fin_titulos')->where('origem_id', $tx->id)->whereIn('origem', ['venda', 'compra', 'despesa'])->pluck('id')->all();
        $ids = array_merge($ids, DB::table('fin_titulos')->whereIn('titulo_pai_id', $ids)->where('origem', 'manual')->pluck('id')->all());

        return ['aberto' => round((float) DB::table('fin_titulos')->whereIn('id', $ids)->where('status', '!=', 'cancelado')->sum('valor_aberto'), 2),
            'baixado' => round((float) DB::table('fin_titulo_baixas')->whereIn('titulo_id', $ids)->sum('valor_baixa'), 2)];
    }

    /** Pago nas linhas de pagamento da venda, da compra ou da despesa, já sem o troco. */
    public function pago(Transaction $tx): float
    {
        return round((float) DB::table('transaction_payments')->where('transaction_id', $tx->id)
            ->selectRaw('COALESCE(SUM(IF(is_return = 1, -amount, amount)), 0) s')->value('s'), 2);
    }

    public function situacao(Transaction $tx): string
    {
        return (string) DB::table('transactions')->where('id', $tx->id)->value('payment_status');
    }

    public function saldoDoContato(?int $id = null): float
    {
        return (float) DB::table('contacts')->where('id', $id ?? $this->contato)->value('balance');
    }
}
