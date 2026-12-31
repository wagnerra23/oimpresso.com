<?php

declare(strict_types=1);

// @covers-us US-WA-338

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Whatsapp\Console\Commands\WebhookCanaryCommand;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\WebhookSegredo;
use Modules\Whatsapp\Services\Drivers\WhatsmeowDriver;
use Tests\Support\WithSeededTenant;

/**
 * Troca do segredo do webhook sem emudecer o canal. Usa a rota real e o corpo como o daemon manda
 * (formulário; a assinatura é sobre o corpo cru, `postHookWithHmac` no fonte da v1.1.3).
 * O daemon é um dublê (Http::fake) que guarda a última chave e a última URL recebidas por canal.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

const DAEMON_338 = 'https://daemon.teste';
const WH_338 = 'segredo-da-url-de-teste';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Requer MySQL com o schema real.');
    }
    $this->biz = $this->seededTenant();
    $this->outra = $this->seededSupportClientTenant();
    config([
        'cache.default' => 'array', 'app.url' => 'https://app.teste',
        'whatsapp.whatsmeow.daemon_url' => DAEMON_338, 'whatsapp.whatsmeow.api_key' => 'admin-de-teste',
        'whatsapp.whatsmeow.webhook_url_secret' => WH_338, 'whatsapp.whatsmeow.hmac_secret' => '',
        'whatsapp.webhook.rate_limit_per_minute' => 1000,
    ]);
    DB::table('whatsapp_webhook_segredos')->delete();
    DB::table('channels')->where('type', Channel::TYPE_WHATSAPP_WHATSMEOW)->update(['status' => 'inactive']);

    $this->uuid = [];
    foreach ([$this->biz->id, $this->outra->id] as $biz) {
        $this->uuid[$biz] = (string) Str::uuid();
        DB::table('business')->where('id', $biz)->update(['uuid' => $this->uuid[$biz]]);
    }

    $this->daemon = new class { public array $chave = []; public array $url = []; public array $criado = []; public int $status = 200; };
    Http::fake(function ($pedido) {
        $d = $this->daemon;
        $token = $pedido->header('Token')[0] ?? '';
        if ($d->status === 200) {
            match (parse_url($pedido->url(), PHP_URL_PATH)) {
                '/session/hmac/config' => $d->chave[$token] = $pedido->data()['hmac_key'],
                '/webhook' => $d->url[$token] = $pedido->data()['webhookurl'],
                '/admin/users' => $d->criado = $pedido->data(),
                default => null,
            };
        }

        return Http::response(['success' => $d->status === 200], $d->status);
    });

    $this->canal = fn (int $biz, string $token) => Channel::query()->withoutGlobalScopes()->forceCreate([
        'business_id' => $biz, 'channel_uuid' => (string) Str::uuid(), 'label' => 'Canal '.$token,
        'type' => Channel::TYPE_WHATSAPP_WHATSMEOW, 'status' => 'active', 'channel_health' => 'healthy',
        'config_json' => $token === '' ? [] : ['whatsmeow_user_token' => $token, 'whatsmeow_webhook_url' => "https://app.teste/api/whatsapp/webhook/whatsmeow/{$this->uuid[$biz]}"],
    ]);
    // Entrega como o daemon faz. Devolve o status HTTP.
    $this->entregar = function (int $biz, string $instancia, ?string $chave, ?string $wh = null): int {
        $campos = ['instanceName' => $instancia, 'jsonData' => json_encode(['type' => 'Ping', 'event' => ['texto' => 'olá & <b>']]), 'userID' => 'u1'];
        $corpo = http_build_query($campos);

        return $this->call('POST', "/api/whatsapp/webhook/whatsmeow/{$this->uuid[$biz]}".($wh === null ? '' : '?wh='.$wh), $campos, [], [], array_filter([
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
            'HTTP_X_HMAC_SIGNATURE' => $chave === null ? null : hash_hmac('sha256', $corpo, $chave),
        ]), $corpo)->getStatusCode();
    };
    $this->comando = function (array $opcoes = ['--aplicar' => true]): array {
        $codigo = Artisan::call('whatsapp:whatsmeow-segredo-webhook', $opcoes);

        return [$codigo, Artisan::output()];
    };
    // Primeira troca completa: chave, entrega assinada, URL limpa, janela vencida.
    $this->concluir = function (Channel $canal, string $token): string {
        ($this->comando)();
        ($this->entregar)((int) $canal->business_id, $canal->whatsmeowUserName(), $this->daemon->chave[$token]);
        ($this->comando)();
        $this->travel(61)->minutes();

        return $this->daemon->chave[$token];
    };
});

it('sem --aplicar só mostra o que faria', function () {
    ($this->canal)($this->biz->id, 'tok');

    [$codigo, $saida] = ($this->comando)([]);

    expect($codigo)->toBe(0)->and($saida)->toContain('trocaria a chave')->toContain('Simulação')
        ->and(DB::table('whatsapp_webhook_segredos')->count())->toBe(0);
    Http::assertNothingSent();
});

it('a URL só perde o segredo depois de uma entrega real assinada, e a antiga vale pela janela', function () {
    $canal = ($this->canal)($this->biz->id, 'tok');

    ($this->comando)();
    $chave = $this->daemon->chave['tok'];
    expect(strlen($chave))->toBe(64)->and($this->daemon->url)->toBe([]);

    // Rodar de novo sem prova não troca a chave nem mexe na URL.
    ($this->comando)();
    expect($this->daemon->chave['tok'])->toBe($chave)->and($this->daemon->url)->toBe([]);
    expect(($this->entregar)($this->biz->id, $canal->whatsmeowUserName(), null, WH_338))->toBe(200);

    expect(($this->entregar)($this->biz->id, $canal->whatsmeowUserName(), $chave))->toBe(200);
    ($this->comando)();
    expect($this->daemon->url['tok'])->toEndWith($this->uuid[$this->biz->id])->not->toContain('wh=');
    expect(($this->entregar)($this->biz->id, $canal->whatsmeowUserName(), null, WH_338))->toBe(200);

    $this->travel(61)->minutes();
    expect(($this->entregar)($this->biz->id, $canal->whatsmeowUserName(), null, WH_338))->toBe(401)
        ->and(($this->entregar)($this->biz->id, $canal->whatsmeowUserName(), $chave))->toBe(200)
        ->and(($this->entregar)($this->biz->id, $canal->whatsmeowUserName(), str_repeat('0', 64)))->toBe(401);

    // Religar os eventos não devolve o segredo à URL.
    app(WhatsmeowDriver::class)->resubscribeEvents($canal);
    expect($this->daemon->url['tok'])->not->toContain('wh=');
});

it('na troca seguinte a chave anterior vale pela janela, e rodar de novo dentro dela não troca', function () {
    $canal = ($this->canal)($this->biz->id, 'tok');
    $antiga = ($this->concluir)($canal, 'tok');

    ($this->comando)();
    $nova = $this->daemon->chave['tok'];
    expect($nova)->not->toBe($antiga);
    foreach ([$antiga, $nova] as $chave) {
        expect(($this->entregar)($this->biz->id, $canal->whatsmeowUserName(), $chave))->toBe(200);
    }

    [, $saida] = ($this->comando)();
    expect($saida)->toContain('já trocado')->and($this->daemon->chave['tok'])->toBe($nova);

    $this->travel(61)->minutes();
    expect(($this->entregar)($this->biz->id, $canal->whatsmeowUserName(), $antiga))->toBe(401)
        ->and(($this->entregar)($this->biz->id, $canal->whatsmeowUserName(), $nova))->toBe(200);
});

it('daemon que falha não derruba nada: a anterior segue valendo e a próxima execução termina com a mesma chave', function () {
    $canal = ($this->canal)($this->biz->id, 'tok');
    $antiga = ($this->concluir)($canal, 'tok');

    $this->daemon->status = 500;
    [$codigo] = ($this->comando)();
    expect($codigo)->toBe(1)->and(DB::table('whatsapp_webhook_segredos')->count())->toBe(2);
    $this->travel(5)->hours();
    expect(($this->entregar)($this->biz->id, $canal->whatsmeowUserName(), $antiga))->toBe(200);
    app(WhatsmeowDriver::class)->resubscribeEvents($canal);

    $this->daemon->status = 200;
    [$codigo] = ($this->comando)();
    expect($codigo)->toBe(0)->and(DB::table('whatsapp_webhook_segredos')->count())->toBe(2)
        ->and($this->daemon->url['tok'])->not->toContain('wh=')
        ->and(($this->entregar)($this->biz->id, $canal->whatsmeowUserName(), $this->daemon->chave['tok']))->toBe(200);
});

it('--reconfirmar regrava a chave atual no daemon, sem criar outra', function () {
    $canal = ($this->canal)($this->biz->id, 'tok');
    $chave = ($this->concluir)($canal, 'tok');
    $this->daemon->chave = $this->daemon->url = [];

    ($this->comando)(['--aplicar' => true, '--reconfirmar' => true]);

    expect($this->daemon->chave)->toBe(['tok' => $chave])->and($this->daemon->url['tok'])->not->toContain('wh=')
        ->and(DB::table('whatsapp_webhook_segredos')->count())->toBe(1);
});

it('a chave de uma empresa não abre a outra, e o corte da URL de uma não atinge a outra', function () {
    $canal = ($this->canal)($this->biz->id, 'tok');
    $vizinho = ($this->canal)($this->outra->id, 'tok99');
    ($this->comando)(['--aplicar' => true, '--business' => $this->biz->id]);
    $chave = $this->daemon->chave['tok'];
    ($this->entregar)($this->biz->id, $canal->whatsmeowUserName(), $chave);
    ($this->comando)(['--aplicar' => true, '--business' => $this->biz->id]);
    $this->travel(61)->minutes();

    expect($this->daemon->chave)->not->toHaveKey('tok99')
        ->and(($this->entregar)($this->outra->id, $vizinho->whatsmeowUserName(), $chave))->toBe(401)
        ->and(($this->entregar)($this->outra->id, $vizinho->whatsmeowUserName(), null, WH_338))->toBe(200)
        ->and(($this->entregar)($this->biz->id, $canal->whatsmeowUserName(), null, WH_338))->toBe(401);
});

it('falhar ao anotar a confirmação não recusa a entrega assinada', function () {
    $canal = ($this->canal)($this->biz->id, 'tok');
    ($this->comando)();
    WebhookSegredo::updating(fn () => throw new RuntimeException('banco fora'));

    try {
        expect(($this->entregar)($this->biz->id, $canal->whatsmeowUserName(), $this->daemon->chave['tok']))->toBe(200);
    } finally {
        WebhookSegredo::flushEventListeners();
    }
});

it('empresa com um canal ainda na URL antiga continua aceitando o ?wh=', function () {
    $canal = ($this->canal)($this->biz->id, 'tok');
    ($this->concluir)($canal, 'tok');
    $atrasado = ($this->canal)($this->biz->id, 'tok2');

    expect(($this->entregar)($this->biz->id, $atrasado->whatsmeowUserName(), null, WH_338))->toBe(200);
});

it('o canário assina como o daemon, mas não vale como prova de que o daemon assina', function () {
    ($this->canal)($this->biz->id, 'tok');
    ($this->comando)();
    $corpo = WebhookCanaryCommand::syntheticPresenceBody();
    $url = "/api/whatsapp/webhook/whatsmeow/{$this->uuid[$this->biz->id]}";

    $this->artisan('whatsapp:webhook-canary', ['--url' => 'https://app.teste'.$url])->assertExitCode(0);
    $enviado = Http::recorded(fn ($p) => str_starts_with($p->url(), 'https://app.teste'))->first()[0];
    expect($enviado->url())->not->toContain('wh=');

    $this->call('POST', $url, [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_X_HMAC_SIGNATURE' => $enviado->header('x-hmac-signature')[0],
    ], $corpo)->assertOk();
    expect(DB::table('whatsapp_webhook_segredos')->whereNotNull('confirmado_em')->count())->toBe(0);
});

it('canal novo nasce assinando depois da prova; antes dela, com o segredo na URL', function () {
    $novo = ($this->canal)($this->biz->id, '');
    app(WhatsmeowDriver::class)->provisionSession($novo, $this->uuid[$this->biz->id]);
    expect($this->daemon->criado)->not->toHaveKey('hmacKey')->and($this->daemon->criado['webhook'])->toContain('wh=');

    ($this->concluir)(($this->canal)($this->biz->id, 'tok'), 'tok');
    app(WhatsmeowDriver::class)->provisionSession($novo, $this->uuid[$this->biz->id]);
    expect($this->daemon->criado['webhook'])->not->toContain('wh=')
        ->and(($this->entregar)($this->biz->id, $novo->whatsmeowUserName(), $this->daemon->criado['hmacKey']))->toBe(200);
});

it('a chave fica cifrada no banco e nunca aparece na saída', function () {
    ($this->canal)($this->biz->id, 'tok');
    [, $saida] = ($this->comando)();
    $chave = $this->daemon->chave['tok'];

    expect($saida)->not->toContain($chave)->not->toContain(WH_338)
        ->and((string) DB::table('whatsapp_webhook_segredos')->value('segredo'))->not->toContain($chave);
});

it('janela menor que as retentativas do daemon é recusada', function () {
    ($this->canal)($this->biz->id, 'tok');

    expect(($this->comando)(['--aplicar' => true, '--janela' => 5])[0])->toBe(1);
    Http::assertNothingSent();
});
