<?php

declare(strict_types=1);

namespace Modules\Clinica\Http\Controllers;

use App\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Clinica\Services\PacientesDaClinica;

/**
 * Pacientes da clínica (PR U2 · U2-01/U2-02): a lista com busca por nome, CPF ou telefone. Quem vê
 * dado clínico abre a ficha; a Recepção vê o mesmo nome e vai direto marcar a consulta (nunca a
 * ficha — o servidor devolve 403 por URL, C4-09).
 */
class PacientesController extends Controller
{
    public function index(Request $request, PacientesDaClinica $pacientes): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('clinica.pacientes.ver'), 403);
        $biz = (int) $request->session()->get('user.business_id');
        $busca = mb_substr(trim((string) $request->query('busca', '')), 0, 60);

        return Inertia::render('Clinica/Pacientes', [
            'busca' => $busca,
            'pacientes' => $pacientes->listar($biz, $busca),
            'pode' => ['clinico' => $user->can('clinica.clinico.ver'), 'agenda' => $user->can('clinica.agenda')],
        ]);
    }
}
