<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Acesso\RegrasDaPlataforma;
use App\Services\SituacaoDoSistema;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** /situacao: página pública, quando ligada nas regras da plataforma. Publicar e encerrar aviso é da equipe da plataforma. */
final class SituacaoController extends Controller
{
    public function __construct(private readonly SituacaoDoSistema $situacao) {}

    public function ver(Request $request): Response
    {
        $equipe = (bool) $request->user()?->can('superadmin');
        abort_unless($equipe || app(RegrasDaPlataforma::class)->vale('pagina_de_situacao'), 404);

        return Inertia::render('Site/Situacao', $this->situacao->agora() + ['equipe' => $equipe, 'ensaio' => $equipe ? $this->situacao->ensaio() : null,
            'regras' => $equipe ? app(RegrasDaPlataforma::class)->paraATela() : null]);
    }

    public function publicar(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('superadmin'), 403);
        $dados = $request->validate(['titulo' => 'required|string|max:120', 'texto' => 'nullable|string|max:1000'], ['titulo.required' => 'Escreva o que está acontecendo.']);
        $this->situacao->publicar($dados['titulo'], $dados['texto'] ?? null, (int) $request->user()->id);

        return back();
    }

    public function resolver(Request $request, int $id): RedirectResponse
    {
        abort_unless($request->user()->can('superadmin'), 403);
        $this->situacao->resolver($id);

        return back();
    }
}
