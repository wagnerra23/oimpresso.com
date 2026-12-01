<?php

namespace Modules\Psicologia\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Psicologia\Entities\Registro;
use Modules\Psicologia\Http\Controllers\Concerns\CasoDoPsicologo;
use Modules\Psicologia\Services\RegistroDeAcesso;

/**
 * Grava o registro privado (US-PSI-001/003 · Res. CFP 001/2009). Só o psicólogo da equipe do
 * plano escreve, e o registro é dele: o autor é sempre quem grava. Corrigir é gravar outro
 * registro com `retifica_id` apontando para um registro DELE do mesmo paciente.
 */
class RegistrosController extends Controller
{
    use CasoDoPsicologo;

    public function store(Request $request, int $id): RedirectResponse
    {
        [$psi, $plano] = $this->caso($request, $id);
        $this->exigirEquipe($request, $plano);
        $dados = $request->validate([
            'tipo' => ['required', Rule::in(array_keys((array) config('psicologia.tipos_registro')))],
            'atendido_em' => ['required', 'date', 'before_or_equal:today'],
            'conteudo' => ['required', 'string', 'min:3', 'max:20000'],
            'retifica_id' => ['nullable', 'integer'],
        ], [
            'atendido_em.before_or_equal' => 'A data do atendimento não pode ser no futuro.',
        ]);

        if (! empty($dados['retifica_id'])) {
            $original = Registro::query()->whereKey((int) $dados['retifica_id'])
                ->where('autor_id', $psi->id)->where('paciente_id', $plano->paciente_id)->exists();
            if (! $original) {
                throw ValidationException::withMessages(['retifica_id' => 'Só se retifica um registro seu deste paciente.']);
            }
        }

        DB::transaction(function () use ($request, $psi, $plano, $dados) {
            $r = Registro::query()->create([
                'business_id' => $plano->business_id,
                'plano_id' => $plano->id,
                'paciente_id' => $plano->paciente_id,
                'autor_id' => $psi->id,
                'tipo' => $dados['tipo'],
                'atendido_em' => $dados['atendido_em'],
                'conteudo' => $dados['conteudo'],
                'retifica_id' => $dados['retifica_id'] ?? null,
            ]);
            app(RegistroDeAcesso::class)->registrar($plano->business_id, $request->user(), 'registro_criado', (int) $plano->paciente_id, [
                'registro_id' => (int) $r->id,
                'retifica_id' => $r->retifica_id,
            ]);
        });

        return back()->with('success', 'Registro gravado. Ele é só seu: a equipe não vê.');
    }
}