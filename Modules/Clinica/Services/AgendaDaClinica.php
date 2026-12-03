<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Clinica\Entities\Consulta;
use Modules\Clinica\Entities\Membro;

/**
 * Agenda da clínica (PR U2 · U2-04): a recepção marca uma consulta em até 30 segundos — paciente
 * (da lista ou novo, só nome e celular), quem atende, dia e hora. Sem "tem certeza?": cancelar tem
 * "Desfazer" (princípio 5). Só agenda, nenhum dado clínico.
 *
 * Os planos pagos de gestão seguem "em breve" para o que é deles (o paciente marcar sozinho pelo
 * celular, lembretes por WhatsApp): esta agenda é a da recepção, sem cobrança.
 */
final class AgendaDaClinica
{
    public function __construct(private readonly PacientesDaClinica $pacientes) {}

    /**
     * @param  array{paciente_id?: int|null, paciente_nome?: string|null, paciente_celular?: string|null, profissional_user_id?: int|null, dia: string, hora: string, duracao_min?: int|null}  $d
     */
    public function marcar(User $quem, int $businessId, array $d): Consulta
    {
        $inicio = Carbon::createFromFormat('Y-m-d H:i', $d['dia'].' '.$d['hora']);
        if ($inicio === false) {
            throw ValidationException::withMessages(['hora' => 'Escolha o dia e a hora da consulta.']);
        }
        if ($inicio->lt(now()->subMinutes(5))) {
            throw ValidationException::withMessages(['hora' => 'Esse horário já passou. Escolha um horário a partir de agora.']);
        }
        $duracao = (int) ($d['duracao_min'] ?? 50);

        $prof = isset($d['profissional_user_id']) && $d['profissional_user_id'] !== null ? (int) $d['profissional_user_id'] : null;
        if ($prof !== null && ! Membro::query()->where('business_id', $businessId)->where('user_id', $prof)->whereNotNull('profissao')->exists()) {
            // Quem atende tem de ser da equipe DESTA clínica (Tier 0): id de outra empresa → erro de formulário.
            throw ValidationException::withMessages(['profissional_user_id' => 'Escolha quem vai atender na lista da equipe.']);
        }
        if ($prof !== null && $this->ocupado($businessId, $prof, $inicio, $duracao)) {
            throw ValidationException::withMessages(['hora' => 'Esse horário já está ocupado para essa pessoa. Escolha outro horário.']);
        }

        return DB::transaction(function () use ($quem, $businessId, $d, $prof, $inicio, $duracao) {
            $pacienteId = isset($d['paciente_id']) && $d['paciente_id'] !== null ? (int) $d['paciente_id'] : null;
            if ($pacienteId !== null) {
                if (! $this->pacientes->existe($businessId, $pacienteId)) {
                    throw ValidationException::withMessages(['paciente_id' => 'Escolha o paciente na lista ou escreva o nome de um paciente novo.']);
                }
            } else {
                $nome = trim((string) ($d['paciente_nome'] ?? ''));
                if (mb_strlen($nome) < 2) {
                    throw ValidationException::withMessages(['paciente_nome' => 'Escolha o paciente na lista ou escreva o nome de um paciente novo.']);
                }
                $pacienteId = $this->pacientes->cadastrar($businessId, (int) $quem->id, $nome, $d['paciente_celular'] ?? null);
            }

            return Consulta::query()->create([
                'business_id' => $businessId, 'contact_id' => $pacienteId, 'profissional_user_id' => $prof,
                'inicio' => $inicio, 'duracao_min' => $duracao, 'situacao' => Consulta::MARCADA, 'marcada_por' => (int) $quem->id,
            ]);
        });
    }

    public function cancelar(int $businessId, int $id): Consulta
    {
        $c = Consulta::query()->where('business_id', $businessId)->findOrFail($id);
        $c->update(['situacao' => Consulta::CANCELADA, 'cancelada_em' => now()]);

        return $c;
    }

    /** "Desfazer" do cancelamento: volta a marcada, se o horário ainda estiver livre. */
    public function desfazer(int $businessId, int $id): Consulta
    {
        $c = Consulta::query()->where('business_id', $businessId)->findOrFail($id);
        if ($c->situacao === Consulta::CANCELADA) {
            if ($c->profissional_user_id !== null && $this->ocupado($businessId, (int) $c->profissional_user_id, Carbon::parse($c->inicio), (int) $c->duracao_min, (int) $c->id)) {
                throw ValidationException::withMessages(['hora' => 'Outra consulta já ocupou esse horário. Marque de novo em outro horário.']);
            }
            $c->update(['situacao' => Consulta::MARCADA, 'cancelada_em' => null]);
        }

        return $c;
    }

    /**
     * Consultas do dia, na ordem da hora. Só nome do paciente e de quem atende.
     *
     * @return list<array{id: int, inicio: string, hora: string, duracao_min: int, situacao: string, paciente_id: int, paciente: string, profissional: string|null}>
     */
    public function doDia(int $businessId, Carbon $dia): array
    {
        $lista = DB::table('clinica_consultas as c')
            ->join('contacts as p', 'p.id', '=', 'c.contact_id')
            ->leftJoin('users as u', 'u.id', '=', 'c.profissional_user_id')
            ->where('c.business_id', $businessId)->where('p.business_id', $businessId)
            ->whereBetween('c.inicio', [$dia->copy()->startOfDay(), $dia->copy()->endOfDay()])
            ->orderBy('c.inicio')
            ->get(['c.id', 'c.inicio', 'c.duracao_min', 'c.situacao', 'c.contact_id', 'p.name as paciente', 'u.first_name', 'u.last_name']);

        return $lista->map(fn ($r) => [
            'id' => (int) $r->id,
            'inicio' => Carbon::parse($r->inicio)->format('Y-m-d H:i'),
            'hora' => Carbon::parse($r->inicio)->format('H:i'),
            'duracao_min' => (int) $r->duracao_min,
            'situacao' => (string) $r->situacao,
            'paciente_id' => (int) $r->contact_id,
            'paciente' => (string) $r->paciente,
            'profissional' => $r->first_name !== null ? trim($r->first_name.' '.$r->last_name) : null,
        ])->values()->all();
    }

    /** @return list<array{id: int, nome: string, profissao: string}> quem atende, para o campo "Quem atende". */
    public function profissionais(int $businessId): array
    {
        $rotulos = (array) config('clinica.profissoes', []);

        return DB::table('clinica_membros as m')->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.business_id', $businessId)->whereNotNull('m.profissao')
            ->orderBy('u.first_name')->get(['u.id', 'u.first_name', 'u.last_name', 'm.profissao'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'nome' => trim($r->first_name.' '.$r->last_name), 'profissao' => (string) ($rotulos[$r->profissao]['rotulo'] ?? $r->profissao)])
            ->values()->all();
    }

    private function ocupado(int $businessId, int $prof, Carbon $inicio, int $duracao, ?int $exceto = null): bool
    {
        $fim = $inicio->copy()->addMinutes($duracao);

        return Consulta::query()->where('business_id', $businessId)->where('profissional_user_id', $prof)
            ->where('situacao', Consulta::MARCADA)
            ->when($exceto !== null, fn ($q) => $q->whereKeyNot($exceto))
            ->whereBetween('inicio', [$inicio->copy()->subHours(8), $fim->copy()->subSecond()])
            ->get(['inicio', 'duracao_min'])
            ->contains(fn (Consulta $c) => Carbon::parse($c->inicio)->lt($fim) && Carbon::parse($c->inicio)->addMinutes((int) $c->duracao_min)->gt($inicio));
    }
}
