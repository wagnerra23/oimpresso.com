<?php

declare(strict_types=1);

namespace Modules\Compras\Tests\Feature;

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * US-COM-008 — prova COMPORTAMENTAL do throttle:60,1 do grupo /compras.
 *
 * Até aqui a US só tinha prova de PRESENÇA: o GapsHardeningTest procura o texto
 * `'throttle:60,1'` no web.php e o ComprasSmokeRoutesTest confere o array de
 * middleware da rota. Nenhum dos dois manda requisição. Este arquivo manda 61:
 * as 60 primeiras passam pelo limitador, a 61ª recebe 429 com Retry-After.
 *
 * Alvo: GET /compras/{id}/detalhe com id inexistente (404 barato, sem montar a
 * listagem). O ThrottleRequests conta o hit ANTES de chamar o controller, então
 * o 404 consome a cota igual a um 200.
 *
 * O limitador é por usuário (sha1 do id autenticado). O setUp limpa essa chave:
 * no CT 100 o cache persiste entre runs, e um hit velho faria o 61º virar 50º.
 *
 * @covers-us US-COM-008
 *
 * Tier 0 ADR 0093/0358 — fixtures no tenant fictício 98 (nunca biz=1, nunca biz=4).
 */
class ComprasThrottleComportamentoTest extends TestCase
{
    use DatabaseTransactions;

    /** Tenant fictício canônico de teste (ADR 0358). */
    private const BIZ = 98;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('SQLite-incompatível: Spatie permissions exige schema MySQL UPos (ADR 0101)');
        }
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('users')) {
            $this->markTestSkipped('Tabelas Spatie/users ausentes — rodar php artisan migrate primeiro');
        }

        $permView = Permission::firstOrCreate(['name' => 'compras.view', 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => 'admin#' . self::BIZ, 'guard_name' => 'web', 'business_id' => self::BIZ]);
        $role->givePermissionTo([$permView]);

        $this->admin = User::factory()->create([
            'business_id' => self::BIZ,
            'user_type' => 'user',
            'allow_login' => 1,
        ]);
        $this->admin->assignRole($role);

        // Pacote Compras liberado (mesmo padrão do ComprasPacoteGateTest): sem isto o
        // ComprasLiberado decide pelo ModuleUtil real, que varia por ambiente.
        $this->partialMock(ModuleUtil::class)
            ->shouldReceive('hasThePermissionInSubscription')
            ->andReturn(true);

        // Chave do ThrottleRequests sem limiter nomeado = sha1(id do usuário autenticado).
        RateLimiter::clear(sha1((string) $this->admin->getAuthIdentifier()));
    }

    protected function tearDown(): void
    {
        if (isset($this->admin)) {
            RateLimiter::clear(sha1((string) $this->admin->getAuthIdentifier()));
        }

        parent::tearDown();
    }

    private function bater()
    {
        return $this->actingAs($this->admin)
            ->withSession(['user' => ['business_id' => self::BIZ, 'id' => $this->admin->id]])
            ->getJson('/compras/999999999/detalhe');
    }

    public function test_sessenta_requisicoes_passam_e_a_sexagesima_primeira_recebe_429(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            $resposta = $this->bater();

            $this->assertNotSame(
                429,
                $resposta->getStatusCode(),
                "A requisição {$i} de 60 já foi barrada pelo limitador — o limite ficou abaixo de 60/min."
            );
            // O controller respondeu (404 do id inexistente): a requisição atravessou o grupo inteiro.
            $this->assertSame(404, $resposta->getStatusCode(), "Requisição {$i}: esperado 404 do detalhe inexistente.");
        }

        $sexagesimaPrimeira = $this->bater();

        $this->assertSame(
            429,
            $sexagesimaPrimeira->getStatusCode(),
            'A 61ª requisição em 1 minuto passou: o grupo /compras perdeu o throttle:60,1.'
        );
        $this->assertTrue($sexagesimaPrimeira->headers->has('Retry-After'), '429 sem Retry-After.');
    }
}
