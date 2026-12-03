<?php

declare(strict_types=1);

namespace Modules\Fisio\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Fisio\Entities\Appointment;
use Modules\Fisio\Entities\EscalaPreConsulta;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Jobs\EnviarConfirmacaoConsultaJob;
use Modules\Fisio\Services\FisioAcesso;
use Modules\Fisio\Services\Jornada\EscalasPreConsulta;

/**
 * "Como você está?" antes da consulta (E1-03 · ADR 0478): `/fisio/consulta/{consulta}/escalas`.
 *
 * Pública e sem PIN, como a confirmação: a rota exige assinatura e o link vale só para aquele
 * atendimento, até o fim dele. Abrir (GET) não grava nada. Mostra só clínica, dia e hora — nada do
 * que o paciente respondeu antes. Sem a autorização `teleatendimento`, a página não aceita resposta
 * e pede para falar com a clínica.
 */
class EscalasPreConsultaController extends Controller
{
    public function __construct(private readonly EscalasPreConsulta $escalas, private readonly FisioAcesso $acesso) {}

    public function show(int $consulta): Response
    {
        $a = $this->atendimento($consulta);
        // SUPERADMIN: paciente do próprio atendimento, na mesma empresa.
        $p = Patient::withoutGlobalScopes()->where('business_id', $a->business_id)->find($a->patient_id);

        return Inertia::render('Fisio/Public/Escalas', [
            'clinica' => (string) DB::table('business')->where('id', (int) $a->business_id)->value('name'),
            'quando' => EnviarConfirmacaoConsultaJob::quando($a->starts_at),
            'escalas' => collect(EscalaPreConsulta::ESCALAS)->map(fn (array $e, string $k) => ['chave' => $k, 'rotulo' => $e[0], 'min' => $e[1], 'max' => $e[2]])->values()->all(),
            'situacao' => match (true) {
                $this->escalas->daConsulta($a) !== null => 'respondida',
                ! $this->escalas->aberta($a) => 'encerrada',
                $p === null || ! $this->escalas->autorizado($p) => 'sem_autorizacao',
                default => 'aberta',
            },
            'enviar' => $this->escalas->linkDeEnvio($a),
        ]);
    }

    public function store(Request $request, int $consulta): RedirectResponse
    {
        $a = $this->atendimento($consulta);
        $d = $request->validate([
            'dor' => ['required', 'integer', 'between:0,10'],
            'fadiga' => ['required', 'integer', 'between:0,10'],
            'funcao' => ['required', 'integer', 'between:0,10'],
        ], ['*.required' => 'Escolha um número de 0 a 10.', '*.between' => 'Escolha um número de 0 a 10.']);
        try {
            $this->escalas->registrar($a, $d, 'link');
        } catch (ValidationException $e) {
            if (in_array($e->errors()['escalas'][0] ?? null, ['sem_autorizacao', 'encerrada'], true)) {
                return redirect()->to($this->escalas->link($a));
            }

            throw $e;
        }

        return redirect()->to($this->escalas->link($a));
    }

    private function atendimento(int $id): Appointment
    {
        // SUPERADMIN: rota pública sem sessão; o id viaja assinado e o business vem do próprio registro.
        $a = Appointment::withoutGlobalScopes()->findOrFail($id);
        abort_unless($this->acesso->pacoteAtivo((int) $a->business_id), 404);

        return $a;
    }
}
