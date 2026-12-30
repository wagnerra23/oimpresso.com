<?php

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Services\AgregadoDaPlataforma;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\PendenciasDaRede;
use Modules\Associacoes\Services\ProntidaoDaRede;

/**
 * Painel do /associacoes (ADR 0451 onda 5 · US-ASSOC-004 · PT-04), em dois alcances (ADR 0469):
 *
 *  - `index` — painel da ASSOCIAÇÃO: os números da própria empresa (as fichas que o usuário
 *    alcança pela regra D4 de {@see AssociacoesAcesso}). Não lê outra empresa.
 *  - `plataforma` — painel da PLATAFORMA, só superadmin na empresa da plataforma: números por
 *    associação (associados, planos ativos, uso dos módulos, pendências de documentação e plano
 *    associacao/premium), SEM nome de pessoa e SEM dado clínico, pelo {@see AgregadoDaPlataforma},
 *    o único leitor entre empresas. Detalhe só entrando na empresa da associação (Modo Suporte).
 *
 * Não existe mais o papel "rede" (`associacoes.rede`) nem nome com aceite `visivel_rede`.
 * Documentos e diretoria seguem na ficha (PendenciasDaRede / ProntidaoDaRede, que leem só a
 * empresa da sessão). Tudo que consulta é `Inertia::defer`.
 */
class PainelController extends Controller
{
    public function __construct(
        private readonly AssociacoesAcesso $acesso,
        private readonly PendenciasDaRede $pendencias,
        private readonly ProntidaoDaRede $prontidao,
        private readonly AgregadoDaPlataforma $agregado,
    ) {}

    public function index(Request $request): Response|RedirectResponse
    {
        // Superadmin na empresa da plataforma: o painel dele é o da plataforma.
        if ($this->acesso->vePlataforma($request->user())) {
            return redirect()->route('associacoes.plataforma');
        }

        return $this->render($request, 'associacao');
    }

    public function plataforma(Request $request): Response
    {
        abort_unless($this->acesso->vePlataforma($request->user()), 403);

        return $this->render($request, 'plataforma');
    }

    /** @param 'associacao'|'plataforma' $alcance */
    private function render(Request $request, string $alcance): Response
    {
        $user = $request->user();
        $biz = (int) $request->session()->get('user.business_id');
        $ids = $this->acesso->associacoesVisiveis($user);

        return Inertia::render('Associacoes/Painel', [
            'alcance' => $alcance,
            'prazoAtaDias' => (int) config('associacoes.prazo_ata_diretoria_dias', 30),
            'kpis' => Inertia::defer(fn () => $this->kpis($user, $biz, $ids)),
            'associadasPorAssociacao' => Inertia::defer(fn () => $this->porAssociacao($biz, $ids)),
            'pendencias' => Inertia::defer(fn () => $this->pendencias->calcular($biz, $ids)),
            // Prontidão para as oportunidades (catálogo único com a página pública /oportunidades).
            'prontidao' => Inertia::defer(fn () => $this->prontidao->calcular($biz, $ids)),
            'documentosProntidao' => ProntidaoDaRede::catalogo()['documentos'] + ['fundada_em' => 'Data de fundação na ficha'],
            // ADR 0470 (canvas AssocFicha): o Painel da associação também mostra dados, diretoria,
            // regra da mensalidade, KPIs do dinheiro, documentos e atalhos. Só no alcance da associação.
            'ficha' => $alcance === 'associacao' ? Inertia::defer(fn () => $this->fichaDoPainel($request)) : null,
            'pode_editar' => (bool) ($user?->can(AssociacoesAcesso::PERMISSAO_EDITAR) || $user?->can('superadmin')),
        ]);
    }

    /** @return array<string, mixed>|null */
    private function fichaDoPainel(Request $request): ?array
    {
        $biz = (int) $request->session()->get('user.business_id');
        /** @var Associacao|null $a */
        $a = $this->acesso->restringir(Associacao::query()->where('business_id', $biz), $request->user(), 'id')->orderBy('id')->first();
        if ($a === null) {
            return null;
        }
        $mensal = app(\Modules\Associacoes\Services\MensalidadesDaAssociada::class);
        $ativas = \Modules\Associacoes\Entities\Associada::query()->where('business_id', $biz)
            ->where('associacao_id', (int) $a->id)->where('situacao', 'ativa')->pluck('contact_id')->map('intval')->values()->all();
        $parte = \App\Services\Acesso\ContasDaPessoa::limitada($biz);
        $titulos = $parte ? collect() : $mensal->titulosDeMensalidade($biz, $ativas);
        $mes = now()->format('Y-m');
        $hoje = now()->toDateString();
        $doMes = $titulos->filter(fn ($t) => substr((string) $t->vencimento, 0, 7) === $mes);
        $vencidos = $titulos->filter(fn ($t) => in_array($t->status, ['aberto', 'parcial'], true) && (string) $t->vencimento < $hoje);
        $proxima = \Illuminate\Support\Facades\Schema::hasTable('assoc_assembleias')
            ? \Modules\Associacoes\Entities\Assembleia::query()->where('business_id', $biz)->where('associacao_id', (int) $a->id)
                ->where('situacao', 'convocada')->where('data', '>=', now()->startOfDay())->orderBy('data')->first()
            : null;
        $assembleias = \Illuminate\Support\Facades\Schema::hasTable('assoc_assembleias')
            ? \Modules\Associacoes\Entities\Assembleia::query()->where('business_id', $biz)->where('associacao_id', (int) $a->id)
                ->orderByDesc('data')->limit(3)->get()
                ->map(fn ($x) => ['nome' => ($x->tipo === 'extraordinaria' ? 'AGE' : 'AGO').' · '.$x->data->format('d/m/Y'), 'situacao' => $x->situacao === 'realizada' && $x->ata_documento_id === null ? 'sem_ata' : $x->situacao, 'href' => '/associacoes/assembleias?ver='.$x->id])->all()
            : [];
        // Dono é a Captação: lido pelo contrato do núcleo, sem tocar `captacao_projetos` (D5 · ADR 0485).
        $projetos = app(\App\Contracts\Rede\ProjetosDaCaptacao::class)->emAndamento($biz, 3)
            ->map(fn ($p) => ['nome' => (string) $p->titulo, 'situacao' => (string) $p->situacao, 'href' => '/captacao/projetos/'.$p->id])->all();

        return [
            'id' => (int) $a->id,
            'nome' => $a->nome,
            'sigla' => $a->sigla,
            'cnpj' => $a->cnpj,
            'cidade' => $a->cidade,
            'uf' => $a->getAttribute('uf'),
            'fundada_em' => $a->fundada_em?->toDateString(),
            'situacao' => $a->situacao,
            'diretoria' => is_array($a->diretoria) ? $a->diretoria : [],
            'regra' => [
                'valor' => $a->mensalidade_valor !== null ? (float) $a->mensalidade_valor : null,
                'dia' => $a->mensalidade_dia !== null ? (int) $a->mensalidade_dia : null,
                // US-ASSOC-032: conta do Financeiro que recebe e "Gerar para novas associadas".
                'conta_id' => $a->mensalidade_conta_id !== null ? (int) $a->mensalidade_conta_id : null,
                'auto' => (bool) $a->mensalidade_auto,
            ],
            'contas' => $mensal->contasDoFinanceiro($biz),
            'kpis' => [
                'ativas' => count($ativas),
                'recebido_mes' => $parte ? null : round((float) $doMes->where('status', 'quitado')->sum('valor_total'), 2),
                'previsto_mes' => $parte ? null : round((float) $doMes->sum('valor_total'), 2),
                'em_aberto' => $parte ? null : round((float) $vencidos->sum('valor_aberto'), 2),
                'inadimplentes' => $parte ? null : $vencidos->pluck('cliente_id')->unique()->count(),
                'proxima_assembleia' => $proxima === null ? null : ['data' => $proxima->data->format('Y-m-d\TH:i'), 'tipo' => $proxima->tipo],
            ],
            'documentos' => app(\Modules\Associacoes\Services\DocumentosDaAssociacao::class)->daFicha($a),
            'atalhos' => ['assembleias' => $assembleias, 'projetos' => $projetos],
        ];
    }

    /**
     * @param  list<int>|null  $ids
     * @return array<string, mixed>
     */
    private function kpis($user, int $biz, ?array $ids): array
    {
        $porSituacao = $this->acesso->restringir(Associacao::query()->where('business_id', $biz), $user, 'id')
            ->select('situacao', DB::raw('COUNT(*) as total'))
            ->groupBy('situacao')
            ->pluck('total', 'situacao');

        $cidades = $this->acesso->restringir(Associacao::query()->where('business_id', $biz), $user, 'id')
            ->where('situacao', '!=', 'desligada')
            ->distinct()
            ->count('cidade');

        $agregado = collect($this->agregado->porAssociacao($biz, $ids));
        $pendencias = collect($this->pendencias->calcular($biz, $ids));

        return [
            'associacoes' => (int) $porSituacao->sum(),
            'porSituacao' => collect(Associacao::SITUACOES)
                ->mapWithKeys(fn ($s) => [$s => (int) ($porSituacao[$s] ?? 0)])
                ->all(),
            'cidades' => (int) $cidades,
            'associadasAtivas' => (int) $agregado->sum('ativas'),
            'planosAtivos' => (int) $agregado->sum('planosAtivos'),
            'vinculadas' => $agregado->where('vinculada', true)->count(),
            'premium' => $agregado->where('plano', 'premium')->count(),
            'pendencias' => $pendencias->count(),
            'atrasadas' => $pendencias->where('situacao', 'atrasada')->count(),
        ];
    }

    /**
     * Linha por associação: só números, plano e módulos ligados. Nenhum nome de pessoa.
     *
     * @param  list<int>|null  $ids
     * @return list<array<string, mixed>>
     */
    private function porAssociacao(int $biz, ?array $ids): array
    {
        $pendencias = collect($this->pendencias->calcular($biz, $ids))->countBy('associacao_id');

        return array_map(
            fn (array $l) => $l + ['pendencias' => (int) ($pendencias[$l['id']] ?? 0)],
            $this->agregado->porAssociacao($biz, $ids),
        );
    }
}
