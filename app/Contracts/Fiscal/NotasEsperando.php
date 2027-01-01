<?php

declare(strict_types=1);

namespace App\Contracts\Fiscal;

use App\User;

/**
 * As notas paradas à espera da pessoa, para o menu pôr o número ao lado do assunto (UC-SHELL-44).
 *
 * Quem implementa é `Modules\Fiscal\Services\NotasEsperandoAPessoa`, ligado pelo FiscalServiceProvider. Sem o módulo, a
 * interface não está ligada: quem consome confere `app()->bound(NotasEsperando::class)`.
 */
interface NotasEsperando
{
    /** @return array<string, int> endereço da aba => quantas notas, só do que a pessoa pode abrir */
    public function daPessoa(User $pessoa, int $empresa): array;
}
