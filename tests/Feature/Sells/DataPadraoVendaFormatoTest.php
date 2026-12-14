<?php

declare(strict_types=1);

use App\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * UC-S10 (resources/js/Pages/Sells/Create.casos.md) — a data padrão da venda chega à tela React
 * no formato fixo d/m/Y H:i, qualquer que seja o `date_format` da empresa.
 *
 * A tela lê a data com `toDatetimeLocal` (dia/mês/ano) e o store a grava com o parse explícito
 * `d/m/Y H:i`. Antes, `defaultDatetime` vinha no formato da empresa: numa empresa m/d/Y o dia
 * 14/12 chegava "12/14/2026", virava fevereiro de 2027 ao gravar, e a venda sumia da visão
 * "Hoje" da lista (atrito T6 da medição por tarefa, 2026-12-14).
 *
 * Tenant 98 (ADR 0358). Nunca biz=4.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/seed ausente (sqlite :memory: ou DB vazio) — roda na lane MySQL.');
    }

    $this->bizId = EstoqueFixture::businessId();
    $this->locationId = EstoqueFixture::locationId($this->bizId);
    $this->user = User::where('business_id', $this->bizId)->orderBy('id')->first();
    if (! $this->user) {
        $this->markTestSkipped('Sem user no business seeded.');
    }
});

afterEach(fn () => Carbon::setTestNow());

/** Abre /pos/create (Inertia) com o formato de data e hora dados para a empresa. */
function dataPadraoAbrir(object $test, string $formatoData, int $formatoHora): \Illuminate\Testing\TestResponse
{
    $business = \App\Business::findOrFail($test->bizId);
    $business->date_format = $formatoData;
    $business->time_format = $formatoHora;
    $test->actingAs($test->user);
    session(['user.business_id' => $test->bizId, 'user.id' => $test->user->id, 'business' => $business]);

    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    Permission::findOrCreate('sell.create', 'web');
    $test->user->givePermissionTo('sell.create');
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    DB::table('cash_registers')->insert([
        'business_id' => $test->bizId,
        'location_id' => $test->locationId,
        'user_id' => $test->user->id,
        'status' => 'open',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $manifest = public_path('build-inertia/manifest.json');

    $resposta = $test->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => file_exists($manifest) ? md5_file($manifest) : '1',
    ])->get('/pos/create');

    \PHPUnit\Framework\Assert::assertSame(200, $resposta->status(), 'GET /pos/create não abriu a tela: HTTP '.$resposta->status().' '.mb_substr((string) $resposta->getContent(), 0, 300));

    return $resposta;
}

it('UC-S10 · empresa m/d/Y recebe a data padrão em dia/mês/ano (14/12, não 12/14)', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 14, 15, 30, 0, config('app.timezone')));

    $resposta = dataPadraoAbrir($this, 'm/d/Y', 24);

    expect($resposta->json('component'))->toBe('Sells/Create');
    expect($resposta->json('props.defaultDatetime'))->toBe('14/12/2026 15:30');
});

it('UC-S10 · empresa com hora de 12 h recebe a hora em 24 h (15:30, não 03:30 PM)', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 14, 15, 30, 0, config('app.timezone')));

    $resposta = dataPadraoAbrir($this, 'd/m/Y', 12);

    expect($resposta->json('props.defaultDatetime'))->toBe('14/12/2026 15:30');
});
