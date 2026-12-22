<?php

declare(strict_types=1);

use App\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Laravel\Passport\Passport;
use Modules\Connector\Http\Middleware\LimitaChamadaSemLogin;

uses(Tests\TestCase::class);

/**
 * Auditoria do Connector, lote 4: de quem é o limite de requisições da API.
 *
 * Contrato: lojas atrás do mesmo IP não dividem limite; empresas que usam o mesmo usuário (o
 * desktop) em IPs diferentes também não; quem não se autentica é limitado por IP, sem
 * derrubar quem tem token válido no mesmo IP.
 *
 * Sem banco: usuário só em memória e a rota `clock-in`, que responde 410 sem consultar nada.
 */
const LIM_ROTA = '/connector/api/clock-in';

function limIp(): string
{
    return '10.'.random_int(0, 255).'.'.random_int(0, 255).'.'.random_int(1, 254);
}

function limChamar($teste, ?int $usuario, string $ip)
{
    Auth::forgetGuards();
    if ($usuario !== null) {
        $u = (new User())->forceFill(['id' => $usuario, 'business_id' => 98]);
        $u->setRelation('business', null); // o middleware timezone leria o banco
        Passport::actingAs($u, [], 'api');
    }

    return $teste->withServerVariables(['REMOTE_ADDR' => $ip])->postJson(LIM_ROTA);
}

beforeEach(function () {
    // O contador pode viver num cache persistente (o CT 100 usa arquivo): IP e usuário sorteados
    // por caso evitam herdar a contagem de outra execução.
    [$this->ip, $this->outroIp] = [limIp(), limIp()];
    [$this->a, $this->b] = [random_int(10 ** 8, 10 ** 9), random_int(10 ** 9 + 1, 2 * 10 ** 9)];
    if (! file_exists(storage_path('oauth-private.key'))) {
        Artisan::call('passport:keys', ['--force' => true]);
    }
});

it('a ordem efetiva é sem-login, auth, limite — em toda rota connector/api', function () {
    $router = app('router');
    $rotas = collect($router->getRoutes()->getRoutes())
        ->filter(fn ($r) => str_starts_with($r->uri(), 'connector/api'));
    expect($rotas->count())->toBeGreaterThan(50);

    foreach ($rotas as $rota) {
        $pilha = array_values($router->gatherRouteMiddleware($rota));
        $pos = fn (string $trecho) => collect($pilha)->search(fn ($m) => is_string($m) && str_contains($m, $trecho));

        expect($pos('LimitaChamadaSemLogin'))->toBe(0, $rota->uri());
        expect($pos('Authenticate:api'))->toBe(1, $rota->uri());
        expect($pos('ThrottleRequests:connector'))->toBe(2, $rota->uri());
        expect($pos('ThrottleRequests:api'))->toBeFalse($rota->uri());
    }
});

it('dois usuários no mesmo IP não dividem o limite', function () {
    limChamar($this, $this->a, $this->ip);
    $a = limChamar($this, $this->a, $this->ip);
    $b = limChamar($this, $this->b, $this->ip);

    $a->assertStatus(410)->assertHeader('X-RateLimit-Remaining', 118);
    $b->assertStatus(410)->assertHeader('X-RateLimit-Remaining', 119);
});

it('o mesmo usuário em outro IP segue passando quando um IP esgota o limite', function () {
    foreach (range(1, 120) as $_) {
        limChamar($this, $this->a, $this->ip)->assertStatus(410);
    }

    limChamar($this, $this->a, $this->ip)->assertStatus(429);
    limChamar($this, $this->a, $this->outroIp)->assertStatus(410);
});

it('há teto por usuário, somando todos os IPs', function () {
    foreach (range(1, 600) as $i) {
        app(\Illuminate\Cache\RateLimiter::class)->hit(md5('connectorusuario:'.$this->a), 60);
    }

    limChamar($this, $this->a, $this->ip)->assertStatus(429);
    limChamar($this, $this->b, $this->ip)->assertStatus(410);
});

it('sem login é limitado por IP, sem derrubar o token válido do mesmo IP', function () {
    foreach (range(1, LimitaChamadaSemLogin::POR_MINUTO) as $_) {
        limChamar($this, null, $this->ip)->assertStatus(401);
    }

    $barrado = limChamar($this, null, $this->ip)->assertStatus(429);
    expect((int) $barrado->headers->get('Retry-After'))->toBeGreaterThan(0);
    limChamar($this, null, $this->outroIp)->assertStatus(401);
    limChamar($this, $this->a, $this->ip)->assertStatus(410);
});
