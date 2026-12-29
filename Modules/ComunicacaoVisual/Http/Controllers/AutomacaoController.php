<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso;
use Modules\ComunicacaoVisual\Services\Automacao\LeituraComIa;
use Modules\ComunicacaoVisual\Services\Automacao\PrecoParecido;

/**
 * Automação e IA da gráfica (US-COMVIS-059..061), cada uma desligada até a empresa ligar:
 *   GET  /comunicacao-visual/api/preco-parecido?material_id&area         automacao
 *   POST …/api/os/{os}/arquivos/{arquivo}/revisar                         ia_arte     (IA paga, com limite)
 *   POST …/api/orcamentos/ler-pedido { texto?, arquivo? }                 ia_pedido   (IA paga, com limite)
 */
class AutomacaoController extends Controller
{
    use ExigeRecurso;

    public function precoParecido(Request $request, PrecoParecido $precos): JsonResponse
    {
        $biz = $this->entrar('automacao', ['comvis.orcamento.create', 'comvis.orcamento.view']);
        $d = $request->validate(['material_id' => ['required', 'integer', 'min:1'], 'area' => ['required', 'numeric', 'gt:0']]);

        return response()->json(['parecido' => $precos->buscar($biz, (int) $d['material_id'], (float) $d['area'])]);
    }

    public function revisarArte(int $os, int $arquivo, LeituraComIa $ia): JsonResponse
    {
        $biz = $this->entrar('ia_arte', ['comvis.os.update_status', 'comvis.material.manage']);

        return $this->tentar(fn () => $ia->revisarArte($biz, $os, $arquivo, (int) auth()->id()));
    }

    public function lerPedido(Request $request, LeituraComIa $ia): JsonResponse
    {
        $biz = $this->entrar('ia_pedido', ['comvis.orcamento.create']);
        $d = $request->validate(['texto' => ['nullable', 'required_without:arquivo', 'string', 'max:5000'], 'arquivo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240']],
            ['texto.required_without' => 'Cole o pedido ou escolha um arquivo.', 'arquivo.*' => 'Mande imagem ou PDF de até 10 MB.']);

        return $this->tentar(fn () => $ia->lerPedido($biz, $d['texto'] ?? null, $request->file('arquivo'), (int) auth()->id()));
    }
}
