<?php

declare(strict_types=1);

namespace Modules\Clinica\Http\Controllers;

use App\Support\Validacao\ValidacaoHumana;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Clinica\Services\AgendaDaClinica;
use Modules\Clinica\Services\PacientesDaClinica;

/**
 * Agenda da recepção (PR U2 · U2-04): o dia, o "Marcar consulta" e o cancelar com "Desfazer".
 * Permissão `clinica.agenda` (Responsável técnico, Profissional e Recepção). Só agenda.
 */
class ConsultasController extends Controller
{
    public function __construct(private readonly AgendaDaClinica $agenda) {}

    public function index(Request $request, PacientesDaClinica $pacientes): Response
    {
        [$biz] = $this->exigir($request);
        $dia = $this->dia((string) $request->query('dia', ''));
        $paciente = (int) $request->query('paciente', 0);

        return Inertia::render('Clinica/Consultas', [
            'dia' => $dia->toDateString(),
            'hoje' => now()->toDateString(),
            'consultas' => $this->agenda->doDia($biz, $dia),
            'profissionais' => $this->agenda->profissionais($biz),
            'pacientes' => array_map(fn ($p) => ['id' => $p['id'], 'nome' => $p['nome'], 'celular_final' => $p['celular_final']], $pacientes->listar($biz)),
            // A lista leva os 200 primeiros; quem abriu pela ficha vem pelo nome, mesmo fora dela.
            'paciente_aberto' => $paciente > 0 && $pacientes->existe($biz, $paciente) ? ['id' => $paciente, 'nome' => (string) \App\Contact::query()->where('business_id', $biz)->whereKey($paciente)->value('name'), 'celular_final' => null] : null,
            // Aberto pela busca ou pela lista de pacientes: o formulário já vem com a pessoa.
            'paciente_escolhido' => $paciente > 0 && $pacientes->existe($biz, $paciente) ? $paciente : null,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        [$biz, $user] = $this->exigir($request);
        $d = ValidacaoHumana::validar($request, [
            'paciente_id' => ['nullable', 'integer'],
            'paciente_nome' => ['nullable', 'required_without:paciente_id', 'string', 'max:120'],
            'paciente_celular' => ['nullable', 'string', 'max:30'],
            'profissional_user_id' => ['nullable', 'integer'],
            'dia' => ['required', 'date_format:Y-m-d'],
            'hora' => ['required', 'date_format:H:i'],
            'duracao_min' => ['nullable', 'integer', 'between:10,240'],
        ], [
            'paciente_id' => 'o paciente', 'paciente_nome' => 'o nome do paciente', 'paciente_celular' => 'o celular do paciente',
            'profissional_user_id' => 'quem vai atender', 'dia' => 'o dia', 'hora' => 'a hora', 'duracao_min' => 'a duração',
        ], [
            'paciente_nome.required_without' => 'Escolha o paciente na lista ou escreva o nome de um paciente novo.',
            'dia.date_format' => 'Escolha o dia da consulta.',
            'hora.date_format' => 'Escolha a hora da consulta, como 14:30.',
            'duracao_min.between' => 'Escolha uma duração entre 10 minutos e 4 horas.',
        ]);
        $c = $this->agenda->marcar($user, $biz, $d);
        $dia = Carbon::parse($c->inicio);

        return response()->json(['id' => (int) $c->id, 'dia' => $dia->toDateString(), 'consultas' => $this->agenda->doDia($biz, $dia)], 201);
    }

    public function cancelar(Request $request, int $id): JsonResponse
    {
        [$biz, $user] = $this->exigir($request);
        $motivo = $request->validate(['motivo' => ['nullable', 'string', 'max:200']])['motivo'] ?? null;
        $c = $this->agenda->cancelar($biz, $id, $user, $motivo);

        return response()->json(['id' => (int) $c->id, 'consultas' => $this->agenda->doDia($biz, Carbon::parse($c->inicio))]);
    }

    public function desfazer(Request $request, int $id): JsonResponse
    {
        [$biz, $user] = $this->exigir($request);
        $c = $this->agenda->desfazer($biz, $id, $user);

        return response()->json(['id' => (int) $c->id, 'consultas' => $this->agenda->doDia($biz, Carbon::parse($c->inicio))]);
    }

    public function remarcar(Request $request, int $id): JsonResponse
    {
        [$biz, $user] = $this->exigir($request);
        $d = ValidacaoHumana::validar($request, [
            'dia' => ['required', 'date_format:Y-m-d'], 'hora' => ['required', 'date_format:H:i'],
            'profissional_user_id' => ['nullable', 'integer'], 'duracao_min' => ['nullable', 'integer', 'between:10,240'],
            'motivo' => ['nullable', 'string', 'max:200'],
        ], ['dia' => 'o dia', 'hora' => 'a hora', 'profissional_user_id' => 'quem vai atender', 'duracao_min' => 'a duração', 'motivo' => 'o motivo'], [
            'dia.date_format' => 'Escolha o dia da consulta.', 'hora.date_format' => 'Escolha a hora da consulta, como 14:30.',
        ]);
        $c = $this->agenda->remarcar($biz, $id, $d, $user, $d['motivo'] ?? null);
        $dia = Carbon::parse($c->inicio);

        return response()->json(['id' => (int) $c->id, 'dia' => $dia->toDateString(), 'consultas' => $this->agenda->doDia($biz, $dia)]);
    }

    /** Quem marcou, mudou ou cancelou, quando e por quê. */
    public function historico(Request $request, int $id): JsonResponse
    {
        [$biz] = $this->exigir($request);

        return response()->json(['eventos' => $this->agenda->historico($biz, $id)]);
    }

    private function dia(string $texto): Carbon
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $texto) === 1 ? Carbon::parse($texto) : now();
    }

    /** @return array{0: int, 1: User} */
    private function exigir(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('clinica.agenda'), 403);

        return [(int) $request->session()->get('user.business_id'), $user];
    }
}
