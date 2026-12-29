<?php

declare(strict_types=1);

namespace App\Contracts\Jana;

use Illuminate\Contracts\Auth\Access\Authorizable;

/**
 * Foto de nota (RUNBOOK-tela-unica §4 etapa 7 · UC-JUNICA-65): a pessoa manda a foto, a Jana lê e o módulo
 * dono guarda a conta a pagar como RASCUNHO, que abre preenchida ao lado da conversa.
 *
 * O que toda implementação garante:
 *  - SÓ A EMPRESA PEDIDA (Tier 0, ADR 0093): `$businessId` e a pessoa vêm da sessão, nunca da foto.
 *  - A MESMA PERMISSÃO da tela de lançamento.
 *  - NÃO GRAVA A CONTA: guarda o rascunho e devolve o `tipo` e o `id` da {@see FichaAoLado} dele. A conta só
 *    existe depois do Salvar da tela, pelo caminho de sempre, que valida tudo de novo.
 *  - NADA SAI DA EMPRESA: não manda mensagem nem e-mail a ninguém.
 *
 * Sem o módulo dono, nada é ligado e a Jana não oferece a foto.
 *
 * @phpstan-type NotaLida array{fornecedor: string|null, numero: string|null, emissao: string|null, vencimento: string|null, valor_total: float|null, descricao: string|null}
 */
interface NotaParaLancar
{
    /** A pessoa pode lançar uma conta a pagar nesta empresa? */
    public function disponivelPara(Authorizable $usuario, int $businessId): bool;

    /**
     * Guarda o rascunho da conta a pagar com o que foi lido da nota.
     *
     * @param  NotaLida  $nota
     * @return array{ok: true, tipo: string, id: int}|array{ok: false, erro: string}
     */
    public function guardar(Authorizable $usuario, int $businessId, array $nota): array;
}
