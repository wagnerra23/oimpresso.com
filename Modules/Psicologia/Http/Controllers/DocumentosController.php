<?php

namespace Modules\Psicologia\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Psicologia\Entities\Documento;
use Modules\Psicologia\Http\Controllers\Concerns\CasoDoPsicologo;
use Modules\Psicologia\Services\RegistroDeAcesso;

/**
 * Emite documento da Res. CFP 06/2019 (US-PSI-005). Só o psicólogo da equipe com o CRP conferido.
 * A finalidade é obrigatória em todos; a declaração recusa sintoma, diagnóstico e CID. A
 * assinatura ICP-Brasil é depois, pela rota única `/assinaturas/psicologia-documento/{id}`.
 */
class DocumentosController extends Controller
{
    use CasoDoPsicologo;

    public function store(Request $request, int $id): RedirectResponse
    {
        [$psi, $plano] = $this->caso($request, $id);
        $this->exigirEquipe($request, $plano);
        $dados = $request->validate([
            'tipo' => ['required', Rule::in(array_keys((array) config('psicologia.tipos_documento')))],
            'emitido_em' => ['required', 'date', 'before_or_equal:today'],
            'finalidade' => ['required', 'string', 'min:3', 'max:300'],
            'texto' => ['required', 'string', 'min:3', 'max:20000'],
        ]);
        if ($dados['tipo'] === 'declaracao' && ($termo = Documento::citaClinica($dados['finalidade'].' '.$dados['texto'])) !== null) {
            throw ValidationException::withMessages(['texto' => "A declaração não cita sintoma, diagnóstico nem CID (encontrado: \"{$termo}\"). Para isso emita atestado ou relatório."]);
        }

        DB::transaction(function () use ($request, $psi, $plano, $dados) {
            $d = Documento::query()->create([
                'business_id' => $plano->business_id,
                'plano_id' => $plano->id,
                'paciente_id' => $plano->paciente_id,
                'autor_id' => $psi->id,
                'tipo' => $dados['tipo'],
                'crp' => $psi->crp,
                'uf' => $psi->uf,
                'emitido_em' => $dados['emitido_em'],
                'conteudo' => json_encode(['finalidade' => trim($dados['finalidade']), 'texto' => trim($dados['texto'])], JSON_UNESCAPED_UNICODE),
            ]);
            app(RegistroDeAcesso::class)->registrar($plano->business_id, $request->user(), 'documento_emitido', (int) $plano->paciente_id, ['documento_id' => (int) $d->id]);
        });

        return back()->with('success', 'Documento emitido. Assine com ICP-Brasil antes de entregar.');
    }
}
