<?php

namespace Modules\NucleoPaciente\Support;

use InvalidArgumentException;
use Modules\NucleoPaciente\Contracts\AdaptadorFhir;

/** Confere que o recurso saído de um adaptador respeita o contrato (ADR 0459 D4). */
final class ConferenciaRecurso
{
    /** Chaves internas que nunca podem vazar no pacote (o destino não conhece ids de outra empresa). */
    private const PROIBIDAS = ['business_id', 'user_id', 'paciente_id'];

    /** @param array<string, mixed> $recurso */
    public static function conferir(AdaptadorFhir $adaptador, array $recurso): void
    {
        $tipo = $adaptador->tipoRecurso();
        if (! in_array($tipo, AdaptadorFhir::TIPOS, true)) {
            throw new InvalidArgumentException("Tipo de recurso fora da ADR 0459 D4: {$tipo}.");
        }
        if (($recurso['resourceType'] ?? null) !== $tipo) {
            throw new InvalidArgumentException("O adaptador de {$tipo} devolveu outro resourceType.");
        }
        if (! is_string($recurso['id'] ?? null) || $recurso['id'] === '') {
            throw new InvalidArgumentException("Recurso {$tipo} sem id.");
        }
        foreach (self::PROIBIDAS as $chave) {
            if (array_key_exists($chave, $recurso)) {
                throw new InvalidArgumentException("Recurso {$tipo} traz chave interna: {$chave}.");
            }
        }
    }
}
