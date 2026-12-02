<?php

namespace Modules\Medicina\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Medicina\Entities\Alergia;
use Modules\Medicina\Entities\Medicamento;
use Modules\Medicina\Services\MedicinaAcesso;
use Modules\Medicina\Services\RegistroDeAcessoMedico;

/**
 * Alergias e medicamentos em uso do paciente (US-MED-001). Só o médico da equipe do plano
 * escreve. Nada se apaga: a alergia fica inativa e o medicamento, suspenso. O oimpresso registra o
 * que o paciente usa — não prescreve nem calcula dose (a receita é da Memed, US-MED-002).
 */
class AlergiasMedicamentosController extends Controller
{
    public function __construct(
        private readonly MedicinaAcesso $acesso,
        private readonly RegistroDeAcessoMedico $log,
    ) {}

    public function alergia(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoParaLer($id, $user);
        $medico = $this->acesso->medicoQueEscreveOuFalha($plano, $user);
        $dados = $request->validate([
            'substancia' => ['required', 'string', 'max:120'],
            'reacao' => ['nullable', 'string', 'max:255'],
            'gravidade' => ['required', Rule::in(Alergia::GRAVIDADES)],
        ]);
        $biz = (int) $plano->business_id;
        $pac = (int) $plano->paciente_id;
        $repetida = Alergia::query()->where('business_id', $biz)->where('paciente_id', $pac)->where('situacao', 'ativa')
            ->whereRaw('LOWER(substancia) = ?', [mb_strtolower(trim($dados['substancia']))])->exists();
        if ($repetida) {
            throw ValidationException::withMessages(['substancia' => 'Esta alergia já está registrada e ativa.']);
        }
        $a = Alergia::query()->create([
            'business_id' => $biz, 'paciente_id' => $pac, 'substancia' => trim($dados['substancia']),
            'reacao' => $dados['reacao'] ?? null, 'gravidade' => $dados['gravidade'], 'situacao' => 'ativa', 'medico_id' => $medico->id,
        ]);
        $this->log->registrar($biz, $plano->id, $pac, $user, 'alergia_incluida', ['alergia_id' => $a->id]);

        return back()->with('success', 'Alergia registrada.');
    }

    public function situacaoAlergia(Request $request, int $id, int $alergia): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoParaLer($id, $user);
        $this->acesso->medicoQueEscreveOuFalha($plano, $user);
        $dados = $request->validate(['situacao' => ['required', Rule::in(Alergia::SITUACOES)]]);
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $a = Alergia::query()->where('business_id', $plano->business_id)->where('paciente_id', $plano->paciente_id)->whereKey($alergia)->firstOrFail();
        $a->update(['situacao' => $dados['situacao'], 'inativada_em' => $dados['situacao'] === 'inativa' ? now()->toDateString() : null]);
        $this->log->registrar((int) $plano->business_id, $plano->id, (int) $plano->paciente_id, $user, 'alergia_alterada', ['alergia_id' => $a->id, 'situacao' => $a->situacao]);

        return back()->with('success', 'Alergia atualizada.');
    }

    public function medicamento(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoParaLer($id, $user);
        $medico = $this->acesso->medicoQueEscreveOuFalha($plano, $user);
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:160'],
            'posologia' => ['nullable', 'string', 'max:255'],
            'inicio' => ['nullable', 'date', 'before_or_equal:today'],
        ], ['inicio.before_or_equal' => 'O início não pode ser no futuro.']);
        $biz = (int) $plano->business_id;
        $pac = (int) $plano->paciente_id;
        $m = Medicamento::query()->create([
            'business_id' => $biz, 'paciente_id' => $pac, 'nome' => trim($dados['nome']), 'posologia' => $dados['posologia'] ?? null,
            'inicio' => $dados['inicio'] ?? null, 'situacao' => 'em_uso', 'origem' => 'informado', 'medico_id' => $medico->id,
        ]);
        $this->log->registrar($biz, $plano->id, $pac, $user, 'medicamento_incluido', ['medicamento_id' => $m->id]);

        return back()->with('success', 'Medicamento em uso registrado.');
    }

    public function situacaoMedicamento(Request $request, int $id, int $medicamento): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoParaLer($id, $user);
        $this->acesso->medicoQueEscreveOuFalha($plano, $user);
        $dados = $request->validate(['situacao' => ['required', Rule::in(Medicamento::SITUACOES)]]);
        $m = Medicamento::query()->where('business_id', $plano->business_id)->where('paciente_id', $plano->paciente_id)->whereKey($medicamento)->firstOrFail();
        $m->update(['situacao' => $dados['situacao'], 'suspenso_em' => $dados['situacao'] === 'suspenso' ? now()->toDateString() : null]);
        $this->log->registrar((int) $plano->business_id, $plano->id, (int) $plano->paciente_id, $user, 'medicamento_alterado', ['medicamento_id' => $m->id, 'situacao' => $m->situacao]);

        return back()->with('success', 'Medicamento atualizado.');
    }
}
