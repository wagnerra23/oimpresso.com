<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gestao;

use App\Services\Gestao\ComissaoDoMes;
use App\Services\Gestao\Planilha;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Comissão do mês. Quem vê a de todos: `sales_representative.view`. Quem vende vê só a própria.
 * Fechar, ajustar e mexer nas regras: `commission_agent.manage`.
 */
class ComissaoController extends GestaoController
{
    public function __construct(private readonly ComissaoDoMes $comissao)
    {
    }

    public function index(Request $request): Response
    {
        $biz = $this->biz();
        $todos = $request->user()->can('sales_representative.view');
        $mes = $this->mes($request->query('mes'));
        $gerencia = $request->user()->can('commission_agent.manage');
        $so = $todos ? null : (int) $request->user()->id;

        return Inertia::render('Gestao/Comissao', [
            'comissao' => $this->comissao->doMes($biz, $mes, $so),
            'mes' => $mes->format('Y-m'),
            'pode' => ['ver_todos' => $todos, 'gerenciar' => $gerencia, 'fechar' => $gerencia && $mes->endOfMonth()->isPast()],
            'contestacoes' => DB::table('gestao_comissao_ajustes as a')->join('users as u', 'u.id', '=', 'a.user_id')
                ->where('a.business_id', $biz)->whereColumn('a.criado_por', 'a.user_id')
                ->when($so !== null, fn ($q) => $q->where('a.user_id', $so))
                ->orderByRaw("a.situacao = 'pedido' DESC")->orderByDesc('a.id')->limit(50)
                ->get(['a.id', 'a.user_id', 'u.first_name as nome', 'a.mes', 'a.motivo', 'a.situacao', 'a.valor', 'a.resposta']),
            'regras' => $gerencia ? $this->regras($biz) : null,
        ]);
    }

    /** As linhas do mês em planilha: uma por venda e pessoa, com o total que a tela mostra. */
    public function planilha(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $so = $request->user()->can('sales_representative.view') ? null : (int) $request->user()->id;
        $mes = $this->mes($request->query('mes'));
        $dados = $this->comissao->doMes($this->biz(), $mes, $so);
        $csv = Planilha::csv(
            ['Pessoa', 'Tipo', 'Venda', 'Data', 'Base', '%', 'Comissão', 'Observação'],
            collect($dados['pessoas'])->flatMap(fn ($p) => collect($p['linhas'])->map(fn ($l) => [
                $p['nome'], $l['tipo'], $l['numero'], $l['data'], $l['base'], $l['percentual'], $l['comissao'], $l['descricao'],
            ])->push([$p['nome'], 'total', null, null, $p['base'], null, $p['total'], null]))->all()
        );

        return $this->csv($csv, "comissao-{$mes->format('Y-m')}.csv");
    }

    public function fechar(Request $request): RedirectResponse
    {
        $this->exigirGerencia($request);
        $dados = $request->validate(['mes' => ['required', 'date_format:Y-m']]);

        return $this->tentar(function () use ($dados, $request) {
            $n = $this->comissao->fechar($this->biz(), $this->mes($dados['mes']), (int) $request->user()->id);

            return $n ? 'Mês fechado para ' . ($n === 1 ? '1 pessoa' : "{$n} pessoas") . '. As contas a pagar foram geradas.' : 'Nada a fechar neste mês.';
        });
    }

    public function ajustar(Request $request): RedirectResponse
    {
        $this->exigirGerencia($request);
        $d = $request->validate([
            'mes' => ['required', 'date_format:Y-m'], 'user_id' => ['required', 'integer'],
            'valor' => ['required', 'numeric', 'not_in:0', 'between:-9999999,9999999'], 'motivo' => ['required', 'string', 'max:500'],
        ]);

        return $this->tentar(function () use ($d, $request) {
            $this->comissao->ajustar($this->biz(), (int) $d['user_id'], $this->mes($d['mes']), (float) $d['valor'], $d['motivo'], (int) $request->user()->id);

            return 'Ajuste registrado.';
        });
    }

    public function contestar(Request $request): RedirectResponse
    {
        $d = $request->validate(['mes' => ['required', 'date_format:Y-m'], 'motivo' => ['required', 'string', 'max:500']]);

        return $this->tentar(function () use ($d, $request) {
            $this->comissao->contestar($this->biz(), (int) $request->user()->id, $this->mes($d['mes']), $d['motivo']);

            return 'Contestação enviada. A resposta aparece aqui.';
        });
    }

    public function responder(Request $request, int $id): RedirectResponse
    {
        $this->exigirGerencia($request);
        $d = $request->validate(['aceita' => ['required', 'boolean'], 'valor' => ['nullable', 'numeric', 'between:-9999999,9999999'], 'resposta' => ['required', 'string', 'max:500']]);

        return $this->tentar(function () use ($d, $id, $request) {
            $this->comissao->responder($this->biz(), $id, (bool) $d['aceita'], isset($d['valor']) ? (float) $d['valor'] : null, $d['resposta'], (int) $request->user()->id);

            return 'Resposta registrada.';
        });
    }

    public function salvarRegra(Request $request): RedirectResponse
    {
        $this->exigirGerencia($request);
        $biz = $this->biz();
        $daEmpresa = fn (string $t) => Rule::exists($t, 'id')->where('business_id', $biz);
        $d = $request->validate([
            'papel' => ['required', 'in:vendedor,gerente,parceiro,faixa'],
            'escopo' => ['required_if:papel,vendedor', 'nullable', 'in:vendedor,categoria,produto'],
            'user_id' => ['nullable', 'required_if:papel,gerente,parceiro', 'integer', $daEmpresa('users')],
            'product_id' => ['nullable', 'required_if:escopo,produto', 'integer', $daEmpresa('products')],
            'category_id' => ['nullable', 'required_if:escopo,categoria', 'integer', $daEmpresa('categories')],
            'contact_id' => ['nullable', 'required_if:papel,parceiro', 'integer', $daEmpresa('contacts')],
            'tipo' => ['nullable', 'in:percentual,valor'],
            'valor' => ['required', 'numeric', 'min:0', Rule::when($request->input('tipo') !== 'valor', ['max:100'])],
            'a_partir_de' => ['nullable', 'required_if:papel,faixa', 'numeric', 'min:0'],
        ]);
        if ($d['papel'] === 'faixa') {
            DB::table('gestao_comissao_faixas')->insert(['business_id' => $biz, 'user_id' => $d['user_id'] ?? null, 'a_partir_de' => $d['a_partir_de'], 'percentual' => $d['valor'], 'created_at' => now(), 'updated_at' => now()]);
        } else {
            $escopo = $d['papel'] === 'vendedor' ? $d['escopo'] : 'vendedor';
            DB::table('commission_rules')->insert([
                'business_id' => $biz, 'papel' => $d['papel'], 'escopo' => $escopo, 'user_id' => $d['user_id'] ?? null,
                'product_id' => $escopo === 'produto' ? $d['product_id'] : null, 'category_id' => $escopo === 'categoria' ? $d['category_id'] : null,
                'contact_id' => $d['papel'] === 'parceiro' ? $d['contact_id'] : null,
                'tipo' => $d['papel'] === 'vendedor' ? ($d['tipo'] ?? 'percentual') : 'percentual', 'valor' => $d['valor'],
                'ativo' => 1, 'created_by' => (int) $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return back()->with('success', 'Regra salva. Vale para os meses ainda abertos.');
    }

    public function apagarRegra(Request $request, string $tipo, int $id): RedirectResponse
    {
        $this->exigirGerencia($request);
        DB::table($tipo === 'faixa' ? 'gestao_comissao_faixas' : 'commission_rules')->where('business_id', $this->biz())->where('id', $id)->delete();

        return back()->with('success', 'Regra apagada.');
    }

    private function regras(int $biz): array
    {
        return [
            'regras' => DB::table('commission_rules as r')
                ->leftJoin('users as u', fn ($j) => $j->on('u.id', '=', 'r.user_id')->where('u.business_id', $biz))
                ->leftJoin('products as p', fn ($j) => $j->on('p.id', '=', 'r.product_id')->where('p.business_id', $biz))
                ->leftJoin('categories as c', fn ($j) => $j->on('c.id', '=', 'r.category_id')->where('c.business_id', $biz))
                ->leftJoin('contacts as k', fn ($j) => $j->on('k.id', '=', 'r.contact_id')->where('k.business_id', $biz))
                ->where('r.business_id', $biz)->where('r.ativo', 1)->orderBy('r.papel')->orderBy('r.id')
                ->get(['r.id', 'r.papel', 'r.escopo', 'r.tipo', 'r.valor', 'u.first_name as pessoa', 'p.name as produto', 'c.name as categoria', 'k.name as cliente']),
            'faixas' => DB::table('gestao_comissao_faixas as f')->leftJoin('users as u', fn ($j) => $j->on('u.id', '=', 'f.user_id')->where('u.business_id', $biz))
                ->where('f.business_id', $biz)->orderBy('f.a_partir_de')->get(['f.id', 'f.a_partir_de', 'f.percentual', 'u.first_name as pessoa']),
            'pessoas' => $this->pessoas(),
            'categorias' => $this->categorias('product'),
        ];
    }

    private function exigirGerencia(Request $request): void
    {
        abort_unless($request->user()->can('commission_agent.manage'), 403);
    }
}
