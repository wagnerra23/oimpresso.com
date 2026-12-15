<?php

namespace App\Support\Shell;

use App\Services\FeatureFlagService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Moldura "ao lado": a MESMA tela do sistema, sem o menu em volta, para caber no painel ao lado
 * da conversa da Jana (RUNBOOK-tela-unica §8, etapa 1; decisão [W] 2026-12-15).
 *
 * Não é outra tela: mesma rota, mesmo controlador, mesma permissão. Só muda o que o AppShellV2
 * desenha em volta. Pedida por `?lado=1` na primeira carga e, nas navegações dentro do quadro,
 * pelo cabeçalho `X-Moldura: lado` que o próprio AppShellV2 manda.
 *
 * Atrás da chave `useJanaTelasAoLadoNaConversa`, ligada só na empresa 1. Sem a chave, o pedido é
 * ignorado e a tela vem com o menu, como sempre.
 */
final class MolduraAoLado
{
    public const CHAVE = 'useJanaTelasAoLadoNaConversa';

    public const CABECALHO = 'X-Moldura';

    /** A requisição pediu a moldura ao lado (pelo endereço ou pelo cabeçalho)? */
    public static function pedida(Request $request): bool
    {
        return $request->query('lado') === '1'
            || $request->header(self::CABECALHO) === 'lado';
    }

    /** Pedida e liberada para a empresa da sessão. */
    public static function ligada(Request $request, ?int $businessId): bool
    {
        if (! self::pedida($request) || ! $businessId || $businessId <= 0) {
            return false;
        }

        return app(FeatureFlagService::class)->isOn(self::CHAVE, ['business_id' => $businessId]);
    }

    /**
     * Na moldura ao lado a tela vai num quadro dentro do próprio sistema: só o próprio endereço
     * pode emoldurá-la (`frame-ancestors 'self'`). Vale sempre que a moldura é PEDIDA, com ou sem
     * a chave: quem pede tela para emoldurar nunca recebe uma que outro site possa emoldurar.
     * Fora disso a resposta não muda.
     */
    public static function cabecalhos(Request $request, Response $response): Response
    {
        if (self::pedida($request)) {
            $response->headers->set('Content-Security-Policy', "frame-ancestors 'self'");
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        }
        if ($request->query('lado') === '1' && $response instanceof RedirectResponse) {
            self::seguirNoQuadro($request, $response);
        }

        return $response;
    }

    /**
     * A primeira carga do quadro é um GET comum, sem o cabeçalho: se a tela redireciona (ex.:
     * `/cliente/{id}` → `/cliente?contact_id=`), o destino perderia o `lado=1` e viria com o menu.
     * Só para endereço do próprio sistema; redirecionamento para fora fica como está.
     */
    private static function seguirNoQuadro(Request $request, RedirectResponse $response): void
    {
        $alvo = $response->getTargetUrl();
        $partes = parse_url($alvo);
        if ($partes === false || str_starts_with($alvo, '//')) {
            return;
        }
        $host = $partes['host'] ?? null;
        if ($host !== null && strcasecmp($host, $request->getHost()) !== 0) {
            return;
        }
        parse_str($partes['query'] ?? '', $consulta);
        if (($consulta['lado'] ?? null) === '1') {
            return;
        }
        $consulta['lado'] = '1';

        $base = $host !== null ? ($partes['scheme'] ?? $request->getScheme()).'://'.$host.(isset($partes['port']) ? ':'.$partes['port'] : '') : '';
        $response->setTargetUrl($base.($partes['path'] ?? '/').'?'.http_build_query($consulta).(isset($partes['fragment']) ? '#'.$partes['fragment'] : ''));
    }
}
