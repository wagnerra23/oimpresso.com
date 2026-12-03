<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Clinica\Contracts\RegistroProfissional;
use Modules\Clinica\Entities\Atendimento;
use Modules\Clinica\Entities\Membro;
use Modules\NucleoPaciente\Support\Compartilhamentos;

/**
 * Prontuário da clínica (PR C4 · ADR 0474 D6/D7 · C4-04/08/10).
 *
 *  - escreve só quem tem `clinica.clinico.escrever` E o registro do conselho conferido na profissão
 *    dele ({@see RegistroProfissional}, serviço do C3);
 *  - o Supervisionado escreve, mas o registro nasce `pendente` e só vale com o aceite do supervisor
 *    (quem supervisiona: o supervisor marcado na equipe ou o Responsável técnico);
 *  - a nota privada (psicologia, psiquiatria) só sai para quem escreveu — nem o Responsável técnico,
 *    nem o Admin, nem o superadmin leem;
 *  - atendimento válido de quem o paciente deixou `escrever_plano` vai para o plano dele como FATO
 *    (data, profissão, "Primeiro atendimento"/"Atendimento"), pelo NucleoPaciente. Texto, nunca.
 *
 * O que a clínica escreveu fica no prontuário dela mesmo depois de o paciente revogar (guarda legal).
 */
final class Atendimentos
{
    public function __construct(
        private readonly RegistroProfissional $registro,
        private readonly NiveisDaClinica $niveis,
        private readonly Compartilhamentos $compartilhamentos,
    ) {}

    public function profissaoDe(User $user, int $businessId): ?string
    {
        return Membro::query()->where('business_id', $businessId)->where('user_id', (int) $user->id)->value('profissao');
    }

    /** O usuário escreve no prontuário desta clínica? Devolve null se sim, ou a frase do porquê não. */
    public function bloqueioDeEscrita(User $user, int $businessId): ?string
    {
        if (! $user->can('clinica.clinico.escrever')) {
            return 'O seu nível na clínica não escreve no prontuário.';
        }
        $profissao = $this->profissaoDe($user, $businessId);
        if ($profissao === null) {
            return 'Cadastre a sua profissão na equipe para escrever no prontuário.';
        }

        return $this->registro->podeEscrever($user, $profissao, $businessId) ? null : $this->registro->motivo($user, $profissao, $businessId);
    }

    public function registrar(User $autor, int $businessId, int $contactId, string $evolucao, ?string $notaPrivada, Carbon $data): Atendimento
    {
        $bloqueio = $this->bloqueioDeEscrita($autor, $businessId);
        if ($bloqueio !== null) {
            throw new AuthorizationException($bloqueio);
        }
        if (trim($evolucao) === '') {
            throw ValidationException::withMessages(['evolucao' => 'Escreva como foi o atendimento.']);
        }
        $profissao = (string) $this->profissaoDe($autor, $businessId);
        $supervisionado = $this->niveis->nivelDe($autor, $businessId) === 'supervisionado';
        $nota = in_array($profissao, (array) config('clinica.nota_privada', []), true) && $notaPrivada !== null && trim($notaPrivada) !== '' ? trim($notaPrivada) : null;

        return DB::transaction(function () use ($autor, $businessId, $contactId, $evolucao, $nota, $data, $profissao, $supervisionado) {
            $a = Atendimento::query()->create([
                'business_id' => $businessId, 'contact_id' => $contactId, 'user_id' => (int) $autor->id, 'profissao' => $profissao,
                'atendido_em' => $data->toDateString(), 'evolucao' => trim($evolucao), 'nota_privada' => $nota,
                'situacao' => $supervisionado ? Atendimento::PENDENTE : Atendimento::VALIDO,
            ]);
            if (! $supervisionado) {
                $this->publicar($a, (int) $autor->id);
            }

            return $a;
        });
    }

    /** O supervisor aceita o registro do supervisionado; só então ele vale (e vai para o plano). */
    public function aceitar(User $supervisor, int $businessId, int $atendimentoId): Atendimento
    {
        $a = Atendimento::query()->where('business_id', $businessId)->findOrFail($atendimentoId);
        if ($a->situacao !== Atendimento::PENDENTE) {
            throw ValidationException::withMessages(['atendimento' => 'Este registro já foi aceito.']);
        }
        if (! $supervisor->can('clinica.clinico.supervisionar') || (int) $a->user_id === (int) $supervisor->id) {
            throw new AuthorizationException('Só o supervisor aceita o registro do supervisionado.');
        }
        $marcado = Membro::query()->where('business_id', $businessId)->where('user_id', (int) $a->user_id)->value('supervisor_user_id');
        if ($marcado !== null && (int) $marcado !== (int) $supervisor->id && $this->niveis->nivelDe($supervisor, $businessId) !== 'responsavel_tecnico') {
            throw new AuthorizationException('Este registro é do supervisionado de outra pessoa.');
        }
        if (! $this->registro->podeEscrever($supervisor, $a->profissao, $businessId)) {
            throw new AuthorizationException($this->registro->motivo($supervisor, $a->profissao, $businessId));
        }

        return DB::transaction(function () use ($a, $supervisor) {
            $a->forceFill(['situacao' => Atendimento::VALIDO, 'aceito_por' => (int) $supervisor->id, 'aceito_em' => now()])->save();
            // O registro passa a valer sob a responsabilidade do supervisor: é a autorização DELE que vale para o plano.
            $this->publicar($a, (int) $supervisor->id);

            return $a;
        });
    }

    /**
     * Atendimentos do paciente para quem lê. Nota privada só para o autor.
     *
     * @return list<array{id: int, atendido_em: string, profissao: string, autor: string, evolucao: string, nota_privada: string|null, minha: bool, situacao: string}>
     */
    public function doPaciente(User $leitor, int $businessId, int $contactId): array
    {
        $lista = Atendimento::query()->where('business_id', $businessId)->where('contact_id', $contactId)
            ->orderByDesc('atendido_em')->orderByDesc('id')->get();
        $nomes = User::query()->where('business_id', $businessId)->whereIn('id', $lista->pluck('user_id')->unique()->all())
            ->get(['id', 'first_name', 'surname', 'last_name'])->mapWithKeys(fn (User $u) => [(int) $u->id => trim($u->first_name.' '.$u->last_name)]);

        return $lista->map(fn (Atendimento $a) => [
            'id' => (int) $a->id,
            'atendido_em' => $a->atendido_em->toDateString(),
            'profissao' => (string) $a->profissao,
            'autor' => (string) ($nomes[(int) $a->user_id] ?? ''),
            'evolucao' => (string) $a->evolucao,
            'nota_privada' => (int) $a->user_id === (int) $leitor->id ? $a->nota_privada : null,
            'minha' => (int) $a->user_id === (int) $leitor->id,
            'situacao' => (string) $a->situacao,
        ])->values()->all();
    }

    /** @return list<array{id: int, contact_id: int, atendido_em: string, autor_id: int}> registros pendentes que ESTE usuário pode aceitar */
    public function pendentesPara(User $supervisor, int $businessId): array
    {
        if (! $supervisor->can('clinica.clinico.supervisionar')) {
            return [];
        }
        $rt = $this->niveis->nivelDe($supervisor, $businessId) === 'responsavel_tecnico';
        $meus = Membro::query()->where('business_id', $businessId)->where('supervisor_user_id', (int) $supervisor->id)->pluck('user_id')->all();

        return Atendimento::query()->where('business_id', $businessId)->where('situacao', Atendimento::PENDENTE)
            ->where('user_id', '!=', (int) $supervisor->id)
            ->when(! $rt, fn ($q) => $q->whereIn('user_id', $meus))
            ->orderBy('atendido_em')->get(['id', 'contact_id', 'atendido_em', 'user_id'])
            ->map(fn (Atendimento $a) => ['id' => (int) $a->id, 'contact_id' => (int) $a->contact_id, 'atendido_em' => $a->atendido_em->toDateString(), 'autor_id' => (int) $a->user_id])
            ->values()->all();
    }

    private function publicar(Atendimento $a, int $responsavelId): void
    {
        $anteriores = Atendimento::query()->where('business_id', (int) $a->business_id)->where('contact_id', (int) $a->contact_id)
            ->where('situacao', Atendimento::VALIDO)->where('id', '!=', (int) $a->id)->exists();
        $rotulo = (string) (config('clinica.profissoes.'.$a->profissao.'.rotulo') ?? $a->profissao);
        $titulo = ($anteriores ? 'Atendimento' : 'Primeiro atendimento').' de '.mb_strtolower($rotulo);

        $this->compartilhamentos->escreverNoPlano((int) $a->business_id, $responsavelId, (int) $a->contact_id, (string) $a->profissao, $titulo, $a->atendido_em);
    }
}