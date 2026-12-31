<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Http\Controllers\StockTransferController;
use App\Services\Loja\EnvioUnico;
use App\Services\Loja\DistribuirCompra;
use App\Services\Loja\LojaDoUsuario;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dividir a compra entre as lojas (chave `distribuir_compra`). As transferências nascem pendentes, todas ou nenhuma, pela
 * gravação de sempre (StockTransferController::store). Tier 0: empresa da sessão e só as lojas do usuário.
 */
class DistribuirCompraController extends Controller
{
    public function __construct(private readonly DistribuirCompra $distribuir, private readonly LojaDoUsuario $lojas, private readonly RegrasDaLoja $regras) {}

    public function index(Request $request): Response
    {
        $biz = $this->exigir($request);
        $lojas = $this->lojas->lojas($biz);
        $id = (int) ($request->validate(['compra' => ['nullable', 'integer']])['compra'] ?? 0);

        return Inertia::render('Loja/DistribuirCompra/Index', [
            'compras' => $this->distribuir->compras($biz, array_keys($lojas)),
            'aberta' => $id > 0 ? $this->semCusto($biz, $this->distribuir->detalhe($biz, $lojas, $id)) : null,
            'lojas' => array_map(fn ($id, $nome) => ['id' => (int) $id, 'nome' => $nome], array_keys($lojas), array_values($lojas)),
        ]);
    }

    private function semCusto(int $biz, mixed $dado): mixed
    {
        return app(\App\Services\Estoque\CustoSoParaQuemVe::class)->ve($biz) ? $dado : \App\Services\Estoque\CustoSoParaQuemVe::tirar($dado, ['custo']);
    }

    public function gerar(Request $request, int $compra): JsonResponse
    {
        $biz = $this->exigir($request);
        $lojas = $this->lojas->lojas($biz);
        $d = $request->validate(['celulas' => ['required', 'array', 'min:1', 'max:5000'], 'celulas.*.location_id' => ['required', 'integer'], 'celulas.*.variation_id' => ['required', 'integer'], 'celulas.*.quantidade' => ['required', 'numeric', 'gt:0', 'max:999999']],
            ['celulas.required' => 'Diga quantas peças vão para cada loja.', 'celulas.*.quantidade.*' => 'Confira as quantidades.']);

        return app(EnvioUnico::class)->rodar($request, 'compra.distribuir', fn () => $this->gerarDivisao($request, $biz, $lojas, $compra, $d));
    }

    /**
     * @param  array<int, string>  $lojas
     * @param  array{celulas: list<array{location_id: mixed, variation_id: mixed, quantidade: mixed}>}  $d
     */
    private function gerarDivisao(Request $request, int $biz, array $lojas, int $compra, array $d): JsonResponse
    {
        $refs = DB::transaction(function () use ($request, $biz, $lojas, $compra, $d) {
            // Trava a compra: dois cliques ao mesmo tempo não dividem as mesmas peças duas vezes.
            DB::table('transactions')->where('business_id', $biz)->where('id', $compra)->lockForUpdate()->first(['id']);
            $aberta = $this->distribuir->detalhe($biz, $lojas, $compra);
            abort_if($aberta === null, 404);
            $linhas = collect($aberta['linhas'])->keyBy('variation_id');
            $porLoja = $porPeca = [];
            foreach ($d['celulas'] as $c) {
                [$loja, $peca, $q] = [(int) $c['location_id'], (int) $c['variation_id'], round((float) $c['quantidade'], 4)];
                if (! isset($lojas[$loja]) || $loja === $aberta['origem']['id'] || ! $linhas->has($peca) || isset($porLoja[$loja][$peca])) {
                    $this->recusar('Loja ou peça que não é desta divisão. Recarregue a tela.');
                }
                $porLoja[$loja][$peca] = $q;
                $porPeca[$peca] = round(($porPeca[$peca] ?? 0) + $q, 4);
            }
            foreach ($porPeca as $peca => $q) {
                $l = $linhas[$peca];
                if ($q > round($l['para_dividir'], 4)) {
                    $this->recusar(trim("{$l['produto']} {$l['grade']}").": você dividiu {$q} e só há {$l['para_dividir']} para dividir.");
                }
            }

            return array_map(fn (int $loja) => $this->transferir($request, $biz, $compra, $aberta, $loja, $linhas->all(), $porLoja[$loja]), array_keys($porLoja));
        });

        return response()->json(['transferencias' => $refs]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $linhas
     * @param  array<int, float>  $quantidades
     */
    private function transferir(Request $request, int $biz, int $compra, array $aberta, int $destino, array $linhas, array $quantidades): string
    {
        $texto = fn (float $n): string => number_format($n, 4, ',', '');
        $pedido = Request::create('/stock-transfers', 'POST', [
            'transaction_date' => now()->format('Y-m-d H:i'), 'ref_no' => '', 'status' => 'pending', 'location_id' => $aberta['origem']['id'], 'transfer_location_id' => $destino,
            'additional_notes' => "Divisão da compra {$aberta['ref']}", 'shipping_charges' => '0', 'final_total' => round(array_sum(array_map(fn ($v, $q) => $q * $linhas[$v]['custo'], array_keys($quantidades), $quantidades)), 2),
            'products' => array_map(fn ($v, $q) => ['product_id' => $linhas[$v]['product_id'], 'variation_id' => $v, 'enable_stock' => 1, 'quantity' => $texto($q), 'unit_price' => $texto($linhas[$v]['custo']),
                'product_unit_id' => $linhas[$v]['unit_id'], 'base_unit_multiplier' => '1'], array_keys($quantidades), $quantidades),
        ], [], [], ['HTTP_ACCEPT' => 'application/json']);
        $pedido->setLaravelSession($request->session());
        $pedido->setUserResolver($request->getUserResolver());
        /** @var mixed $r o docblock do store diz Response, mas ao pedido JSON ele responde JsonResponse */
        $r = app(StockTransferController::class)->store($pedido);
        $corpo = $r instanceof JsonResponse ? (array) $r->getData(true) : [];
        if (empty($corpo['success'])) {
            $this->recusar('Não deu para gerar a transferência, e nada foi gravado: '.($corpo['msg'] ?? 'tente de novo.'));
        }
        $id = DB::table('transactions')->where('business_id', $biz)->where('type', 'sell_transfer')->where('ref_no', $corpo['ref_no'])->max('id');
        DB::table('loja_distribuicoes')->insert(['business_id' => $biz, 'compra_id' => $compra, 'transferencia_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return (string) $corpo['ref_no'];
    }

    private function recusar(string $motivo): never
    {
        throw ValidationException::withMessages(['geral' => $motivo]);
    }

    private function exigir(Request $request): int
    {
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless($this->regras->ligada($biz, DistribuirCompra::REGRA), 404);
        abort_unless((bool) $request->user()?->can('purchase.create'), 403);

        return $biz;
    }
}
