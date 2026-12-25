<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\MotivoDoAjuste;
use App\Services\Loja\NotaDaTransferencia;
use App\Services\Loja\RecebimentoDaTransferencia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Receber transferência conferindo (`/loja/receber-transferencias`, chave `receber_conferindo`).
 *
 * `purchase.update` recebe, como na lista de transferências. O destino da falta mexe no estoque da empresa: pede também
 * `purchase.create`, a permissão do ajuste de estoque.
 */
class RecebimentoController extends Controller
{
    use TelaDaLoja;

    public function __construct(private readonly RecebimentoDaTransferencia $recebimento, private readonly NotaDaTransferencia $nota) {}

    public function index(Request $request): Response
    {
        $biz = $this->exigir($request);
        $lojas = $this->minhasLojas($biz);
        $chegando = $this->recebimento->chegando($biz, $lojas);
        // UC-VLOJ-664: com a chave `transferencia_com_nota`, quem conta vê a nota que acompanha as peças.
        $notas = $this->nota->daChegada($biz, array_column($chegando, 'id'));

        return Inertia::render('Loja/Recebimento/Index', [
            'chegando' => $notas === [] ? $chegando : array_map(fn (array $c) => $c + (isset($notas[$c['id']]) ? ['nota' => $notas[$c['id']]] : []), $chegando), 'faltas' => $this->recebimento->faltas($biz, $lojas),
            'motivos' => MotivoDoAjuste::MOTIVOS, 'podeDecidir' => (bool) $request->user()?->can('purchase.create'),
        ]);
    }

    public function receber(Request $request, int $id): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate(['linhas' => ['required', 'array', 'min:1'], 'linhas.*.linha' => ['required', 'integer'], 'linhas.*.chegou' => ['required', 'numeric', 'min:0']],
            ['linhas.*.chegou.required' => 'Conte todas as peças antes de receber. O que não chegou fica com zero.']);
        $conferidas = [];
        foreach ($d['linhas'] as $l) {
            $conferidas[(int) $l['linha']] = (float) $l['chegou'];
        }

        return $this->responder(function () use ($biz, $id, $conferidas, $request) {
            $quem = (int) $request->user()?->id;
            $contado = $this->nota->ligada($biz) ? $this->nota->contado($biz, $id, $conferidas) : [];
            $feito = $this->recebimento->receber($biz, $id, $conferidas, $this->minhasLojas($biz), $quem);
            $confere = $this->nota->conferir($biz, $id, $contado, $quem);

            return $feito + ($confere === null ? [] : ['nota' => $confere]);
        });
    }

    public function decidir(Request $request, int $falta): JsonResponse
    {
        $biz = $this->exigir($request);
        abort_unless((bool) $request->user()?->can('purchase.create'), 403);
        $d = $request->validate(['decisao' => ['required', Rule::in(['origem', 'perda', 'chegou'])], 'motivo' => ['nullable', 'required_if:decisao,perda', Rule::in(array_keys(MotivoDoAjuste::MOTIVOS))],
            'observacao' => ['nullable', 'string', 'max:160']], ['motivo.required_if' => 'Diga o motivo da perda.']);

        return $this->responder(function () use ($biz, $falta, $d, $request) {
            $this->recebimento->decidir($biz, $falta, $d['decisao'], $d['motivo'] ?? null, $d['observacao'] ?? null, $this->minhasLojas($biz), (int) $request->user()?->id);

            return ['ok' => true];
        });
    }

    private function exigir(Request $request): int
    {
        return $this->empresaCom($request, RecebimentoDaTransferencia::CHAVE, ['purchase.update']);
    }
}
