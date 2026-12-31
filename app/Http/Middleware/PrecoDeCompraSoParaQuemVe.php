<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Estoque\CustoSoParaQuemVe;
use App\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Com a regra `custo_so_para_quem_ve` (US-ESTOQUE-014), a tela feita de preço de compra não abre nem grava para quem não o
 * vê: preencher às cegas gravaria custo zerado ou errado. A lista e o detalhe da compra, o Editar produto e a edição em
 * massa continuam abertos, sem os valores (cada controller tira os seus). Sem a regra, nada muda.
 */
final class PrecoDeCompraSoParaQuemVe
{
    /** Endereço da rota => os verbos que pedem ou mostram preço de compra. */
    public const PORTAS = [
        '#^purchases/(create|print/|\{purchase\}/edit|get_purchase_entry_row|grade-matrix|pedidos-abertos)#' => '*',
        '#^purchases$#' => 'POST',
        '#^purchases/\{purchase\}$#' => 'PUT|PATCH',
        '#^import-purchase-products$#' => '*',
        '#^(purchase-order(/create|/\{purchase_order\}(/edit)?|/cartoes-do-gerente)?|download-purchase-order/.*|get-purchase-order-lines/.*)$#' => 'GET|POST|PUT|PATCH',
        '#^purchase-return(/|$)#' => 'GET|POST|PUT|PATCH',
        '#^compras$#' => '*',
        '#^compras/(\{id\}/detalhe|cartoes-do-gerente|notas|propostas-preco/|insumos/)#' => '*',
        '#^loja/(entrada-xml|preco-da-compra|alcada-da-compra)#' => '*',
        '#^(opening-stock/|import-opening-stock)#' => '*',
        '#^products/get-combo-product-entry-row$#' => '*',
        '#^get-purchase-requisition-lines/#' => '*',
        '#^loja/consignados(/|$)#' => '*',
        '#^fiscal/dfe/\{\w+\}/pedido$#' => '*',
        // Lucro é venda menos custo: por produto, por venda e por cliente, um revela o outro.
        '#^reports/(profit-loss|get-profit|get-stock-by-sell-price)(/|$)#' => '*',
        '#^gestao/(lucro-por-cliente(/(csv|custos.*|encargos))?|acessos.*)$#' => '*', // as horas, cada um lança as suas
        '#^connector/api/profit-loss-report$#' => '*',
    ];

    public const AVISO = 'Esta tela trabalha com preço de compra, e o seu acesso não mostra esse preço. Peça a quem cuida dos acessos da empresa.';

    public function __construct(private readonly CustoSoParaQuemVe $custo) {}

    public function handle(Request $request, Closure $next): Response
    {
        $pessoa = $request->user();
        if (! $pessoa instanceof User || ! $this->pedePreco($request) || $this->custo->ve((int) $pessoa->business_id, $pessoa)) {
            return $next($request);
        }
        if (! $request->header('X-Inertia') && ($request->ajax() || $request->expectsJson())) {
            return response()->json(['success' => false, 'msg' => self::AVISO, 'message' => self::AVISO], 403);
        }

        return redirect($pessoa->canAny(['purchase.view', 'purchase.create', 'view_own_purchase']) ? '/purchases' : '/home')->with('status', ['success' => 0, 'msg' => self::AVISO]);
    }

    private function pedePreco(Request $request): bool
    {
        $endereco = (string) $request->route()?->uri();
        foreach (self::PORTAS as $padrao => $verbos) {
            if (preg_match($padrao, $endereco) === 1 && ($verbos === '*' || in_array($request->method() === 'HEAD' ? 'GET' : $request->method(), explode('|', $verbos), true))) {
                return true;
            }
        }

        // O formulário antigo do produto: só copiar e editar trazem o preço de um produto gravado.
        return match ($endereco) {
            'products/product_form_part' => in_array($request->input('action'), ['edit', 'duplicate'], true),
            'products/create' => $request->filled('d'),
            default => false,
        };
    }
}
