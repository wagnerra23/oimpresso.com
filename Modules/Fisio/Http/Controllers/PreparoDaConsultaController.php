<?php

declare(strict_types=1);

namespace Modules\Fisio\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Fisio\Entities\Appointment;
use Modules\Fisio\Entities\EscalaPreConsulta;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Jobs\EnviarConfirmacaoConsultaJob;
use Modules\Fisio\Services\Jornada\EscalasPreConsulta;
use Modules\Fisio\Services\Jornada\JornadaDoPaciente;
use Modules\Fisio\Services\ResponsavelPaciente;

/**
 * Preparo da consulta para o profissional (E1-03 · ADR 0478): `/fisio/agenda/atendimentos/{id}/preparo`.
 *
 * Antes de chamar o paciente, o profissional vê as escalas que ele respondeu no celular, a
 * diferença para a vez anterior e o que entrou desde a última consulta realizada (check-ins,
 * documentos, remédios) e a linha do tempo. Só leitura, com `fisio.access`. Atendimento de outra
 * empresa = 404. Nada é interpretado (RDC 657/2022): números, diferenças e contagens.
 */
class PreparoDaConsultaController extends Controller
{
    public function __construct(
        private readonly EscalasPreConsulta $escalas,
        private readonly JornadaDoPaciente $jornada,
        private readonly ResponsavelPaciente $profissionais,
    ) {}

    public function show(Request $request, int $id): Response
    {
        $biz = (int) $request->session()->get('user.business_id');
        $a = Appointment::query()->where('business_id', $biz)->with('type:id,name')->findOrFail($id);
        $p = Patient::query()->where('business_id', $biz)->with('contact:id,name')->findOrFail($a->patient_id);
        $nomes = $this->profissionais->profissionais($biz)->pluck('nome', 'id');

        return Inertia::render('Fisio/Preparo', [
            'consulta' => [
                'id' => (int) $a->id,
                'quando' => EnviarConfirmacaoConsultaJob::quando($a->starts_at),
                'tipo' => $a->type?->name,
                'status' => $a->status,
                'profissional' => $nomes[$a->professional_id] ?? null,
            ],
            'paciente' => ['id' => (int) $p->id, 'nome' => (string) ($p->contact->name ?? 'Paciente #'.$p->id)],
            'escalas' => collect(EscalaPreConsulta::ESCALAS)->map(fn (array $e, string $k) => ['chave' => $k, 'rotulo' => $e[0], 'min' => $e[1], 'max' => $e[2]])->values()->all(),
            'resumo' => $this->escalas->resumo($p, $a),
            'linha_do_tempo' => $this->jornada->linhaDoTempo($biz, (int) $p->id, 12),
            'link_escalas' => $this->escalas->aberta($a) && $this->escalas->daConsulta($a) === null ? $this->escalas->link($a) : null,
        ]);
    }
}
