<?php

namespace Modules\Medicina\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Medicina\Entities\Escore;
use Modules\Medicina\Services\MedicinaAcesso;
use Modules\Medicina\Services\Questionarios;
use Modules\Medicina\Services\RegistroDeAcessoMedico;

/**
 * Aplicar PHQ-9, GAD-7 ou ISI e guardar o escore calculado (US-MED-003). Só o médico da equipe
 * do plano. O servidor recalcula a soma (o front só mostra a prévia); a tela diz "escore
 * calculado", nunca diagnóstico (RDC 657/2022 · ADR 0461 D8).
 */
class EscoresController extends Controller
{
    public function __construct(
        private readonly MedicinaAcesso $acesso,
        private readonly Questionarios $questionarios,
        private readonly RegistroDeAcessoMedico $log,
    ) {}

    public function store(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoParaLer($id, $user);
        $medico = $this->acesso->medicoQueEscreveOuFalha($plano, $user);
        $dados = $request->validate([
            'instrumento' => ['required', Rule::in($this->questionarios->codigos())],
            'respostas' => ['required', 'array'],
            'aplicado_em' => ['nullable', 'date', 'before_or_equal:today'],
        ], ['aplicado_em.before_or_equal' => 'A data de aplicação não pode ser no futuro.']);

        try {
            $calc = $this->questionarios->calcular($dados['instrumento'], $dados['respostas']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['respostas' => $e->getMessage()]);
        }

        $e = Escore::query()->create([
            'business_id' => (int) $plano->business_id,
            'plano_id' => $plano->id,
            'paciente_id' => (int) $plano->paciente_id,
            'instrumento' => $dados['instrumento'],
            'respostas' => $calc['respostas'],
            'escore' => $calc['escore'],
            'maximo' => $calc['maximo'],
            'atencao' => $calc['atencao'],
            'aplicado_em' => $dados['aplicado_em'] ?? now()->toDateString(),
            'medico_id' => $medico->id,
            'user_id' => (int) $user->getAuthIdentifier(),
        ]);
        $this->log->registrar((int) $plano->business_id, $plano->id, (int) $plano->paciente_id, $user, 'escore_aplicado', ['escore_id' => $e->id, 'instrumento' => $e->instrumento]);

        return back()->with('success', "Escore calculado: {$calc['escore']} de {$calc['maximo']}.");
    }
}
