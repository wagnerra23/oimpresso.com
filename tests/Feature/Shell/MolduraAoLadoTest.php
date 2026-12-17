<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Services\FeatureFlagService;
use App\Support\Shell\MolduraAoLado;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/**
 * Moldura "ao lado" (UC-SHELL-09, RUNBOOK-tela-unica §8 etapa 1): a mesma tela sem o menu, para o
 * painel ao lado da conversa da Jana. Aqui: o pedido, a empresa da sessão e o cabeçalho que só
 * deixa o próprio sistema emoldurar. O layout sem menu é do Vitest (tests/js/shell-moldura-ao-lado.test.tsx).
 * Sem chave por empresa desde 2026-12-17 (decisão [W]). Sem banco: empresas fictícias 98 e 99, ADR 0358.
 */
beforeEach(function () {
    // Nenhuma chave ligada: a moldura vale para toda empresa mesmo assim.
    app()->instance(FeatureFlagService::class, new class extends FeatureFlagService
    {
        public function __construct() {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return false;
        }
    });
});

afterEach(function () {
    app()->forgetInstance(FeatureFlagService::class);
});

it('UC-SHELL-09 · a moldura é pedida por ?lado=1 ou pelo cabeçalho X-Moldura, e só assim', function () {
    expect(MolduraAoLado::pedida(Request::create('/sells?lado=1')))->toBeTrue()
        ->and(MolduraAoLado::pedida(tap(Request::create('/sells'), fn ($r) => $r->headers->set('X-Moldura', 'lado'))))->toBeTrue()
        ->and(MolduraAoLado::pedida(Request::create('/sells')))->toBeFalse()
        ->and(MolduraAoLado::pedida(Request::create('/sells?lado=0')))->toBeFalse()
        ->and(MolduraAoLado::pedida(tap(Request::create('/sells'), fn ($r) => $r->headers->set('X-Moldura', 'inteira'))))->toBeFalse();
});

it('UC-SHELL-09 · liga para toda empresa da sessão, sem chave; sem empresa ou sem pedido a tela vem com menu', function () {
    $pedido = Request::create('/sells?lado=1');

    expect(MolduraAoLado::ligada($pedido, 98))->toBeTrue()
        ->and(MolduraAoLado::ligada($pedido, 99))->toBeTrue()
        ->and(MolduraAoLado::ligada($pedido, null))->toBeFalse()
        ->and(MolduraAoLado::ligada($pedido, 0))->toBeFalse()
        ->and(MolduraAoLado::ligada(Request::create('/sells'), 98))->toBeFalse();
});

it('UC-SHELL-09 · tela pedida para emoldurar só pode ser emoldurada pelo próprio sistema', function () {
    $ao = MolduraAoLado::cabecalhos(Request::create('/sells?lado=1'), new Response('ok', 200));
    expect($ao->getStatusCode())->toBe(200)
        ->and($ao->headers->get('Content-Security-Policy'))->toBe("frame-ancestors 'self'")
        ->and($ao->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN');

    // Fora da moldura a resposta não muda (nenhum cabeçalho novo, mesmo status).
    $inteira = MolduraAoLado::cabecalhos(Request::create('/sells'), new Response('ok', 200));
    expect($inteira->getStatusCode())->toBe(200)
        ->and($inteira->headers->has('Content-Security-Policy'))->toBeFalse()
        ->and($inteira->headers->has('X-Frame-Options'))->toBeFalse();

    // Sem permissão a tela continua recusando: a moldura não troca o status de quem negou.
    $negada = MolduraAoLado::cabecalhos(Request::create('/sells?lado=1'), new Response('', 403));
    expect($negada->getStatusCode())->toBe(403);
});

it('UC-SHELL-09 · pelo middleware: mesma rota, mesmo status; ao lado vem a moldura e o cabeçalho, em toda empresa', function () {
    // Rota de teste com o mesmo middleware das telas: devolve a moldura que ele compartilhou.
    Route::middleware([StartSession::class, HandleInertiaRequests::class])
        ->get('/_teste/moldura-ao-lado', fn () => response((string) (value(Inertia::getShared('shell')['moldura'] ?? 'sem'))));

    $inteira = $this->withSession(['user.business_id' => 98])->get('/_teste/moldura-ao-lado');
    $inteira->assertOk();
    expect($inteira->getContent())->toBe('inteira')
        ->and($inteira->headers->has('Content-Security-Policy'))->toBeFalse();

    $ao = $this->withSession(['user.business_id' => 98])->get('/_teste/moldura-ao-lado?lado=1');
    $ao->assertOk();
    expect($ao->getContent())->toBe('lado')
        ->and($ao->headers->get('Content-Security-Policy'))->toBe("frame-ancestors 'self'");

    $navegando = $this->withSession(['user.business_id' => 98])
        ->withHeaders(['X-Moldura' => 'lado'])->get('/_teste/moldura-ao-lado');
    expect($navegando->getContent())->toBe('lado');

    // Outra empresa, sem chave nenhuma: também abre ao lado (decisão [W] 2026-12-17).
    $outra = $this->withSession(['user.business_id' => 99])->get('/_teste/moldura-ao-lado?lado=1');
    $outra->assertOk();
    expect($outra->getContent())->toBe('lado')
        ->and($outra->headers->get('Content-Security-Policy'))->toBe("frame-ancestors 'self'");
});

it('UC-SHELL-09 · a empresa gravada na sessão depois deste middleware (1ª tela após o login) ainda abre ao lado', function () {
    // Na pilha real o HandleInertiaRequests (grupo web) roda antes do SetSessionData, que só
    // então grava `user.business_id`. A moldura tem de ler a empresa na hora de desenhar.
    Route::middleware([StartSession::class, HandleInertiaRequests::class, MolduraGravaEmpresaDepois::class])
        ->get('/_teste/moldura-pos-login', fn () => response((string) value(Inertia::getShared('shell')['moldura'] ?? 'sem')));

    expect($this->get('/_teste/moldura-pos-login?lado=1')->getContent())->toBe('lado')
        ->and($this->get('/_teste/moldura-pos-login')->getContent())->toBe('inteira');
});

/** Faz o papel do SetSessionData: grava a empresa na sessão DEPOIS do HandleInertiaRequests. */
final class MolduraGravaEmpresaDepois
{
    public function handle($request, \Closure $next)
    {
        $request->session()->put('user.business_id', 98);

        return $next($request);
    }
}

it('UC-SHELL-09 · redirecionamento dentro do sistema segue no quadro; para fora fica como está', function () {
    $seguir = fn (string $alvo, string $pedido = '/cliente/5?lado=1') => MolduraAoLado::cabecalhos(
        Request::create($pedido, 'GET', [], [], [], ['HTTP_HOST' => 'oimpresso.com']),
        new \Illuminate\Http\RedirectResponse($alvo, 302)
    )->getTargetUrl();

    // `/cliente/{id}` redireciona para a gaveta: sem isto a gaveta viria com o menu.
    expect($seguir('/cliente?contact_id=5&tab=identificacao'))->toBe('/cliente?contact_id=5&tab=identificacao&lado=1')
        ->and($seguir('https://oimpresso.com/cliente?contact_id=5#extrato'))->toBe('https://oimpresso.com/cliente?contact_id=5&lado=1#extrato')
        ->and($seguir('/sells?lado=1'))->toBe('/sells?lado=1')
        // Para fora do sistema, nada muda.
        ->and($seguir('https://outro.example/x'))->toBe('https://outro.example/x')
        ->and($seguir('//outro.example/x'))->toBe('//outro.example/x')
        // Sem `?lado=1` no pedido, o redirecionamento não muda.
        ->and($seguir('/cliente?contact_id=5', '/cliente/5'))->toBe('/cliente?contact_id=5');
});
