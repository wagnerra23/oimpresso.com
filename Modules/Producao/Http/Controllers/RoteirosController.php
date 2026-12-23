<?php

namespace Modules\Producao\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Producao\Http\Controllers\Concerns\ExigePacoteProducao;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Producao\Entities\Posto;
use Modules\Producao\Entities\Roteiro;
use Modules\Producao\Entities\RoteiroEtapa;
use Modules\Producao\Http\Requests\SalvarRoteiroRequest;

/**
 * Roteiros por família de produto — thread 03 do playbook de Produção (ADR 0431).
 * Forma: vista `pcv-roteiros` do protótipo · contrato: UC-PCV-13. Tudo pelo escopo da empresa.
 */
class RoteirosController extends Controller
{
    use ExigePacoteProducao;

    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('producao.access'), 403);
        $biz = $this->empresaComPacote($request);

        return Inertia::render('Producao/Roteiros/Index', [
            'roteiros' => Inertia::defer(fn () => Roteiro::query()->where('business_id', $biz)->with('etapas')->orderBy('familia')->orderBy('nome')
                ->get()->map(fn (Roteiro $r) => $this->formato($r))->values()),
            'postos' => Inertia::defer(fn () => Posto::query()->where('business_id', $biz)->where('ativo', true)->orderBy('nome')
                ->get(['id', 'nome', 'setor'])),
        ]);
    }

    public function store(SalvarRoteiroRequest $request): RedirectResponse
    {
        $biz = $this->empresaComPacote($request);
        DB::transaction(function () use ($request, $biz) {
            $roteiro = Roteiro::create(['business_id' => $biz, 'familia' => $request->input('familia'), 'nome' => $request->input('nome')]);
            $this->gravarEtapas($roteiro, $biz, $request->input('etapas'));
        });

        return back()->with('status', ['success' => 1, 'msg' => 'Roteiro salvo.']);
    }

    public function update(SalvarRoteiroRequest $request, int $id): RedirectResponse
    {
        $biz = $this->empresaComPacote($request);
        $roteiro = Roteiro::query()->where('business_id', $biz)->findOrFail($id);
        DB::transaction(function () use ($request, $biz, $roteiro) {
            $roteiro->update(['familia' => $request->input('familia'), 'nome' => $request->input('nome')]);
            $roteiro->etapas()->delete();
            $this->gravarEtapas($roteiro, $biz, $request->input('etapas'));
        });

        return back()->with('status', ['success' => 1, 'msg' => 'Roteiro salvo.']);
    }

    /**
     * Liga produtos ao roteiro (UC-FLX-07 · US-PCP-026): ao aprovar a venda, a OS de cada um desses
     * produtos nasce com as etapas deste roteiro. Substitui a lista do roteiro; um produto que já
     * estava em outro roteiro da empresa passa para este (o vínculo é único por produto).
     */
    public function produtos(Request $request, int $id): RedirectResponse
    {
        abort_unless($request->user()->can('producao.access'), 403);
        $biz = $this->empresaComPacote($request);
        $roteiro = Roteiro::query()->where('business_id', $biz)->findOrFail($id);
        $ids = $request->validate([
            'product_ids' => ['present', 'array'],
            'product_ids.*' => ['integer', 'distinct', Rule::exists('products', 'id')->where('business_id', $biz)],
        ])['product_ids'];

        DB::transaction(function () use ($biz, $roteiro, $ids) {
            DB::table('pcp_produto_roteiro')->where('business_id', $biz)->where('roteiro_id', $roteiro->id)
                ->whereNotIn('product_id', $ids)->delete();
            $linhas = array_map(fn ($p) => ['business_id' => $biz, 'product_id' => (int) $p, 'roteiro_id' => $roteiro->id,
                'created_at' => now(), 'updated_at' => now()], $ids);
            if ($linhas !== []) {
                // Único por empresa + produto: o produto que estava em outro roteiro passa para este.
                DB::table('pcp_produto_roteiro')->upsert($linhas, ['business_id', 'product_id'], ['roteiro_id', 'updated_at']);
            }
        });

        return back()->with('status', ['success' => 1, 'msg' => 'Produtos do roteiro salvos.']);
    }

    /**
     * Roteiro padrão da empresa (US-SELL-082 · UC-PCROT-07): a OS de item cujo produto não tem
     * roteiro ligado usa este. Um por empresa: marcar um desmarca os outros, na mesma transação.
     * Desmarcar deixa a empresa sem padrão (item sem roteiro volta a não gerar OS, UC-PCROT-02).
     */
    public function padrao(Request $request, int $id): RedirectResponse
    {
        abort_unless($request->user()->can('producao.access'), 403);
        $biz = $this->empresaComPacote($request);
        $roteiro = Roteiro::query()->where('business_id', $biz)->findOrFail($id);
        $marcar = $request->validate(['padrao' => ['required', 'boolean']])['padrao'];

        DB::transaction(function () use ($biz, $roteiro, $marcar) {
            if ($marcar) {
                Roteiro::query()->where('business_id', $biz)->where('id', '!=', $roteiro->id)->where('padrao', true)->update(['padrao' => false]);
            }
            $roteiro->update(['padrao' => (bool) $marcar]);
        });

        return back()->with('status', ['success' => 1, 'msg' => $marcar ? 'Roteiro padrão da empresa marcado.' : 'A empresa ficou sem roteiro padrão.']);
    }

    /**
     * Desativa ou reativa o roteiro (UC-PCROT-17). Não há como apagar: as OS guardam o roteiro que seguiram.
     * Inativo não gera OS, nem como roteiro do produto nem como padrão, e não entra no prazo pela fila; o
     * produto ligado a ele conta como produto sem roteiro. O vínculo dos produtos fica, para reativar sem
     * religar. Desativar o padrão tira a marca de padrão, para a empresa não ficar com um padrão que não vale.
     */
    public function ativo(Request $request, int $id): RedirectResponse
    {
        abort_unless($request->user()->can('producao.access'), 403);
        $biz = $this->empresaComPacote($request);
        $roteiro = Roteiro::query()->where('business_id', $biz)->findOrFail($id);
        $ativo = (bool) $request->validate(['ativo' => ['required', 'boolean']])['ativo'];

        $roteiro->update($ativo ? ['ativo' => true] : ['ativo' => false, 'padrao' => false]);

        return back()->with('status', ['success' => 1, 'msg' => $ativo ? 'Roteiro reativado.' : 'Roteiro desativado: não gera mais OS.']);
    }

    /**
     * Busca de produto para o seletor "Produtos que usam este roteiro" (UC-FLX-07). Só da empresa da
     * sessão e só os ativos; responde o roteiro em que o produto já está, porque ligar aqui o tira de lá.
     */
    public function buscarProdutos(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('producao.access'), 403);
        $biz = $this->empresaComPacote($request);
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $like = '%'.addcslashes($q, '%_').'%';

        $lista = DB::table('products as p')
            ->leftJoin('pcp_produto_roteiro as pr', fn ($j) => $j->on('pr.product_id', '=', 'p.id')->on('pr.business_id', '=', 'p.business_id'))
            ->leftJoin('pcp_roteiros as r', fn ($j) => $j->on('r.id', '=', 'pr.roteiro_id')->on('r.business_id', '=', 'p.business_id'))
            ->where('p.business_id', $biz)->where('p.is_inactive', 0)
            ->where(fn ($w) => $w->where('p.name', 'like', $like)->orWhere('p.sku', 'like', $like))
            ->orderBy('p.name')->limit(20)
            ->get(['p.id', 'p.name', 'p.sku', 'r.id as roteiro_id', 'r.nome as roteiro_nome']);

        return response()->json($lista->map(fn ($p) => ['id' => (int) $p->id, 'nome' => $p->name, 'sku' => $p->sku,
            'roteiro_id' => $p->roteiro_id ? (int) $p->roteiro_id : null, 'roteiro_nome' => $p->roteiro_nome])->values());
    }

    /** @param  array<int, array<string, mixed>>  $etapas */
    private function gravarEtapas(Roteiro $roteiro, int $biz, array $etapas): void
    {
        $linha = fn (array $p, int $bloco, int $trilha, int $ordem, ?string $junta) => [
            'business_id' => $biz, 'bloco' => $bloco, 'trilha' => $trilha, 'ordem' => $ordem, 'nome' => trim((string) $p['nome']),
            'posto_id' => $p['posto_id'] ?? null, 'horas' => $p['horas'] ?? null,
            'opcional_por' => filled($p['opcional_por'] ?? null) ? trim((string) $p['opcional_por']) : null, 'junta' => $junta,
        ];
        foreach (array_values($etapas) as $bloco => $item) {
            if (! array_key_exists('paralelo', $item)) {
                $roteiro->etapas()->create($linha($item, $bloco, 0, 0, null));

                continue;
            }
            foreach (array_values($item['paralelo']) as $t => $trilha) {
                foreach (array_values($trilha) as $ordem => $passo) {
                    $roteiro->etapas()->create($linha($passo, $bloco, $t + 1, $ordem, trim((string) $item['junta'])));
                }
            }
        }
    }

    /** Devolve o roteiro no mesmo formato que o formulário envia. */
    private function formato(Roteiro $r): array
    {
        // Linhas já vêm ordenadas por bloco, trilha e ordem (Roteiro::etapas).
        $blocos = [];
        foreach ($r->etapas as $e) {
            /** @var RoteiroEtapa $e */
            $passo = ['nome' => $e->nome, 'posto_id' => $e->posto_id, 'horas' => $e->horas, 'opcional_por' => $e->opcional_por];
            if ((int) $e->trilha === 0) {
                $blocos[$e->bloco] = $passo;

                continue;
            }
            $blocos[$e->bloco] ??= ['junta' => $e->junta, 'paralelo' => []];
            $blocos[$e->bloco]['paralelo'][$e->trilha][] = $passo;
        }
        $etapas = array_map(function (array $b) {
            if (isset($b['paralelo'])) {
                $b['paralelo'] = array_values($b['paralelo']);
            }

            return $b;
        }, array_values($blocos));

        // Nome junto do id: a tela mostra o produto ligado sem uma 2ª busca. O join repete a empresa
        // dos dois lados — vínculo apontando produto de outra empresa não aparece.
        $produtos = DB::table('pcp_produto_roteiro as pr')
            ->join('products as p', fn ($j) => $j->on('p.id', '=', 'pr.product_id')->on('p.business_id', '=', 'pr.business_id'))
            ->where('pr.business_id', $r->business_id)->where('pr.roteiro_id', $r->id)
            ->orderBy('p.name')->get(['p.id', 'p.name', 'p.sku'])
            ->map(fn ($p) => ['id' => (int) $p->id, 'nome' => $p->name, 'sku' => $p->sku])->values()->all();

        return ['id' => $r->id, 'familia' => $r->familia, 'nome' => $r->nome, 'padrao' => (bool) $r->padrao, 'ativo' => (bool) $r->ativo, 'etapas' => $etapas,
            'produto_ids' => array_column($produtos, 'id'), 'produtos' => $produtos];
    }
}
