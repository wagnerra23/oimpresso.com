<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Tests\Feature\Concerns;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Services\ContratoDaMensalidade;
use Modules\RecurringBilling\Services\FuncoesDaMensalidade;
use Modules\RecurringBilling\Services\InvoiceGeneratorService;

/** Contratos fictícios para os testes da US-RB-072: tenant 98 (dona da carteira) e 99 (vizinha). Dentro de transação. */
trait ContratoFicticio
{
    public int $biz;

    public int $vizinho;

    public int $usuario;

    protected function prepararCarteira(string $hoje = '2031-01-10'): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Schema real do RecurringBilling (MySQL).');
        }
        if (! FuncoesDaMensalidade::esquemaPronto()) {
            $this->markTestSkipped('rb_lancamentos ausente — rode migrate.');
        }
        Carbon::setTestNow("{$hoje} 09:00:00");
        $this->biz = (int) $this->seededTenant()->id;
        $this->vizinho = (int) $this->seededSupportClientTenant()->id;
        $this->usuario = (int) DB::table('users')->where('business_id', $this->biz)->orderBy('id')->value('id');
    }

    /** @param  list<string>  $funcoes */
    protected function ligar(array $funcoes, array $parametros = [], ?int $biz = null): void
    {
        app(FuncoesDaMensalidade::class)->definir($biz ?? $this->biz, array_fill_keys($funcoes, true), $parametros);
    }

    protected function plano(array $x = [], ?int $biz = null): int
    {
        return (int) DB::table('rb_plans')->insertGetId($x + ['business_id' => $biz ?? $this->biz, 'name' => 'Plano ficticio '.uniqid(), 'slug' => 'pf-'.uniqid(),
            'valor' => '100.00', 'ciclo' => 'monthly', 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function cliente(array $x = [], ?int $biz = null): int
    {
        return (int) DB::table('contacts')->insertGetId($x + ['business_id' => $biz ?? $this->biz, 'type' => 'customer', 'name' => 'Cliente ficticio '.uniqid(), 'mobile' => '',
            'contact_id' => 'CF-'.uniqid(), 'created_by' => $this->usuario, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function contrato(array $x = [], ?int $biz = null): Subscription
    {
        $biz ??= $this->biz;
        $x += ['contact_id' => $this->cliente([], $biz)];
        if (! array_key_exists('plan_id', $x)) {
            $x['plan_id'] = $this->plano([], $biz);
        }

        // SUPERADMIN: o teste cria também o contrato da empresa vizinha, fora do escopo da sessão.
        return Subscription::withoutGlobalScopes()->findOrFail(DB::table('rb_subscriptions')->insertGetId($x + ['business_id' => $biz, 'status' => 'active', 'payment_method' => 'boleto',
            'start_date' => '2030-06-20', 'next_due_date' => '2031-01-20', 'billing_anchor_date' => '2030-06-20', 'metadata' => '{}', 'created_at' => now(), 'updated_at' => now()]));
    }

    protected function fatura(Subscription $s, string $vencimento, array $x = []): int
    {
        return (int) DB::table('rb_invoices')->insertGetId($x + ['business_id' => $s->business_id, 'subscription_id' => $s->id, 'contact_id' => $s->contact_id,
            'numero_documento' => 'FF-'.uniqid(), 'valor' => '100.00', 'status' => 'open', 'vencimento' => $vencimento, 'metadata' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Gera as faturas até o dia, como a rotina das 3h. */
    protected function gerar(string $dia, ?int $biz = null): array
    {
        return app(InvoiceGeneratorService::class)->run($biz ?? $this->biz, $dia);
    }

    /** @return list<array{0: string, 1: string}> [vencimento, valor] das faturas não canceladas do contrato */
    protected function faturas(Subscription $s): array
    {
        return DB::table('rb_invoices')->where('subscription_id', $s->id)->where('status', '!=', 'canceled')->orderBy('vencimento')->orderBy('id')
            ->get(['vencimento', 'valor'])->map(fn ($f) => [substr((string) $f->vencimento, 0, 10), (string) $f->valor])->all();
    }

    protected function contratos(): ContratoDaMensalidade
    {
        return app(ContratoDaMensalidade::class);
    }
}
