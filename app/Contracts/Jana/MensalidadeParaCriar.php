<?php

declare(strict_types=1);

namespace App\Contracts\Jana;

use Illuminate\Contracts\Auth\Access\Authorizable;

/**
 * A mensalidade pedida na conversa ("cria a mensalidade do cliente X de 150 todo dia 10 com nota de serviço 17.14"):
 * o módulo dono guarda a assinatura como RASCUNHO, que abre preenchida na tela dele ao lado da conversa
 * (UC-JUNICA-83). Mesmo molde do {@see NotaParaLancar}.
 *
 * O que toda implementação garante:
 *  - SÓ A EMPRESA PEDIDA (Tier 0, ADR 0093): `$businessId` e a pessoa vêm da sessão; o cliente é achado pelo nome
 *    só nesta empresa. Nome que não acha ou que acha mais de um volta como pergunta, sem rascunho.
 *  - A MESMA PERMISSÃO e a MESMA REGRA da tela de assinatura: o que a tela recusaria volta como pergunta.
 *  - NÃO GRAVA A ASSINATURA: guarda o rascunho e devolve o `tipo` e o `id` da {@see FichaAoLado} dele. A assinatura
 *    só existe depois do Salvar da tela, pelo caminho de sempre, que valida tudo de novo.
 *  - NADA SAI DA EMPRESA: não cobra, não emite nota, não manda mensagem.
 *
 * Sem o módulo dono, nada é ligado e a Jana não oferece criar mensalidade.
 *
 * @phpstan-type PedidoDeMensalidade array{cliente: string, valor: float|int|string|null, dia: int|string|null, ciclo?: string|null, forma_pagamento?: string|null, descricao?: string|null, nota?: array{tipo?: string|null, servico?: string|null, descricao?: string|null}|null}
 */
interface MensalidadeParaCriar
{
    /** A pessoa pode criar assinatura nesta empresa? */
    public function disponivelPara(Authorizable $usuario, int $businessId): bool;

    /**
     * Guarda o rascunho da assinatura com o que a pessoa falou.
     *
     * @param  PedidoDeMensalidade  $pedido
     * `aviso`: o que a Jana precisa dizer antes de a pessoa salvar (ex.: a data mudou porque o mês já foi cobrado).
     *
     * @return array{ok: true, tipo: string, id: int, resumo: list<string>, aviso?: string}|array{ok: false, pergunta: string}
     */
    public function guardar(Authorizable $usuario, int $businessId, array $pedido): array;
}
