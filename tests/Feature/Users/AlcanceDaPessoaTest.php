<?php

declare(strict_types=1);

// @covers-us US-USER-004

use App\Contact;
use App\Contracts\Financeiro\TitulosDaPessoa;
use App\Services\Acesso\Alcance;
use App\Transaction;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(DatabaseTransactions::class);

/** UC-SEGU-39 — líder vê as vendas da equipe; pessoa com centro de custo marcado vê só as contas dele. Empresas de teste 98 e 99. */
beforeEach(function () {
    if (! Schema::hasTable('acesso_alcances') || ! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('Schema MySQL com as tabelas de acesso ausente — rode com DB_CONNECTION=mysql.');
    }
    Cache::flush();
    $this->seededTenant();
    $this->seededSupportClientTenant();
    $this->withoutVite();
    foreach (['view_own_sell_only', 'direct_sell.access', 'access_all_locations', 'financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_pagar.view', 'financeiro.relatorios.view', 'financeiro.relatorios.share'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $this->papel = Role::create(['name' => 'Alc'.uniqid().'#98', 'business_id' => 98, 'guard_name' => 'web'])->syncPermissions(['view_own_sell_only', 'direct_sell.access', 'access_all_locations',
        'financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_pagar.view', 'financeiro.relatorios.view']);
    $this->admin = Role::firstOrCreate(['name' => 'Admin#98', 'guard_name' => 'web'], ['business_id' => 98]);
    $this->nova = function (?Role $r = null, int $biz = 98) {
        $u = User::factory()->create(['business_id' => $biz, 'username' => 'alc'.uniqid(), 'user_type' => 'user', 'status' => 'active', 'allow_login' => 1]);
        $r && $u->assignRole($r);

        return $u;
    };
    [$this->lider, $this->membro, $this->outro] = [($this->nova)($this->papel), ($this->nova)($this->papel), ($this->nova)($this->papel)];
    $this->loja = \Tests\Support\EstoqueFixture::locationId(98, '-ALC');
    $this->cliente = Contact::create(['business_id' => 98, 'type' => 'customer', 'name' => 'Cliente Alcance', 'mobile' => '48900000000', 'contact_id' => 'AL'.uniqid(), 'created_by' => $this->lider->id])->id;
    $this->venda = fn (User $de) => DB::table('transactions')->insertGetId(['business_id' => 98, 'location_id' => $this->loja, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'contact_id' => $this->cliente,
        'invoice_no' => 'AL'.uniqid(), 'final_total' => 10, 'transaction_date' => now(), 'created_by' => $de->id]);
    $this->ve = fn (User $quem) => Transaction::query()->where('transactions.business_id', 98)->where('contact_id', $this->cliente)->queAListaMostraPara($quem->fresh())->pluck('transactions.id')->sort()->values()->all();
    $this->entra = fn (User $u) => $this->actingAs($u->fresh())->withSession(['user' => ['id' => $u->id, 'business_id' => 98], 'business' => (array) DB::table('business')->where('id', 98)->first(), 'currency' => ['symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ',', 'code' => 'BRL'], 'financial_year' => ['start' => '2026-01-01', 'end' => '2026-12-31']]);
});

it('UC-SEGU-39 · o líder vê as vendas dele e da equipe, na lista e na ficha; sem equipe, só as dele', function () {
    [$dele, $daEquipe, $deFora] = [($this->venda)($this->lider), ($this->venda)($this->membro), ($this->venda)($this->outro)];
    expect(($this->ve)($this->lider))->toBe([$dele]);
    app(Alcance::class)->salvar($this->lider, [$this->membro->id, $this->lider->id], []);
    expect(($this->ve)($this->lider))->toBe([$dele, $daEquipe])
        ->and(($this->ve)($this->membro))->toBe([$daEquipe])
        ->and(($this->ve)($this->outro))->toBe([$deFora])
        ->and(DB::table('activity_log')->where('subject_id', $this->lider->id)->where('subject_type', User::class)->where('properties', 'like', '%equipe%')->exists())->toBeTrue();
});

it('UC-SEGU-39 · com centro marcado, a conta de outro centro some da conta e da tela, e o que soma a empresa recusa', function () {
    $centro = fn (string $n, int $biz = 98) => DB::table('fin_centros_custo')->insertGetId(['business_id' => $biz, 'nome' => $n.uniqid(), 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    [$producao, $loja, $deOutra] = [$centro('Producao'), $centro('Loja'), $centro('Fora', 99)];
    $titulo = function (int $c, User $de) {
        $id = DB::table('fin_titulos')->insertGetId(['business_id' => 98, 'numero' => 'AL'.uniqid(), 'tipo' => 'pagar', 'status' => 'aberto', 'cliente_descricao' => 'x', 'valor_total' => 50, 'valor_aberto' => 50, 'moeda' => 'BRL',
            'emissao' => now()->toDateString(), 'vencimento' => now()->toDateString(), 'competencia_mes' => now()->format('Y-m'), 'origem' => 'manual', 'created_by' => $de->id, 'created_at' => now(), 'updated_at' => now()]);
        $c && DB::table('fin_titulo_rateios')->insert(['business_id' => 98, 'titulo_id' => $id, 'centro_custo_id' => $c, 'percentual' => 100, 'valor' => 50]);

        return $id;
    };
    [$a, $b, $semCentro, $minha] = [$titulo($producao, $this->outro), $titulo($loja, $this->outro), $titulo(0, $this->outro), $titulo(0, $this->membro)];
    $contrato = app(TitulosDaPessoa::class);
    $ve = function (User $u) use ($contrato, $a, $b, $semCentro, $minha) {
        $so = $contrato->restricao(98, $u->fresh());

        return DB::table('fin_titulos')->whereIn('id', [$a, $b, $semCentro, $minha])->when($so !== null, fn ($q) => $q->whereRaw("({$so})"))->orderBy('id')->pluck('id')->all();
    };
    expect($ve($this->membro))->toBe([$a, $b, $semCentro, $minha])->and($contrato->limitada(98, $this->membro))->toBeFalse();

    $dono = ($this->nova)($this->admin);
    $url = "/seguranca/pessoas/{$this->membro->id}/alcance";
    ($this->entra)($dono)->putJson($url, ['equipe' => [], 'centros' => [$deOutra]])->assertStatus(422);
    ($this->entra)($dono)->putJson($url, ['equipe' => [($this->nova)(null, 99)->id], 'centros' => []])->assertStatus(422);
    ($this->entra)($this->outro)->putJson($url, ['equipe' => [], 'centros' => []])->assertForbidden();
    ($this->entra)($dono)->putJson($url, ['equipe' => [], 'centros' => [$producao]])->assertOk();

    expect($ve($this->membro))->toBe([$a, $minha])->and($contrato->limitada(98, $this->membro->fresh()))->toBeTrue()
        ->and($contrato->lojasDaDivida(98, $this->membro->fresh()))->toBeNull()->and($ve($this->outro))->toHaveCount(4);
    ($this->entra)($this->membro)->get('/financeiro/fluxo')->assertForbidden();
    app(Alcance::class)->salvar($dono, [], [$producao]);
    expect($ve($dono))->toHaveCount(4);
});
