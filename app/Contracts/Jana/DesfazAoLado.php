<?php

declare(strict_types=1);

namespace App\Contracts\Jana;

use Illuminate\Contracts\Auth\Access\Authorizable;

/**
 * O módulo sabe voltar o que a pessoa salvou a partir de um rascunho da Jana (UC-JUNICA-38). Par do
 * {@see PreencheAoLado}: o mesmo `tipo`. Com ele, o "Desfazer" aparece também na conversa, e não só na
 * tela onde o Salvar foi feito.
 *
 * Uma classe por tipo de registro, marcada com {@see self::TAG} no ServiceProvider do módulo dono.
 *
 * O que toda implementação garante:
 *  - SÓ A EMPRESA PEDIDA: `$businessId` entra na consulta (Tier 0, ADR 0093).
 *  - A MESMA PERMISSÃO e a MESMA REGRA do desfazer da tela do módulo: um caminho só, as duas portas.
 *  - SÓ O QUE O RASCUNHO GUARDOU EM `volta`, da mesma pessoa, dentro do tempo, uma vez
 *    ({@see \App\Services\Jana\RascunhosAoLado::paraDesfazer}). Mudou de novo depois do Salvar: não desfaz.
 *  - Não mexe em valor nem em estoque.
 */
interface DesfazAoLado
{
    public const TAG = 'jana.desfaz-ao-lado';

    /** O mesmo `tipo` do {@see PreencheAoLado} e da {@see FichaAoLado} do registro. */
    public function tipo(): string;

    /**
     * O texto do botão, a partir do que o rascunho guardou. Ex.: "Desfazer: o prazo volta para 20/12/2026".
     *
     * @param  array<string, mixed>  $volta
     */
    public function rotulo(array $volta): string;

    /**
     * Volta o que foi salvo. `status` é o da resposta HTTP quando não dá: 410 passou o tempo ou já foi
     * desfeito, 409 o registro mudou depois do Salvar, 422 a regra do módulo não deixa mais mudar.
     *
     * @return array{ok: true, mensagem: string}|array{ok: false, erro: string, status: int}
     */
    public function desfazer(Authorizable $usuario, int $businessId, int $rascunhoId, int $registroId): array;
}
