<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Http\Controllers;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\OficinaAuto\Services\AprovacoesDaOficina;

/** Aba Aprovações da oficina (US-OFICINA-041). Contrato em Pages/OficinaAuto/Aprovacoes.charter.md. */
class AprovacoesController extends Controller
{
    public function index(AprovacoesDaOficina $aprovacoes): Response
    {
        $usuario = auth()->user();
        abort_unless($usuario->can('superadmin') || $usuario->can('oficinaauto.service_order.view'), 403);

        $businessId = (int) (session('user.business_id') ?? session('business.id') ?? 0);

        return Inertia::render('OficinaAuto/Aprovacoes', [
            // Quem só consulta vê a lista sem os botões; as rotas de escrita conferem de novo.
            'pode_agir'  => $usuario->can('superadmin') || $usuario->can('oficinaauto.service_order.update'),
            'aprovacoes' => Inertia::defer(fn () => $aprovacoes->listar($businessId)),
        ]);
    }
}
