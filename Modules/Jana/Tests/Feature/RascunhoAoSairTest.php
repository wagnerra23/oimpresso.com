<?php

declare(strict_types=1);

use App\Services\FeatureFlagService;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Http\Controllers\TelaUnicaController;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(Tests\TestCase::class);

/**
 * Trocar de conversa ou fechar a aba com rascunho da Jana aberto pergunta antes (UC-JUNICA-34): o servidor
 * diz, dos registros abertos ao lado, quais têm rascunho sem salvar. [T0] só os da própria pessoa, na
 * própria empresa. Empresas fictícias 98 e 99 (ADR 0358). Tabela sintética: só no sqlite em memória.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Cria tabela sintética: só no sqlite em memória.');
    }
    Schema::dropIfExists('jana_rascunhos');
    Schema::create('jana_rascunhos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('user_id');
        $t->string('tipo', 40);
        $t->unsignedBigInteger('registro_id');
        $t->text('campos');
        $t->string('estado', 12);
        $t->timestamps();
    });
    $base = ['business_id' => 98, 'user_id' => 10, 'tipo' => 'os_grafica', 'campos' => '[]', 'estado' => 'aberto'];
    DB::table('jana_rascunhos')->insert([
        ['registro_id' => 12] + $base,
        ['registro_id' => 13, 'estado' => 'salvo'] + $base,
        ['registro_id' => 14, 'estado' => 'descartado'] + $base,
        ['registro_id' => 15, 'user_id' => 11] + $base,
        ['registro_id' => 16, 'business_id' => 99] + $base,
        ['registro_id' => 7, 'tipo' => 'orcamento_grafica'] + $base,
    ]);
    $this->chaves = true;
    app()->instance(FeatureFlagService::class, new class($this) extends FeatureFlagService
    {
        public function __construct(private $teste) {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return $this->teste->chaves;
        }
    });
});

afterEach(function () {
    app()->forgetInstance(FeatureFlagService::class);
    if (DB::connection()->getDriverName() === 'sqlite') {
        Schema::dropIfExists('jana_rascunhos');
    }
});

/** @return array{0: int, 1: list<array{tipo: string, id: int}>|null} */
function rasPedir($t, array $registros, int $userId = 10, int $empresa = 98): array
{
    $quem = (new User)->forceFill(['id' => $userId, 'business_id' => $empresa]);
    $t->actingAs($quem);
    session(['user.business_id' => $empresa, 'business.id' => $empresa, 'user.id' => $userId]);
    $request = Request::create('/ia/unica/rascunhos/abertos', 'POST', ['registros' => $registros]);
    $request->setUserResolver(fn () => $quem);
    $request->setLaravelSession(app('session.store'));
    app()->instance('request', $request);
    try {
        $r = app()->call([app(TelaUnicaController::class), 'rascunhosAbertos'], ['request' => $request]);

        return [$r->getStatusCode(), $r->getData(true)['abertos']];
    } catch (HttpException $e) {
        return [$e->getStatusCode(), null];
    }
}

const RAS_ABERTOS = [
    ['tipo' => 'os_grafica', 'id' => 12], ['tipo' => 'os_grafica', 'id' => 13], ['tipo' => 'os_grafica', 'id' => 14],
    ['tipo' => 'os_grafica', 'id' => 15], ['tipo' => 'os_grafica', 'id' => 16], ['tipo' => 'os_grafica', 'id' => 7],
    ['tipo' => 'orcamento_grafica', 'id' => 7],
];

it('UC-JUNICA-34: só os registros com rascunho aberto da pessoa, sem salvo nem descartado', function () {
    expect(rasPedir($this, RAS_ABERTOS))->toBe([200, [['tipo' => 'os_grafica', 'id' => 12], ['tipo' => 'orcamento_grafica', 'id' => 7]]])
        ->and(rasPedir($this, [['tipo' => 'os_grafica', 'id' => 13]]))->toBe([200, []])
        ->and(rasPedir($this, []))->toBe([200, []]);
});

it('UC-JUNICA-34 [T0]: rascunho de outra pessoa ou de outra empresa não conta', function () {
    expect(rasPedir($this, RAS_ABERTOS, 11))->toBe([200, [['tipo' => 'os_grafica', 'id' => 15]]])
        ->and(rasPedir($this, RAS_ABERTOS, 10, 99))->toBe([200, [['tipo' => 'os_grafica', 'id' => 16]]]);
});

it('UC-JUNICA-34: vale para toda empresa, sem chave (decisão [W] 2026-12-17)', function () {
    $this->chaves = false;

    expect(rasPedir($this, RAS_ABERTOS)[0])->toBe(200);
});
