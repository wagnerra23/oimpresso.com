<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gestao;

use App\Services\Gestao\PainelDoDono;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Painel do dono e do gestor. Cada cartão confere a própria permissão no serviço. */
class PainelController extends GestaoController
{
    public function index(Request $request, PainelDoDono $painel): Response
    {
        $u = $request->user();
        $loja = $request->integer('loja') ?: null;
        $dela = $u->permitted_locations($this->biz());
        $this->semListas($request, 'de', 'ate');
        $d = $request->validate(['de' => ['nullable', 'required_with:ate', 'date'], 'ate' => ['nullable', 'required_with:de', 'date', 'after_or_equal:de']]);
        $periodo = isset($d['de'], $d['ate']) ? [CarbonImmutable::parse($d['de']), CarbonImmutable::parse($d['ate'])] : null;

        return Inertia::render('Gestao/PainelDoDono', [
            'cartoes' => (object) $painel->montar($u, $loja, null, $periodo), 'periodo' => $periodo ? ['de' => $periodo[0]->toDateString(), 'ate' => $periodo[1]->toDateString()] : null, 'ordem' => $painel->escolhidos($u),
            'disponiveis' => array_map(fn ($c) => ['chave' => $c, 'nome' => PainelDoDono::CARTOES[$c][0], 'area' => PainelDoDono::CARTOES[$c][1]], $painel->permitidos($u)),
            'loja' => $loja,
            'lojas' => DB::table('business_locations')->where('business_id', $this->biz())->whereNull('deleted_at')->when($dela !== 'all', fn ($q) => $q->whereIn('id', (array) $dela))->orderBy('name')->get(['id', 'name as nome']),
            'resumos' => $u->can('profit_loss_report.view') && ! app(\App\Contracts\Financeiro\TitulosDaPessoa::class)->limitada($this->biz(), $u) ? $painel->resumos($this->biz()) : [],
        ]);
    }

    public function escolher(Request $request, PainelDoDono $painel): RedirectResponse
    {
        $d = $request->validate(['cartoes' => ['present', 'array'], 'cartoes.*' => ['in:' . implode(',', array_keys(PainelDoDono::CARTOES))]]);
        $painel->escolher($request->user(), $d['cartoes']);

        return back()->with('success', 'Painel atualizado.');
    }
}
