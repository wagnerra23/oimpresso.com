<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Support;

use Modules\NucleoPaciente\Contracts\FonteDoPaciente;
use Modules\NucleoPaciente\Entities\Compartilhamento;

/**
 * Único ponto em que a clínica LÊ dado da empresa do paciente (PR C4 · ADR 0474 D4 · C4-03/04/11).
 *
 * Cada leitura relê o compartilhamento no banco (nada de cache): revogado, de outro profissional,
 * de outra clínica ou sem a permissão da seção → null, e nada da origem é lido. Com a permissão, a
 * seção vem em FHIR R4, montada na hora pelo dono do dado ({@see FonteDoPaciente}) ou, para a
 * evolução da equipe, pelo próprio núcleo a partir de `np_contribuicoes` (só fatos, nunca texto
 * clínico nem nota privada). Toda leitura grava `leitura_compartilhada` nas duas pontas.
 */
final class LeituraCompartilhada
{
    /** Seção → permissão do paciente que a abre. */
    public const SECOES = ['documentos' => 'ver_documentos', 'etapas' => 'ver_etapas', 'evolucao' => 'ver_evolucao'];

    public function __construct(private readonly Compartilhamentos $compartilhamentos) {}

    /**
     * @return list<array<string, mixed>>|null  recursos FHIR, ou null quando o paciente não liberou
     */
    public function ler(int $destinoBusinessId, int $destinoUserId, int $destinoContactId, string $secao): ?array
    {
        $permissao = self::SECOES[$secao] ?? null;
        $comp = $this->compartilhamentos->vigenteParaProfissional($destinoBusinessId, $destinoUserId, $destinoContactId);
        if ($permissao === null || $comp === null || ! (bool) $comp->getAttribute($permissao)) {
            return null;
        }

        $recursos = match ($secao) {
            'etapas' => $this->fonte()?->etapas((int) $comp->business_id, (int) $comp->contact_id) ?? [],
            'documentos' => $this->fonte()?->documentos((int) $comp->business_id, (int) $comp->contact_id) ?? [],
            default => $this->evolucao($comp),
        };
        $this->compartilhamentos->auditar($comp, 'leitura_compartilhada', 'usuario', $destinoUserId, ['secao' => $secao, 'itens' => count($recursos)]);

        return $recursos;
    }

    /**
     * O que este profissional pode ver deste paciente, seção por seção (null = não liberado).
     *
     * @return array{compartilhamento: array{id: int, permissoes: array<string, bool>, aceito_em: string}|null, secoes: array<string, list<array<string, mixed>>|null>}
     */
    public function painel(int $destinoBusinessId, int $destinoUserId, int $destinoContactId): array
    {
        $comp = $this->compartilhamentos->vigenteParaProfissional($destinoBusinessId, $destinoUserId, $destinoContactId);
        $secoes = [];
        foreach (array_keys(self::SECOES) as $s) {
            $secoes[$s] = $comp === null ? null : $this->ler($destinoBusinessId, $destinoUserId, $destinoContactId, $s);
        }

        return [
            'compartilhamento' => $comp === null ? null : ['id' => (int) $comp->id, 'permissoes' => $comp->permissoes(), 'aceito_em' => $comp->aceito_em->toDateString()],
            'secoes' => $secoes,
        ];
    }

    /** @return list<array<string, mixed>> Encounter FHIR, um por atendimento escrito no plano por qualquer profissional do paciente */
    private function evolucao(Compartilhamento $comp): array
    {
        $saida = [];
        foreach ($this->compartilhamentos->contribuicoes((int) $comp->business_id, (int) $comp->contact_id) as $c) {
            $saida[] = [
                'resourceType' => 'Encounter',
                'id' => 'np-contribuicao-'.$c['id'],
                'status' => 'finished',
                'class' => ['system' => 'http://terminology.hl7.org/CodeSystem/v3-ActCode', 'code' => 'AMB'],
                'serviceType' => ['text' => $c['profissao']],
                'period' => ['start' => $c['ocorrido_em']],
                'reasonCode' => [['text' => $c['titulo']]],
            ];
        }

        return $saida;
    }

    private function fonte(): ?FonteDoPaciente
    {
        return app()->bound(FonteDoPaciente::class) ? app(FonteDoPaciente::class) : null;
    }
}