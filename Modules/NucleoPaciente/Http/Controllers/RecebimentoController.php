<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Http\Controllers;

use App\Utils\ModuleUtil;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\NucleoPaciente\Entities\Recebimento;
use Modules\NucleoPaciente\Support\CaixaEntrada;

/**
 * Caixa de entrada do destino (ADR 0459 D2 · US-NP-008). Pacote desligado = 404; sem
 * `np.recebimento.decidir` = 403; recebimento de outra empresa ou paciente local de outra empresa = 404.
 */
class RecebimentoController extends Controller
{
    public function __construct(private readonly CaixaEntrada $caixa)
    {
    }

    public function index(Request $request): Response
    {
        $biz = $this->portao($request);

        return Inertia::render('NucleoPaciente/Recebimentos/Index', [
            'recebimentos' => Inertia::defer(fn () => $this->caixa->pendentes($biz)),
        ]);
    }

    public function pacientes(Request $request): JsonResponse
    {
        $biz = $this->portao($request);

        return response()->json(['pacientes' => $this->caixa->buscarPacientes($biz, (string) $request->query('q', ''))]);
    }

    public function aceitar(Request $request, int $recebimento): RedirectResponse
    {
        $biz = $this->portao($request);
        $dados = $request->validate(['paciente_id' => ['required', 'integer', 'min:1']]);
        // Filtro explícito além do HasBusinessScope: recebimento de outra empresa = 404.
        $r = Recebimento::query()->where('business_id', $biz)->findOrFail($recebimento);
        abort_unless($this->caixa->pacienteLocal($biz, (int) $dados['paciente_id']), 404);

        $resultado = $this->caixa->aceitar($biz, (int) $r->id, (int) $dados['paciente_id'], (int) $request->user()->id);
        abort_if($resultado === CaixaEntrada::JA_DECIDIDO, 409, 'Este pacote já foi decidido ou cancelado.');
        if ($resultado === CaixaEntrada::ADULTERADO) {
            return back()->withErrors(['pacote' => 'O pacote não confere com o que foi enviado e foi recusado. Peça um novo envio ao paciente.']);
        }

        return back()->with('success', 'Pacote aceito e incluído no registro do paciente.');
    }

    public function recusar(Request $request, int $recebimento): RedirectResponse
    {
        $biz = $this->portao($request);
        $r = Recebimento::query()->where('business_id', $biz)->findOrFail($recebimento);
        abort_unless($this->caixa->recusar($biz, (int) $r->id, (int) $request->user()->id), 409, 'Este pacote já foi decidido ou cancelado.');

        return back()->with('success', 'Pacote recusado. Nada foi incluído no registro.');
    }

    private function portao(Request $request): int
    {
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless(app(ModuleUtil::class)->hasThePermissionInSubscription($biz, DataController::PACOTE, 'superadmin_package'), 404);
        abort_unless($request->user()?->can(DataController::PERM_RECEBIMENTO) === true, 403, __('nucleopaciente::nucleopaciente.sem_permissao'));

        return $biz;
    }
}
