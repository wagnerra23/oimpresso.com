<?php

declare(strict_types=1);

namespace Modules\Crm\Http\Controllers\Vendas;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Modules\Crm\Services\Vendas\ImplantacaoService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Página PÚBLICA (sem login) em que o cliente acompanha a implantação e marca as tarefas dele (US-CRM-110).
 * A empresa vem do token, nunca da URL; token desconhecido ou função desligada = 404. Nunca mostra horas, valor, risco nem anotação.
 */
class ImplantacaoPublicaController extends Controller
{
    public function __construct(private readonly ImplantacaoService $implantacao) {}

    public function mostrar(string $token): Response
    {
        $i = $this->implantacao->peloLink($token) ?? abort(404);
        $r = Inertia::render('Crm/ImplantacaoPublica/Index', ['token' => $token, 'implantacao' => $this->implantacao->paraCliente($i), 'feito' => session('implantacao_feito')])->toResponse(request());
        $r->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $r->headers->set('Referrer-Policy', 'no-referrer');

        return $r;
    }

    public function tarefa(Request $request, string $token, int $tarefa): RedirectResponse
    {
        $x = $request->validate(['nome' => ['required', 'string', 'min:3', 'max:120']], ['nome.*' => 'Escreva o seu nome.']);

        return $this->fazer($token, fn ($i) => $this->implantacao->concluirTarefa((int) $i->business_id, (int) $i->id, $tarefa, null, $x['nome']), 'Tarefa marcada como feita. Obrigado!');
    }

    public function aceitar(Request $request, string $token): RedirectResponse
    {
        $x = $request->validate(['nome' => ['required', 'string', 'min:3', 'max:120'], 'fase' => ['nullable', 'string', 'max:60']], ['nome.*' => 'Escreva o seu nome.']);

        return $this->fazer($token, function ($i) use ($x) {
            empty($x['fase']) ? $this->implantacao->encerrar((int) $i->business_id, (int) $i->id, $x['nome'], null) : $this->implantacao->aceitarFase((int) $i->business_id, (int) $i->id, $x['fase'], $x['nome'], null);
        }, 'Aceite registrado. Obrigado!');
    }

    private function fazer(string $token, callable $o, string $feito): RedirectResponse
    {
        $i = $this->implantacao->peloLink($token) ?? abort(404);
        try {
            $o($i);
        } catch (\DomainException $e) {
            return redirect("/implantacao/{$token}")->withErrors(['geral' => $e->getMessage()]);
        }

        return redirect("/implantacao/{$token}")->with('implantacao_feito', $feito);
    }
}
