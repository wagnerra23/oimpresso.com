<?php

declare(strict_types=1);

namespace App\Contracts\Producao;

/**
 * O arranjo que o PCP aceitou para juntar peças de várias OS na bobina, visto por quem confirma o metro real
 * (Comunicação Visual, US-COMVIS-086). Quem implementa é `Modules\Producao\Services\ArranjosDaBobinaService`, ligado pelo
 * ProducaoServiceProvider. Sem o módulo a interface não está ligada: quem consome confere `app()->bound()`. Só leitura.
 */
interface ArranjosDaBobina
{
    /**
     * O arranjo aceito mais recente em que a OS está, para o material. Tier 0: só da empresa `$businessId`.
     *
     * @return array{id: int, os: array<int, float>}|null os = id da OS => metros previstos para ela
     */
    public function daOs(int $businessId, int $osId, int $materialId): ?array;
}
