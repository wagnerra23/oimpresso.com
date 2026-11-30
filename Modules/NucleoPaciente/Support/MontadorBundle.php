<?php

namespace Modules\NucleoPaciente\Support;

use DateTimeInterface;
use Modules\NucleoPaciente\Contracts\AdaptadorFhir;

/**
 * Monta o `Bundle` FHIR R4 (type `collection`) de UM paciente de UMA empresa, chamando os
 * adaptadores do módulo dono do dado (ADR 0459 D4/D7). Cada recurso passa por ConferenciaRecurso
 * antes de entrar. Não lê banco por conta própria e não interpreta dado (D8).
 */
final class MontadorBundle
{
    /**
     * @param  list<AdaptadorFhir>  $adaptadores
     * @return array<string, mixed>
     */
    public static function montar(array $adaptadores, int $businessId, int $pacienteId, ?DateTimeInterface $de = null, ?DateTimeInterface $ate = null): array
    {
        $entradas = [];
        foreach ($adaptadores as $adaptador) {
            foreach ($adaptador->registros($businessId, $pacienteId, $de, $ate) as $registro) {
                $recurso = $adaptador->paraFhir($registro);
                ConferenciaRecurso::conferir($adaptador, $recurso);
                $entradas[] = ['resource' => $recurso];
            }
        }

        return [
            'resourceType' => 'Bundle',
            'type' => 'collection',
            'timestamp' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
            'entry' => $entradas,
        ];
    }

    /** @param array<string, mixed> $bundle */
    public static function tipos(array $bundle): array
    {
        return array_values(array_unique(array_map(static fn (array $e) => $e['resource']['resourceType'], $bundle['entry'])));
    }
}
