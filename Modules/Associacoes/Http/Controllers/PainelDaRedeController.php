<?php

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Services\AgregadoDaRede;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\PendenciasDaRede;
use Modules\Associacoes\Services\ProntidaoDaRede;

/**
 * Painel da rede — tela inicial do /associacoes (ADR 0451, onda 5 · US-ASSOC-004 · PT-04).
 *
 * Só números e nomes de associação, mais os nomes de quem ACEITOU aparecer para a rede (D5).
 * Alcance pela regra D4 ({@see AssociacoesAcesso}): a diretoria (`associacoes.rede`) vê a rede;
 * o representante vê só as associações dele.
 *
 * ADR 0464: cada associação é uma empresa. Associadas e planos de cuidado das associações que
 * aderiram moram nas empresas delas; o número chega pelo {@see AgregadoDaRede}, o único leitor
 * entre empresas (só contagem, e nome só com `visivel_rede`). Documentos e diretoria seguem na
 * ficha da federação (PendenciasDaRede / ProntidaoDaRede). O pacote + `associacoes.access` já foram exigidos
 * pelo middleware AssociacoesLiberado. Escopo de empresa: global scope dos Models + `business_id`
 * explícito no Service de pendências (defesa dupla, ADR 0093). Tudo que consulta é `Inertia::defer`.
 */
class PainelDaRedeController extends Controller
{
    public function __construct(
        private readonly AssociacoesAcesso $acesso,
        private readonly PendenciasDaRede $pendencias,
        private readonly ProntidaoDaRede $prontidao,
        private readonly AgregadoDaRede $agregado,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $biz = (int) $request->session()->get('user.business_id');

        return Inertia::render('Associacoes/Painel', [
            'alcance' => $this->acesso->veARede($user) ? 'rede' : 'associacao',
            'prazoAtaDias' => (int) config('associacoes.prazo_ata_diretoria_dias', 30),
            'kpis' => Inertia::defer(fn () => $this->kpis($user, $biz)),
            'associadasPorAssociacao' => Inertia::defer(fn () => $this->associadasPorAssociacao($user, $biz)),
            'pendencias' => Inertia::defer(fn () => $this->pendencias->calcular($biz, $this->acesso->associacoesVisiveis($user))),
            // Prontidão para as oportunidades (catálogo único com a página pública /oportunidades).
            'prontidao' => Inertia::defer(fn () => $this->prontidao->calcular($biz, $this->acesso->associacoesVisiveis($user))),
            // Nomes só de quem aceitou `visivel_rede` (ADR 0464 D4); só para a diretoria da rede.
            'associadasVisiveis' => Inertia::defer(fn () => $this->acesso->veARede($user)
                ? $this->agregado->nomesComAceite($biz, $this->acesso->associacoesVisiveis($user))
                : []),
            'documentosProntidao' => ProntidaoDaRede::catalogo()['documentos'] + ['fundada_em' => 'Data de fundação na ficha'],
        ]);
    }

    /** @return array<string, mixed> */
    private function kpis($user, int $biz): array
    {
        $porSituacao = $this->acesso->restringir(Associacao::query()->where('business_id', $biz), $user, 'id')
            ->select('situacao', DB::raw('COUNT(*) as total'))
            ->groupBy('situacao')
            ->pluck('total', 'situacao');

        $cidades = $this->acesso->restringir(Associacao::query()->where('business_id', $biz), $user, 'id')
            ->where('situacao', '!=', 'desligada')
            ->distinct()
            ->count('cidade');

        $agregado = collect($this->agregado->porAssociacao($biz, $this->acesso->associacoesVisiveis($user)));
        $ativas = $agregado->sum('ativas');

        $pendencias = collect($this->pendencias->calcular($biz, $this->acesso->associacoesVisiveis($user)));

        return [
            'associacoes' => (int) $porSituacao->sum(),
            'porSituacao' => collect(Associacao::SITUACOES)
                ->mapWithKeys(fn ($s) => [$s => (int) ($porSituacao[$s] ?? 0)])
                ->all(),
            'cidades' => (int) $cidades,
            'associadasAtivas' => (int) $ativas,
            'planosAtivos' => (int) $agregado->sum('planosAtivos'),
            'vinculadas' => $agregado->where('vinculada', true)->count(),
            'pendencias' => $pendencias->count(),
            'atrasadas' => $pendencias->where('situacao', 'atrasada')->count(),
        ];
    }

    /** @return list<array{id:int, nome:string, cidade:string, vinculada:bool, ativas:int, planosAtivos:int|null}> */
    private function associadasPorAssociacao($user, int $biz): array
    {
        return $this->agregado->porAssociacao($biz, $this->acesso->associacoesVisiveis($user));
    }
}
