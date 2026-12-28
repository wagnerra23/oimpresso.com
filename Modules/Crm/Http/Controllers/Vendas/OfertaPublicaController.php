<?php

declare(strict_types=1);

namespace Modules\Crm\Http\Controllers\Vendas;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Modules\Crm\Services\Vendas\OfertaPdf;
use Modules\Crm\Services\Vendas\OfertaService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Página PÚBLICA (sem login) em que o cliente lê, aceita ou recusa a proposta (US-CRM-105).
 * A empresa vem do token (só o sha256 fica no banco), nunca da URL. Token desconhecido = 404, sem dizer por quê.
 * `noindex` e `no-referrer`: o link não vaza por busca nem pelo Referer.
 */
class OfertaPublicaController extends Controller
{
    public function __construct(private readonly OfertaService $ofertas) {}

    public function mostrar(string $token): Response
    {
        $p = $this->ofertas->paraCliente($token);
        abort_if($p === null, 404);
        /** @var \App\User|null $user */
        $user = auth()->user();
        $this->ofertas->abriu($token, $user, request()->userAgent());

        return $this->fechada(Inertia::render('Crm/PropostaPublica/Index', ['token' => $token, 'proposta' => $p, 'aviso' => OfertaService::AVISO[$p['situacao']] ?? null, 'feito' => session('proposta_feito')])->toResponse(request()));
    }

    public function aceitar(Request $request, string $token): RedirectResponse
    {
        $d = $request->validate(['opcao' => ['required', 'integer', 'between:1,3'], 'nome' => ['required', 'string', 'min:3', 'max:120'], 'cargo' => ['nullable', 'string', 'max:80'], 'li' => ['accepted']],
            ['nome.required' => 'Escreva o seu nome para aceitar.', 'nome.min' => 'Escreva o seu nome para aceitar.', 'li.accepted' => 'Marque que leu a proposta.']);

        return $this->decidir($request, $token, true, $d);
    }

    public function recusar(Request $request, string $token): RedirectResponse
    {
        return $this->decidir($request, $token, false, $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:1000'], 'nome' => ['nullable', 'string', 'max:120']], ['motivo.required' => 'Conte por que a proposta não serve.', 'motivo.min' => 'Conte por que a proposta não serve.']));
    }

    public function pdf(string $token): Response
    {
        $p = $this->ofertas->paraCliente($token);
        abort_if($p === null, 404);

        return $this->fechada(OfertaPdf::gerar($p));
    }

    private function decidir(Request $request, string $token, bool $aceita, array $d): RedirectResponse
    {
        try {
            $feito = $this->ofertas->decidir($token, $aceita, $d, $request->ip(), $request->userAgent());
        } catch (\DomainException $e) {
            return redirect("/proposta/{$token}")->withErrors(['geral' => $e->getMessage()]);
        }

        return redirect("/proposta/{$token}")->with('proposta_feito', $feito);
    }

    private function fechada(Response $r): Response
    {
        $r->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $r->headers->set('Referrer-Policy', 'no-referrer');

        return $r;
    }
}
