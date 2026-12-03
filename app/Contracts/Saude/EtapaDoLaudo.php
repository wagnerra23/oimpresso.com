<?php

declare(strict_types=1);

namespace App\Contracts\Saude;

/**
 * Etapa do laudo da pessoa, vista de fora de quem a guarda (E1 · ADR 0478).
 *
 * Quem guarda a etapa é o Modules/Associacoes (pedido da carteirinha, etapas 1 a 6 do
 * `PedidoDeCarteirinha`). Quem sabe que a consulta aconteceu é o Fisio, e quem sabe que o laudo
 * ficou pronto é o ServicoSocial. Os dois avisam por este contrato, sem importar o módulo da
 * associação. O núcleo liga {@see Nulo\SemEtapaDoLaudo} como padrão (`bindIf` no AppServiceProvider)
 * e o Associacoes troca pela real; quem consome só resolve `app(EtapaDoLaudo::class)`.
 *
 * Multi-tenant Tier 0 (ADR 0093): `businessId` é argumento explícito. A implementação só mexe na
 * pessoa daquela empresa. Quando a clínica e a associação são empresas diferentes, o vínculo entre
 * as duas fichas vem do compartilhamento autorizado (PR C4); até lá a implementação só avança a
 * etapa quando a pessoa está na mesma empresa.
 *
 * Nunca recua etapa e nunca cria pedido: só avança um pedido que a associação já abriu.
 */
interface EtapaDoLaudo
{
    /** Consulta realizada: o pedido vai para "Avaliação biopsicossocial" se ainda estava antes dela. */
    public function consultaRealizada(int $businessId, int $contactId): bool;

    /** Laudo conjunto assinado por todos: o pedido vai para "Laudo pronto" se ainda estava antes. */
    public function laudoPronto(int $businessId, int $contactId): bool;
}
