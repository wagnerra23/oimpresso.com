<?php

declare(strict_types=1);

namespace Modules\Compras\Http\Controllers;

use App\Services\Loja\LojaDoUsuario;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Modules\Compras\Services\QualidadeDaCompra;

/**
 * Qualidade no recebimento (chave `qualidade_no_recebimento`): conferir a compra por amostra e devolver o reprovado. Pede
 * `purchase.update`, como a devolução ao fornecedor. Tier 0: empresa da sessão e lojas do usuário.
 */
class QualidadeController extends Controller
{
    public function __construct(private readonly QualidadeDaCompra $qualidade, private readonly RegrasDaLoja $regras, private readonly LojaDoUsuario $lojas) {}

    public function index(Request $request): Response
    {
        $biz = $this->exigir($request);
        $id = (int) ($request->validate(['compra' => ['nullable', 'integer']])['compra'] ?? 0);
        $compras = $this->compras($biz);
        $aberta = collect($compras)->firstWhere('id', $id);
        $percentual = $this->percentual($biz);

        return Inertia::render('Loja/Qualidade/Index', [
            'compras' => $compras, 'percentual' => $percentual,
            'aberta' => $aberta === null ? null : $aberta + ['linhas' => $this->qualidade->linhas($biz, $id, $percentual)],
        ]);
    }

    public function registrar(Request $request, int $compra): JsonResponse
    {
        $biz = $this->exigir($request);
        abort_unless(collect($this->compras($biz))->contains('id', $compra), 404);
        $d = $request->validate([
            'linhas' => ['required', 'array', 'min:1', 'max:2000'], 'linhas.*.id' => ['required', 'integer', 'distinct'], 'linhas.*.amostra' => ['required', 'numeric'], 'linhas.*.defeitos' => ['required', 'numeric'],
            'linhas.*.lote' => ['required', 'boolean'], 'linhas.*.motivo' => ['nullable', 'string', 'max:255'],
        ]);
        try {
            $r = $this->qualidade->registrar($biz, $compra, (int) $request->user()->id, collect($d['linhas'])->mapWithKeys(fn (array $l) => [(int) $l['id'] => ['amostra' => (float) $l['amostra'],
                'defeitos' => (float) $l['defeitos'], 'lote' => (bool) $l['lote'], 'motivo' => $l['motivo'] ?? null]])->all());
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['devolucao_id' => $r['devolucao_id']]);
    }

    /** @return list<array<string, mixed>> */
    private function compras(int $biz): array
    {
        return $this->qualidade->compras($biz, array_keys($this->lojas->lojas($biz)));
    }

    /** A chave ligada sem número (ou com 1, o "ligado") vale 10%. */
    private function percentual(int $biz): float
    {
        $v = $this->regras->valor($biz, QualidadeDaCompra::REGRA);

        return is_bool($v) || (float) $v <= 1 ? 10.0 : min(100.0, (float) $v);
    }

    private function exigir(Request $request): int
    {
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless($this->regras->ligada($biz, QualidadeDaCompra::REGRA), 404);
        abort_unless((bool) $request->user()?->can('purchase.update'), 403);

        return $biz;
    }
}
