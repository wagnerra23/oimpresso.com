<?php

declare(strict_types=1);

namespace App\Contracts\Motor;

/**
 * Guarda em Artefatos o que a Jana montou na resposta da conversa (UC-JUNICA-63): a pessoa pediu
 * para fazer, montar ou preparar um arquivo (relatório, tabela, lista, texto) e a resposta traz
 * tabela ou texto. Pergunta comum e orçamento (que abre a calculadora) não entram.
 *
 * - SÓ A PRÓPRIA EMPRESA: `businessId` vem do chamador (a conversa), e entra em toda escrita (ADR 0093).
 * - Quem chama garante que a pessoa é o dono: Artefatos é só do dono nesta etapa.
 * - Uma vez por mensagem: chamar de novo com a mesma mensagem devolve o mesmo arquivo.
 *
 * A Forja implementa e registra no próprio ServiceProvider. Sem ela vale
 * {@see Nulo\SemArtefatosDaConversa}: nada é guardado.
 */
interface ArtefatosDaConversa
{
    /** @return array{id: int, titulo: string}|null o arquivo guardado, ou null quando a resposta não é arquivo */
    public function guardar(int $businessId, int $userId, int $mensagemId, string $pedido, string $resposta): ?array;
}
