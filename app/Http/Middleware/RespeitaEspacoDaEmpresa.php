<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Espaco\EspacoDaEmpresa;
use App\Support\Uniafibro\RecorteDaMarca;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Área fora do espaço da empresa não abre nem pelo endereço (ADR 0475 · U1-01).
 *
 * Empresa num espaço (ex.: associação) que abre /sells, /nfe, /products, /producao... volta para o
 * início do espaço com um aviso, em vez de cair numa tela de ERP que não é dela. Pedido Inertia ou
 * JSON recebe 404 (não há tela para mostrar). O superadmin na empresa da plataforma não está em
 * espaço nenhum e não é afetado; em Modo Suporte dentro da associação vê o que ela vê.
 *
 * Só lê o primeiro trecho do endereço contra `config/espacos.php` — nada de `if` de empresa.
 */
class RespeitaEspacoDaEmpresa
{
    public function __construct(private readonly EspacoDaEmpresa $espacos) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            return $next($request);
        }

        // Pedido [W] 2026-12-08: pelo endereço com a marca (app.vivafibro.com.br) só abrem os módulos dela,
        // também para quem não está em espaço nenhum (ex.: a empresa da plataforma). Regra em
        // config/uniafibro.php `recortes`; em oimpresso.com não há recorte.
        $recorte = RecorteDaMarca::doHost($request->getHost());
        if ($recorte !== null && RecorteDaMarca::foraDaRota($recorte, $request)) {
            $inicio = (string) ($recorte['inicio'] ?? '/');
            // Início também fora do recorte (configuração errada) responderia em laço: 404 no lugar.
            $noInicio = '/'.trim($request->path(), '/') === '/'.trim($inicio, '/');
            if ($noInicio || ($request->expectsJson() && ! $request->header('X-Inertia'))) {
                abort(404);
            }
            if ($request->segment(1) === 'home') {
                return redirect($inicio);
            }

            return redirect($inicio)->with('info', 'Essa área não faz parte da VivaFibro. Você voltou para o início.');
        }

        $chave = $this->espacos->chave($this->espacos->empresaDe($user));
        if ($chave === null) {
            return $next($request);
        }

        $grupo = $this->espacos->foraDoEspaco($chave, (string) $request->segment(1));
        if ($grupo === null) {
            return $next($request);
        }

        $inicio = (string) config("espacos.{$chave}.inicio", '/');
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            abort(404);
        }
        // A tela inicial do ERP (/home) leva direto ao início do espaço, sem aviso.
        if ($request->segment(1) === 'home') {
            return redirect($inicio);
        }

        // PR U2: o aviso diz o espaço certo (associação, clínica…), lido da configuração.
        $rotulo = mb_strtolower((string) config("espacos.{$chave}.rotulo", 'empresa'));

        return redirect($inicio)->with('info', "Essa área não faz parte do espaço da {$rotulo}. Você voltou para o início.");
    }
}
