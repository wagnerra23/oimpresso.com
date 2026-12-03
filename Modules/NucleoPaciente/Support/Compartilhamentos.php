<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\NucleoPaciente\Entities\Auditoria;
use Modules\NucleoPaciente\Entities\Compartilhamento;
use Modules\NucleoPaciente\Entities\ConviteProfissional;
use Modules\NucleoPaciente\Entities\Contribuicao;
use RuntimeException;

/**
 * Compartilhamento autorizado pelo paciente, profissional por profissional (PR C4 · ADR 0474 D3).
 *
 * Porta ÚNICA que grava em `np_compartilhamentos` e `np_contribuicoes`. As linhas moram na empresa do
 * paciente (origem); a clínica (destino) só é referida. Nada se copia entre empresas: a clínica lê o
 * que o paciente liberou na hora, por {@see LeituraCompartilhada}, e escreve no plano só o FATO do
 * atendimento ({@see self::escreverNoPlano()}). Cada passo grava `np_auditoria` nas duas pontas.
 */
final class Compartilhamentos
{
    /**
     * O profissional aceitou o convite: nasce o compartilhamento com as permissões que o paciente
     * marcou. O convite vira usado na mesma transação (uso único, à prova de corrida).
     */
    public function aceitar(ConviteProfissional $convite, int $destinoBusinessId, int $destinoUserId, int $destinoContactId): Compartilhamento
    {
        return DB::transaction(function () use ($convite, $destinoBusinessId, $destinoUserId, $destinoContactId) {
            $c = ConviteProfissional::withoutGlobalScopes() // SUPERADMIN: o convite mora na empresa do paciente; achado pelo hash do token.
                ->whereKey($convite->id)->lockForUpdate()->first();
            if ($c === null || ! $c->vivo()) {
                throw new RuntimeException('Convite usado, vencido ou revogado.');
            }

            $comp = Compartilhamento::withoutGlobalScopes() // SUPERADMIN: grava na empresa do paciente (a do convite), ordem do titular (ADR 0474 D3).
                ->create(['business_id' => (int) $c->business_id, 'contact_id' => (int) $c->contact_id, 'convite_id' => (int) $c->id,
                    'destino_business_id' => $destinoBusinessId, 'destino_user_id' => $destinoUserId, 'destino_contact_id' => $destinoContactId,
                    'aceito_em' => now()] + Compartilhamento::normalizar((array) $c->permissoes));
            $c->forceFill(['usado_em' => now(), 'compartilhamento_id' => $comp->id])->save();

            $this->auditar($comp, 'convite_profissional_aceito', 'usuario', $destinoUserId, ['convite_id' => (int) $c->id]);

            return $comp;
        });
    }

    /**
     * O paciente muda uma ou mais das 4 permissões. Vale na próxima leitura: a leitura relê a linha.
     *
     * @param  array<string, mixed>  $permissoes
     */
    public function alterar(Compartilhamento $comp, array $permissoes): Compartilhamento
    {
        if (! $comp->vigente()) {
            throw new RuntimeException('Compartilhamento revogado não muda: o paciente convida de novo.');
        }
        $antes = $comp->permissoes();
        $depois = Compartilhamento::normalizar($permissoes, $antes);
        if ($antes === $depois) {
            return $comp;
        }
        $comp->forceFill($depois)->save();
        $this->auditar($comp, 'compartilhamento_alterado', 'paciente', null, ['antes' => $antes, 'depois' => $depois]);

        return $comp;
    }

    /** Revogar tira o acesso na hora. O que a clínica já escreveu no prontuário DELA continua lá (guarda legal). */
    public function revogar(Compartilhamento $comp): Compartilhamento
    {
        if (! $comp->vigente()) {
            return $comp;
        }
        $comp->forceFill(['revogado_em' => now()])->save();
        $this->auditar($comp, 'compartilhamento_revogado', 'paciente', null, []);

        return $comp;
    }

    /**
     * Do paciente, na empresa dele (portal e ficha da associação). Sem leitura de outra empresa.
     *
     * @return Collection<int, Compartilhamento>
     */
    public function doPaciente(int $businessId, int $contactId): Collection
    {
        return Compartilhamento::withoutGlobalScopes() // SUPERADMIN: rota do portal sem sessão; empresa do token explícita.
            ->where('business_id', $businessId)->where('contact_id', $contactId)->orderByDesc('id')->get();
    }

    /** Um compartilhamento do paciente, conferindo empresa e paciente (link de outro paciente → null). */
    public function doPacientePorId(int $businessId, int $contactId, int $id): ?Compartilhamento
    {
        return Compartilhamento::withoutGlobalScopes() // SUPERADMIN: idem; filtra pela empresa e pelo paciente do token.
            ->where('business_id', $businessId)->where('contact_id', $contactId)->whereKey($id)->first();
    }

    /**
     * O compartilhamento vigente que vale para ESTE profissional e ESTE paciente da clínica. É a única
     * leitura do lado da clínica e só devolve a linha cujo destino é a empresa e o usuário dados.
     */
    public function vigenteParaProfissional(int $destinoBusinessId, int $destinoUserId, int $destinoContactId): ?Compartilhamento
    {
        return Compartilhamento::withoutGlobalScopes() // SUPERADMIN: a linha mora na origem; o filtro é o destino da sessão (ADR 0474 D3).
            ->where('destino_business_id', $destinoBusinessId)->where('destino_user_id', $destinoUserId)
            ->where('destino_contact_id', $destinoContactId)->whereNull('revogado_em')->orderByDesc('id')->first();
    }

    /**
     * Indicações recebidas pela clínica (lista de pacientes): só ids LOCAIS e datas saem daqui.
     *
     * @return list<array{id: int, destino_user_id: int, destino_contact_id: int, aceito_em: string, vigente: bool}>
     */
    public function daClinica(int $destinoBusinessId): array
    {
        return Compartilhamento::withoutGlobalScopes() // SUPERADMIN: idem — nenhuma coluna da origem sai daqui.
            ->where('destino_business_id', $destinoBusinessId)->orderByDesc('id')
            ->get(['id', 'destino_user_id', 'destino_contact_id', 'aceito_em', 'revogado_em'])
            ->map(fn (Compartilhamento $c) => ['id' => (int) $c->id, 'destino_user_id' => (int) $c->destino_user_id,
                'destino_contact_id' => (int) $c->destino_contact_id, 'aceito_em' => $c->aceito_em->toDateString(), 'vigente' => $c->revogado_em === null])
            ->values()->all();
    }

    /**
     * A clínica escreve no plano do paciente o FATO do atendimento (data, profissão, título), se o
     * paciente deu `escrever_plano` a este profissional. Sem permissão, nada sai da clínica.
     */
    public function escreverNoPlano(int $destinoBusinessId, int $destinoUserId, int $destinoContactId, string $profissao, string $titulo, Carbon $quando): ?Contribuicao
    {
        $comp = $this->vigenteParaProfissional($destinoBusinessId, $destinoUserId, $destinoContactId);
        if ($comp === null || ! $comp->escrever_plano) {
            return null;
        }
        $contrib = Contribuicao::withoutGlobalScopes() // SUPERADMIN: grava na empresa do paciente, com a permissão dele conferida acima.
            ->create(['business_id' => (int) $comp->business_id, 'compartilhamento_id' => (int) $comp->id, 'contact_id' => (int) $comp->contact_id,
                'tipo' => 'atendimento', 'profissao' => mb_substr($profissao, 0, 30), 'titulo' => mb_substr($titulo, 0, 120), 'ocorrido_em' => $quando->toDateString()]);
        $this->auditar($comp, 'contribuicao', 'usuario', $destinoUserId, ['contribuicao_id' => (int) $contrib->id]);

        return $contrib;
    }

    /**
     * O que os profissionais escreveram no plano do paciente, na empresa do paciente. Só o fato.
     *
     * @return list<array{id: int, compartilhamento_id: int, profissao: string, titulo: string, ocorrido_em: string}>
     */
    public function contribuicoes(int $businessId, int $contactId): array
    {
        return Contribuicao::withoutGlobalScopes() // SUPERADMIN: empresa do paciente explícita.
            ->where('business_id', $businessId)->where('contact_id', $contactId)->orderByDesc('ocorrido_em')->orderByDesc('id')
            ->get(['id', 'compartilhamento_id', 'profissao', 'titulo', 'ocorrido_em'])
            ->map(fn (Contribuicao $c) => ['id' => (int) $c->id, 'compartilhamento_id' => (int) $c->compartilhamento_id,
                'profissao' => (string) $c->profissao, 'titulo' => (string) $c->titulo, 'ocorrido_em' => $c->ocorrido_em->toDateString()])
            ->values()->all();
    }

    /**
     * Quem abriu o quê, para o paciente ver (privacidade visível). Lê só a auditoria da empresa dele.
     *
     * @return list<array{quando: string, evento: string, secao: ?string}>
     */
    public function acessos(Compartilhamento $comp, int $limite = 20): array
    {
        return Auditoria::withoutGlobalScopes() // SUPERADMIN: auditoria da empresa do paciente; filtrada pelo compartilhamento.
            ->where('business_id', (int) $comp->business_id)->where('referencia_tipo', 'np_compartilhamentos')
            ->where('referencia_id', (int) $comp->id)->orderByDesc('id')->limit($limite)->get(['evento', 'detalhes', 'created_at'])
            ->map(fn (Auditoria $a) => ['quando' => $a->created_at->toIso8601String(), 'evento' => (string) $a->evento,
                'secao' => isset($a->detalhes['secao']) ? (string) $a->detalhes['secao'] : null])
            ->values()->all();
    }

    /**
     * Auditoria nas DUAS pontas: na empresa do paciente (o paciente vê) e na clínica.
     *
     * @param  array<string, mixed>  $detalhes
     */
    public function auditar(Compartilhamento $comp, string $evento, string $ator, ?int $userId, array $detalhes): void
    {
        $base = ['evento' => $evento, 'ator' => $ator, 'referencia_tipo' => 'np_compartilhamentos', 'referencia_id' => (int) $comp->id];
        Auditoria::create($base + ['business_id' => (int) $comp->business_id, 'user_id' => null,
            'detalhes' => $detalhes + ['contact_id' => (int) $comp->contact_id, 'destino_business_id' => (int) $comp->destino_business_id]]);
        Auditoria::create($base + ['business_id' => (int) $comp->destino_business_id, 'user_id' => $userId,
            'detalhes' => $detalhes + ['contact_id' => (int) $comp->destino_contact_id]]);
    }
}