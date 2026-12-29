<?php

declare(strict_types=1);

namespace App\Contracts\Fiscal;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * O imposto que está nas notas, visto pelo relatório do núcleo (US-REL-002). Quem lê as notas é o Modules/Fiscal, ligado pelo
 * FiscalServiceProvider: o núcleo não importa classe de módulo.
 *
 * Tier 0 (ADR 0093): a empresa é argumento, e quem implementa filtra por ela.
 */
interface ImpostosDasNotas
{
    /** @return list<array{id: string, nome: string}> */
    public static function colunas(): array;

    /**
     * @param  array{location_id: string, contact_id: string, start_date: string, end_date: string}  $filtros
     * @param  list<int>|null  $locais  as lojas da pessoa; nulo = todas
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function pagina(int $businessId, bool $entrada, array $filtros, ?array $locais, int $porPagina = 25): LengthAwarePaginator;

    /**
     * Todas as linhas, para o arquivo.
     *
     * @param  array{location_id: string, contact_id: string, start_date: string, end_date: string}  $filtros
     * @param  list<int>|null  $locais
     * @return Collection<int, array<string, mixed>>
     */
    public function todas(int $businessId, bool $entrada, array $filtros, ?array $locais): Collection;
}
