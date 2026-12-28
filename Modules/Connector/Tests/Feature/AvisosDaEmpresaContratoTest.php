<?php
// @covers-us US-CONN-021

declare(strict_types=1);

use App\Services\Acesso\RegrasDaEmpresa;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Connector\Entities\WebhookDestino;
use Modules\Connector\Services\WebhookSaida\ResolvedorDns;
use Spatie\Permission\Models\Role;

/**
 * /connector/avisos: a empresa cuida dos próprios destinos, com a regra liberada pela plataforma.
 * Empresa de teste 98 x cliente fictício 99 (ADR 0358). Nenhum aviso sai de verdade: fila falsa e DNS falso.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasTable('connector_webhook_destinos') || ! Schema::hasTable('acesso_regras')) {
        $this->markTestSkipped('Schema MySQL com as tabelas do Conector ausente — rode com DB_CONNECTION=mysql.');
    }
    Cache::flush();
    Queue::fake();
    $this->seededTenant();
    $this->withoutVite();
    app()->instance(ResolvedorDns::class, new class extends ResolvedorDns
    {
        public function ips(string $host): array
        {
            return ['93.184.216.34'];
        }
    });
    $pessoa = function (bool $admin): User {
        $u = User::factory()->create(['business_id' => 98, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user', 'username' => 'avi'.uniqid()]);
        $admin && $u->assignRole(Role::firstOrCreate(['name' => 'Admin#98', 'guard_name' => 'web'], ['business_id' => 98]));

        return User::findOrFail($u->id);
    };
    [$this->admin, $this->equipe] = [$pessoa(true), $pessoa(false)];
    $this->entrar = function (User $u): void {
        $this->actingAs($u);
        session(['user.business_id' => 98, 'user.id' => $u->id, 'user' => ['id' => $u->id, 'business_id' => 98], 'business.id' => 98]);
    };
    // SUPERADMIN: fixture grava na outra empresa para provar o isolamento.
    $this->dela = WebhookDestino::withoutGlobalScopes()->create(['business_id' => 99, 'url' => 'https://dela.example/aviso', 'segredo' => 'x', 'eventos' => ['venda.finalizada'], 'ativo' => true]);
});

it('UC-CONN-46 com a regra, o administrador cadastra, vê só o da empresa e desativa', function () {
    app(RegrasDaEmpresa::class)->salvar(98, ['avisos_proprios' => true]);
    ($this->entrar)($this->admin);
    $this->get('/seguranca')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('avisos_proprios', true));

    $this->post('/connector/webhooks', ['empresa_id' => 98, 'url' => 'https://meu.example/aviso', 'eventos' => ['venda.finalizada', 'auditoria.lote']])->assertSessionHasNoErrors();
    $meu = WebhookDestino::withoutGlobalScopes()->where('url', 'https://meu.example/aviso')->sole();
    expect((int) $meu->business_id)->toBe(98);
    $this->get('/connector/avisos')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('Api/Avisos')
        ->has('webhooks.destinos', 1)->where('webhooks.destinos.0.url', 'https://meu.example/aviso')->where('webhook_segredo.segredo', $meu->segredo)->where('empresa.id', 98));
    $this->get('/connector/avisos')->assertInertia(fn (AssertableInertia $p) => $p->where('webhook_segredo', null));

    // A auditoria nova da empresa sai para o destino dela, e só para ele.
    DB::table('activity_log')->insert(['description' => 'teste_de_aviso', 'business_id' => 98, 'subject_type' => User::class, 'subject_id' => $this->admin->id, 'created_at' => now(), 'updated_at' => now()]);
    $this->artisan('auditoria:enviar')->assertSuccessful();
    expect(DB::table('connector_webhook_entregas')->where('destino_id', $meu->id)->where('evento', 'auditoria.lote')->count())->toBe(1)
        ->and(DB::table('connector_webhook_entregas')->where('destino_id', $this->dela->id)->count())->toBe(0);

    $this->delete("/connector/webhooks/{$this->dela->id}");
    expect(WebhookDestino::withoutGlobalScopes()->find($this->dela->id)->ativo)->toBeTrue();
    $this->delete("/connector/webhooks/{$meu->id}");
    expect(WebhookDestino::withoutGlobalScopes()->find($meu->id)->ativo)->toBeFalse();
    // O painel da plataforma continua só dela.
    $this->get('/connector/client')->assertForbidden();
});

it('UC-CONN-47 sem a regra, ou sem ser administrador, não abre nem grava', function () {
    $tenta = function (User $u): void {
        ($this->entrar)($u);
        $this->get('/connector/avisos')->assertForbidden();
        $this->post('/connector/webhooks', ['empresa_id' => 98, 'url' => 'https://meu.example/aviso'])->assertForbidden();
    };
    $tenta($this->admin);
    // A empresa não liga sozinha.
    $this->putJson('/seguranca/regras', ['avisos_proprios' => true]);
    expect(app(RegrasDaEmpresa::class)->vale('avisos_proprios', 98))->toBeFalse();
    app(RegrasDaEmpresa::class)->salvar(98, ['avisos_proprios' => true]);
    $tenta($this->equipe);
    expect(WebhookDestino::withoutGlobalScopes()->where('url', 'https://meu.example/aviso')->exists())->toBeFalse();
});
