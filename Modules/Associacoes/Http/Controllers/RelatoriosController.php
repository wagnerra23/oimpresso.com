<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use App\Contracts\Rede\ProjetosDaCaptacao;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Associacoes\Entities\Assembleia;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\Atividade;
use Modules\Associacoes\Entities\DocumentoAssociacao;
use Modules\Associacoes\Entities\Pesquisa;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\AtividadesDaAssociacao;
use Modules\Associacoes\Services\PesquisasDaAssociacao;
use Modules\Associacoes\Services\MensalidadesDaAssociada;

/**
 * Relatórios da associação (US-ASSOC-036 · canvas AssocRelatorios).
 *
 * Só AGREGA o que já existe — contagens de associadas, assembleias, atividades e documentos — e
 * aponta para o relatório que cada tela dona já gera (CSV da inadimplência, PDF das atividades,
 * atas, prestação de contas da Captação). Nenhum valor novo é calculado aqui: nada de soma de
 * mensalidade nem de aporte, nenhum nome de associada e nenhum dado de saúde.
 *
 * Empresa da sessão (ADR 0093) e alcance D4 (AssociacoesAcesso::restringir) em toda consulta.
 */
class RelatoriosController extends Controller
{
    public function __construct(private AssociacoesAcesso $acesso) {}

    public function index(Request $request): Response
    {
        $ano = (int) now()->year;

        return Inertia::render('Associacoes/Relatorios', [
            'ano' => $ano,
            // Contagens de 4 tabelas + situação da mensalidade: deferido (Inertia::defer padrão).
            'painel' => Inertia::defer(fn () => $this->painel($request, $ano)),
            'pode_editar' => $this->podeEditar($request),
            // US-ASSOC-045: pesquisas com totais só a partir de 5 respostas. US-ASSOC-011: parcerias, só números.
            'pesquisas' => Inertia::defer(fn () => $this->pesquisas($request)),
            'parcerias' => Inertia::defer(fn () => $this->parcerias($request)),
        ]);
    }

    /** Pesquisa nova da associação (US-ASSOC-045). */
    public function criarPesquisa(Request $request): RedirectResponse
    {
        abort_unless($this->podeEditar($request), 403);
        $associacao = $this->associacaoDoPedido($request);
        $dados = $request->validate(PesquisasDaAssociacao::regras(), PesquisasDaAssociacao::mensagens());
        app(PesquisasDaAssociacao::class)->criar($associacao, $dados, (int) $request->user()->id);

        return back()->with('success', 'Pesquisa aberta. Os associados respondem pelo app, se quiserem.');
    }

    public function encerrarPesquisa(Request $request, int $pesquisa): RedirectResponse
    {
        $p = $this->acesso->restringir(Pesquisa::query(), $request->user())->where('business_id', $this->empresa($request))->findOrFail($pesquisa);
        abort_unless($this->podeEditar($request), 403);
        app(PesquisasDaAssociacao::class)->encerrar($p);

        return back()->with('success', 'Pesquisa encerrada.');
    }

    /**
     * Link assinado do painel da parceria para o gabinete (US-ASSOC-011), válido por 90 dias.
     * Só projeto da Captação desta empresa (lido pelo contrato, ADR 0485 D5).
     */
    public function linkDaParceria(Request $request, int $projeto): JsonResponse
    {
        abort_unless($this->podeEditar($request), 403);
        $biz = $this->empresa($request);
        abort_unless(array_key_exists($projeto, app(ProjetosDaCaptacao::class)->titulos($biz)), 404);

        return response()->json(['url' => URL::temporarySignedRoute('associacoes.parceria.painel', now()->addDays(90), ['empresa' => $biz, 'projeto' => $projeto])]);
    }

    /** @return list<array<string, mixed>> */
    private function pesquisas(Request $request): array
    {
        if (! Schema::hasTable('assoc_pesquisas')) {
            return [];
        }
        $servico = app(PesquisasDaAssociacao::class);

        return $this->acesso->restringir(Pesquisa::query(), $request->user())
            ->where('business_id', $this->empresa($request))->orderByDesc('id')->limit(30)->get()
            ->map(fn (Pesquisa $p) => $servico->resultado($p))->values()->all();
    }

    /** @return list<array<string, mixed>> projetos da Captação com atividade ligada, só em número */
    private function parcerias(Request $request): array
    {
        $biz = $this->empresa($request);
        $servico = app(AtividadesDaAssociacao::class);
        $out = [];
        foreach (array_keys(app(ProjetosDaCaptacao::class)->titulos($biz)) as $id) {
            $n = $servico->numerosDaParceria($biz, (int) $id);
            if ($n !== null && $n['atividades'] > 0) {
                $out[] = ['id' => (int) $id] + $n;
            }
        }

        return $out;
    }

    private function associacaoDoPedido(Request $request): \Modules\Associacoes\Entities\Associacao
    {
        $fichas = $this->acesso->restringir(\Modules\Associacoes\Entities\Associacao::query(), $request->user(), 'id')
            ->where('business_id', $this->empresa($request))->orderBy('nome')->get();
        if ($fichas->isEmpty()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['pergunta' => 'Cadastre a associação desta empresa antes.']);
        }
        $escolhida = $fichas->count() === 1 ? $fichas->first() : $fichas->firstWhere('id', (int) $request->input('associacao_id', 0));
        if ($escolhida === null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['associacao_id' => 'Escolha a associação.']);
        }

        return $escolhida;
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

    /** @return array<string, mixed> */
    private function painel(Request $request, int $ano): array
    {
        $u = $request->user();
        $biz = (int) $request->session()->get('user.business_id');

        $ativas = $this->acesso->restringir(Associada::query(), $u)
            ->where('assoc_associadas.business_id', $biz)->where('situacao', 'ativa')
            ->pluck('contact_id')->map(fn ($v) => (int) $v)->values()->all();
        $parte = \App\Services\Acesso\ContasDaPessoa::limitada($biz);
        $situacoes = $ativas === [] || $parte ? [] : app(MensalidadesDaAssociada::class)->situacoes($biz, $ativas);
        $emDia = count(array_filter($situacoes, static fn (array $s) => $s['situacao'] === 'em_dia'));
        $atrasadas = count(array_filter($situacoes, static fn (array $s) => $s['situacao'] === 'atrasada'));

        $assembleias = $this->acesso->restringir(Assembleia::query(), $u)->where('business_id', $biz)
            ->whereYear('data', $ano)->get(['id', 'situacao', 'ata_documento_id']);
        $semAta = $assembleias->where('situacao', 'realizada')->whereNull('ata_documento_id')->count();

        $atividades = Schema::hasTable('assoc_atividades')
            ? $this->acesso->restringir(Atividade::query(), $u)->where('business_id', $biz)->whereYear('data', $ano)->get(['id', 'lista_documento_id'])
            : collect();
        $semLista = $atividades->whereNull('lista_documento_id')->count();

        $docs = $this->acesso->restringir(DocumentoAssociacao::query(), $u)->where('business_id', $biz)
            ->whereNull('removido_em')->pluck('tipo')->all();
        $docsBase = ['estatuto', 'ata_diretoria'];
        $faltamDocs = array_values(array_diff($docsBase, $docs));

        // Dono é a Captação: contado pelo contrato do núcleo (`null` sem ela), D5 · ADR 0485.
        $projetos = app(\App\Contracts\Rede\ProjetosDaCaptacao::class)->contar($biz);
        $temCaptacao = Route::has('captacao.prestacao') && $projetos !== null;

        $relatorios = [
            [
                'chave' => 'associadas', 'titulo' => 'Associadas por situação', 'descricao' => 'Ativas, em dia, inadimplentes e sem mensalidade',
                'periodo' => 'Posição de hoje', 'formato' => 'Tela', 'href' => '/associacoes/associadas', 'acao' => 'Abrir',
                'pronto' => count($ativas) > 0, 'situacao' => count($ativas) > 0 ? 'Pronto' : 'Sem associados',
            ],
            [
                'chave' => 'inadimplencia', 'titulo' => 'Inadimplência mensal', 'descricao' => 'Quem deve e quantos meses, do Financeiro da associação',
                'periodo' => 'Mês atual', 'formato' => 'Planilha', 'href' => '/associacoes/mensalidades/exportar', 'acao' => 'Baixar planilha',
                'pronto' => true, 'situacao' => 'Pronto',
            ],
            [
                'chave' => 'atividades', 'titulo' => 'Relatório de atividades', 'descricao' => 'Eventos realizados, presentes e projeto ligado',
                'periodo' => "Jan a dez/{$ano}", 'formato' => 'PDF', 'href' => "/associacoes/atividades/relatorio?ano={$ano}", 'acao' => 'Baixar PDF',
                'pronto' => $atividades->isNotEmpty() && $semLista === 0,
                'situacao' => $atividades->isEmpty() ? 'Sem atividades' : ($semLista > 0 ? ($semLista === 1 ? '1 sem lista' : "{$semLista} sem lista") : 'Pronto'),
            ],
            [
                'chave' => 'assembleias', 'titulo' => 'Assembleias e atas', 'descricao' => 'Datas, quórum, pautas e atas em PDF',
                'periodo' => $ano.' · '.$assembleias->count().' '.($assembleias->count() === 1 ? 'assembleia' : 'assembleias'), 'formato' => 'PDF', 'href' => '/associacoes/assembleias', 'acao' => 'Abrir',
                'pronto' => $semAta === 0, 'situacao' => $semAta === 0 ? 'Pronto' : ($semAta === 1 ? '1 sem ata' : "{$semAta} sem ata"),
            ],
        ];
        $relatorios = $parte ? array_values(array_filter($relatorios, fn ($x) => $x['chave'] !== 'inadimplencia')) : $relatorios;
        if ($temCaptacao) {
            $relatorios[] = [
                'chave' => 'prestacao', 'titulo' => 'Prestação de contas dos projetos', 'descricao' => 'Relatórios do objeto e financeiro, por projeto, na Captação',
                'periodo' => $ano.' · '.$projetos.' '.($projetos === 1 ? 'projeto' : 'projetos'), 'formato' => 'PDF', 'href' => '/captacao/prestacao', 'acao' => 'Abrir',
                'pronto' => $projetos > 0, 'situacao' => $projetos > 0 ? 'Na Captação' : 'Sem projetos',
            ];
        }

        return [
            'stats' => [
                'associadas' => count($ativas),
                'em_dia' => $parte ? null : $emDia,
                'atrasadas' => $parte ? null : $atrasadas,
                'assembleias' => $assembleias->count(),
                'atividades' => $atividades->count(),
            ],
            'relatorios' => $relatorios,
            // US-ASSOC-014: onde os pedidos travaram, por órgão e etapa. Só números, sem nome.
            'negativas' => app(\Modules\Associacoes\Services\NegativasDosPedidos::class)->agrupadas($biz, $this->acesso->associacoesVisiveis($u)),
            // "Antes de gerar o relatório do ano": o que falta, cada item com a tela que resolve.
            'checklist' => [
                ['titulo' => 'Associados e mensalidades', 'detalhe' => count($ativas).' ativos'.($parte ? '' : ' · '.$emDia.' em dia'), 'ok' => count($ativas) > 0, 'href' => '/associacoes/mensalidades'],
                ['titulo' => 'Documentos da associação', 'detalhe' => $faltamDocs === [] ? 'Estatuto e ata da diretoria' : 'Falta: '.implode(' e ', array_map(static fn ($t) => $t === 'estatuto' ? 'estatuto' : 'ata da diretoria', $faltamDocs)), 'ok' => $faltamDocs === [], 'href' => '/associacoes/documentos'],
                ['titulo' => 'Atas das assembleias', 'detalhe' => $semAta === 0 ? 'Todas as realizadas têm ata' : ($semAta === 1 ? '1 realizada sem ata' : "{$semAta} realizadas sem ata"), 'ok' => $semAta === 0, 'href' => '/associacoes/assembleias'],
                ['titulo' => 'Listas de presença das atividades', 'detalhe' => $atividades->isEmpty() ? 'Nenhuma atividade lançada' : ($semLista === 0 ? 'Todas com lista' : ($semLista === 1 ? '1 sem lista' : "{$semLista} sem lista")), 'ok' => $atividades->isNotEmpty() && $semLista === 0, 'href' => '/associacoes/atividades'],
            ],
        ];
    }
}
