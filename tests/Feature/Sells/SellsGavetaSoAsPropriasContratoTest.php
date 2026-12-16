<?php

declare(strict_types=1);
// Cobre UC-SIDX-13 (Index.casos.md): abrir a venda pelo número segue a regra da lista.

use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quem tem só `view_own_sell_only` / `view_commission_agent_sell` vê na lista as vendas que criou
 * ou em que é o comissionado. A gaveta e os endereços dela conferiam só a empresa: trocando o
 * número no endereço a pessoa lia (e cobrava, e recebia) a venda de outro vendedor.
 *
 * Cada recusa tem o controle do lado aceito. Tenant 98, adversário 99 (ADR 0358), transação revertida.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('transactions')) {
        $this->markTestSkipped('Schema UltimatePOS + Spatie exigem MySQL (ADR 0358).');
    }

    config(['sells.ai.use_jana_real' => false]);
    $this->biz = $this->seededTenant();
    $outraEmpresa = $this->seededSupportClientTenant();
    $this->local = (int) DB::table('business_locations')->where('business_id', $this->biz->id)->value('id');

    $this->vendedor = $this->usuarioComPermissoes(['view_own_sell_only', 'direct_sell.access', 'sell.payments', 'sale.history.view'], $this->biz);
    $this->comissionado = $this->usuarioComPermissoes(['view_commission_agent_sell', 'sell.payments'], $this->biz);
    $this->gerente = $this->usuarioComPermissoes(['direct_sell.view', 'direct_sell.access', 'sell.payments', 'sale.history.view'], $this->biz);

    $this->vender = function (int $bizId, int $criador, array $extra = []): Transaction {
        $contato = DB::table('contacts')->insertGetId([
            'business_id' => $bizId, 'type' => 'customer', 'name' => 'GSP-' . uniqid(), 'mobile' => '00000000000',
            'contact_id' => 'GSP-' . uniqid(), 'created_by' => $criador, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Transaction::create($extra + [
            'business_id' => $bizId, 'location_id' => $bizId === (int) $this->biz->id ? $this->local : null,
            'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'contact_id' => $contato,
            'invoice_no' => 'GSP-' . uniqid(), 'transaction_date' => now(),
            'final_total' => 100, 'total_before_tax' => 100, 'tax_amount' => 0, 'discount_amount' => 0,
            'created_by' => $criador,
        ]);
    };

    $bizId = (int) $this->biz->id;
    $this->minha = ($this->vender)($bizId, (int) $this->vendedor->id, ['commission_agent' => $this->comissionado->id]);
    $this->alheia = ($this->vender)($bizId, (int) $this->gerente->id);
    $this->deFora = ($this->vender)((int) $outraEmpresa->id, (int) $outraEmpresa->owner_id);

    $this->como = function ($user) {
        app('auth')->forgetGuards();

        return $this->actingAs($user)->withSession([
            'user.business_id' => $this->biz->id, 'user.id' => $user->id,
            'business' => ['enabled_modules' => [], 'ref_no_prefixes' => []] + $this->biz->toArray(),
        ]);
    };
    $this->abrir = fn ($user, Transaction $v) => ($this->como)($user)->getJson("/sells/{$v->id}/sheet-data");
});

it('UC-SIDX-13 · a gaveta abre a venda que a pessoa criou e responde 404 na de outro vendedor', function () {
    ($this->abrir)($this->vendedor, $this->minha)->assertOk()->assertJsonPath('id', $this->minha->id);
    ($this->abrir)($this->vendedor, $this->alheia)->assertNotFound();
});

it('UC-SIDX-13 · quem vê só as de comissão abre a dele e não a de outro comissionado', function () {
    ($this->abrir)($this->comissionado, $this->minha)->assertOk()->assertJsonPath('id', $this->minha->id);
    ($this->abrir)($this->comissionado, $this->alheia)->assertNotFound();
});

it('UC-SIDX-13 · direct_sell.view continua abrindo a venda de qualquer vendedor da empresa', function () {
    ($this->abrir)($this->gerente, $this->minha)->assertOk();
    ($this->abrir)($this->gerente, $this->alheia)->assertOk();
});

it('UC-SIDX-13 [T0] · venda de outra empresa é 404 para todos, sem exceção', function () {
    foreach ([$this->vendedor, $this->comissionado, $this->gerente] as $user) {
        ($this->abrir)($user, $this->deFora)->assertNotFound();
    }
});

it('UC-SIDX-13 · rascunho e orçamento seguem a permissão da lista deles', function () {
    $bizId = (int) $this->biz->id;
    $rascunho = ($this->vender)($bizId, (int) $this->gerente->id, ['status' => 'draft']);
    $orcamento = ($this->vender)($bizId, (int) $this->gerente->id, ['status' => 'draft', 'sub_status' => 'quotation']);
    $comLocais = fn (array $p) => $this->usuarioComPermissoes(['view_own_sell_only', 'access_all_locations', ...$p], $this->biz);

    $veRascunhos = $comLocais(['draft.view_all']);
    ($this->abrir)($veRascunhos, $rascunho)->assertOk();
    ($this->abrir)($veRascunhos, $this->alheia)->assertNotFound();

    $veOrcamentos = $comLocais(['quotation.view_all']);
    ($this->abrir)($veOrcamentos, $orcamento)->assertOk();
    ($this->abrir)($veOrcamentos, $rascunho)->assertNotFound();

    ($this->abrir)($this->vendedor, $rascunho)->assertNotFound();
});

it('UC-SIDX-13 · os endereços vizinhos da gaveta recusam a venda de outro vendedor e aceitam a própria', function () {
    $pedir = fn (string $verbo, string $fim, Transaction $v) => ($this->como)($this->vendedor)
        ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])
        ->{$verbo}("/sells/{$v->id}{$fim}")->status();

    foreach ([['postJson', '/ai-ask'], ['getJson', '/audit'], ['get', '']] as [$verbo, $fim]) {
        expect($pedir($verbo, $fim, $this->alheia))->toBe(404, "alheia {$fim}");
        expect($pedir($verbo, $fim, $this->minha))->toBe(200, "própria {$fim}");
    }

    // Própria: passa da busca e para na validação (corpo vazio).
    foreach ([['postJson', '/emitir-cobranca'], ['postJson', '/quick-payment']] as [$verbo, $fim]) {
        expect($pedir($verbo, $fim, $this->alheia))->toBe(404, "alheia {$fim}");
        expect($pedir($verbo, $fim, $this->minha))->toBe(422, "própria {$fim}");
    }
    expect($pedir('postJson', '/create-os', $this->alheia))->toBe(404);

    ($this->como)($this->vendedor)->getJson("/api/sells/{$this->alheia->id}/timeline-unified")->assertNotFound();
    ($this->como)($this->vendedor)->getJson("/api/sells/{$this->minha->id}/timeline-unified")->assertOk();
});

it('UC-SIDX-13 · pagamento na venda de outro vendedor não grava; na própria grava', function () {
    $pagar = fn (Transaction $v) => ($this->como)($this->vendedor)
        ->postJson("/sells/{$v->id}/quick-payment", ['amount' => 10, 'method' => 'cash']);
    $gravados = fn (Transaction $v) => DB::table('transaction_payments')->where('transaction_id', $v->id)->count();

    $pagar($this->alheia)->assertNotFound();
    expect($gravados($this->alheia))->toBe(0);

    $pagar($this->minha)->assertOk();
    expect($gravados($this->minha))->toBe(1);
});

it('UC-SIDX-13 · o histórico de etapas da venda de outro vendedor volta vazio', function () {
    foreach ([$this->minha, $this->alheia] as $v) {
        DB::table('sale_stage_history')->insert([
            'business_id' => $this->biz->id, 'transaction_id' => $v->id, 'user_id' => $this->gerente->id, 'executed_at' => now(),
        ]);
    }
    $itens = fn ($user, Transaction $v) => count(($this->como)($user)->getJson("/api/sells/{$v->id}/history")->assertOk()->json('items'));

    expect($itens($this->vendedor, $this->minha))->toBe(1)
        ->and($itens($this->vendedor, $this->alheia))->toBe(0)
        ->and($itens($this->gerente, $this->alheia))->toBe(1);
});
