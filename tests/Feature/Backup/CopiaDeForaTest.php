<?php

declare(strict_types=1);

// @covers-us US-SUPER-008
// @covers-us US-WA-338

use App\Backup\CopiaDeFora;
use App\Notifications\AvisoDaLojaNotification;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;

/** A cópia que outro servidor vem buscar: a tela mostra a última, e a equipe é avisada quando ela não veio. */
uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->anotacao = sys_get_temp_dir().'/copia-de-fora-'.uniqid().'/anotacao.txt';
    config(['backup.copia_de_fora' => $this->anotacao, 'backup.whatsmeow_de_fora' => $this->anotacao.'.whatsapp', 'constants.administrator_usernames' => 'plataforma.teste']);
    Cache::flush();
    Notification::fake();
    Permission::firstOrCreate(['name' => 'backup', 'guard_name' => 'web']);
    $this->equipe = User::factory()->create(['business_id' => $this->seededTenant()->id, 'username' => 'plataforma.teste', 'status' => 'active', 'allow_login' => 1])->fresh();
    $this->levar = function (int $horasAtras): void {
        @mkdir(dirname($this->anotacao), 0700, true);
        file_put_contents($this->anotacao, "2026-12-27-01-30-04.zip\n");
        touch($this->anotacao, now()->subHours($horasAtras)->getTimestamp());
    };
});

afterEach(function () {
    @unlink($this->anotacao);
    @unlink($this->anotacao.'.whatsapp');
    @rmdir(dirname($this->anotacao));
});

it('UC-BKP-16 · a cópia que não saiu do servidor desde ontem avisa a equipe, uma vez por dia', function () {
    ($this->levar)(5);
    $this->artisan('backup:de-fora')->expectsOutputToContain('2026-12-27-01-30-04.zip')->assertSuccessful();
    Notification::assertNothingSent();

    ($this->levar)(29);
    $this->artisan('backup:de-fora')->assertFailed();
    $this->artisan('backup:de-fora')->assertFailed();
    Notification::assertSentToTimes($this->equipe, AvisoDaLojaNotification::class, 1);
});

it('UC-BKP-16 · sem nada anotado, o primeiro dia só começa a conta, e o dia seguinte acusa', function () {
    $this->artisan('backup:de-fora')->assertSuccessful();
    expect(CopiaDeFora::estado())->toBe(['quando' => null, 'arquivo' => null, 'em_dia' => false]);
    Notification::assertNothingSent();

    $this->travel(27)->hours();
    $this->artisan('backup:de-fora')->assertFailed();
    Notification::assertSentToTimes($this->equipe, AvisoDaLojaNotification::class, 1);
});

it('US-WA-338 · a cópia das sessões do WhatsApp que parou de chegar avisa a equipe; sem instalar, não acusa', function () {
    ($this->levar)(3);
    $this->artisan('backup:de-fora')->assertSuccessful();

    touch($this->anotacao.'.whatsapp', now()->subHours(5)->getTimestamp());
    $this->artisan('backup:de-fora')->assertSuccessful();
    Notification::assertNothingSent();

    touch($this->anotacao.'.whatsapp', now()->subHours(29)->getTimestamp());
    $this->artisan('backup:de-fora')->assertFailed();
    Notification::assertSentToTimes($this->equipe, AvisoDaLojaNotification::class, 1);
});

it('UC-BKP-16 · a tela recebe o arquivo, a hora e se está em dia', function () {
    $this->equipe->givePermissionTo('backup');
    $this->actingAs($this->equipe);
    session(['user.business_id' => $this->equipe->business_id, 'business.id' => $this->equipe->business_id]);
    $fora = fn () => $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->get('/backup')->assertOk()->json('props.destino.fora');

    ($this->levar)(3);
    expect($fora())->toMatchArray(['arquivo' => '2026-12-27-01-30-04.zip', 'em_dia' => true])->and($fora()['quando'])->not->toBeNull();
    ($this->levar)(40);
    expect($fora()['em_dia'])->toBeFalse();
});
