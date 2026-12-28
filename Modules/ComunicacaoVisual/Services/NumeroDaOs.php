<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

/** O número da OS numa frase. A numeração já sai como "OS-2026-00001"; escrever "OS" antes daria "OS OS-2026-00001". */
final class NumeroDaOs
{
    /** "OS-2026-00001" fica como está; "123" vira "OS 123". O mesmo que `comPrefixo` faz nas telas. */
    public static function com(int|string|null $numero): string
    {
        $numero = trim((string) $numero);

        return preg_match('/^OS\b/i', $numero) === 1 ? $numero : "OS {$numero}";
    }
}
