<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers\Public;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Modules\ComunicacaoVisual\Services\ExtrasNoLocal;
use Symfony\Component\HttpFoundation\Response;

/**
 * Página pública em que o cliente aceita ou recusa o serviço a mais pedido no local (US-COMVIS-065).
 *
 * A empresa vem do token (só o sha256 fica no banco), nunca da URL. Token desconhecido, ou função `extras_no_local`
 * desligada na empresa dele = 404, sem dizer por quê (UC-CVRUA-35).
 */
class ExtraPublicoController extends Controller
{
    public function __construct(private readonly ExtrasNoLocal $extras) {}

    public function mostrar(string $token): Response
    {
        $extra = $this->extras->paraCliente($token) ?? abort(404);
        $r = Inertia::render('ComunicacaoVisual/ExtraPublico', ['token' => $token, 'extra' => $extra])->toResponse(request());
        $r->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $r->headers->set('Referrer-Policy', 'no-referrer');

        return $r;
    }

    public function decidir(Request $request, string $token): RedirectResponse
    {
        abort_if($this->extras->paraCliente($token) === null, 404);
        $d = $request->validate(['aceita' => ['required', 'boolean'], 'nome' => ['required', 'string', 'max:120']], ['nome.required' => 'Escreva seu nome.']);
        try {
            $this->extras->decidir($token, (bool) $d['aceita'], $d['nome'], $request->ip());
        } catch (\DomainException $e) {
            return redirect("/extra-cv/{$token}")->withErrors(['decisao' => $e->getMessage()]);
        }

        return redirect("/extra-cv/{$token}");
    }
}
