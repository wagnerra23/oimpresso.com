<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\FechamentoDaRede;
use App\Services\Loja\LojaDoUsuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Fechamento do dia de todas as lojas (`/loja/fechamento`, chave `fechamento_da_rede`). Só as lojas da pessoa. */
class FechamentoController extends Controller
{
    use TelaDaLoja;

    public function __construct(private readonly FechamentoDaRede $fechamento, private readonly LojaDoUsuario $lojas) {}

    public function index(Request $request): Response
    {
        $biz = $this->exigir($request);
        $dia = Carbon::parse($request->validate(['dia' => ['nullable', 'date_format:Y-m-d']])['dia'] ?? Carbon::today());

        return Inertia::render('Loja/Fechamento/Index', ['dia' => $dia->toDateString(), 'hoje' => Carbon::today()->toDateString(), 'lojas' => $this->fechamento->doDia($biz, $dia, $this->lojas->lojas($biz))]);
    }

    public function fechar(Request $request): JsonResponse
    {
        $biz = $this->exigir($request);
        $minhas = $this->lojas->lojas($biz);
        $d = $request->validate(['loja' => ['required', Rule::in(array_keys($minhas))], 'dia' => ['required', 'date_format:Y-m-d'], 'observacao' => ['nullable', 'string', 'max:300']]);

        return $this->responder(function () use ($biz, $d, $minhas, $request) {
            $this->fechamento->fechar($biz, (int) $d['loja'], $minhas[(int) $d['loja']], Carbon::parse($d['dia']), $d['observacao'] ?? null, (int) $request->user()?->id);

            return ['ok' => true];
        });
    }

    private function exigir(Request $request): int
    {
        return $this->empresaCom($request, FechamentoDaRede::CHAVE, ['close_cash_register']);
    }
}
