<?php

declare(strict_types=1);

namespace Modules\Medicina\Contracts;

/**
 * Ponto de integração da receita eletrônica (US-MED-002 · ADR 0461 D6). O Medicina não tem
 * prescritor próprio: a receita sai pela Memed embutida, e o `ReceitaController` usa esta interface.
 *
 * O adaptador real da Memed liga-se aqui no provider do módulo (`app()->bind(PrescricaoEletronica::class, ...)`),
 * atrás de `medicina.memed.habilitado`. Em 2026-12-08 ele ainda não existia (aguarda o contrato e a
 * confirmação do SNCR); sem ele, as rotas de receita respondem 404 e o prontuário mostra "em breve".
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
