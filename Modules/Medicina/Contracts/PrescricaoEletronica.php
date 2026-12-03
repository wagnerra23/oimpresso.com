<?php

declare(strict_types=1);

namespace Modules\Medicina\Contracts;

/**
 * Ponto de integração da receita eletrônica (US-MED-002 · ADR 0461 D6). PLANEJADO, sem
 * implementação: o Medicina não tem prescritor próprio, a receita sai pela Memed embutida.
 *
 * Quem implementar a US-MED-002 liga um adaptador da Memed a esta interface no provider do
 * módulo (`app()->bind(PrescricaoEletronica::class, ...)`), atrás de `medicina.memed.habilitado`.
 * Enquanto `app()->bound()` for falso, o prontuário mostra "Receita pela Memed — em breve" e o
 * médico registra o que está em uso na lista de medicamentos, à mão.
 *
 * Regras que a implementação herda:
 *  - nenhum cálculo de dose no oimpresso (a Memed é a prescritora);
 *  - a receita volta como medicamento em uso com `origem = memed` e o id externo dela, nunca
 *    como texto editável;
 *  - `business_id` é argumento explícito (ADR 0093): o adaptador roda fora da sessão.
 */
interface PrescricaoEletronica
{
    /**
     * Abre a prescrição para o médico e o paciente dados e devolve o que o front precisa para
     * embutir o prescritor (token de sessão do parceiro e endereço do script).
     *
     * @return array{token: string, script_url: string}
     */
    public function iniciar(int $businessId, int $medicoId, int $pacienteId): array;

    /**
     * Medicamentos de uma prescrição concluída, para entrarem na lista "em uso".
     *
     * @return list<array{nome: string, posologia: string, prescricao_externa_id: string}>
     */
    public function itensDaPrescricao(int $businessId, string $prescricaoExternaId): array;
}
