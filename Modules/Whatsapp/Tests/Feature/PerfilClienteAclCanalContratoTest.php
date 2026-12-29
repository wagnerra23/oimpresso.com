<?php
// @covers-us US-WA-069

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Http\Controllers\Api\CustomerProfileController;
use Modules\Whatsapp\Jobs\RebuildCustomerMemoryJob;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\WithSeededTenant;

/**
 * Perfil do cliente na Caixa traz documento, saldo, limite de crédito e prévia das conversas.
 * Só abre para quem tem acesso a um canal em que esse cliente conversa, e lista apenas as
 * conversas dos canais liberados.
 *
 * Tenant 98 contra 99 (ADR 0358). ⚠️ SKIP em SQLite (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('channel_user_access')) {
        $this->markTestSkipped('Requer MySQL com o schema omnichannel.');
    }
    $this->biz = $this->seededTenant();
    $this->outra = $this->seededSupportClientTenant();

    $this->canal = fn (int $biz, string $rotulo) => Channel::query()->withoutGlobalScopes()->forceCreate([
        'business_id' => $biz, 'channel_uuid' => (string) Str::uuid(), 'label' => $rotulo,
        'type' => Channel::TYPE_WHATSAPP_BAILEYS, 'status' => 'active', 'channel_health' => 'healthy',
        'display_identifier' => '+55 47 3'.random_int(100, 999).'-'.random_int(1000, 9999),
    ]);
    $this->conversa = fn (int $biz, int $canalId, ?string $telefone = null) => (int) DB::table('conversations')->insertGetId([
        'business_id' => $biz, 'channel_id' => $canalId,
        'customer_external_id' => $telefone ?? '+5547'.random_int(900000000, 999999999),
        'contact_name' => 'Fulano', 'status' => 'open', 'is_blocked' => false,
        'last_message_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->liberar = fn (int $canalId, int $userId) => DB::table('channel_user_access')->insert([
        'business_id' => $this->biz->id, 'channel_id' => $canalId, 'user_id' => $userId,
        'granted_by_user_id' => $userId, 'granted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->entrar = function (array $permissoes) {
        $user = $this->usuarioComPermissoes($permissoes);
        $this->actingAs($user);
        session(['user.business_id' => $this->biz->id, 'user.id' => $user->id, 'business.id' => $this->biz->id]);

        return $user;
    };
});

beforeEach(function () {
    Queue::fake([RebuildCustomerMemoryJob::class]);
    $this->ext = '5547'.random_int(900000000, 999999999);
    $this->perfil = function (?string $ext = null): array {
        $ext ??= $this->ext;
        $req = Request::create("/atendimento/customer/{$ext}/profile");
        $req->setLaravelSession(session()->driver());
        try {
            $r = app(CustomerProfileController::class)->show($req, $ext);
        } catch (HttpException $e) {
            return [$e->getStatusCode(), []];
        }

        return [$r->getStatusCode(), $r->getData(true)];
    };
});

it('US-WA-069 · perfil do cliente: sem acesso a nenhum canal dele recusa; com acesso abre e mostra só as conversas do canal liberado', function () {
    $suporte = ($this->canal)($this->biz->id, 'Suporte');
    $financeiro = ($this->canal)($this->biz->id, 'Financeiro');
    $noSuporte = ($this->conversa)($this->biz->id, $suporte->id, '+'.$this->ext);
    $noFinanceiro = ($this->conversa)($this->biz->id, $financeiro->id, $this->ext);
    $user = ($this->entrar)(['whatsapp.access']);
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->biz->id, 'type' => 'customer', 'name' => 'Cliente Teste', 'mobile' => '00000000000',
        'cpf_cnpj' => 'DOC-FICTICIO', 'credit_limit' => 10, 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('customer_memory')->insert([
        'business_id' => $this->biz->id, 'customer_external_id' => $this->ext, 'contact_id' => $contato,
        'last_rebuilt_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    [$status, $dados] = ($this->perfil)();
    expect($status)->toBe(403)->and($dados)->toBe([]);

    ($this->liberar)($suporte->id, $user->id);
    [$status, $dados] = ($this->perfil)();
    expect($status)->toBe(200)
        ->and($dados['contact']['cpf_cnpj'])->toBe('DOC-FICTICIO')
        ->and(array_column($dados['recent_conversations'], 'id'))->toBe([$noSuporte]);

    ($this->entrar)(['whatsapp.access', 'whatsapp.view-all-phones']);
    [$status, $dados] = ($this->perfil)();
    expect($status)->toBe(200)
        ->and(collect($dados['recent_conversations'])->pluck('id')->sort()->values()->all())->toBe([$noSuporte, $noFinanceiro]);
});

it('US-WA-069 · perfil de número sem memória: sem acesso recusa e não agenda a reconstrução', function () {
    ($this->conversa)($this->biz->id, ($this->canal)($this->biz->id, 'Financeiro')->id, '+'.$this->ext);
    ($this->entrar)(['whatsapp.access']);

    expect(($this->perfil)()[0])->toBe(403);
    Queue::assertNotPushed(RebuildCustomerMemoryJob::class);
});
