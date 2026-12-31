<?php
// @covers-us US-WA-072

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Http\Controllers\Admin\CaixaUnificadaController;
use Modules\Whatsapp\Http\Controllers\Admin\InboxController;
use Modules\Whatsapp\Jobs\DownloadMediaJob;
use Modules\Whatsapp\Jobs\SendMediaJob;
use Modules\Whatsapp\Services\Privacidade\ApagarDadosDaPessoa;
use Tests\Support\WithSeededTenant;

/**
 * Mídia de conversa fora do disco público (US-WA-072): foto, áudio e documento do cliente ficam
 * em disco privado. O provedor baixa por link assinado que expira, e o que já estava no disco
 * público muda por comando, com simulação antes.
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
        'type' => Channel::TYPE_WHATSAPP_WHATSMEOW, 'status' => 'active', 'channel_health' => 'healthy',
        'display_identifier' => '+55 47 3'.random_int(100, 999).'-'.random_int(1000, 9999),
        'config_json' => ['whatsmeow_user_token' => 'tok-teste'],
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
    Storage::fake('public');
    Storage::fake('whatsapp_midia');
    $this->mensagem = function (int $biz, string $arquivo, string $tipo = 'image') {
        $conversa = ($this->conversa)($biz, ($this->canal)($biz, 'Suporte')->id);

        return Message::withoutEvents(fn () => Message::query()->withoutGlobalScopes()->forceCreate([
            'business_id' => $biz, 'conversation_id' => $conversa, 'direction' => 'outbound',
            'provider' => Channel::TYPE_WHATSAPP_WHATSMEOW, 'type' => $tipo, 'status' => 'queued',
            'media_url' => $arquivo, 'media_mime' => 'image/jpeg', 'media_filename' => 'foto.jpg',
        ]));
    };
    $this->arquivo = fn (int $biz) => "whatsapp/{$biz}/2026-12/".Str::uuid().'.jpg';
});

it('US-WA-072 · mídia enviada pela Caixa e baixada do cliente é gravada no disco privado, nada no público', function () {
    Queue::fake([SendMediaJob::class]);
    ($this->entrar)(['whatsapp.send', 'whatsapp.view-all-phones']);
    $conversa = ($this->conversa)($this->biz->id, ($this->canal)($this->biz->id, 'Suporte')->id);
    app(InboxController::class)->sendMedia(
        Request::create('/x', 'POST', [], [], ['file' => UploadedFile::fake()->create('boleto.pdf', 12, 'application/pdf')]),
        $conversa,
    );
    $enviada = (string) DB::table('messages')->where('conversation_id', $conversa)->value('media_url');

    Http::fake(['midia.test/*' => Http::response('conteudo-da-foto', 200, ['Content-Type' => 'image/jpeg'])]);
    $recebida = Message::withoutEvents(fn () => Message::query()->withoutGlobalScopes()->forceCreate([
        'business_id' => $this->biz->id, 'conversation_id' => $conversa, 'direction' => 'inbound', 'provider' => 'whatsapp_zapi',
        'type' => 'image', 'status' => 'received', 'media_mime' => 'image/jpeg', 'payload' => ['media_url' => 'https://midia.test/a.jpg'],
    ]));
    (new DownloadMediaJob($this->biz->id, $recebida->id, 'https://midia.test/a.jpg', 'image/jpeg'))->handle();
    $baixada = (string) DB::table('messages')->where('id', $recebida->id)->value('media_url');

    expect($enviada)->not->toBe('')->and($baixada)->not->toBe('');
    Storage::disk('whatsapp_midia')->assertExists([$enviada, $baixada]);
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

it('US-WA-072 · o provedor recebe link assinado que baixa o arquivo, e o link vencido, adulterado ou sem assinatura não abre', function () {
    $arquivo = ($this->arquivo)($this->biz->id);
    Storage::disk('whatsapp_midia')->put($arquivo, 'bytes-da-foto');
    $mensagem = ($this->mensagem)($this->biz->id, $arquivo);
    $link = null;
    Http::fake(function ($req) use (&$link) {
        $link = $req['Image'] ?? null;

        return Http::response(['Id' => 'wa-'.Str::random(6), 'Details' => 'Sent'], 200);
    });

    (new SendMediaJob($this->biz->id, $mensagem->id))->handle();

    expect($link)->toBeString()->and($link)->toContain('signature=')->and($link)->toContain('expires=')
        ->and($link)->not->toContain('/storage/');
    $r = $this->get($link);
    $r->assertOk();
    expect($r->streamedContent())->toBe('bytes-da-foto');

    $outra = ($this->mensagem)($this->outra->id, ($this->arquivo)($this->outra->id));
    $this->get(str_replace("/{$mensagem->id}?", "/{$outra->id}?", $link))->assertForbidden();
    $this->get(strtok($link, '?'))->assertForbidden();
    $this->travel(2)->hours();
    $this->get($link)->assertForbidden();
});

it('US-WA-072 · a Caixa abre a mídia do disco privado e a antiga que ainda está no público, e nunca a de outra empresa', function () {
    ($this->entrar)(['whatsapp.access', 'whatsapp.view-all-phones']);
    [$nova, $antiga, $deFora] = [($this->arquivo)($this->biz->id), ($this->arquivo)($this->biz->id), ($this->arquivo)($this->outra->id)];
    Storage::disk('whatsapp_midia')->put($nova, 'nova');
    Storage::disk('public')->put($antiga, 'antiga');
    Storage::disk('whatsapp_midia')->put($deFora, 'de fora');
    ($this->mensagem)($this->biz->id, $nova);
    ($this->mensagem)($this->biz->id, $antiga);
    ($this->mensagem)($this->outra->id, $deFora);
    $abrir = function (string $path) {
        ob_start();
        app(CaixaUnificadaController::class)->serveMedia(Request::create('/x'), $path)->sendContent();

        return ob_get_clean();
    };

    expect($abrir($nova))->toBe('nova')
        ->and($abrir($antiga))->toBe('antiga')
        ->and(fn () => app(CaixaUnificadaController::class)->serveMedia(Request::create('/x'), $deFora))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('US-WA-072 · whatsapp:midia-privada --dry-run só conta; sem ele move, e rodar de novo não muda nada', function () {
    [$a, $b, $repetido, $conflito] = array_map(fn () => ($this->arquivo)($this->biz->id), range(1, 4));
    $deFora = ($this->arquivo)($this->outra->id);
    foreach ([$a => 'a', $b => 'b', $repetido => 'r', $conflito => 'publico', $deFora => 'x'] as $p => $c) {
        Storage::disk('public')->put($p, $c);
    }
    Storage::disk('public')->put('logos/logo.png', 'fica');
    Storage::disk('whatsapp_midia')->put($repetido, 'r');          // cópia já feita, faltou apagar
    Storage::disk('whatsapp_midia')->put($conflito, 'outro-conteudo');
    $publicoAntes = Storage::disk('public')->allFiles();
    $privadoAntes = Storage::disk('whatsapp_midia')->allFiles();

    $this->artisan('whatsapp:midia-privada', ['--business' => $this->biz->id, '--dry-run' => true])
        ->expectsOutputToContain('a mover: 2')
        ->expectsOutputToContain('já copiados: 1')
        ->expectsOutputToContain('conflitos: 1');
    expect(Storage::disk('public')->allFiles())->toBe($publicoAntes)
        ->and(Storage::disk('whatsapp_midia')->allFiles())->toBe($privadoAntes);

    $this->artisan('whatsapp:midia-privada', ['--business' => $this->biz->id])->expectsOutputToContain('movidos: 2')->assertFailed(); // conflito pede olho humano
    foreach ([$a => 'a', $b => 'b', $repetido => 'r'] as $p => $c) {
        Storage::disk('public')->assertMissing($p);
        expect(Storage::disk('whatsapp_midia')->get($p))->toBe($c);
    }
    expect(Storage::disk('public')->get($conflito))->toBe('publico')
        ->and(Storage::disk('whatsapp_midia')->get($conflito))->toBe('outro-conteudo')
        ->and(Storage::disk('public')->exists($deFora))->toBeTrue() // --business não toca outra empresa
        ->and(Storage::disk('public')->exists('logos/logo.png'))->toBeTrue();

    Storage::disk('public')->delete($conflito);
    $this->artisan('whatsapp:midia-privada', ['--business' => $this->biz->id])->expectsOutputToContain('movidos: 0')->assertSuccessful();
});

it('US-WA-072 · pedido de exclusão apaga o arquivo do disco privado e a cópia antiga do público, só o da conversa', function () {
    $user = ($this->entrar)(['whatsapp.access']);
    $arquivo = ($this->arquivo)($this->biz->id);
    $vizinho = ($this->arquivo)($this->biz->id);
    $mensagem = ($this->mensagem)($this->biz->id, $arquivo);
    foreach (['whatsapp_midia', 'public'] as $disco) {
        Storage::disk($disco)->put($arquivo, 'foto');
    }
    Storage::disk('whatsapp_midia')->put($vizinho, 'foto');

    $r = app(ApagarDadosDaPessoa::class)->apagar((int) $this->biz->id, (int) $mensagem->conversation_id, (int) $user->id);

    expect($r['arquivos'])->toBe(1)
        ->and(Storage::disk('whatsapp_midia')->exists($arquivo))->toBeFalse()
        ->and(Storage::disk('public')->exists($arquivo))->toBeFalse()
        ->and(Storage::disk('whatsapp_midia')->exists($vizinho))->toBeTrue();
});
