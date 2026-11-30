<?php

namespace Modules\NucleoPaciente\Http\Controllers;

use App\Utils\ModuleUtil;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\NucleoPaciente\Entities\Convite;
use Modules\NucleoPaciente\Support\Convites;

/**
 * Destino gera e revoga convite (ADR 0459 D2 · US-NP-004). Pacote desligado = 404; sem
 * `np.convite.criar` = 403; convite de outra empresa = 404 (escopo global). A tela é da US-NP-005.
 */
class ConviteController extends Controller
{
    public function __construct(private readonly Convites $convites)
    {
    }

    public function store(Request $request): JsonResponse
    {
        $biz = $this->portao($request);
        [$convite, $codigo] = $this->convites->gerar($biz, (int) $request->user()->id);

        return response()->json(['id' => $convite->id, 'codigo' => $codigo, 'expira_em' => $convite->expires_at->toIso8601String()], 201);
    }

    public function revogar(Request $request, int $convite): JsonResponse
    {
        $biz = $this->portao($request);
        // Filtro explícito além do HasBusinessScope: convite de outra empresa = 404.
        $c = Convite::query()->where('business_id', $biz)->findOrFail($convite);
        abort_unless($this->convites->revogar($c, (int) $request->user()->id), 409, 'Convite já usado ou revogado.');

        return response()->json(['id' => $c->id, 'revogado_em' => $c->revogado_em?->toIso8601String()]);
    }

    private function portao(Request $request): int
    {
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless(app(ModuleUtil::class)->hasThePermissionInSubscription($biz, DataController::PACOTE, 'superadmin_package'), 404);
        abort_unless($request->user()?->can(DataController::PERM_CONVITE) === true, 403, __('nucleopaciente::nucleopaciente.sem_permissao'));

        return $biz;
    }
}
