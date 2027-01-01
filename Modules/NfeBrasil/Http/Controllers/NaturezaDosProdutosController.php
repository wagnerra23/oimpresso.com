<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeNaturezaProduto;
use Modules\NfeBrasil\Services\Nfse\ListaServicoNacional;
use Modules\NfeBrasil\Services\Tributacao\NaturezaFiscalService;

/**
 * Mercadoria ou serviço, produto por produto (UC-NFTR-110). É o que decide se a venda sai em NF-e, em NFS-e ou nas duas.
 * A empresa escolhe com a nossa proposta e a fonte já escritas, e a escolha entra na lista que o contador aprova.
 * Quem pode e o que é obrigatório seguem no `NaturezaFiscalService::decidir` (UC-NFTR-32).
 */
class NaturezaDosProdutosController extends Controller
{
    /** Produtos por página; a pessoa busca pelo nome ou pelo código. */
    private const PAGINA = 50;

    private const FONTE_MERCADORIA = 'Produto para revenda, embalagem ou uso na produção de quem compra: ICMS (LC 87/1996, art. 2º, I; STF, ADI 4.389).';

    private const FONTE_SERVICO = 'Feito sob encomenda para uso de quem compra: ISS (LC 116/2003, item %s; STJ, Súmula 156).';

    public function index(Request $request): JsonResponse
    {
        $biz = $this->empresa($request);
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 80);
        $filtro = (string) $request->query('situacao', '');

        $base = DB::table('products as p')->leftJoin('nfe_naturezas_produto as n', fn ($j) => $j->on('n.product_id', '=', 'p.id')->on('n.business_id', '=', 'p.business_id'))
            ->where('p.business_id', $biz)->where('p.type', '!=', 'modifier')->where('p.is_inactive', 0);
        $total = (clone $base)->selectRaw("COUNT(*) as todos, SUM(n.natureza = 'servico') as servico, SUM(n.natureza = 'mercadoria') as mercadoria, SUM(n.natureza = 'pendente') as pendente")->first();
        $lista = $base->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('p.name', 'like', '%' . addcslashes($q, '%_\\') . '%')->orWhere('p.sku', 'like', addcslashes($q, '%_\\') . '%')->orWhere('c.name', 'like', '%' . addcslashes($q, '%_\\') . '%')))
            ->when(in_array($filtro, ['servico', 'mercadoria', 'pendente'], true), fn ($w) => $w->where('n.natureza', $filtro))
            ->when($filtro === 'sem', fn ($w) => $w->whereNull('n.id'));
        $achados = (clone $lista)->count();

        return response()->json([
            // "A decidir" primeiro: é o que trava a venda com as duas notas.
            'produtos' => $lista->orderByRaw("n.natureza = 'pendente' DESC")->orderBy('p.name')->limit(self::PAGINA)
                ->get(['p.id', 'p.name as nome', 'p.sku', 'c.name as categoria', 'n.natureza', 'n.codigo_servico as codigo', 'n.fonte']),
            'achados'  => $achados,
            'totais'   => ['todos' => (int) $total->todos, 'servico' => (int) $total->servico, 'mercadoria' => (int) $total->mercadoria, 'pendente' => (int) $total->pendente,
                'sem' => (int) $total->todos - (int) $total->servico - (int) $total->mercadoria - (int) $total->pendente],
        ]);
    }

    public function gravar(Request $request, NaturezaFiscalService $naturezas, ListaServicoNacional $lista): JsonResponse
    {
        $biz = $this->empresa($request);
        $dados = $request->validate([
            'produtos'   => ['required', 'array', 'min:1', 'max:200'],
            'produtos.*' => ['integer', 'min:1'],
            'natureza'   => ['required', 'in:mercadoria,servico'],
            // Código nacional de 6 números (o que a busca de serviço devolve); dele sai o item da LC 116.
            'servico'    => ['required_if:natureza,servico', 'nullable', 'digits:6', fn (string $c, mixed $v, \Closure $falha) => isset($lista->todos()[$v]) || $falha('Escolha um serviço da lista nacional.')],
            'fonte'      => ['nullable', 'string', 'max:255'],
        ], ['servico.required_if' => 'Escolha qual é o serviço.', 'produtos.required' => 'Marque pelo menos um produto.', 'produtos.max' => 'São no máximo 200 produtos por vez.']);

        $codigo = $dados['natureza'] === NfeNaturezaProduto::SERVICO ? substr($dados['servico'], 0, 2) . '.' . substr($dados['servico'], 2, 2) : null;
        $fonte = trim((string) ($dados['fonte'] ?? '')) ?: ($codigo === null ? self::FONTE_MERCADORIA : sprintf(self::FONTE_SERVICO, $codigo));
        try {
            DB::transaction(function () use ($dados, $naturezas, $biz, $codigo, $fonte, $request): void {
                foreach (array_unique($dados['produtos']) as $id) {
                    $naturezas->decidir($biz, (int) $id, $dados['natureza'], $codigo, $fonte, $request->user());
                }
            });
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $n = count(array_unique($dados['produtos']));

        return response()->json(['gravados' => $n, 'message' => ($n === 1 ? 'Salvo.' : "{$n} produtos salvos.") . ' Entra na próxima lista para o contador aprovar.']);
    }

    private function empresa(Request $request): int
    {
        abort_unless((bool) $request->user()?->can(NaturezaFiscalService::PERMISSAO), 403);

        return (int) $request->session()->get('business.id');
    }
}
