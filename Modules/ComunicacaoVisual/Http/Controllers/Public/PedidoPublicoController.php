<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers\Public;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Modules\ComunicacaoVisual\Services\PedidoPelaInternet;
use Symfony\Component\HttpFoundation\Response;

/**
 * Página PÚBLICA do pedido com preço na hora (US-COMVIS-053):
 *   GET  /pedido-cv/{codigo} · POST …/preco { itens } · POST /pedido-cv/{codigo} { itens, nome, telefone, recado, total_visto }
 *
 * A empresa vem do código. Código desconhecido ou função desligada = 404. O total que a pessoa viu é conferido antes de
 * gravar; se mudou, nada entra. `site` é campo-isca: quem preenche é robô, e recebe a mesma resposta sem gravar nada.
 */
class PedidoPublicoController extends Controller
{
    public function __construct(private readonly PedidoPelaInternet $pedidos) {}

    public function mostrar(string $codigo): Response
    {
        $loja = $this->pedidos->loja($codigo) ?? abort(404);
        $r = Inertia::render('ComunicacaoVisual/PedidoPublico', ['codigo' => $codigo, 'empresa' => $loja['empresa'], 'materiais' => $loja['materiais']])->toResponse(request());
        $r->headers->set('Referrer-Policy', 'no-referrer');

        return $r;
    }

    public function preco(Request $request, string $codigo): JsonResponse
    {
        $loja = $this->pedidos->loja($codigo) ?? abort(404);
        $itens = $request->validate(self::itens(), self::avisos())['itens'];

        return $this->tentar(fn () => $this->pedidos->preco($loja, $itens));
    }

    public function pedir(Request $request, string $codigo): JsonResponse
    {
        $loja = $this->pedidos->loja($codigo) ?? abort(404);
        $d = $request->validate(self::itens() + ['nome' => ['required', 'string', 'max:120'], 'telefone' => ['required', 'string', 'min:8', 'max:30', 'regex:/^[0-9+()\-\s]+$/'], 'recado' => ['nullable', 'string', 'max:500'],
            'total_visto' => ['required', 'numeric'], 'site' => ['nullable', 'string', 'max:255']], self::avisos() + ['nome.required' => 'Escreva o seu nome.', 'telefone.*' => 'Escreva um telefone com DDD.']);

        return $this->tentar(function () use ($loja, $d) {
            if (abs($this->pedidos->preco($loja, $d['itens'])['total'] - (float) $d['total_visto']) >= 0.005) {
                throw new \DomainException('O preço mudou. Confira o novo valor e envie de novo.');
            }
            if (! empty($d['site'])) {
                return ['numero' => null];
            }

            return ['numero' => $this->pedidos->pedir($loja, $d['itens'], $d['nome'], $d['telefone'], $d['recado'] ?? null)];
        }, 201);
    }

    /** @return array<string, list<mixed>> */
    private static function itens(): array
    {
        return ['itens' => ['required', 'array', 'min:1', 'max:'.PedidoPelaInternet::ITENS], 'itens.*.material_id' => ['required', 'integer', 'min:1'], 'itens.*.largura_m' => ['required', 'numeric', 'gt:0', 'max:100'],
            'itens.*.altura_m' => ['required', 'numeric', 'gt:0', 'max:100'], 'itens.*.quantidade' => ['required', 'integer', 'min:1', 'max:10000']];
    }

    /** @return array<string, string> */
    private static function avisos(): array
    {
        return ['itens.*.largura_m.*' => 'Confira a largura, em metros.', 'itens.*.altura_m.*' => 'Confira a altura, em metros.', 'itens.*.quantidade.*' => 'Confira a quantidade.', 'itens.*.material_id.*' => 'Escolha o produto.'];
    }

    private function tentar(\Closure $acao, int $status = 200): JsonResponse
    {
        try {
            return response()->json($acao(), $status);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
