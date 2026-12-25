<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\Services\Funcoes\FuncoesDaEmpresa;
use App\User;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Clinica\Entities\Consulta;

/**
 * Lista de espera. Quando uma consulta é cancelada, a clínica oferece a vaga a quem serve naquele dia
 * e turno. O convite é um link que a clínica envia; a vaga fica com o primeiro que aceitar, e quem
 * chegar depois fica sabendo que ela já foi.
 */
final class EsperaDaClinica
{
    public function __construct(
        private readonly FuncoesDaEmpresa $funcoes,
        private readonly AgendaDaClinica $agenda,
        private readonly PacientesDaClinica $pacientes,
    ) {}

    public function entrar(int $businessId, int $autorId, int $contactId, ?int $userId, string $turno): int
    {
        $this->funcoes->exigir($businessId, 'clinica', 'espera');
        if (! $this->pacientes->existe($businessId, $contactId)) {
            throw new DomainException('Escolha um paciente da clínica.');
        }
        if (! in_array($turno, ['manha', 'tarde', 'noite', 'todos'], true)) {
            throw new DomainException('Escolha o turno.');
        }
        $ja = DB::table('clinica_espera')->where('business_id', $businessId)->where('contact_id', $contactId)->where('situacao', 'ativa')
            ->when($userId === null, fn ($q) => $q->whereNull('user_id'), fn ($q) => $q->where('user_id', $userId))->value('id');

        return (int) ($ja ?? DB::table('clinica_espera')->insertGetId(['business_id' => $businessId, 'contact_id' => $contactId, 'user_id' => $userId, 'turno' => $turno,
            'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]));
    }

    public function sair(int $businessId, int $id): void
    {
        DB::table('clinica_espera')->where('business_id', $businessId)->where('id', $id)->where('situacao', 'ativa')->update(['situacao' => 'saiu', 'updated_at' => now()]);
    }

    /** Quem serve na vaga, por ordem de chegada. @return \Illuminate\Support\Collection<int, object> */
    public function candidatos(Consulta $vaga): \Illuminate\Support\Collection
    {
        $h = (int) $vaga->inicio->format('H');
        $turno = $h < 12 ? 'manha' : ($h < 18 ? 'tarde' : 'noite');

        return DB::table('clinica_espera as e')->join('contacts as c', 'c.id', '=', 'e.contact_id')->where('e.business_id', (int) $vaga->business_id)->where('e.situacao', 'ativa')
            ->where('e.contact_id', '!=', (int) $vaga->contact_id)->whereIn('e.turno', ['todos', $turno])
            ->where(fn ($q) => $q->whereNull('e.user_id')->orWhere('e.user_id', $vaga->profissional_user_id))
            ->orderBy('e.created_at')->orderBy('e.id')->get(['e.id', 'e.contact_id', 'c.name', 'c.mobile']);
    }

    /**
     * Prepara os convites da vaga aberta pelo cancelamento, na ordem da fila. O sistema não envia.
     *
     * @return list<array{espera_id: int, paciente: string, link: string, mensagem: string}>
     */
    public function oferecer(int $businessId, int $consultaId, int $quantos = 1): array
    {
        $this->funcoes->exigir($businessId, 'clinica', 'espera');
        /** @var Consulta $vaga */
        $vaga = Consulta::query()->where('business_id', $businessId)->findOrFail($consultaId);
        if ($vaga->situacao !== Consulta::CANCELADA || $vaga->inicio->isPast()) {
            throw new DomainException('Só dá para oferecer uma vaga cancelada que ainda não passou.');
        }
        $minutos = (int) $this->funcoes->ajuste($businessId, 'clinica', 'espera', 'minutos');
        $expira = min(now()->addMinutes($minutos), $vaga->inicio->copy());
        $jaChamados = DB::table('clinica_ofertas')->where('business_id', $businessId)->where('consulta_id', $consultaId)->pluck('espera_id')->all();
        $out = [];
        foreach ($this->candidatos($vaga)->whereNotIn('id', $jaChamados)->take(max(1, min(10, $quantos))) as $p) {
            $token = Str::random(40);
            DB::table('clinica_ofertas')->insert(['business_id' => $businessId, 'consulta_id' => $consultaId, 'espera_id' => $p->id, 'token_hash' => hash('sha256', $token),
                'expira_em' => $expira, 'created_at' => now(), 'updated_at' => now()]);
            $link = route('clinica.vaga', $token);
            $out[] = ['espera_id' => (int) $p->id, 'paciente' => (string) $p->name, 'link' => $link,
                'mensagem' => 'Olá, '.Str::before((string) $p->name, ' ').'! Abriu uma vaga em '.$vaga->inicio->format('d/m').' às '.$vaga->inicio->format('H:i').'. Se quiser, aceite por aqui até '.$expira->format('d/m H:i').': '.$link];
        }
        if ($out === []) {
            throw new DomainException('Ninguém na lista de espera serve neste dia e horário.');
        }

        return $out;
    }

    /** O que a página do convite mostra. Link errado, vencido ou já usado dão a mesma resposta: null. */
    public function convite(string $token): ?object
    {
        $o = DB::table('clinica_ofertas as o')->join('clinica_consultas as c', 'c.id', '=', 'o.consulta_id')->join('business as b', 'b.id', '=', 'o.business_id')
            ->where('o.token_hash', hash('sha256', $token))->first(['o.*', 'c.inicio', 'c.duracao_min', 'c.profissional_user_id', 'c.sala_id', 'c.unidade_id', 'c.servico_id', 'b.name as clinica']);

        return $o !== null && $o->situacao === 'aberta' && Carbon::parse($o->expira_em)->isFuture() && $this->funcoes->ligada((int) $o->business_id, 'clinica', 'espera') ? $o : null;
    }

    /** Aceita a vaga. Dois aceites juntos: o segundo recebe "a vaga já foi". */
    public function aceitar(string $token): Consulta
    {
        $o = $this->convite($token) ?? throw new DomainException('Este convite não vale mais.');
        $biz = (int) $o->business_id;

        $consulta = DB::transaction(function () use ($o, $biz) {
            // A trava na consulta cancelada decide quem chegou primeiro.
            DB::table('clinica_consultas')->where('business_id', $biz)->where('id', $o->consulta_id)->lockForUpdate()->value('id');
            $oferta = DB::table('clinica_ofertas')->where('id', $o->id)->lockForUpdate()->first();
            if ($oferta->situacao !== 'aberta' || DB::table('clinica_ofertas')->where('consulta_id', $o->consulta_id)->where('situacao', 'aceita')->lockForUpdate()->exists()) {
                return null;
            }
            $espera = DB::table('clinica_espera')->where('business_id', $biz)->where('id', $o->espera_id)->lockForUpdate()->first();
            $autor = User::query()->where('business_id', $biz)->findOrFail((int) $espera->created_by);
            $ini = Carbon::parse($o->inicio);
            try {
                $nova = $this->agenda->marcar($autor, $biz, ['paciente_id' => (int) $espera->contact_id, 'profissional_user_id' => $o->profissional_user_id, 'dia' => $ini->toDateString(),
                    'hora' => $ini->format('H:i'), 'duracao_min' => (int) $o->duracao_min, 'servico_id' => $o->servico_id, 'sala_id' => $o->sala_id, 'unidade_id' => $o->unidade_id]);
            } catch (ValidationException) {
                return null; // a clínica já marcou outra pessoa neste horário
            }
            DB::table('clinica_ofertas')->where('id', $o->id)->update(['situacao' => 'aceita', 'nova_consulta_id' => $nova->id, 'updated_at' => now()]);
            DB::table('clinica_ofertas')->where('consulta_id', $o->consulta_id)->where('id', '!=', $o->id)->where('situacao', 'aberta')->update(['situacao' => 'perdida', 'updated_at' => now()]);
            DB::table('clinica_espera')->where('id', $espera->id)->update(['situacao' => 'atendida', 'updated_at' => now()]);

            return $nova;
        });

        return $consulta ?? throw new DomainException('Que pena: outra pessoa ficou com esta vaga. Você continua na lista de espera.');
    }
}
