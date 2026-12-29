<?php
// @covers-us US-WA-069

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Http\Controllers\Admin\CaixaUnificadaController;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\WithSeededTenant;

/**
 * Canal = fila (US-WA-069): ter o endereço do arquivo não basta para abrir a mídia. Vale o acesso
 * ao canal da conversa dona, e arquivo sem mensagem não abre.
 *
 * Tenant 98 contra 99 (ADR 0358). ⚠️ SKIP em SQLite (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('channel_user_access')) {
        $this->markTestSkipped('Requer MySQL com o schema omnichannel.');
    }
    Storage::fake('public');
    Storage::fake('whatsapp_midia');
    $this->biz = $this->seededTenant();
    $this->outra = $this->seededSupportClientTenant();

    $this->canal = fn (int $biz) => (int) Channel::query()->withoutGlobalScopes()->forceCreate([
        'business_id' => $biz, 'channel_uuid' => (string) Str::uuid(), 'label' => 'Financeiro',
        'type' => Channel::TYPE_WHATSAPP_WHATSMEOW, 'status' => 'active', 'channel_health' => 'healthy',
        'display_identifier' => '+55 47 3'.random_int(100, 999).'-'.random_int(1000, 9999),
    ])->id;
    $this->arquivo = function (string $sufixo = '') {
        $caminho = "whatsapp/{$this->biz->id}/2026-12/".Str::uuid().$sufixo.'.jpg';
        Storage::disk('whatsapp_midia')->put($caminho, 'bytes');

        return $caminho;
    };
    $this->mensagem = function (int $biz, int $canalId, string $midia, ?string $miniatura = null) {
        $conversa = DB::table('conversations')->insertGetId([
            'business_id' => $biz, 'channel_id' => $canalId,
            'customer_external_id' => '+5547'.random_int(900000000, 999999999),
            'contact_name' => 'Fulano', 'status' => 'open', 'is_blocked' => false,
            'last_message_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('messages')->insert([
            'business_id' => $biz, 'conversation_id' => $conversa, 'direction' => 'inbound',
            'provider' => Channel::TYPE_WHATSAPP_WHATSMEOW, 'type' => 'image', 'status' => 'received',
            'media_url' => $midia, 'media_thumbnail_url' => $miniatura, 'media_mime' => 'image/jpeg',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    };
    $this->entrar = function (array $permissoes) {
        $user = $this->usuarioComPermissoes($permissoes);
        $this->actingAs($user);
        session(['user.business_id' => $this->biz->id, 'user.id' => $user->id, 'business.id' => $this->biz->id]);

        return $user;
    };
    $this->liberar = fn (int $canalId, int $userId, $revogado = null) => DB::table('channel_user_access')->insert([
        'business_id' => $this->biz->id, 'channel_id' => $canalId, 'user_id' => $userId,
        'granted_by_user_id' => $userId, 'granted_at' => now(), 'revoked_at' => $revogado,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->abrir = function (string $caminho): int {
        try {
            return app(CaixaUnificadaController::class)->serveMedia(Request::create('/x'), $caminho)->getStatusCode();
        } catch (HttpException $e) {
            return $e->getStatusCode();
        }
    };
});

it('US-WA-069 · mídia e miniatura: 403 sem acesso ao canal, com acesso a outro canal ou com acesso revogado; 200 com acesso', function () {
    [$canal, $outroCanal] = [($this->canal)($this->biz->id), ($this->canal)($this->biz->id)];
    [$midia, $miniatura] = [($this->arquivo)(), ($this->arquivo)('_thumb')];
    ($this->mensagem)($this->biz->id, $canal, $midia, $miniatura);

    $revogado = ($this->entrar)(['whatsapp.access']);
    ($this->liberar)($canal, $revogado->id, now());
    expect(($this->abrir)($midia))->toBe(403);

    $user = ($this->entrar)(['whatsapp.access']);
    ($this->liberar)($outroCanal, $user->id);
    expect(($this->abrir)($midia))->toBe(403)
        ->and(($this->abrir)($miniatura))->toBe(403);

    ($this->liberar)($canal, $user->id);
    expect(($this->abrir)($midia))->toBe(200)
        ->and(($this->abrir)($miniatura))->toBe(200);
});

it('US-WA-069 · quem tem whatsapp.view-all-phones abre a mídia de qualquer canal da empresa', function () {
    $midia = ($this->arquivo)();
    ($this->mensagem)($this->biz->id, ($this->canal)($this->biz->id), $midia);

    ($this->entrar)(['whatsapp.access', 'whatsapp.view-all-phones']);
    expect(($this->abrir)($midia))->toBe(200);
});

it('US-WA-069 · arquivo sem mensagem na empresa responde 404, mesmo que outra empresa aponte para ele', function () {
    $orfao = ($this->arquivo)();
    ($this->entrar)(['whatsapp.access', 'whatsapp.view-all-phones']);
    expect(($this->abrir)($orfao))->toBe(404);

    ($this->mensagem)($this->outra->id, ($this->canal)($this->outra->id), $orfao);
    expect(($this->abrir)($orfao))->toBe(404);
});
