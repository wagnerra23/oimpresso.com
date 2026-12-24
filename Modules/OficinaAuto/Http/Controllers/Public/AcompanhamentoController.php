<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Http\Controllers\Public;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Modules\OficinaAuto\Services\Automacao\HorariosDaOficina;
use Modules\OficinaAuto\Services\Recursos\AcompanhamentoDaOs;
<<<<<<< HEAD
=======
use Modules\OficinaAuto\Services\Recursos\LeiturasDaFrota;
>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7
use Symfony\Component\HttpFoundation\Response;

/** Links assinados do cliente: andamento de uma OS e página da frota. Sem login; a assinatura diz a empresa. */
class AcompanhamentoController extends Controller
{
    public function __construct(private readonly AcompanhamentoDaOs $links) {}

    public function os(Request $request, string $token): JsonResponse|Response
    {
        return $this->mostrar($request, 'OficinaAuto/AcompanhamentoPublico', 'os', $this->links->da($token));
    }

    public function frota(Request $request, string $token): JsonResponse|Response
    {
        return $this->mostrar($request, 'OficinaAuto/FrotaPublica', 'frota', $this->links->frota($token));
    }

    public function agir(Request $request, string $token): JsonResponse
    {
        $d = $request->validate(['acao' => ['required', 'in:contestar,relatar'], 'id' => ['required', 'integer'], 'texto' => ['required', 'string', 'max:500'], 'quem' => ['required', 'string', 'max:120']]);
        abort_unless($this->links->agirPelaFrota($token, $d['acao'], (int) $d['id'], $d['texto'], $d['quem']), 404);

        return response()->json(['ok' => true, 'msg' => 'Recebido. A oficina vai responder.']);
    }

    public function horario(Request $request, string $token): JsonResponse|Response
    {
        $oficina = $this->links->oficinaDoHorario($token);

        return $this->mostrar($request, 'OficinaAuto/HorarioPublico', 'pedido', $oficina === null ? null : ['oficina' => $oficina['oficina'], 'de' => now()->toDateString(), 'ate' => now()->addDays(60)->toDateString()]);
    }

    public function pedirHorario(Request $request, string $token, HorariosDaOficina $horarios): JsonResponse
    {
        $oficina = $this->links->oficinaDoHorario($token);
        abort_if($oficina === null, 404);
        $d = $request->validate(['nome' => ['required', 'string', 'max:120'], 'celular' => ['required', 'string', 'regex:/^[\d\s()+-]{10,20}$/'], 'placa' => ['required', 'string', 'regex:/^[A-Za-z]{3}-?\d[A-Za-z0-9]\d{2}$/'],
            'dia' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.now()->addDays(60)->toDateString()], 'periodo' => ['required', 'in:manha,tarde'], 'motivo' => ['required', 'string', 'max:300']]);
        $horarios->pedir($oficina['b'], $d);

        return response()->json(['ok' => true, 'msg' => 'Pedido recebido. A oficina vai confirmar o horário com você.']);
    }

<<<<<<< HEAD
=======
    /** Sistema da frota ou do rastreador manda km e horas. Quem chama é outro sistema: sem sessão, só a assinatura. */
    public function leituras(Request $request, string $token, LeiturasDaFrota $leituras): JsonResponse
    {
        $frota = $this->links->frotaDasLeituras($token);
        abort_if($frota === null, 404);
        $d = $request->validate(['leituras' => ['required', 'array', 'max:'.LeiturasDaFrota::MAXIMO], 'leituras.*.placa' => ['required', 'string', 'max:10'], 'leituras.*.data' => ['nullable', 'string', 'max:25'],
            'leituras.*.km' => ['nullable', 'numeric'], 'leituras.*.horas' => ['nullable', 'numeric']]);

        return response()->json(['ok' => true] + $leituras->receber($frota['b'], $frota['i'], array_values($d['leituras'])));
    }

>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7
    /** Link vencido, trocado ou de empresa com a função desligada: a mesma resposta, sem dizer qual foi. */
    private function mostrar(Request $request, string $tela, string $chave, ?array $dados): JsonResponse|Response
    {
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return $dados === null ? response()->json(['message' => 'Este link venceu ou não vale mais.'], 404) : response()->json($dados);
        }

        return Inertia::render($tela, [$chave => $dados])->toResponse($request)->setStatusCode($dados === null ? 404 : 200);
    }
}
