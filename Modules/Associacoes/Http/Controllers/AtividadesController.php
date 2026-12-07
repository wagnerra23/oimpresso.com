<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Atividade;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\AtividadesDaAssociacao;
use Modules\Associacoes\Services\DocumentosDaAssociacao;

/**
 * Atividades da associação (US-ASSOC-035 · canvas AssocAtividades) e o relatório anual em PDF
 * (canvas AssocRelatorioAtividades).
 *
 * Cada associação é uma empresa (ADR 0470 D0): a tela lista as atividades da empresa da sessão,
 * com o alcance D4 para a empresa legada que guarda várias fichas. Atividade ou associação fora
 * do alcance → 404 antes de validar. Gravar exige `associacoes.editar`.
 */
class AtividadesController extends Controller
{
    public function __construct(private AssociacoesAcesso $acesso, private AtividadesDaAssociacao $atividades) {}

    public function index(Request $request): Response
    {
        $ano = $this->ano($request);
        $fichas = $this->fichas($request);
        $associacao = $fichas->count() === 1 ? $fichas->first() : null;
        $biz = $this->empresa($request);

        return Inertia::render('Associacoes/Atividades', [
            'ano' => $ano,
            'anos' => $this->anos($request),
            'associacao' => $associacao === null ? null : ['id' => (int) $associacao->id, 'nome' => $associacao->nome, 'sigla' => $associacao->sigla],
            'associacoes' => $fichas->count() > 1 ? $fichas->map(fn (Associacao $f) => ['id' => (int) $f->id, 'nome' => $f->nome])->values()->all() : [],
            'pode_editar' => $this->podeEditar($request),
            'tipos' => Atividade::ROTULOS,
            'projetos' => collect($this->atividades->projetosDaEmpresa($biz))->map(fn ($t, $id) => ['id' => (int) $id, 'titulo' => $t])->values()->all(),
            // Lista e números do ano: consulta com agregação — deferida (Inertia::defer padrão).
            'painel' => Inertia::defer(fn () => $this->painel($request, $ano)),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->exigirEdicao($request);
        $associacao = $this->associacaoDoPedido($request);
        $dados = $request->validate(AtividadesDaAssociacao::regras(), AtividadesDaAssociacao::mensagens());
        $a = $this->atividades->registrar($associacao, $dados, (int) $request->user()->id);

        return $this->voltar($a, 'Atividade registrada.');
    }

    public function update(Request $request, int $atividade): RedirectResponse
    {
        $a = $this->atividade($request, $atividade);
        $this->exigirEdicao($request);
        $dados = $request->validate(AtividadesDaAssociacao::regras(), AtividadesDaAssociacao::mensagens());
        $this->atividades->atualizar($a, $this->associacaoDa($a), $dados);

        return $this->voltar($a, 'Atividade atualizada.');
    }

    /** Lista de presença assinada (PDF ou foto): vira documento `lista_presenca` da associação. */
    public function lista(Request $request, int $atividade): RedirectResponse
    {
        $a = $this->atividade($request, $atividade);
        $this->exigirEdicao($request);
        $request->validate(['arquivo' => DocumentosDaAssociacao::regras()['arquivo']], DocumentosDaAssociacao::mensagens());
        $this->atividades->anexarLista($a, $this->associacaoDa($a), $request->file('arquivo'), $request->user());

        return $this->voltar($a, 'Lista de presença anexada. Ela também fica em Documentos.');
    }

    /**
     * Presença marcada pelo celular no encontro (US-ASSOC-012): +1 ou −1 no número, sem nome.
     * Mesmo alcance e permissão de editar a atividade.
     */
    public function presenca(Request $request, int $atividade): \Illuminate\Http\JsonResponse
    {
        $a = $this->atividade($request, $atividade);
        $this->exigirEdicao($request);
        $d = $request->validate(['delta' => ['required', 'integer', 'in:1,-1']], ['delta.in' => 'Use +1 ou −1.']);

        return response()->json(['presentes' => $this->atividades->marcarPresenca($a, (int) $d['delta'])]);
    }

    /** Relatório do mês em PDF A4, montado só do que foi lançado (US-ASSOC-012 · US-ASSOC-011). */
    public function relatorioMes(Request $request): HttpResponse
    {
        $associacao = $this->associacaoDoPedido($request);
        $mes = (string) $request->query('mes', now()->format('Y-m'));
        if (! preg_match('/^(20\d{2})-(0[1-9]|1[0-2])$/', $mes, $m)) {
            abort(422, 'Mês inválido.');
        }
        $pdf = $this->atividades->relatorioMesPdf($associacao, (int) $m[1], (int) $m[2]);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="relatorio-do-mes-'.$mes.'.pdf"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Prévia do relatório do ano em PDF A4 (abre no navegador). */
    public function relatorio(Request $request): HttpResponse
    {
        $associacao = $this->associacaoDoPedido($request);
        $ano = $this->ano($request);
        $pdf = $this->atividades->relatorioPdf($associacao, $ano);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="relatorio-atividades-'.$ano.'.pdf"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Gera o relatório e guarda nos documentos da associação (tipo `relatorio_anual`). */
    public function guardarRelatorio(Request $request): RedirectResponse
    {
        $this->exigirEdicao($request);
        $associacao = $this->associacaoDoPedido($request);
        $ano = $this->ano($request);
        $this->atividades->guardarRelatorio($associacao, $ano, $request->user());

        return redirect()->to('/associacoes/atividades?ano='.$ano)->with('success', 'Relatório de atividades '.$ano.' guardado em Documentos.');
    }

    /** @return array<string, mixed> */
    private function painel(Request $request, int $ano): array
    {
        /** @var Collection<int, Atividade> $lista */
        $lista = $this->acesso->restringir(Atividade::query(), $request->user())
            ->where('business_id', $this->empresa($request))
            ->whereYear('data', $ano)
            ->with('associacao:id,nome,sigla')
            ->orderByDesc('data')->orderByDesc('id')->limit(500)->get();
        $projetos = $this->atividades->projetosDaEmpresa($this->empresa($request));

        return [
            'resumo' => AtividadesDaAssociacao::resumo($lista),
            'por_projeto' => AtividadesDaAssociacao::porProjeto($lista, $projetos),
            'atividades' => $lista->map(fn (Atividade $a) => [
                'id' => (int) $a->id,
                'data' => $a->data->toDateString(),
                'titulo' => $a->titulo,
                'tipo' => $a->tipo,
                'local' => $a->local,
                'duracao_min' => $a->duracao_min,
                'responsavel' => $a->responsavel,
                'presentes' => (int) $a->presentes,
                'associadas_presentes' => $a->associadas_presentes,
                'captacao_projeto_id' => $a->captacao_projeto_id,
                'projeto' => $a->captacao_projeto_id !== null ? ($projetos[(int) $a->captacao_projeto_id] ?? null) : null,
                'plano_item' => $a->plano_item,
                'observacao' => $a->observacao,
                'lista_url' => $a->lista_documento_id !== null ? "/associacoes/documentos/{$a->lista_documento_id}/arquivo" : null,
                'associacao' => $a->associacao?->nome,
            ])->values()->all(),
        ];
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Associacao> */
    private function fichas(Request $request): \Illuminate\Database\Eloquent\Collection
    {
        /** @var \Illuminate\Database\Eloquent\Collection<int, Associacao> $fichas */
        $fichas = $this->acesso->restringir(Associacao::query(), $request->user(), 'id')
            ->where('business_id', $this->empresa($request))->orderBy('nome')->get(['id', 'nome', 'sigla', 'business_id']);

        return $fichas;
    }

    /** A associação da empresa; com mais de uma ficha (empresa legada) exige `associacao_id`. */
    private function associacaoDoPedido(Request $request): Associacao
    {
        $fichas = $this->fichas($request);
        if ($fichas->isEmpty()) {
            throw ValidationException::withMessages(['atividade' => 'Cadastre a associação desta empresa antes de lançar atividades.']);
        }
        if ($fichas->count() === 1) {
            /** @var Associacao */
            return Associacao::query()->where('business_id', $this->empresa($request))->findOrFail((int) $fichas->first()->id);
        }
        $escolhida = $fichas->firstWhere('id', (int) $request->input('associacao_id', 0));
        if ($escolhida === null) {
            throw ValidationException::withMessages(['associacao_id' => 'Escolha a associação.']);
        }

        /** @var Associacao */
        return Associacao::query()->where('business_id', $this->empresa($request))->findOrFail((int) $escolhida->id);
    }

    private function associacaoDa(Atividade $a): Associacao
    {
        /** @var Associacao */
        return Associacao::query()->where('business_id', (int) $a->business_id)->findOrFail((int) $a->associacao_id);
    }

    /** Atividade no alcance do usuário (empresa + D4); fora → 404. */
    private function atividade(Request $request, int $id): Atividade
    {
        /** @var Atividade $a */
        $a = $this->acesso->restringir(Atividade::query(), $request->user())
            ->where('business_id', $this->empresa($request))->findOrFail($id);

        return $a;
    }

    private function ano(Request $request): int
    {
        $ano = (int) $request->query('ano', $request->input('ano', now()->year));

        return $ano >= 2000 && $ano <= 2100 ? $ano : (int) now()->year;
    }

    /** @return list<int> anos com atividade + o ano corrente */
    private function anos(Request $request): array
    {
        $anos = $this->acesso->restringir(Atividade::query(), $request->user())
            ->where('business_id', $this->empresa($request))
            ->pluck('data')->map(fn ($d) => (int) \Illuminate\Support\Carbon::parse($d)->year)
            ->push((int) now()->year)->unique()->sortDesc()->values()->all();

        return array_map('intval', $anos);
    }

    private function voltar(Atividade $a, string $msg): RedirectResponse
    {
        return redirect()->to('/associacoes/atividades?ano='.$a->data->year)->with('success', $msg);
    }

    private function empresa(Request $request): int
    {
        return (int) $request->session()->get('user.business_id');
    }

    private function podeEditar(Request $request): bool
    {
        $u = $request->user();

        return (bool) ($u?->can(AssociacoesAcesso::PERMISSAO_EDITAR) || $u?->can('superadmin'));
    }

    private function exigirEdicao(Request $request): void
    {
        abort_unless($this->podeEditar($request), 403);
    }
}
