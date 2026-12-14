<?php

declare(strict_types=1);
// Cobre UC-SIDX-15 (Index.casos.md): o PDF do transcript responde e segue a regra da lista.

use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O controller importava `App\Models\Transaction`, que não existe: 500 para todos. Consertar só o
 * import abriria a venda de outro vendedor, então o escopo entra junto.
 * Tenant 98, adversário 99 (ADR 0358), transação revertida.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('transactions')) {
        $this->markTestSkipped('Schema UltimatePOS + Spatie exigem MySQL (ADR 0358).');
    }

    $this->biz = $this->seededTenant();
    $outraEmpresa = $this->seededSupportClientTenant();

    $this->vendedor = $this->usuarioComPermissoes(['view_own_sell_only'], $this->biz);
    $this->comissionado = $this->usuarioComPermissoes(['view_commission_agent_sell'], $this->biz);
    $this->gerente = $this->usuarioComPermissoes(['direct_sell.view'], $this->biz);

    $vender = function (int $bizId, int $criador, array $extra = []): Transaction {
        $contato = DB::table('contacts')->insertGetId([
            'business_id' => $bizId, 'type' => 'customer', 'name' => 'TSP-' . uniqid(), 'mobile' => '00000000000',
            'contact_id' => 'TSP-' . uniqid(), 'created_by' => $criador, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Transaction::create($extra + [
            'business_id' => $bizId, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due',
            'contact_id' => $contato, 'invoice_no' => 'TSP-' . uniqid(), 'transaction_date' => now(),
            'final_total' => 100, 'total_before_tax' => 100, 'created_by' => $criador,
        ]);
    };

    $bizId = (int) $this->biz->id;
    $this->minha = $vender($bizId, (int) $this->vendedor->id, ['commission_agent' => $this->comissionado->id]);
    $this->alheia = $vender($bizId, (int) $this->gerente->id);
    $this->deFora = $vender((int) $outraEmpresa->id, (int) $outraEmpresa->owner_id);

    $this->pedir = function ($user, Transaction $v) {
        app('auth')->forgetGuards();

        return $this->actingAs($user)->withSession([
            'user.business_id' => $this->biz->id, 'user.id' => $user->id,
            'business' => ['enabled_modules' => [], 'ref_no_prefixes' => []] + $this->biz->toArray(),
        ])->getJson("/sells/{$v->id}/transcript.pdf");
    };
    // Passou da busca: PDF onde há gerador; 503 com o motivo onde não há.
    $this->responde = function ($user, Transaction $v): void {
        $r = ($this->pedir)($user, $v);
        $r->status() === 503
            ? expect($r->json('reason'))->toStartWith('browsershot_')
            : $r->assertOk()->assertHeader('Content-Type', 'application/pdf');
    };
});

it('UC-SIDX-15 · o transcript da própria venda responde e o de outro vendedor é 404', function () {
    ($this->responde)($this->vendedor, $this->minha);
    ($this->pedir)($this->vendedor, $this->alheia)->assertNotFound();
});

it('UC-SIDX-15 · o comissionado recebe o da comissão dele e não o dos outros', function () {
    ($this->responde)($this->comissionado, $this->minha);
    ($this->pedir)($this->comissionado, $this->alheia)->assertNotFound();
});

it('UC-SIDX-15 · direct_sell.view recebe o de qualquer venda da empresa', function () {
    ($this->responde)($this->gerente, $this->minha);
    ($this->responde)($this->gerente, $this->alheia);
});

it('UC-SIDX-15 [T0] · venda de outra empresa é 404 para todos', function () {
    foreach ([$this->vendedor, $this->comissionado, $this->gerente] as $user) {
        ($this->pedir)($user, $this->deFora)->assertNotFound();
    }
});
