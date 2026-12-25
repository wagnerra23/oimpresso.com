<?php

declare(strict_types=1);

namespace Modules\Forja\Http\Controllers\Desenvolvimento;

use App\Http\Controllers\Controller;
use App\Services\LegacyMenuAdapter;
use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Forja\Services\Desenvolvimento\LadoDoCliente;
use Modules\Forja\Services\Desenvolvimento\Novidades;

/**
 * O que quem usa o sistema lê e responde: novidades, avisos, o plano e a nota. Vale para todo
 * usuário logado, só com a chave ligada para a empresa dele, e nunca mostra dado de outra.
 */
class LadoDoClienteController extends Controller
{
    use RespondeNaTela;

    public function __construct(private readonly LadoDoCliente $lado, private readonly Novidades $novidades)
    {
        $this->middleware('auth');
    }

    public function index(LegacyMenuAdapter $menu): JsonResponse
    {
        $eu = $this->eu();
        $ve = Recursos::ligado('cliente_novidades', (int) $eu->business_id);
        $plano = Recursos::ligado('cliente_plano', (int) $eu->business_id);
        abort_unless($ve || $plano, 404);

        return response()->json([
            'novidades' => $ve ? $this->novidades->doCliente($eu, $this->partes($menu))->all() : [],
            'plano'     => $plano ? $this->lado->plano($eu) : null,
        ]);
    }

    public function lidas(LegacyMenuAdapter $menu): JsonResponse
    {
        $this->exigir('cliente_novidades');
        $this->novidades->lidas($this->eu(), $this->partes($menu));

        return response()->json(['ok' => true]);
    }

    public function apoiar(int $item): JsonResponse
    {
        $this->exigir('cliente_plano');

        return $this->responder(fn (User $eu): array => ($apoia = $this->lado->apoiar($item, $eu))
            ? ['apoiei' => $apoia, 'msg' => 'Contamos o seu apoio.'] : ['apoiei' => $apoia, 'msg' => 'Apoio tirado.']);
    }

    public function avaliar(Request $request, string $tarefa): JsonResponse
    {
        $this->exigir('cliente_nota');

        return $this->responder(function (User $eu) use ($request, $tarefa): string {
            $d = $request->validate(['nota' => ['required', 'integer', 'between:1,5'], 'texto' => ['nullable', 'string', 'max:300']], ['nota.*' => 'Escolha a nota.']);
            $this->lado->avaliar($tarefa, (int) $d['nota'], $d['texto'] ?? null, $eu);

            return 'Obrigado por contar.';
        });
    }

    private function exigir(string $recurso): void
    {
        abort_unless(Recursos::ligado($recurso, (int) $this->eu()->business_id), 404);
    }

    private function eu(): User
    {
        /** @var User */
        return auth()->user();
    }

    /** @return list<string>  as partes do sistema que esta pessoa enxerga */
    private function partes(LegacyMenuAdapter $menu): array
    {
        return array_values(array_filter(array_column($menu->build(), 'label')));
    }
}
