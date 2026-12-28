<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\Services\Funcoes\FuncoesDaEmpresa;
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
    public function __construct(
        private readonly PacientesDaClinica $pacientes,
        private readonly HorariosDaClinica $horarios,
        private readonly FuncoesDaEmpresa $funcoes,
    ) {}

    /**
     * @param  array{paciente_id?: int|null, paciente_nome?: string|null, paciente_celular?: string|null, profissional_user_id?: int|null, dia: string, hora: string, duracao_min?: int|null, servico_id?: int|null, sala_id?: int|null, unidade_id?: int|null, convenio_id?: int|null, serie?: string|null}  $d
     */
    public function marcar(User $quem, int $businessId, array $d): Consulta
    {
        return $this->umaPorVez($businessId, fn () => $this->marcarAgora($quem, $businessId, $d));
    }

    /**
     * Uma marcação por vez em cada clínica. A vez é pedida antes da transação: quem esperou lê o que o
     * outro clique acabou de gravar, e não a agenda de antes. Some sozinha se a conexão cair.
     *
     * @template T
     *
     * @param  \Closure(): T  $fn
     * @return T
     */
    public function umaPorVez(int $businessId, \Closure $fn): mixed
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return $fn();
        }
        $nome = 'clinica-agenda:'.$businessId;
        if ((int) DB::scalar('SELECT GET_LOCK(?, 15)', [$nome]) !== 1) {
            throw ValidationException::withMessages(['hora' => 'Outra pessoa está marcando agora. Tente de novo em um instante.']);
        }
        try {
            return $fn();
        } finally {
            DB::scalar('SELECT RELEASE_LOCK(?)', [$nome]);
        }
    }

    /** @param  array<string, mixed>  $d  os dados de {@see marcar()} */
    private function marcarAgora(User $quem, int $businessId, array $d): Consulta
    {
        $inicio = Carbon::createFromFormat('Y-m-d H:i', $d['dia'].' '.$d['hora']);
        if ($inicio === false) {
            throw ValidationException::withMessages(['hora' => 'Escolha o dia e a hora da consulta.']);
        }
        if ($inicio->lt(now()->subMinutes(5))) {
            throw ValidationException::withMessages(['hora' => 'Escolha um horário a partir de agora: esse já passou.']);
        }
        $lugar = $this->lugar($businessId, $d);
        $duracao = (int) ($d['duracao_min'] ?? $lugar['duracao'] ?? 50);

        $prof = isset($d['profissional_user_id']) ? (int) $d['profissional_user_id'] : null;
        if ($prof !== null && ! Membro::query()->where('business_id', $businessId)->where('user_id', $prof)->whereNotNull('profissao')->exists()) {
            // Quem atende tem de ser da equipe DESTA clínica (Tier 0): id de outra empresa → erro de formulário.
            throw ValidationException::withMessages(['profissional_user_id' => 'Escolha quem vai atender na lista da equipe.']);
        }

        return DB::transaction(function () use ($quem, $businessId, $d, $prof, $inicio, $duracao, $lugar) {
            $this->reservar($businessId, $prof, $inicio, $duracao, null, null, $lugar['sala_id'], $lugar['unidade_id']);
            $pacienteId = isset($d['paciente_id']) ? (int) $d['paciente_id'] : null;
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
            $this->exigirResponsavel($businessId, $pacienteId);
            if ($prof === null) {
                // Sem profissional não há agenda para travar: a ficha do paciente segura os cliques repetidos.
                DB::table('contacts')->where('id', $pacienteId)->lockForUpdate()->value('id');
                if (Consulta::query()->where('business_id', $businessId)->where('contact_id', $pacienteId)->whereNull('profissional_user_id')->where('inicio', $inicio)->where('situacao', Consulta::MARCADA)->lockForUpdate()->value('id') !== null) {
                    throw ValidationException::withMessages(['hora' => 'Este paciente já está marcado neste horário.']);
                }
            }

            $c = Consulta::query()->create([
                'business_id' => $businessId, 'contact_id' => $pacienteId, 'profissional_user_id' => $prof,
                'inicio' => $inicio, 'duracao_min' => $duracao, 'situacao' => Consulta::MARCADA, 'marcada_por' => (int) $quem->id,
                'sala_id' => $lugar['sala_id'], 'unidade_id' => $lugar['unidade_id'], 'servico_id' => $lugar['servico_id'], 'convenio_id' => $lugar['convenio_id'], 'serie' => $d['serie'] ?? null,
            ]);
            $this->registrar($c, 'marcada', (int) $quem->id);

            return $c;
        });
    }

    /** Cancela sem perguntar; o motivo é opcional e quem cancelou fica guardado. Repetir não muda nada. */
    public function cancelar(int $businessId, int $id, ?User $quem = null, ?string $motivo = null): Consulta
    {
        return DB::transaction(function () use ($businessId, $id, $quem, $motivo) {
            $c = $this->travada($businessId, $id);
            if ($c->situacao !== Consulta::MARCADA) {
                return $c;
            }
            $c->update(['situacao' => Consulta::CANCELADA, 'cancelada_em' => now()]);
            $this->registrar($c, 'cancelada', $quem?->id, $motivo);

            return $c;
        });
    }

    /**
     * Muda o dia, a hora ou quem atende, na mesma consulta. O histórico guarda o que era, o que ficou,
     * quem mudou e por quê.
     *
     * @param  array{dia: string, hora: string, profissional_user_id?: int|null, duracao_min?: int|null}  $d
     */
    public function remarcar(int $businessId, int $id, array $d, ?User $quem = null, ?string $motivo = null): Consulta
    {
        $inicio = Carbon::createFromFormat('Y-m-d H:i', $d['dia'].' '.$d['hora']);
        if ($inicio === false || $inicio->lt(now()->subMinutes(5))) {
            throw ValidationException::withMessages(['hora' => 'Escolha um horário a partir de agora: esse já passou.']);
        }

        return DB::transaction(function () use ($businessId, $id, $d, $quem, $motivo, $inicio) {
            $c = $this->travada($businessId, $id);
            if ($c->situacao !== Consulta::MARCADA) {
                throw ValidationException::withMessages(['hora' => 'Só dá para remarcar uma consulta que ainda está marcada.']);
            }
            $prof = array_key_exists('profissional_user_id', $d) && $d['profissional_user_id'] ? (int) $d['profissional_user_id'] : $c->profissional_user_id;
            if ($prof !== null && ! Membro::query()->where('business_id', $businessId)->where('user_id', $prof)->whereNotNull('profissao')->exists()) {
                throw ValidationException::withMessages(['profissional_user_id' => 'Escolha quem vai atender na lista da equipe.']);
            }
            $duracao = (int) ($d['duracao_min'] ?? $c->duracao_min);
            $this->reservar($businessId, $prof !== null ? (int) $prof : null, $inicio, $duracao, (int) $c->id, null, $c->sala_id, $c->unidade_id);
            $antes = ['inicio' => $c->inicio->format('Y-m-d H:i'), 'profissional_user_id' => $c->profissional_user_id];
            $c->update(['inicio' => $inicio, 'profissional_user_id' => $prof, 'duracao_min' => $duracao]);
            $this->registrar($c, 'remarcada', $quem?->id, $motivo, $antes);

            return $c;
        });
    }

    /** @return list<array{tipo: string, quem: string, quando: string, motivo: ?string, antes: ?array<string, mixed>}> */
    public function historico(int $businessId, int $id): array
    {
        return DB::table('clinica_consulta_eventos as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->where('e.business_id', $businessId)->where('e.consulta_id', $id)->orderBy('e.id')
            ->get(['e.tipo', 'e.motivo', 'e.antes', 'e.created_at', 'u.first_name', 'u.last_name'])
            ->map(fn ($r) => [
                'tipo' => (string) $r->tipo,
                'quem' => $r->first_name !== null ? trim($r->first_name.' '.$r->last_name) : 'Paciente ou sistema',
                'quando' => Carbon::parse($r->created_at)->format('Y-m-d H:i'),
                'motivo' => $r->motivo,
                'antes' => $r->antes !== null ? json_decode((string) $r->antes, true) : null,
            ])->values()->all();
    }

    /** "Desfazer" do cancelamento: volta a marcada, se o horário ainda estiver livre. */
    public function desfazer(int $businessId, int $id, ?User $quem = null): Consulta
    {
        return DB::transaction(function () use ($businessId, $id, $quem) {
            $c = $this->travada($businessId, $id);
            if ($c->situacao === Consulta::CANCELADA) {
                $this->reservar($businessId, $c->profissional_user_id !== null ? (int) $c->profissional_user_id : null, Carbon::parse($c->inicio), (int) $c->duracao_min, (int) $c->id,
                    'Marque de novo em outro horário: outra consulta já ocupou esse.', $c->sala_id, $c->unidade_id);
                $c->update(['situacao' => Consulta::MARCADA, 'cancelada_em' => null]);
                $this->registrar($c, 'desfeita', $quem?->id);
            }

            return $c;
        });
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

    /** @param  array<string, mixed>|null  $antes */
    public function registrar(Consulta $c, string $tipo, ?int $userId, ?string $motivo = null, ?array $antes = null): void
    {
        DB::table('clinica_consulta_eventos')->insert([
            'business_id' => (int) $c->business_id, 'consulta_id' => (int) $c->id, 'tipo' => $tipo, 'user_id' => $userId,
            'motivo' => $motivo !== null && trim($motivo) !== '' ? mb_substr(trim($motivo), 0, 200) : null,
            'antes' => $antes !== null ? json_encode($antes, JSON_THROW_ON_ERROR) : null, 'created_at' => now(),
        ]);
    }

    private function travada(int $businessId, int $id): Consulta
    {
        return Consulta::query()->where('business_id', $businessId)->lockForUpdate()->findOrFail($id);
    }

    /**
     * Uma marcação por vez para cada profissional: a trava na ficha da equipe vem antes de olhar a
     * agenda, então dois cliques juntos não leem o mesmo horário livre.
     */
    private function reservar(int $businessId, ?int $prof, Carbon $inicio, int $duracao, ?int $exceto = null, ?string $aviso = null, ?int $salaId = null, ?int $unidadeId = null): void
    {
        if ($prof !== null) {
            Membro::query()->where('business_id', $businessId)->where('user_id', $prof)->lockForUpdate()->first(['id']);
            if ($this->ocupado($businessId, 'profissional_user_id', $prof, $inicio, $duracao, $exceto)) {
                throw ValidationException::withMessages(['hora' => $aviso ?? 'Escolha outro horário: esse já está ocupado para essa pessoa.']);
            }
        }
        if ($salaId !== null) {
            DB::table('clinica_salas')->where('business_id', $businessId)->where('id', $salaId)->lockForUpdate()->value('id');
            if ($this->ocupado($businessId, 'sala_id', $salaId, $inicio, $duracao, $exceto)) {
                throw ValidationException::withMessages(['sala_id' => 'Escolha outra sala ou outro horário: essa sala já está ocupada.']);
            }
        }
        $motivo = $this->horarios->impedimento($businessId, $prof, $inicio, $duracao, $unidadeId);
        if ($motivo !== null) {
            throw ValidationException::withMessages(['hora' => $motivo]);
        }
    }

    /**
     * Serviço, sala, unidade e convênio da consulta, todos desta clínica (Tier 0). Cada um só vale com a
     * função dele ligada; a sala leva a consulta para a unidade dela.
     *
     * @param  array<string, mixed>  $d
     * @return array{servico_id: ?int, sala_id: ?int, unidade_id: ?int, convenio_id: ?int, duracao: ?int}
     */
    private function lugar(int $businessId, array $d): array
    {
        $achar = function (string $campo, string $tabela, string $ativo, string $erro) use ($businessId, $d) {
            if (empty($d[$campo])) {
                return null;
            }

            return DB::table($tabela)->where('business_id', $businessId)->where('id', (int) $d[$campo])->where($ativo, true)->first()
                ?? throw ValidationException::withMessages([$campo => $erro]);
        };
        $servico = $achar('servico_id', 'clinica_servicos', 'ativo', 'Escolha um serviço da lista.');
        $sala = $this->funcoes->ligada($businessId, 'clinica', 'salas') ? $achar('sala_id', 'clinica_salas', 'ativa', 'Escolha uma sala da lista.') : null;
        $unidade = $this->funcoes->ligada($businessId, 'clinica', 'unidades') ? $achar('unidade_id', 'clinica_unidades', 'ativa', 'Escolha uma unidade da lista.') : null;
        $convenio = $this->funcoes->ligada($businessId, 'clinica', 'convenios') ? $achar('convenio_id', 'clinica_convenios', 'ativo', 'Escolha um convênio da lista.') : null;
        if ($sala !== null && $unidade !== null && $sala->unidade_id !== null && (int) $sala->unidade_id !== (int) $unidade->id) {
            throw ValidationException::withMessages(['sala_id' => 'Essa sala é de outra unidade.']);
        }

        return ['servico_id' => $servico ? (int) $servico->id : null, 'sala_id' => $sala ? (int) $sala->id : null,
            'unidade_id' => $unidade ? (int) $unidade->id : ($sala?->unidade_id !== null ? (int) $sala->unidade_id : null),
            'convenio_id' => $convenio ? (int) $convenio->id : null, 'duracao' => $servico ? (int) $servico->duracao_min : null];
    }

    /** Menor de 18 anos (pela data de nascimento do cadastro) só é marcado com responsável. */
    private function exigirResponsavel(int $businessId, int $pacienteId): void
    {
        if (! $this->funcoes->ligada($businessId, 'clinica', 'responsavel')) {
            return;
        }
        $nasceu = DB::table('contacts')->where('business_id', $businessId)->where('id', $pacienteId)->value('dob');
        if ($nasceu === null || Carbon::parse($nasceu)->age >= 18) {
            return;
        }
        if (! DB::table('clinica_responsaveis')->where('business_id', $businessId)->where('contact_id', $pacienteId)->whereNull('encerrado_em')->exists()) {
            throw ValidationException::withMessages(['paciente_id' => 'Este paciente tem menos de 18 anos. Cadastre o responsável antes de marcar.']);
        }
    }

    private function ocupado(int $businessId, string $coluna, int $valor, Carbon $inicio, int $duracao, ?int $exceto = null): bool
    {
        $fim = $inicio->copy()->addMinutes($duracao);

        return Consulta::query()->where('business_id', $businessId)->where($coluna, $valor)
            ->whereIn('situacao', Consulta::OCUPAM)
            ->when($exceto !== null, fn ($q) => $q->whereKeyNot($exceto))
            ->whereBetween('inicio', [$inicio->copy()->subHours(8), $fim->copy()->subSecond()])
            ->lockForUpdate()->get(['inicio', 'duracao_min'])
            ->contains(fn (Consulta $c) => Carbon::parse($c->inicio)->lt($fim) && Carbon::parse($c->inicio)->addMinutes((int) $c->duracao_min)->gt($inicio));
    }
}
