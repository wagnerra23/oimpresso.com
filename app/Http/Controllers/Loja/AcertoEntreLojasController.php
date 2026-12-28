<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\AcertoEntreLojas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Acerto entre lojas (`/loja/acerto-entre-lojas`, chave `acerto_entre_lojas`). Registro gerencial: não lança dinheiro nem título.
 *
 * Ver pede `purchase_n_sell_report.view`, e mostra só o que envolve as lojas da pessoa. Acertar e desfazer fecham a rede inteira: pedem
 * acesso a todas as lojas. Tier 0: empresa da sessão.
 */
class AcertoEntreLojasController extends Controller
{
    use TelaDaLoja;

    public function __construct(private readonly AcertoEntreLojas $acerto) {}

    public function index(Request $request): Response
    {
        $biz = $this->exigir($request);
        $this->semLista($request, ['de', 'ate', 'ver', 'mesmo_cnpj']);
        $f = $request->validate(['de' => ['nullable', 'date_format:Y-m-d'], 'ate' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:de'], 'ver' => ['nullable', 'integer'],
            'mesmo_cnpj' => ['nullable', 'boolean']]);
        $lojas = $this->todasAsLojas($request, $biz) ? null : $this->minhasLojas($biz);

        return Inertia::render('Loja/AcertoEntreLojas/Index', $this->acerto->tela($biz, $f['de'] ?? null, $f['ate'] ?? null, isset($f['ver']) ? (int) $f['ver'] : null, (bool) ($f['mesmo_cnpj'] ?? false), $lojas)
            + ['podeAcertar' => $lojas === null]);
    }

    public function acertar(Request $request): JsonResponse
    {
        $biz = $this->exigir($request);
        abort_unless($this->todasAsLojas($request, $biz), 403);
        $d = $request->validate(['de' => ['nullable', 'date_format:Y-m-d'], 'ate' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'operacoes' => ['required', 'integer', 'min:1'],
            'movimentado' => ['required', 'numeric']]);

        return $this->responder(fn () => ['id' => $this->acerto->acertar($biz, $d['de'] ?? null, $d['ate'], (int) $d['operacoes'], (float) $d['movimentado'], (int) $request->user()?->id)]);
    }

    public function desfazer(Request $request, int $id): JsonResponse
    {
        $biz = $this->exigir($request);
        abort_unless($this->todasAsLojas($request, $biz), 403);

        return $this->responder(function () use ($biz, $id, $request) {
            $this->acerto->desfazer($biz, $id, (int) $request->user()?->id);

            return ['ok' => true];
        });
    }

    private function exigir(Request $request): int
    {
        return $this->empresaCom($request, AcertoEntreLojas::CHAVE, ['purchase_n_sell_report.view']);
    }

    private function todasAsLojas(Request $request, int $biz): bool
    {
        return $request->user()?->permitted_locations($biz) === 'all';
    }
}
