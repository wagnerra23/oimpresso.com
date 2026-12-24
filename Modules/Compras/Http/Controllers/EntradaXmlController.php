<?php

declare(strict_types=1);

namespace Modules\Compras\Http\Controllers;

use App\Category;
use App\Services\Loja\GradeCruzada;
use App\Services\Loja\LojaDoUsuario;
use App\Services\Loja\MarkupNaCompra;
use App\Services\Loja\PacksDaLoja;
use App\Services\Loja\ParcelasDaCompra;
use App\Services\Loja\RegrasDaLoja;
use App\Services\Sells\PlanoDeParcelasInvalido;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Compras\Services\CompraPelaNota;
use Modules\Compras\Services\EntradaXml;
use Modules\NfeBrasil\Models\NfeDfeRecebido;
use Modules\NfeBrasil\Services\Entrada\EntradaXmlRecusadaException;
use Modules\NfeBrasil\Services\Entrada\ImportarXmlEntradaService;

/**
 * Entrada pelo XML da nota (chave `entrada_xml`): enviar o arquivo, conferir linha por linha e gerar a compra.
 * `purchase.create` em tudo; criar peça pede também `product.create`. Tier 0: empresa da sessão e lojas do usuário.
 */
class EntradaXmlController extends Controller
{
    public function __construct(private readonly RegrasDaLoja $regras, private readonly LojaDoUsuario $lojas, private readonly EntradaXml $entrada) {}

    public function index(Request $request, GradeCruzada $grades, PacksDaLoja $packs, ParcelasDaCompra $parcelas): Response
    {
        $biz = $this->exigir($request);
        $id = (int) ($request->validate(['nota' => ['nullable', 'integer']])['nota'] ?? 0);
        $nota = $id > 0 ? NfeDfeRecebido::query()->where('business_id', $biz)->whereNull('transaction_id')->find($id) : null;

        return Inertia::render('Loja/EntradaXml/Index', [
            'notas' => $this->entrada->notas($biz),
            'conferencia' => $nota === null ? null : $this->entrada->conferir($biz, $nota),
            'lojas' => $this->paraLista($this->lojas->lojas($biz)),
            'categorias' => $nota === null ? [] : $this->paraLista(Category::query()->where('business_id', $biz)->where('category_type', 'product')->where('parent_id', 0)->orderBy('name')->pluck('name', 'id')->all()),
            'grades' => $nota === null ? [] : $grades->grades($biz),
            'packs' => $nota === null ? [] : $packs->paraEscolher($biz),
            'markup' => (float) ($this->regras->valor($biz, MarkupNaCompra::REGRA) ?? 0),
            'usaParcelas' => $parcelas->props($biz) !== null,
            'pode' => ['criarPeca' => (bool) $request->user()->can('product.create'), 'criarFornecedor' => (bool) $request->user()->can('supplier.create')],
        ]);
    }

    /** O arquivo do fornecedor. A mesma nota não entra duas vezes (UNIQUE da chave de 44 dígitos por empresa). */
    public function enviar(Request $request, ImportarXmlEntradaService $importar): JsonResponse
    {
        $biz = $this->exigir($request);
        $xml = (string) $request->validate(['xml' => ['required', 'string', 'max:3000000']], [
            'xml.required' => 'Escolha o arquivo XML da nota.', 'xml.max' => 'Este arquivo é grande demais para ser uma nota.',
        ])['xml'];
        try {
            return response()->json(['id' => (int) $importar->importar($biz, $xml)->id]);
        } catch (EntradaXmlRecusadaException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function gerar(Request $request, int $nota, CompraPelaNota $compras): JsonResponse
    {
        $biz = $this->exigir($request);
        $minhas = array_keys($this->lojas->lojas($biz));
        $quantidade = ['required', 'numeric', 'between:0,999999'];
        $d = $request->validate([
            'location_id' => ['required', 'integer', Rule::in($minhas)],
            'chegou' => ['required', 'boolean'],
            'parcelas' => ['required', 'boolean'],
            'confirmar_repetida' => ['nullable', 'boolean'],
            'linhas' => ['required', 'array', 'min:1', 'max:990'],
            'linhas.*.item_id' => ['required', 'integer', 'distinct'],
            'linhas.*.por_unidade' => ['nullable', 'numeric', 'between:0.0001,9999'],
            'linhas.*.pecas' => ['nullable', 'array', 'max:500'],
            'linhas.*.pecas.*.variation_id' => ['required', 'integer'],
            'linhas.*.pecas.*.quantidade' => $quantidade,
            'linhas.*.nova' => ['nullable', 'array'],
            'linhas.*.nova.nome' => ['required_with:linhas.*.nova', 'string', 'max:191'],
            'linhas.*.nova.category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('business_id', $biz)],
            'linhas.*.nova.preco' => ['nullable', 'numeric', 'between:0,9999999'],
            'linhas.*.nova.grade' => ['required_with:linhas.*.nova', 'array', 'min:1', 'max:500'],
            'linhas.*.nova.grade.*.nome' => ['present', 'nullable', 'string', 'max:100'],
            'linhas.*.nova.grade.*.quantidade' => $quantidade,
        ], [
            'location_id.required' => 'Escolha a loja que recebe a mercadoria.', 'location_id.in' => LojaDoUsuario::MENSAGEM,
            'linhas.*.nova.nome.required_with' => 'Dê um nome para a peça nova.', 'linhas.*.nova.grade.required_with' => 'Diga quantas peças vieram.',
        ]);
        abort_if(collect($d['linhas'])->contains(fn ($l) => isset($l['nova'])) && ! $request->user()->can('product.create'), 403);

        try {
            $compra = $compras->gerar($biz, (int) $request->user()->id, $nota, $d, $minhas);
        } catch (PlanoDeParcelasInvalido $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['compra_id' => (int) $compra->id, 'ref' => (string) $compra->ref_no]);
    }

    private function exigir(Request $request): int
    {
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless($this->regras->ligada($biz, EntradaXml::REGRA), 404);
        abort_unless((bool) $request->user()?->can('purchase.create'), 403);

        return $biz;
    }

    /**
     * @param  array<int, string>  $opcoes
     * @return list<array{id: int, nome: string}>
     */
    private function paraLista(array $opcoes): array
    {
        return array_map(fn ($id, $nome) => ['id' => (int) $id, 'nome' => (string) $nome], array_keys($opcoes), array_values($opcoes));
    }
}
