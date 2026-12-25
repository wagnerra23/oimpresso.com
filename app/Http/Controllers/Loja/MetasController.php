<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\LojaDoUsuario;
use App\Services\Loja\MetasDaLoja;
use App\Utils\ModuleUtil;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Metas do mês (`/loja/metas`, chave `metas_da_loja`). Ver App\Services\Loja\MetasDaLoja.
 *
 * Quem administra (`essentials.access_sales_target` ou administradora) vê todas, das lojas dela, e grava a meta da loja. A
 * vendedora (`sell.create`) vê só a própria linha: nem a das colegas, nem o total da loja.
 */
class MetasController extends Controller
{
    public function __construct(private readonly MetasDaLoja $metas, private readonly LojaDoUsuario $lojas) {}

    public function index(Request $request): Response
    {
        $biz = $this->exigir($request);
        $mes = (string) ($request->validate(['mes' => ['nullable', 'date_format:Y-m']])['mes'] ?? Carbon::today()->format('Y-m'));
        $gere = $this->gere($request);
        $config = json_decode((string) $request->session()->get('business.essentials_settings'), true) ?: [];

        return Inertia::render('Loja/Metas/Index', [
            'painel' => $this->metas->doMes($biz, $mes, $this->lojas->lojas($biz), $gere ? null : (int) $request->user()?->id,
                ! empty($config['calculate_sales_target_commission_without_tax'])),
            'gere' => $gere,
            // UC-VLOJ-754: a tela das faixas também exige o módulo no plano; sem ele o botão levava a um 403.
            'faixasUrl' => $gere && $request->user()?->can('essentials.access_sales_target') && $this->temFaixas($biz) ? '/hrm/sales-target' : null,
            'semFaixas' => $gere && ! $this->temFaixas($biz) ? ['usuariosUrl' => $request->user()?->can('user.update') && $request->user()->can('user.view') ? '/users' : null] : null,
        ]);
    }

    /** As faixas por meta são do módulo de pessoal (Essentials): o plano da empresa tem? */
    private function temFaixas(int $biz): bool
    {
        return (bool) app(ModuleUtil::class)->hasThePermissionInSubscription($biz, 'essentials_module');
    }

    /** Meta de uma loja no mês. Zero apaga. */
    public function salvar(Request $request): JsonResponse
    {
        $biz = $this->exigir($request);
        abort_unless($this->gere($request), 403);
        $d = $request->validate(['location_id' => ['required', Rule::in(array_keys($this->lojas->lojas($biz)))], 'mes' => ['required', 'date_format:Y-m'],
            'valor' => ['required', 'numeric', 'min:0', 'max:999999999']]);
        $this->metas->salvarMeta($biz, (int) $d['location_id'], $d['mes'], (float) $d['valor'], (int) $request->user()?->id);

        return response()->json(['ok' => true]);
    }

    private function gere(Request $request): bool
    {
        $user = $request->user();

        return $user !== null && ($user->can('essentials.access_sales_target') || $user->hasRole('Admin#'.$user->business_id));
    }

    private function exigir(Request $request): int
    {
        abort_unless($this->gere($request) || (bool) $request->user()?->can('sell.create'), 403);
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless($this->metas->ligada($biz), 404);

        return $biz;
    }
}
