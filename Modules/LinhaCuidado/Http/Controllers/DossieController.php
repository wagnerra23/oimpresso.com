<?php

namespace Modules\LinhaCuidado\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\LinhaCuidado\Services\DossieDoPaciente;
use Modules\LinhaCuidado\Services\PacientesDaLinha;
use Modules\LinhaCuidado\Services\RegistroDeAcesso;

/**
 * Dossiê do paciente (lote N3 · ADR 0466 D5 · ADR 0467 D1): tudo o que a equipe sabe do paciente
 * num lugar só, com a origem de cada dado.
 *
 * Mora no LinhaCuidado, o núcleo da linha de cuidado (ADR 0461), e lê o paciente só pela porta
 * {@see PacientesDaLinha}. Acesso: a mesma regra do plano (LinhaCuidadoLiberado na rota; com a
 * carteira vê qualquer paciente da empresa, sem ela só os pacientes de planos em que está na
 * equipe). Outra empresa ou fora do alcance → 404. Abrir fica no log do plano, quando há plano.
 */
class DossieController extends Controller
{
    public function __construct(
        private readonly DossieDoPaciente $dossie,
        private readonly PacientesDaLinha $pacientes,
        private readonly RegistroDeAcesso $log,
    ) {}

    public function show(Request $request, int $id): Response
    {
        $user = $request->user();
        $ficha = $this->pacientes->ficha($id);
        abort_if($ficha === null || ! $this->dossie->podeVer($id, $user), 404);

        $plano = $this->dossie->planoDoPaciente($id, $user);
        if ($plano !== null) {
            $this->log->registrar($plano, $user, 'dossie_visto');
        }

        return Inertia::render('LinhaCuidado/Dossie', $this->dossie->montar($ficha, $plano, $user, (int) $request->session()->get('user.business_id')));
    }
}
