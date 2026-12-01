<?php

namespace Modules\Psicologia\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Psicologia\Entities\Registro;
use Modules\Psicologia\Http\Controllers\Concerns\CasoDoPsicologo;
use Modules\Psicologia\Services\PacientesDoPsicologo;
use Modules\Psicologia\Services\RegistroDeAcesso;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exporta o prontuário para entregar ao paciente (US-PSI-003 · Res. CFP 001/2009 art. 1º §2º).
 * Sai só o que o próprio psicólogo escreveu: registro de outro autor, mesmo liberado para leitura,
 * é entregue por quem o escreveu. Texto puro UTF-8, na ordem dos atendimentos, retificações
 * ao lado do original. Toda exportação fica no log.
 */
class ExportacaoController extends Controller
{
    use CasoDoPsicologo;

    public function exportar(Request $request, int $id): Response
    {
        [$psi, $plano] = $this->caso($request, $id);
        $pacienteId = (int) $plano->paciente_id;
        $registros = Registro::query()->where('autor_id', $psi->id)->where('paciente_id', $pacienteId)
            ->orderBy('atendido_em')->orderBy('id')->get();
        $tipos = (array) config('psicologia.tipos_registro');

        $linhas = [
            'PRONTUÁRIO PSICOLÓGICO — cópia para o paciente',
            'Paciente: '.app(PacientesDoPsicologo::class)->nome($pacienteId),
            'Psicólogo(a): '.$psi->nome().' — '.$psi->inscricao(),
            'Emitido em: '.now()->format('d/m/Y H:i'),
            'Registro documental conforme a Resolução CFP 001/2009. Guarda mínima de 5 anos.',
            str_repeat('=', 60),
        ];
        foreach ($registros as $r) {
            $linhas[] = '';
            $linhas[] = $r->atendido_em->format('d/m/Y').' · '.($tipos[$r->tipo] ?? $r->tipo).' · registro nº '.$r->id
                .($r->retifica_id ? ' (retifica o nº '.$r->retifica_id.')' : '');
            $linhas[] = $r->conteudo;
        }
        if ($registros->isEmpty()) {
            $linhas[] = '';
            $linhas[] = 'Nenhum registro deste psicólogo para este paciente.';
        }

        app(RegistroDeAcesso::class)->registrar($plano->business_id, $request->user(), 'prontuario_exportado', $pacienteId, [
            'registros' => $registros->pluck('id')->map(static fn ($v) => (int) $v)->all(),
        ]);

        return response(implode("\n", $linhas)."\n", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="prontuario-psicologico-'.$plano->fhir_id.'.txt"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}