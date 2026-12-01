<?php

namespace Modules\LinhaCuidado\Services;

use Modules\LinhaCuidado\Entities\Linha;

/**
 * Linhas de cuidado da empresa (US-LC-001). Fibromialgia é a 1ª: nasce para a empresa na primeira
 * vez que alguém abre o módulo — sem seed manual e sem if de empresa no código.
 */
class LinhasDeCuidado
{
    public const PRIMEIRA = 'fibromialgia';

    public function garantir(int $businessId, string $codigo = self::PRIMEIRA): Linha
    {
        $nome = (string) config("linhacuidado.linhas.{$codigo}", $codigo);

        return Linha::query()->firstOrCreate(
            ['business_id' => $businessId, 'codigo' => $codigo],
            ['nome' => $nome],
        );
    }
}
