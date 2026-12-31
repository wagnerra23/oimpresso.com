<?php

declare(strict_types=1);

namespace Modules\Fiscal\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\Operacoes\CatalogoDeOperacoes;
use Modules\NfeBrasil\Services\Operacoes\NotaDeOperacao;

/**
 * Nota que não é venda, na tela de NF-e: busca, prévia e emissão (UC-FNFE-120).
 * Função desligada por empresa: desligada, todas as rotas respondem 404.
 */
class OperacoesController extends Controller
{
    /** GET /fiscal/nfe/operacoes?tipo=contato|produto|nota&q= */
    public function buscar(Request $request): JsonResponse
    {
        $biz = $this->empresa();
        $q = trim((string) $request->query('q', ''));
        $como = '%' . addcslashes($q, '%_\\') . '%';
        $veCusto = app(\App\Services\Estoque\CustoSoParaQuemVe::class)->ve($biz);

        return response()->json(match ((string) $request->query('tipo')) {
            'contato' => DB::table('contacts')->where('business_id', $biz)->whereNull('deleted_at')
                ->where(fn ($w) => $w->where('name', 'like', $como)->orWhere('supplier_business_name', 'like', $como)->orWhere('tax_number', 'like', $como))
                ->orderBy('name')->limit(10)->get(['id', 'name', 'supplier_business_name', 'state'])
                ->map(fn ($c) => ['id' => (int) $c->id, 'nome' => (string) ($c->name ?: $c->supplier_business_name), 'detalhe' => (string) $c->state]),
            'produto' => DB::table('products as p')->leftJoin('variations as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->whereNull('v.deleted_at'))
                ->where('p.business_id', $biz)->where(fn ($w) => $w->where('p.name', 'like', $como)->orWhere('p.sku', 'like', $como))
                ->groupBy('p.id', 'p.name', 'p.sku')->orderBy('p.name')->limit(10)
                ->get(['p.id', 'p.name', 'p.sku', DB::raw('MIN(v.default_purchase_price) as custo')])
                ->map(fn ($p) => ['id' => (int) $p->id, 'nome' => (string) $p->name, 'detalhe' => (string) $p->sku, 'valor' => $veCusto ? round((float) $p->custo, 2) : null]),
            'nota' => NfeEmissao::where('business_id', $biz)->where('modelo', '55')->where('status', 'autorizada')
                ->where(fn ($w) => $w->where('numero', (int) $q)->orWhere('chave_44', $q))
                ->orderByDesc('id')->limit(5)->get()
                ->map(fn (NfeEmissao $n) => ['id' => (int) $n->id, 'nome' => "NF-e {$n->numero}, série {$n->serie}",
                    'detalhe' => (string) $n->emitido_em?->format('d/m/Y'), 'itens' => app(NotaDeOperacao::class)->itensDaNota($biz, (int) $n->id)]),
            default => [],
        });
    }

    /** POST /fiscal/acoes/operacoes/previa: o que a nota vai dizer, sem reservar número nem enviar. */
    public function previa(Request $request, NotaDeOperacao $notas): JsonResponse
    {
        $biz = $this->empresa();
        try {
            $d = $notas->dados($biz, $this->pedido($request));
            $notas->previa($biz, $this->pedido($request)); // o XML inteiro é montado: falta de cadastro aparece aqui
        } catch (\Throwable $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }
        $t = $d['total'];

        return response()->json([
            'natureza' => $d['nat_op'],
            'tipo'     => $d['tp_nf'] === 0 ? 'Entrada' : 'Saída',
            'para'     => $d['dest']['nome'] ?? '',
            'cfops'    => array_values(array_unique(array_column($d['dets'], 'cfop'))),
            'total'    => (float) $t['v_nf'],
            'icms'     => (float) ($t['v_icms'] ?? 0),
            'cobra'    => ($d['pag'][0]['tpag'] ?? '90') !== '90',
        ]);
    }

    /** POST /fiscal/acoes/operacoes */
    public function emitir(Request $request, NotaDeOperacao $notas): RedirectResponse
    {
        $biz = $this->empresa();
        $pedido = $this->pedido($request);
        try {
            $nota = $notas->emitir($biz, $pedido);
        } catch (\Throwable $e) {
            Log::error('Fiscal.operacoes falhou', ['business_id' => $biz, 'operacao' => $pedido['operacao'], 'error' => $e->getMessage()]);

            return back()->with('error', $e->getMessage());
        }
        Log::info('Fiscal.operacoes ok', ['business_id' => $biz, 'operacao' => $pedido['operacao'], 'nfe_id' => $nota->id, 'status' => $nota->status]);

        return back()->with(
            $nota->status === 'autorizada' ? 'success' : 'error',
            $nota->status === 'autorizada'
                ? CatalogoDeOperacoes::de($pedido['operacao'])['nome'] . ": NF-e {$nota->numero} autorizada."
                : "NF-e {$nota->numero}: {$nota->status}. {$nota->motivo}",
        );
    }

    private function empresa(): int
    {
        abort_unless(auth()->user()->can('superadmin') || auth()->user()->can('fiscal.nfe.acoes'), 403, 'Sem permissão fiscal.nfe.acoes');
        $biz = (int) session('user.business_id');
        abort_unless(FuncoesDoFiscal::ligada($biz, 'operacoes'), 404);

        return $biz;
    }

    /** @return array<string,mixed> */
    private function pedido(Request $request): array
    {
        $pedido = $request->validate([
            'operacao'           => ['required', 'string', 'in:' . implode(',', array_keys(CatalogoDeOperacoes::OPERACOES))],
            'pedido'             => ['required', 'string', 'max:60'],
            'contact_id'         => ['nullable', 'integer'],
            'local_destino'      => ['nullable', 'integer'],
            'location_id'        => ['nullable', 'integer'],
            'origem_id'          => ['nullable', 'integer'],
            'observacao'         => ['nullable', 'string', 'max:500'],
            'fabricado'          => ['nullable', 'boolean'],
            'extra'              => ['nullable', 'array', 'max:20'],
            'extra.*'            => ['nullable', 'string', 'max:60'],
            'itens'              => ['nullable', 'array', 'max:200'],
            'itens.*.n_item'     => ['nullable', 'integer', 'min:1'],
            'itens.*.product_id' => ['nullable', 'integer'],
            'itens.*.quantidade' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'itens.*.valor'      => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'itens.*.extra'      => ['nullable', 'array', 'max:20'],
            'itens.*.extra.*'    => ['nullable', 'string', 'max:60'],
        ]);
        // Quem não vê o custo não recebe o valor sugerido: sem digitar um, a nota sairia com zero (UC-EST-95).
        $semValor = collect((array) ($pedido['itens'] ?? []))->contains(fn (array $i) => ! empty($i['product_id']) && (float) ($i['quantidade'] ?? 0) > 0 && (float) ($i['valor'] ?? 0) <= 0);
        if ($semValor && ! app(\App\Services\Estoque\CustoSoParaQuemVe::class)->ve((int) session('user.business_id'))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['itens' => 'Digite o valor de cada produto da nota.']);
        }

        return $pedido;
    }
}
