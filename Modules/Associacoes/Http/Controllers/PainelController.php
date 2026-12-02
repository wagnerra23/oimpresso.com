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
        ]);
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
