<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gestao;

use App\Services\Gestao\Equipe;
use App\Services\Gestao\Metas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Metas do mês. Quem define: `essentials.access_sales_target`, ou o responsável do setor para a equipe dele. */
class MetasController extends GestaoController
{
    public function __construct(private readonly Metas $metas)
    {
    }

    public function index(Request $request, Equipe $equipe): Response
    {
        $u = $request->user();
        $mes = $this->mes($request->query('mes'));
        $tudo = $u->can('essentials.access_sales_target');
        $setores = $tudo ? null : $equipe->setoresDe($this->biz(), (int) $u->id);

        return Inertia::render('Gestao/Metas/Index', [
            'mes' => $mes->format('Y-m'),
            'metas' => $this->metas->doMes($u, $mes),
            'historico' => $this->metas->historico($u),
            'indicadores' => Metas::INDICADORES,
            'pode' => ['definir' => $tudo || $setores !== [], 'tudo' => $tudo, 'eu' => (int) $u->id],
            'opcoes' => $tudo || $setores !== [] ? [
                'pessoas' => $this->pessoas($tudo ? null : $equipe->visiveis($u)),
                'setores' => $this->categorias('hrm_department')->when($setores !== null, fn ($c) => $c->whereIn('id', $setores))->values(),
                'lojas' => $tudo ? DB::table('business_locations')->where('business_id', $this->biz())->whereNull('deleted_at')->orderBy('name')->get(['id', 'name as nome']) : [],
            ] : null,
        ]);
    }

    public function salvar(Request $request, ?int $id = null): RedirectResponse
    {
        $d = $request->validate([
            'titulo' => ['required', 'string', 'max:150'], 'indicador' => ['required', 'in:' . implode(',', array_keys(Metas::INDICADORES))],
            'escopo' => ['required', 'in:' . implode(',', array_keys(Metas::ESCOPOS))], 'escopo_id' => ['nullable', 'required_unless:escopo,empresa', 'integer'],
            'mes' => ['required', 'date_format:Y-m'], 'alvo' => ['required', 'numeric', 'gt:0', 'max:9999999999'], 'prazo' => ['nullable', 'date'],
            'responsavel_id' => ['nullable', 'integer'], 'pai_id' => ['nullable', 'integer'],
        ]);
        $d['mes'] .= '-01';

        return $this->tentar(function () use ($request, $d, $id) {
            $this->metas->salvar($request->user(), $d, $id);

            return 'Meta salva.';
        });
    }

    public function andar(Request $request, int $id): RedirectResponse
    {
        $d = $request->validate(['valor' => ['required', 'numeric', 'min:0'], 'nota' => ['nullable', 'string', 'max:500']]);

        return $this->tentar(function () use ($request, $d, $id) {
            $this->metas->andar($request->user(), $id, (float) $d['valor'], $d['nota'] ?? null);

            return 'Andamento registrado.';
        });
    }

    public function apagar(Request $request, int $id): RedirectResponse
    {
        return $this->tentar(function () use ($request, $id) {
            $this->metas->apagar($request->user(), $id);

            return 'Meta apagada.';
        });
    }
}
