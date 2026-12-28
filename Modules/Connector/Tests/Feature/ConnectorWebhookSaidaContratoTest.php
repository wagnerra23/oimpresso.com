<?php

declare(strict_types=1);
// @covers-us US-CONN-021

use App\Events\SellCreatedOrModified;
use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Modules\Connector\Entities\WebhookDestino;
use Modules\Connector\Entities\WebhookEntrega;
use Modules\Connector\Jobs\EnviarWebhookSaidaJob;
use Modules\Connector\Listeners\VendaFinalizadaParaWebhookSaida;
use Modules\Connector\Services\WebhookSaida\DisparadorWebhookSaida;
use Modules\Connector\Services\WebhookSaida\ResolvedorDns;
use Modules\Connector\Services\WebhookSaida\UrlDestinoRecusada;
use Modules\Connector\Services\WebhookSaida\ValidadorUrlDestino;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Contrato dos webhooks de saída (US-CONN-021): só a empresa dona recebe, o payload não leva
 * dado pessoal, a entrega é assinada de forma verificável, a mesma venda não avisa duas vezes e
 * destino que recusa não vira "entregue".
 *
 * Tenant 98 contra 99 (ADR 0358). ⚠️ SKIP em SQLite (schema UltimatePOS com FK para business).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: FK para business do schema UltimatePOS (ADR 0358).');
    }
    if (! Schema::hasTable('connector_webhook_destinos')) {
        $this->markTestSkipped('Tabelas de webhook de saída ausentes — migration do Connector não rodou.');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    whDns(['93.184.216.34']);
});

/** Troca o DNS por uma resposta fixa: o teste não depende da rede. */
function whDns(array $ips): void
{
    app()->instance(ResolvedorDns::class, new class($ips) extends ResolvedorDns
    {
        public function __construct(private array $fixos)
        {
        }

        public function ips(string $host): array
        {
            return $this->fixos;
        }
    });
}

function whDestino(int $biz, string $url, array $eventos = [DisparadorWebhookSaida::VENDA_FINALIZADA]): WebhookDestino
{
    // SUPERADMIN: fixture grava em duas empresas; o escopo é provado nos asserts.
    return WebhookDestino::withoutGlobalScopes()->create([
        'business_id' => $biz, 'url' => $url, 'segredo' => 'segredo-teste-'.$biz, 'eventos' => $eventos,
    ]);
}

function whVenda(int $biz, string $status, int $id = 990001): Transaction
{
    return (new Transaction())->forceFill([
        'id' => $id, 'business_id' => $biz, 'type' => 'sell', 'status' => $status,
        'invoice_no' => 'T-'.$id, 'transaction_date' => '2026-10-26 10:00:00',
        'final_total' => '150.0000', 'payment_status' => 'paid', 'location_id' => null,
    ]);
}

it('US-CONN-021 · sem destino cadastrado nada é criado nem enfileirado', function () {
    Queue::fake();

    expect(app(DisparadorWebhookSaida::class)->disparar($this->b98, DisparadorWebhookSaida::VENDA_FINALIZADA, 1, []))->toBe(0);
    Queue::assertNothingPushed();
});

it('US-CONN-021 · com a fila padrão em sync, o envio não roda dentro da gravação da venda', function () {
    config(['queue.default' => 'sync']);
    Http::fake(['*' => Http::response('erro', 500)]);
    $d = whDestino($this->b98, 'https://destino-98.example/hook');
    $antes = DB::table('jobs')->count();

    DB::transaction(function () use ($antes) {
        app(VendaFinalizadaParaWebhookSaida::class)->handle(new SellCreatedOrModified(whVenda($this->b98, 'final')));
        expect(DB::table('jobs')->count())->toBe($antes); // antes do commit, nada na fila
    });

    Http::assertNothingSent();
    $job = DB::table('jobs')->orderByDesc('id')->first();
    expect(DB::table('jobs')->count())->toBe($antes + 1)
        ->and($job->queue)->toBe('default')
        ->and(json_decode($job->payload, true)['displayName'])->toBe(EnviarWebhookSaidaJob::class)
        // SUPERADMIN: leitura da entrega da fixture.
        ->and(WebhookEntrega::withoutGlobalScopes()->where('destino_id', $d->id)->value('status'))->toBe(WebhookEntrega::PENDENTE);
});

it('US-CONN-021 · fila fora do ar não derruba a venda e a entrega fica falhou com o motivo', function () {
    config(['queue.connections.database.table' => 'tabela_de_jobs_inexistente']);
    $d = whDestino($this->b98, 'https://destino-98.example/hook');

    // A falha acontece no commit, depois do try/catch do listener: não pode sair daqui.
    $gravou = DB::transaction(function () {
        app(VendaFinalizadaParaWebhookSaida::class)->handle(new SellCreatedOrModified(whVenda($this->b98, 'final')));

        return true;
    });

    // SUPERADMIN: leitura da entrega da fixture.
    $entrega = WebhookEntrega::withoutGlobalScopes()->where('destino_id', $d->id)->firstOrFail();
    expect($gravou)->toBeTrue()
        ->and($entrega->status)->toBe(WebhookEntrega::FALHOU)
        ->and($entrega->ultimo_erro)->toStartWith('não entrou na fila');
});

it('US-CONN-021 · venda da 98 avisa só o destino da 98, uma vez, sem dado pessoal', function () {
    Queue::fake();
    $d98 = whDestino($this->b98, 'https://destino-98.example/hook');
    $d99 = whDestino($this->b99, 'https://destino-99.example/hook');
    $listener = app(VendaFinalizadaParaWebhookSaida::class);

    $listener->handle(new SellCreatedOrModified(whVenda($this->b98, 'draft')));
    expect(WebhookEntrega::withoutGlobalScopes()->whereIn('destino_id', [$d98->id, $d99->id])->count())->toBe(0);

    $listener->handle(new SellCreatedOrModified(whVenda($this->b98, 'final')));
    $listener->handle(new SellCreatedOrModified(whVenda($this->b98, 'final'))); // editada depois

    // SUPERADMIN: leitura das entregas das duas empresas para provar o isolamento.
    $entregas = WebhookEntrega::withoutGlobalScopes()->whereIn('destino_id', [$d98->id, $d99->id])->get();
    expect($entregas)->toHaveCount(1)
        ->and((int) $entregas[0]->destino_id)->toBe((int) $d98->id)
        ->and((int) $entregas[0]->business_id)->toBe($this->b98);

    $dados = $entregas[0]->payload['dados'];
    // Conjunto exato, sem ordem: a coluna JSON do MySQL não preserva a ordem das chaves.
    // Chave a mais ou a menos reprova (proteção contra dado pessoal no webhook).
    expect(array_keys($dados))->toEqualCanonicalizing(['venda_id', 'numero', 'data', 'total', 'situacao_pagamento', 'local_id'])
        ->and($dados['venda_id'])->toBe(990001);

    Queue::assertPushed(EnviarWebhookSaidaJob::class, 1);
    Queue::assertPushed(EnviarWebhookSaidaJob::class, fn ($job) => $job->businessId === $this->b98);
});

it('US-CONN-021 · entrega sai assinada e o destino consegue conferir a assinatura', function () {
    Queue::fake();
    $d = whDestino($this->b98, 'https://destino-98.example/hook');
    app(DisparadorWebhookSaida::class)->disparar($this->b98, DisparadorWebhookSaida::VENDA_FINALIZADA, 7, ['venda_id' => 7]);
    // SUPERADMIN: busca da entrega recém-criada na fixture.
    $entrega = WebhookEntrega::withoutGlobalScopes()->where('destino_id', $d->id)->firstOrFail();

    Http::fake(['destino-98.example/*' => Http::response('', 204)]);
    (new EnviarWebhookSaidaJob($this->b98, (int) $entrega->id))->handle();

    Http::assertSent(function (HttpRequest $r) use ($entrega) {
        [$t, $v1] = array_map(fn ($p) => explode('=', $p, 2)[1], explode(',', $r->header('X-Oimpresso-Signature')[0]));
        $esperado = hash_hmac('sha256', $t.'.'.$r->body(), 'segredo-teste-'.$this->b98);

        return $r->url() === 'https://destino-98.example/hook'
            && $r->header('X-Oimpresso-Delivery')[0] === $entrega->entrega_uuid
            && hash_equals($esperado, $v1);
    });
    expect($entrega->fresh()->status)->toBe(WebhookEntrega::ENTREGUE)
        ->and((int) $entrega->fresh()->http_status)->toBe(204);
});

it('US-CONN-021 · destino que recusa não vira entregue e, esgotadas as tentativas, fica falhou', function () {
    Queue::fake();
    $d = whDestino($this->b98, 'https://destino-98.example/hook');
    app(DisparadorWebhookSaida::class)->disparar($this->b98, DisparadorWebhookSaida::VENDA_FINALIZADA, 8, ['venda_id' => 8]);
    // SUPERADMIN: busca da entrega recém-criada na fixture.
    $entrega = WebhookEntrega::withoutGlobalScopes()->where('destino_id', $d->id)->firstOrFail();
    $job = new EnviarWebhookSaidaJob($this->b98, (int) $entrega->id);

    Http::fake(['destino-98.example/*' => Http::response('erro', 500)]);
    expect(fn () => $job->handle())->toThrow(RuntimeException::class);

    $depois = $entrega->fresh();
    expect($depois->status)->toBe(WebhookEntrega::PENDENTE)
        ->and((int) $depois->tentativas)->toBe(1)
        ->and($depois->ultimo_erro)->toBe('HTTP 500');

    $job->failed(null);
    expect($entrega->fresh()->status)->toBe(WebhookEntrega::FALHOU);
});

it('US-CONN-021 · job com o business errado não envia a entrega de outra empresa', function () {
    Queue::fake();
    $d = whDestino($this->b98, 'https://destino-98.example/hook');
    app(DisparadorWebhookSaida::class)->disparar($this->b98, DisparadorWebhookSaida::VENDA_FINALIZADA, 9, ['venda_id' => 9]);
    // SUPERADMIN: busca da entrega recém-criada na fixture.
    $entrega = WebhookEntrega::withoutGlobalScopes()->where('destino_id', $d->id)->firstOrFail();

    Http::fake();
    (new EnviarWebhookSaidaJob($this->b99, (int) $entrega->id))->handle();

    Http::assertNothingSent();
    expect($entrega->fresh()->status)->toBe(WebhookEntrega::PENDENTE);
});

it('US-CONN-021 · segredo do destino fica cifrado no banco e fora do JSON', function () {
    $d = whDestino($this->b98, 'https://destino-98.example/hook');

    $cru = (string) DB::table('connector_webhook_destinos')->where('id', $d->id)->value('segredo');
    expect(str_contains($cru, 'segredo-teste'))->toBeFalse()
        ->and($d->toArray())->not->toHaveKey('segredo');
});

it('US-CONN-021 · a mesma venda não duplica nem quando a conferência prévia não enxerga a outra gravação', function () {
    Queue::fake();
    $d = whDestino($this->b98, 'https://destino-98.example/hook');
    $disparar = fn () => app(DisparadorWebhookSaida::class)
        ->disparar($this->b98, DisparadorWebhookSaida::VENDA_FINALIZADA, 11, ['venda_id' => 11], umaVezPorRecurso: true);
    expect($disparar())->toBe(1);

    // Simula a corrida: a entrega da outra gravação existe, mas o exists() não a encontra.
    DB::table('connector_webhook_entregas')->where('destino_id', $d->id)->update(['recurso_id' => null]);

    expect($disparar())->toBe(0)
        ->and(DB::table('connector_webhook_entregas')->where('destino_id', $d->id)->count())->toBe(1);
    Queue::assertPushed(EnviarWebhookSaidaJob::class, 1);
});

it('US-CONN-021 · evento que pode repetir continua criando uma entrega por ocorrência', function () {
    Queue::fake();
    $d = whDestino($this->b98, 'https://destino-98.example/hook');
    foreach ([1, 2] as $_) {
        app(DisparadorWebhookSaida::class)->disparar($this->b98, DisparadorWebhookSaida::VENDA_FINALIZADA, 12, []);
    }

    expect(DB::table('connector_webhook_entregas')->where('destino_id', $d->id)->count())->toBe(2);
});

it('US-CONN-021 · URL que não é https público é recusada', function (string $url, array $dns) {
    whDns($dns);

    expect(fn () => app(ValidadorUrlDestino::class)->validar($url))->toThrow(UrlDestinoRecusada::class);
})->with([
    'http' => ['http://loja.example/hook', ['93.184.216.34']],
    'sem esquema' => ['loja.example/hook', ['93.184.216.34']],
    'usuário na URL' => ['https://a:b@loja.example/hook', ['93.184.216.34']],
    'localhost' => ['https://localhost/hook', ['127.0.0.1']],
    'loopback' => ['https://127.0.0.1/hook', []],
    'loopback decimal' => ['https://2130706433/hook', ['127.0.0.1']],
    'loopback abreviado' => ['https://127.1/hook', ['127.0.0.1']],
    'rede interna' => ['https://10.0.0.5/hook', []],
    'metadata' => ['https://169.254.169.254/latest/meta-data', []],
    'tailscale' => ['https://100.100.100.100/hook', []],
    'IPv6 loopback' => ['https://[::1]/hook', []],
    'IPv6 com IPv4 embutido' => ['https://[::ffff:10.0.0.5]/hook', []],
    'IPv6 link-local' => ['https://[fe80::1]/hook', []],
    'nome que aponta para dentro' => ['https://loja.example/hook', ['192.168.0.10']],
    'um IP público e um interno' => ['https://loja.example/hook', ['93.184.216.34', '10.0.0.5']],
    'nome que não resolve' => ['https://loja.example/hook', []],
]);

it('US-CONN-021 · URL pública é aceita e o envio fica preso ao IP conferido, sem seguir redirecionamento', function () {
    $alvo = app(ValidadorUrlDestino::class)->validar('https://Loja.example:8443/hook');
    expect($alvo)->toBe(['host' => 'loja.example', 'porta' => 8443, 'ips' => ['93.184.216.34']]);

    $opcoes = EnviarWebhookSaidaJob::opcoesSeguras($alvo);
    expect($opcoes['allow_redirects'])->toBeFalse()
        ->and($opcoes['curl'][CURLOPT_RESOLVE])->toBe(['loja.example:8443:93.184.216.34']);
});

it('US-CONN-021 · DNS que passou a apontar para dentro depois do cadastro não recebe envio', function () {
    Queue::fake();
    Http::fake();
    $d = whDestino($this->b98, 'https://destino-98.example/hook');
    app(DisparadorWebhookSaida::class)->disparar($this->b98, DisparadorWebhookSaida::VENDA_FINALIZADA, 13, []);
    // SUPERADMIN: busca da entrega recém-criada na fixture.
    $entrega = WebhookEntrega::withoutGlobalScopes()->where('destino_id', $d->id)->firstOrFail();

    whDns(['169.254.169.254']);
    (new EnviarWebhookSaidaJob($this->b98, (int) $entrega->id))->handle();

    Http::assertNothingSent();
    expect($entrega->fresh()->status)->toBe(WebhookEntrega::FALHOU)
        ->and($entrega->fresh()->ultimo_erro)->toContain('rede interna');
});

it('US-CONN-021 · redirecionamento do destino vira falha, não visita', function () {
    Queue::fake();
    $d = whDestino($this->b98, 'https://destino-98.example/hook');
    app(DisparadorWebhookSaida::class)->disparar($this->b98, DisparadorWebhookSaida::VENDA_FINALIZADA, 14, []);
    // SUPERADMIN: busca da entrega recém-criada na fixture.
    $entrega = WebhookEntrega::withoutGlobalScopes()->where('destino_id', $d->id)->firstOrFail();

    Http::fake(['*' => Http::response('', 302, ['Location' => 'https://10.0.0.5/'])]);
    expect(fn () => (new EnviarWebhookSaidaJob($this->b98, (int) $entrega->id))->handle())->toThrow(RuntimeException::class);

    Http::assertSentCount(1);
    expect($entrega->fresh()->ultimo_erro)->toBe('HTTP 302');
});
