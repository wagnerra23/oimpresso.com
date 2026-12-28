<?php

declare(strict_types=1);

namespace App\Contracts\Crm;

/**
 * O contato do site do oimpresso vira negócio no funil (US-CRM-096).
 *
 * Quem consome é o Cms (`CmsLeadService`); quem implementa é o Crm, dono de `crm_deals`. Sem o módulo
 * Crm a interface não está ligada: confira `app()->bound(RecebeContatoDoSite::class)` e siga só com o
 * e-mail. A empresa nunca vem do visitante (ADR 0093): sai do formulário configurado no servidor.
 */
interface RecebeContatoDoSite
{
    /**
     * @param  array{name: string, email?: ?string, mobile?: ?string, message?: ?string}  $contato
     * @return bool true só quando o negócio ficou gravado; false quando a ligação não está configurada
     */
    public function receber(array $contato): bool;
}
