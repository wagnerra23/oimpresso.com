<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Schema;
use Modules\Woocommerce\Providers\WoocommerceServiceProvider;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Agendamento do Woocommerce (lote 2.3 da auditoria 2026-12-22).
 *
 * Sync de produtos e pedidos 2×/dia por empresa com sync automático, sem sobreposição; a consulta
 * das empresas só no scheduler, não no boot de todo request; e o `woocommerce:health` agendado,
 * gravando o resultado no log.
 *
 * Tenant de teste 98 (com sync automático) contra o 99 (sem). Tudo dentro de DatabaseTransactions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('business', 'woocommerce_api_settings')) {
        $this->markTestSkipped('Precisa do schema MySQL do UltimatePOS com as colunas do WooCommerce (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    DB::table('system')->updateOrInsert(['key' => 'woocommerce_version'], ['value' => '4.0']);
    // As versões instaladas ficam guardadas no container por request: relê depois de gravar.
    app()->forgetInstance(\App\System::VERSOES);
    $api = ['woocommerce_app_url' => 'https://loja-98.example', 'woocommerce_consumer_key' => 'ck_teste', 'woocommerce_consumer_secret' => 'cs_teste'];
    DB::table('business')->where('id', $this->b98)->update(['woocommerce_api_settings' => json_encode($api + ['enable_auto_sync' => 1])]);
    DB::table('business')->where('id', $this->b99)->update(['woocommerce_api_settings' => json_encode($api + ['enable_auto_sync' => 0])]);
});

/** Eventos agendados para uma empresa, pelo comando. */
function wooAgEventos(Schedule $schedule, int $biz): array
{
    return collect($schedule->events())
        ->filter(fn ($e) => preg_match('/(pos:WoocommerceSyncProducts|pos:WooCommerceSyncOrder|woocommerce:health --business-id=)\s?'.$biz.'(\D|$)/', (string) $e->command))
        ->mapWithKeys(fn ($e) => [preg_replace('/^.*artisan\'?\s+/', '', (string) $e->command) => $e])
        ->all();
}

test('empresa com sync automático tem os 3 crons sem sobreposição; a sem sync não tem nenhum', function () {
    $schedule = new Schedule;
    (new WoocommerceServiceProvider(app()))->agendar($schedule);

    $meus = wooAgEventos($schedule, $this->b98);
    expect(array_keys($meus))->toEqualCanonicalizing([
        'pos:WoocommerceSyncProducts '.$this->b98,
        'pos:WooCommerceSyncOrder '.$this->b98,
        'woocommerce:health --business-id='.$this->b98,
    ]);
    foreach ($meus as $comando => $evento) {
        expect($evento->withoutOverlapping)->toBeTrue("{$comando} sem withoutOverlapping");
        // Validade curta da trava: um processo morto não segura o próximo por 24 h.
        expect($evento->expiresAt)->toBeLessThanOrEqual(120);
    }
    expect($meus['pos:WooCommerceSyncOrder '.$this->b98]->expression)->toBe('0 1,13 * * *');
    expect($meus['woocommerce:health --business-id='.$this->b98]->expression)->toBe('45 6 * * *');
    expect(wooAgEventos($schedule, $this->b99))->toBe([]);
});

test('fora do scheduler a consulta das empresas não roda, mesmo em live e com o Schedule já resolvido', function () {
    $guarda = new ReflectionProperty(WoocommerceServiceProvider::class, 'scheduleRegistered');
    $antes = $guarda->getValue();
    $guarda->setValue(null, false);
    config(['app.env' => 'live']);
    // Como em produção: outro provider já resolveu o Schedule no boot.
    app(Schedule::class);

    try {
        DB::flushQueryLog();
        DB::enableQueryLog();
        // O processo do teste é o do Pest, não `artisan schedule:*`.
        (new WoocommerceServiceProvider(app()))->registerScheduleCommands();
        $consultas = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'woocommerce_api_settings'))->count();
    } finally {
        DB::disableQueryLog();
        config(['app.env' => 'testing']);
        $guarda->setValue(null, $antes);
    }

    expect($consultas)->toBe(0);
    expect(wooAgEventos(app(Schedule::class), $this->b98))->toBe([]);
});

test('só o comando schedule:* conta como scheduler', function (bool $console, array $argv, bool $esperado) {
    expect(WoocommerceServiceProvider::noScheduler($console, $argv))->toBe($esperado);
})->with([
    'cron: artisan schedule:run' => [true, ['artisan', 'schedule:run'], true],
    'artisan schedule:list' => [true, ['artisan', 'schedule:list'], true],
    'fila: artisan queue:work' => [true, ['artisan', 'queue:work'], false],
    'request web' => [false, ['index.php'], false],
    'sem argv' => [true, [], false],
]);

test('woocommerce:health lê as credenciais do JSON da API e grava o resultado no log', function () {
    // Sync recente: com credenciais, schema e DI ok, o resultado tem de ser saudável.
    $dono = (int) DB::table('business')->where('id', $this->b98)->value('owner_id');
    DB::table('woocommerce_sync_logs')->insert([
        'business_id' => $this->b98, 'sync_type' => 'orders', 'operation_type' => 'created', 'data' => null,
        'details' => null, 'created_by' => $dono, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $gravados = [];
    Event::listen(MessageLogged::class, function ($e) use (&$gravados) {
        if ($e->message === '[woocommerce.health]') {
            $gravados[] = [$e->level, $e->context];
        }
    });

    $saudavel = Artisan::call('woocommerce:health', ['--business-id' => $this->b98]);
    DB::table('business')->where('id', $this->b98)->update(['woocommerce_api_settings' => json_encode(['enable_auto_sync' => 1])]);
    $semCredencial = Artisan::call('woocommerce:health', ['--business-id' => $this->b98]);

    expect($saudavel)->toBe(0);
    expect($semCredencial)->toBe(1);
    expect($gravados)->toBe([
        ['info', ['business_id' => $this->b98, 'status' => 'healthy', 'issues' => []]],
        ['warning', ['business_id' => $this->b98, 'status' => 'degraded', 'issues' => ['creds']]],
    ]);
});

test('desligar a sincronização automática tira os crons da empresa e não muda mais nada', function () {
    $api = fn (int $biz) => json_decode((string) DB::table('business')->where('id', $biz)->value('woocommerce_api_settings'), true);
    $agendados = function (int $biz): array {
        $schedule = new Schedule;
        (new WoocommerceServiceProvider(app()))->agendar($schedule);

        return wooAgEventos($schedule, $biz);
    };
    // A 99 também ligada: desligar a 98 não pode levar a outra empresa junto.
    DB::table('business')->where('id', $this->b99)->update(['woocommerce_api_settings' => json_encode($api($this->b98))]);
    DB::table('business')->where('id', $this->b98)->update(['woocommerce_wh_oc_secret' => 'segredo-teste']);
    $antes = $api($this->b98);
    expect($agendados($this->b98))->toHaveCount(3);

    // Sem --desligar só mostra.
    expect(Artisan::call('woocommerce:sync-automatico', ['empresa' => $this->b98]))->toBe(0);
    expect(Artisan::output())->toContain('ligada');
    expect($api($this->b98))->toBe($antes);

    expect(Artisan::call('woocommerce:sync-automatico', ['empresa' => $this->b98, '--desligar' => true]))->toBe(0);
    // De novo: já desligada, não quebra nem muda.
    expect(Artisan::call('woocommerce:sync-automatico', ['empresa' => $this->b98, '--desligar' => true]))->toBe(0);

    unset($antes['enable_auto_sync']);
    expect($api($this->b98))->toBe($antes);
    expect(DB::table('business')->where('id', $this->b98)->value('woocommerce_wh_oc_secret'))->toBe('segredo-teste');
    expect($agendados($this->b98))->toBe([]);
    expect($agendados($this->b99))->toHaveCount(3);
});

test('desligar em empresa inexistente avisa e sai com erro', function () {
    $inexistente = (int) DB::table('business')->max('id') + 1000;

    expect(Artisan::call('woocommerce:sync-automatico', ['empresa' => $inexistente, '--desligar' => true]))->toBe(1);
});
