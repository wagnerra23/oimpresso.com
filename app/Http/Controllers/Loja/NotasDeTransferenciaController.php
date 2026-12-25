<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\CnpjDaLoja;
use App\Services\Loja\NotaDaTransferencia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Notas de transferência entre CNPJs (`/loja/notas-de-transferencia`, chave `transferencia_com_nota`). Só rascunho: quem transmite é a
 * pessoa, no Fiscal. Tier 0: empresa da sessão e só as lojas da pessoa.
 */
class NotasDeTransferenciaController extends Controller
{
    use TelaDaLoja;

    public function __construct(private readonly NotaDaTransferencia $notas) {}

    public function index(Request $request): Response
    {
        $biz = $this->empresaCom($request, NotaDaTransferencia::CHAVE, ['purchase.view', 'purchase.create', 'purchase.update']);
        $this->semLista($request, ['de', 'ate']);
        $f = $request->validate(['de' => ['nullable', 'date_format:Y-m-d'], 'ate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:de']]);
        $ate = $f['ate'] ?? Carbon::today()->toDateString();
        $de = $f['de'] ?? Carbon::parse($ate)->subDays(30)->toDateString();

        return Inertia::render('Loja/NotasDeTransferencia/Index', ['filtros' => ['de' => $de, 'ate' => $ate], 'transferencias' => $this->notas->lista($biz, $this->minhasLojas($biz), $de, $ate),
            'semCnpj' => array_filter(array_column(app(CnpjDaLoja::class)->todas($biz), 'cnpj')) === [],
            'podePreparar' => (bool) $request->user()?->can('purchase.create'), 'verCusto' => (bool) $request->user()?->can('view_purchase_price'),
            'abrirFiscal' => (bool) $request->user()?->can('fiscal.nfe.view')]);
    }

    /** Prepara a que saiu antes da chave, ou refaz a conta depois de completar o cadastro. */
    public function preparar(Request $request, int $id): JsonResponse
    {
        $biz = $this->empresaCom($request, NotaDaTransferencia::CHAVE, ['purchase.create']);
        abort_unless($this->notas->daPessoa($biz, $id, $this->minhasLojas($biz)), 404);
        $this->notas->acompanhar($biz, $id, (int) $request->user()?->id);

        return response()->json(['nota' => $this->notas->daChegada($biz, [$id])[$id] ?? null]);
    }
}
