<?php

namespace Modules\Psicologia\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Modules\Psicologia\Entities\Autorizacao;
use Modules\Psicologia\Entities\Psicologo;
use Modules\Psicologia\Http\Controllers\Concerns\CasoDoPsicologo;
use Modules\Psicologia\Services\PsicologiaAcesso;
use Modules\Psicologia\Services\RegistroDeAcesso;

/**
 * O autor libera os registros DELE deste paciente a outro psicólogo com perfil CRP na empresa,
 * e revoga quando quiser (US-PSI-001). Ninguém libera registro de outro autor.
 */
class AutorizacoesController extends Controller
{
    use CasoDoPsicologo;

    public function store(Request $request, int $id): RedirectResponse
    {
        [$psi, $plano] = $this->caso($request, $id);
        $dados = $request->validate(['psicologo_id' => ['required', 'integer']]);
        $outro = Psicologo::query()->whereKey((int) $dados['psicologo_id'])->where('ativo', true)->first();
        if ($outro === null || $outro->id === $psi->id) {
            throw ValidationException::withMessages(['psicologo_id' => 'Escolha outro psicólogo com perfil CRP nesta empresa.']);
        }
        $pacienteId = (int) $plano->paciente_id;
        $jaTem = Autorizacao::query()->vigentes()->where('autor_id', $psi->id)->where('psicologo_id', $outro->id)->where('paciente_id', $pacienteId)->exists();
        if (! $jaTem) {
            $a = Autorizacao::query()->create([
                'business_id' => $plano->business_id,
                'autor_id' => $psi->id,
                'psicologo_id' => $outro->id,
                'paciente_id' => $pacienteId,
                'concedida_em' => now(),
            ]);
            app(RegistroDeAcesso::class)->registrar($plano->business_id, $request->user(), 'autorizacao_concedida', $pacienteId, [
                'autorizacao_id' => (int) $a->id, 'psicologo_id' => (int) $outro->id,
            ]);
        }

        return back()->with('success', 'Psicólogo autorizado a ler os seus registros deste paciente.');
    }

    public function revogar(Request $request, int $id): RedirectResponse
    {
        $psi = app(PsicologiaAcesso::class)->psicologo($request->user());
        // Só o autor revoga; de outro autor ou de outra empresa, 404.
        $a = $psi === null ? null : Autorizacao::query()->vigentes()->whereKey($id)->where('autor_id', $psi->id)->first();
        abort_if($a === null, 404);
        $a->revogada_em = now();
        $a->save();
        app(RegistroDeAcesso::class)->registrar($a->business_id, $request->user(), 'autorizacao_revogada', $a->paciente_id, [
            'autorizacao_id' => (int) $a->id,
        ]);

        return back()->with('success', 'Autorização revogada.');
    }
}