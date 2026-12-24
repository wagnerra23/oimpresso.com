<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\FotoDaPeca;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Arrumar a foto da peça no navegador (`/loja/foto-da-peca`, chave `foto_da_peca`): recorte, clareza e fundo branco. */
class FotoDaPecaController extends Controller
{
    use BuscaDePecas;
    use TelaDaLoja;

    private const FOTO = ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'];

    public function __construct(private readonly FotoDaPeca $fotos) {}

    public function index(Request $request): Response
    {
        $biz = $this->exigir($request);
        $id = (int) ($request->validate(['peca' => ['nullable', 'integer']])['peca'] ?? 0);

        return Inertia::render('Loja/FotoDaPeca/Index', ['peca' => $id === 0 ? null : $this->fotos->peca($biz, $id)]);
    }

    public function pecas(Request $request): JsonResponse
    {
        return response()->json($this->achadas($this->exigir($request), (string) $request->query('term', '')));
    }

    public function trocar(Request $request, int $produto): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate(['foto' => ['required', ...self::FOTO], 'original' => ['nullable', ...self::FOTO]], ['foto.*' => 'A foto precisa ser JPG, PNG ou WebP de até 8 MB.', 'original.*' => 'A foto precisa ser JPG, PNG ou WebP de até 8 MB.']);

        return $this->responder(function () use ($biz, $produto, $d, $request) {
            $this->fotos->trocar($biz, $produto, $d['foto'], $d['original'] ?? null, (int) $request->user()?->id);

            return ['ok' => true];
        });
    }

    public function voltar(Request $request, int $produto): JsonResponse
    {
        $biz = $this->exigir($request);

        return $this->responder(function () use ($biz, $produto) {
            $this->fotos->voltar($biz, $produto);

            return ['ok' => true];
        });
    }

    private function exigir(Request $request): int
    {
        return $this->empresaCom($request, FotoDaPeca::CHAVE, ['product.update']);
    }
}
