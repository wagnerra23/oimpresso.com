<?php

declare(strict_types=1);

namespace Modules\Producao\Http\Controllers;

use App\BusinessLocation;
use App\Contact;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Producao\Services\LucroPorOs;

/**
 * Relatório Lucro por OS do grupo Gráfica (US-REL-003 · SDD-relatorios-grafica-v1.0).
 *
 * Só leitura. É relatório de custo do começo ao fim, então exige o que o previsto × realizado exige
 * (D6 do SDD, [W] 2026-12-03): módulo no pacote e `producao.desempenho.ver`. A empresa vem da sessão;
 * os locais seguem os permitidos ao usuário, como os demais relatórios.
 */
class RelatorioLucroPorOsController extends Controller
{
    private const FILTROS = ['location_id', 'contact_id', 'stage_id', 'start_date', 'end_date'];

    public function __construct(private readonly LucroPorOs $relatorio, private readonly ModuleUtil $moduleUtil) {}

    public function index(Request $request): Response
    {
        $biz = (int) $request->session()->get('user.business_id');
        $user = $request->user();
        $pode = $user?->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($biz, 'producao_module');
        abort_unless($biz > 0 && $pode && $user->can('producao.desempenho.ver'), 403);

        $filtros = [];
        foreach (self::FILTROS as $campo) {
            $valor = (string) $request->query($campo, '');
            $filtros[$campo] = in_array($campo, ['start_date', 'end_date'], true)
                ? (preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) ? $valor : '')
                : (ctype_digit($valor) ? $valor : '');
        }

        $locais = $user->permitted_locations();
        $pagina = $this->relatorio->pagina($biz, $filtros, $locais, max(1, (int) $request->query('page', 1)));
        $linhas = collect($pagina->items())->values();

        return Inertia::render('Producao/LucroPorOs/Index', [
            'linhas' => $linhas,
            'total_pagina' => $this->totais($linhas->all()),
            // Soma todas as OS do filtro (cada uma pelas mesmas contas da linha): é a parte cara, chega depois.
            'total_periodo' => Inertia::defer(fn () => $this->relatorio->totalDoPeriodo($biz, $filtros, $locais)),
            'paginacao' => ['atual' => $pagina->currentPage(), 'ultima' => $pagina->lastPage(), 'total' => $pagina->total()],
            'filtros' => $filtros,
            'clientes' => collect(Contact::customersDropdown($biz, false))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'locais' => collect(BusinessLocation::forDropdown($biz))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'etapas' => DB::table('pcp_ordens as o')->join('sale_process_stages as s', 's.id', '=', 'o.current_stage_id')
                ->where('o.business_id', $biz)->where('s.key', '!=', 'cancelada')
                ->select('s.id', 's.name')->distinct()->orderBy('s.name')->get()
                ->map(fn ($e) => ['id' => (int) $e->id, 'nome' => (string) $e->name])->values(),
            'moeda' => [
                'simbolo' => (string) $request->session()->get('business.currency_symbol', 'R$'),
                'casas' => (int) $request->session()->get('business.currency_precision', 2),
            ],
        ]);
    }

    /**
     * Total das colunas de valor desta página, como o tfoot dos outros relatórios. Soma em décimos de
     * milésimo inteiros, sem float.
     *
     * @param  list<array<string, mixed>>  $linhas
     * @return array<string, string>
     */
    private function totais(array $linhas): array
    {
        $out = [];
        foreach (['receita', 'material', 'maquina', 'pessoa', 'instalacao', 'custo', 'garantia', 'abatido', 'lucro'] as $k) {
            $out[$k] = LucroPorOs::texto(array_sum(array_map(fn (array $l) => LucroPorOs::dm((string) $l[$k]), $linhas)));
        }

        return $out;
    }
}
