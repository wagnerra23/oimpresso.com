<?php

declare(strict_types=1);

namespace Modules\Compras\Http\Controllers;

use App\BusinessLocation;
use App\Http\Controllers\Controller;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Support\FiliaisDoUsuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Modules\Compras\Services\CotacaoDeCompra;
use Modules\Compras\Services\CotacaoPeloLink;
use Modules\Compras\Services\PainelDaCotacao;

/**
 * Tela de cotação entre fornecedores (US-COM-036), só na empresa que ligou `cotacao_de_compra`. Usa as permissões do
 * pedido de compra, porque fechar a cotação gera pedidos. Cada ação devolve a cotação atualizada.
 */
class CotacoesController extends Controller
{
    public function __construct(private readonly CotacaoDeCompra $cotacoes, private readonly PainelDaCotacao $painel) {}

    public function index(Request $request): Response
    {
        $empresa = $this->empresa($request, false);
        $filiais = FiliaisDoUsuario::lista($empresa);
        $aberta = $request->integer('cotacao');

        return Inertia::render('Compras/Cotacoes', [
            'cotacoes' => $this->painel->lista($empresa, $filiais),
            'cotacao' => $aberta > 0 ? $this->minha($empresa, $aberta) : null,
            'filiais' => collect(BusinessLocation::forDropdown($empresa))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'requisicoes' => DB::table('transactions')->where('business_id', $empresa)->where('type', 'purchase_requisition')->whereIn('status', ['ordered', 'partial'])
                ->when($filiais !== null, fn ($q) => $q->whereIn('location_id', $filiais))->orderByDesc('id')->limit(50)->get(['id', 'ref_no'])
                ->map(fn ($r) => ['id' => (int) $r->id, 'nome' => (string) $r->ref_no]),
            'pelo_link' => app(RegrasDeSuprimentos::class)->ligada($empresa, 'cotacao_pelo_link'),
            'pode_cotar' => auth()->user()->can('purchase_order.create'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $empresa = $this->empresa($request);
        $d = $request->validate([
            'requisicao_id' => 'nullable|integer', 'location_id' => 'required_without:requisicao_id|nullable|integer', 'fornecedores' => 'required|array|min:1|max:20',
            'fornecedores.*' => 'integer', 'itens' => 'required_without:requisicao_id|array|max:200', 'itens.*.variation_id' => 'required|integer', 'itens.*.quantidade' => 'required|numeric|gt:0',
        ], ['fornecedores.required' => 'Escolha ao menos um fornecedor.', 'itens.required_without' => 'Escolha ao menos um produto.', 'location_id.required_without' => 'Escolha a filial.',
            'itens.*.quantidade.*' => 'Informe a quantidade de cada produto.']);
        $filial = empty($d['requisicao_id']) ? (int) $d['location_id']
            : (int) DB::table('transactions')->where('business_id', $empresa)->where('type', 'purchase_requisition')->where('id', $d['requisicao_id'])->value('location_id');
        $this->naFilial($empresa, $filial);

        return $this->fazer($empresa, fn () => empty($d['requisicao_id'])
            ? $this->cotacoes->criar($empresa, $filial, array_values($d['itens']), $d['fornecedores'], (int) auth()->id())
            : $this->cotacoes->daRequisicao($empresa, (int) $d['requisicao_id'], $d['fornecedores'], (int) auth()->id()));
    }

    /** O que um fornecedor respondeu: preço e prazo por item, e o frete. Item sem preço fica sem resposta. */
    public function responder(Request $request, int $cotacao): JsonResponse
    {
        $empresa = $this->empresa($request);
        $this->minha($empresa, $cotacao);
        $d = $request->validate([
            'fornecedor_id' => 'required|integer', 'frete' => 'nullable|numeric|min:0', 'itens' => 'required|array',
            'itens.*.id' => 'required|integer', 'itens.*.preco' => 'nullable|numeric|min:0', 'itens.*.prazo' => 'nullable|integer|min:0|max:3650',
        ]);
        $porItem = [];
        foreach ($d['itens'] as $i) {
            if (isset($i['preco'])) {
                $porItem[(int) $i['id']] = ['preco_unitario' => number_format((float) $i['preco'], 4, '.', ''), 'prazo_dias' => $i['prazo'] ?? null];
            }
        }

        return $this->fazer($empresa, function () use ($empresa, $cotacao, $d, $porItem): int {
            $this->cotacoes->responder($empresa, $cotacao, (int) $d['fornecedor_id'], $porItem, isset($d['frete']) ? number_format((float) $d['frete'], 4, '.', '') : null);

            return $cotacao;
        });
    }

    /** O endereço para o fornecedor responder sozinho. Só devolve: quem manda para ele é a pessoa. */
    public function link(Request $request, int $cotacao, CotacaoPeloLink $link): JsonResponse
    {
        $empresa = $this->empresa($request);
        abort_unless(app(RegrasDeSuprimentos::class)->ligada($empresa, 'cotacao_pelo_link'), 404);
        $this->minha($empresa, $cotacao);
        $d = $request->validate(['fornecedor_id' => 'required|integer']);
        try {
            return response()->json(['link' => $link->endereco($empresa, $cotacao, (int) $d['fornecedor_id'])]);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /** Fecha e gera um pedido por fornecedor escolhido. */
    public function fechar(Request $request, int $cotacao): JsonResponse
    {
        $empresa = $this->empresa($request);
        $this->minha($empresa, $cotacao);
        $d = $request->validate(['escolhas' => 'array', 'escolhas.*' => 'integer']);

        return $this->fazer($empresa, function () use ($empresa, $cotacao, $d): int {
            if ($this->cotacoes->fechar($empresa, $cotacao, (int) auth()->id(), $d['escolhas'] ?? []) === []) {
                throw new InvalidArgumentException('Nenhum fornecedor respondeu ainda: não há pedido para gerar.');
            }

            return $cotacao;
        });
    }

    public function cancelar(Request $request, int $cotacao): JsonResponse
    {
        $empresa = $this->empresa($request);
        $this->minha($empresa, $cotacao);

        return $this->fazer($empresa, function () use ($empresa, $cotacao): int {
            $this->cotacoes->cancelar($empresa, $cotacao);

            return $cotacao;
        });
    }

    /** @param  callable(): int  $acao */
    private function fazer(int $empresa, callable $acao): JsonResponse
    {
        try {
            $id = DB::transaction(fn () => $acao());
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['cotacao' => $this->mostrar($empresa, $this->painel->detalhe($empresa, $id))]);
    }

    private function empresa(Request $request, bool $cotar = true): int
    {
        $user = auth()->user();
        abort_unless($user->can('purchase_order.create') || (! $cotar && $user->can('purchase_order.view_all')), 403);
        $empresa = (int) $request->session()->get('user.business_id');
        abort_unless(app(RegrasDeSuprimentos::class)->ligada($empresa, 'cotacao_de_compra'), 404);

        return $empresa;
    }

    /** @return array<string, mixed> */
    private function minha(int $empresa, int $id): array
    {
        $detalhe = $this->painel->detalhe($empresa, $id) ?? abort(404);
        $this->naFilial($empresa, (int) $detalhe['location_id']);

        return $this->mostrar($empresa, $detalhe);
    }

    /**
     * Com a regra `custo_so_para_quem_ve`: sem a permissão de ver preço de compra, a cotação não conta o que já foi pago a cada fornecedor. O que responderam
     * nesta cotação segue visível para quem cota, que digita esses preços e gera o pedido com eles; quem só acompanha não vê.
     */
    private function mostrar(int $empresa, ?array $c): ?array
    {
        $user = auth()->user();
        if ($c === null || $user->can('view_purchase_price') || ! app(RegrasDeSuprimentos::class)->ligada($empresa, 'custo_so_para_quem_ve')) {
            return $c;
        }
        $c['itens'] = array_map(fn (array $i) => ['ja_pago' => []] + $i, $c['itens']);
        if ($user->can('purchase_order.create')) {
            return $c;
        }
        $c['ve_preco'] = false;
        $c['itens'] = array_map(fn (array $i) => ['melhor' => null, 'respostas' => array_map(fn (array $r) => ['preco' => null] + $r, $i['respostas'])] + $i, $c['itens']);
        $c['fornecedores'] = array_map(fn (array $f) => ['frete' => null] + $f, $c['fornecedores']);

        return $c;
    }

    private function naFilial(int $empresa, int $locationId): void
    {
        $filiais = FiliaisDoUsuario::lista($empresa);
        abort_if($filiais !== null && ! in_array($locationId, $filiais, true), 404);
    }
}
