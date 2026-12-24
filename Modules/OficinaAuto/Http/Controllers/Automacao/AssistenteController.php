<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Http\Controllers\Automacao;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Http\Controllers\Recursos\RecursoController;
use Modules\OficinaAuto\Services\Automacao\AssistenteDaOs;
use Modules\OficinaAuto\Services\Recursos\ValoresDaOs;

/** Função `ia`: devolve sugestão para a pessoa conferir. Não grava na OS nem envia nada. */
class AssistenteController extends RecursoController
{
    public function ditar(Request $r, AssistenteDaOs $ia): JsonResponse
    {
        $this->exigir('service_order.update');
        $audio = $r->validate(['audio' => ['required', 'file', 'max:5120', 'mimetypes:audio/webm,video/webm,audio/ogg,audio/mpeg,audio/mp4,video/mp4,audio/x-m4a,audio/wav,audio/x-wav']])['audio'];

        return response()->json(['texto' => $ia->ditar($this->empresa(), $audio)]);
    }

    public function escrever(Request $r, ServiceOrder $order, AssistenteDaOs $ia): JsonResponse
    {
        $this->authorize('update', $order);
        $d = $r->validate(['tarefa' => ['required', 'in:texto_cliente,resumo,resposta'], 'texto' => ['nullable', 'required_if:tarefa,resposta', 'string', 'max:4000']]);

        return response()->json($ia->escrever($order, $d['tarefa'], $d['texto'] ?? null));
    }

    public function servicos(ServiceOrder $order, AssistenteDaOs $ia, ValoresDaOs $valores): JsonResponse
    {
        $this->authorize('update', $order);

        return response()->json($valores->filtrar($ia->servicos($order)));
    }

    public function causas(ServiceOrder $order, AssistenteDaOs $ia): JsonResponse
    {
        $this->authorize('update', $order);

        return response()->json(['causas' => $ia->causas($order)]);
    }

    public function vistoria(Request $r, ServiceOrder $order, AssistenteDaOs $ia): JsonResponse
    {
        $this->authorize('update', $order);

        return response()->json(['itens' => $ia->vistoria($order, $r->validate(['texto' => ['required', 'string', 'max:4000']])['texto'])]);
    }

    public function foto(Request $r, ServiceOrder $order, AssistenteDaOs $ia, ValoresDaOs $valores): JsonResponse
    {
        $this->authorize('update', $order);

        return response()->json($valores->filtrar($ia->foto($order, $r->validate(['foto' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120']])['foto'])));
    }

    public function perguntar(Request $r, AssistenteDaOs $ia): JsonResponse
    {
        $this->exigir('service_order.view');

        return response()->json($ia->perguntar($this->empresa(), $r->validate(['pergunta' => ['required', 'string', 'max:300']])['pergunta']));
    }

    public function frota(Request $r, int $contato, AssistenteDaOs $ia, ValoresDaOs $valores): JsonResponse
    {
        $this->exigir('service_order.view');
        abort_unless($valores->podeVer(), 403);

        return response()->json($ia->relatorioDaFrota($this->empresa(), $contato, $r->validate(['mes' => ['required', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m')]])['mes']));
    }
}
