<?php

declare(strict_types=1);

namespace Modules\Compras\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Modules\Compras\Services\PreencherCompraPelaNota;
use Modules\NfeBrasil\Services\Entrada\EntradaXmlRecusadaException;
use Modules\NfeBrasil\Services\Entrada\ImportarXmlEntradaService;

/**
 * A nota do fornecedor na tela Nova compra (US-COM-003). Só com `purchase.create` e na empresa que ligou
 * `compra_pela_nota`. Nada aqui grava compra nem estoque: quem grava é o Salvar da tela.
 */
class CompraPelaNotaController extends Controller
{
    public function __construct(private readonly PreencherCompraPelaNota $notas, private readonly ImportarXmlEntradaService $importar) {}

    /** Notas recebidas que ainda não viraram compra. */
    public function index(Request $request): JsonResponse
    {
        return response()->json(['notas' => $this->notas->pendentes($this->empresa($request))]);
    }

    /** Envia o XML e devolve a nota pronta para a tela. */
    public function store(Request $request): JsonResponse
    {
        $empresa = $this->empresa($request);
        $request->validate(['xml' => 'required|file|max:2048'], ['xml.required' => 'Escolha o arquivo XML da nota.', 'xml.max' => 'O arquivo passa de 2 MB.']);
        try {
            $xml = (string) file_get_contents($request->file('xml')->getRealPath());
            $nota = $this->notas->semCompra($empresa, $xml) ?? $this->importar->importar($empresa, $xml);
        } catch (EntradaXmlRecusadaException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return $this->responder($empresa, (int) $nota->getKey());
    }

    public function show(Request $request, int $nota): JsonResponse
    {
        return $this->responder($this->empresa($request), $nota);
    }

    /** Liga o item a um produto (ou desfaz, sem `variation_id`) e devolve a nota atualizada. */
    public function ligar(Request $request, int $nota): JsonResponse
    {
        $empresa = $this->empresa($request);
        $dados = $request->validate(['item' => 'required|integer|min:0', 'variation_id' => 'nullable|integer', 'fator' => 'nullable|numeric']);
        $recebida = $this->notas->nota($empresa, $nota);

        return $this->tentar($empresa, $nota, function () use ($empresa, $recebida, $dados): void {
            empty($dados['variation_id'])
                ? $this->notas->desligar($empresa, $recebida, (int) $dados['item'])
                : $this->notas->ligar($empresa, $recebida, (int) $dados['item'], (int) $dados['variation_id'], (float) ($dados['fator'] ?? 1), (int) auth()->id());
        });
    }

    public function fornecedor(Request $request, int $nota): JsonResponse
    {
        $empresa = $this->empresa($request);
        abort_unless(auth()->user()->can('supplier.create'), 403);
        $recebida = $this->notas->nota($empresa, $nota);

        return $this->tentar($empresa, $nota, fn () => $this->notas->cadastrarFornecedor($empresa, $recebida, (int) auth()->id()));
    }

    public function produto(Request $request, int $nota): JsonResponse
    {
        $empresa = $this->empresa($request);
        abort_unless(auth()->user()->can('product.create'), 403);
        $dados = $request->validate(['item' => 'required|integer|min:0']);
        $recebida = $this->notas->nota($empresa, $nota);

        return $this->tentar($empresa, $nota, fn () => $this->notas->cadastrarProduto($empresa, $recebida, (int) $dados['item'], (int) auth()->id()));
    }

    private function tentar(int $empresa, int $nota, callable $acao): JsonResponse
    {
        try {
            $acao();
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return $this->responder($empresa, $nota);
    }

    private function responder(int $empresa, int $nota): JsonResponse
    {
        try {
            return response()->json(['nota' => $this->notas->preparar($empresa, $this->notas->nota($empresa, $nota))]);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    private function empresa(Request $request): int
    {
        abort_unless(auth()->user()->can('purchase.create'), 403);
        $empresa = (int) $request->session()->get('user.business_id');
        abort_unless($this->importar->ligada($empresa), 404);

        return $empresa;
    }
}
