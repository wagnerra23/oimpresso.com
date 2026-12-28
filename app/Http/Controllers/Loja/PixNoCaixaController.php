<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\PixNoCaixa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Pix do caixa com confirmação do banco (/loja/pix-no-caixa), UC-VLOJ-372 a 375. Desligado ou sem conta de cobrança: 404. */
class PixNoCaixaController extends Controller
{
    use TelaDaLoja;

    public function __construct(private readonly PixNoCaixa $pix) {}

    public function cobrar(Request $request): JsonResponse
    {
        $biz = $this->entrada($request);
        $d = $request->validate(['valor' => ['required', 'numeric', 'min:0.01', 'max:99999'], 'location_id' => ['required', 'integer', Rule::in($this->minhasLojas($biz))], 'contact_id' => ['nullable', 'integer']]);

        return $this->responder(fn () => $this->pix->cobrar($biz, (int) $d['location_id'], (int) ($d['contact_id'] ?? 0), round((float) $d['valor'], 2), (int) $request->user()?->id));
    }

    public function sobras(Request $request): JsonResponse
    {
        $biz = $this->entrada($request);
        $loja = (int) $request->validate(['location_id' => ['required', 'integer', Rule::in($this->minhasLojas($biz))]])['location_id'];

        return response()->json(['sobras' => $this->pix->sobras($biz, $loja)], 200, [], JSON_PRESERVE_ZERO_FRACTION);
    }

    public function situacao(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrada($request);

        return response()->json($this->pix->situacao($biz, $id), 200, [], JSON_PRESERVE_ZERO_FRACTION);
    }

    public function cancelar(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrada($request);

        return $this->responder(function () use ($biz, $id) {
            $this->pix->cancelar($biz, $id);

            return ['ok' => true];
        });
    }

    private function entrada(Request $request): int
    {
        $biz = $this->empresaCom($request, 'pix_confirmado_no_caixa', ['sell.create', 'direct_sell.access']);
        abort_unless($this->pix->ligado($biz), 404);

        return $biz;
    }
}
