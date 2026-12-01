<?php

namespace Modules\Psicologia\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Psicologia\Entities\Evolucao;
use Modules\Psicologia\Http\Controllers\Concerns\CasoDoPsicologo;
use Modules\Psicologia\Services\RegistroDeAcesso;

/**
 * Publica a evolução para a equipe (US-PSI-002). O texto vem SÓ do que o psicólogo digitou e
 * confirmou publicar: o servidor não lê o registro privado aqui, não resume, não copia. Sem a
 * confirmação explícita nada sai.
 */
class EvolucoesController extends Controller
{
    use CasoDoPsicologo;

    public function store(Request $request, int $id): RedirectResponse
    {
        [$psi, $plano] = $this->caso($request, $id);
        $this->exigirEquipe($request, $plano);
        $max = (int) config('psicologia.evolucao_max', 600);
        $dados = $request->validate([
            'texto' => ['required', 'string', 'min:10', "max:{$max}"],
            'publicar' => ['accepted'],
        ], [
            'publicar.accepted' => 'Confirme que este texto pode ser lido pela equipe do plano.',
            'texto.max' => "A evolução para a equipe é curta: até {$max} caracteres.",
        ]);

        DB::transaction(function () use ($request, $psi, $plano, $dados) {
            $e = Evolucao::query()->create([
                'business_id' => $plano->business_id,
                'plano_id' => $plano->id,
                'paciente_id' => $plano->paciente_id,
                'autor_id' => $psi->id,
                'texto' => trim($dados['texto']),
                'publicada_em' => now(),
            ]);
            app(RegistroDeAcesso::class)->registrar($plano->business_id, $request->user(), 'evolucao_publicada', (int) $plano->paciente_id, [
                'evolucao_id' => (int) $e->id,
            ]);
        });

        return back()->with('success', 'Evolução publicada para a equipe do plano.');
    }
}