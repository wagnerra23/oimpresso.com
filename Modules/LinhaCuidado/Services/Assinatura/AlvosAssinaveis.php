<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Services\Assinatura;

use InvalidArgumentException;
use Modules\LinhaCuidado\Contracts\DocumentoAssinavel;

/**
 * Registro dos documentos clínicos assináveis (US-LC-018 · ADR 0472). Cada módulo dono registra o
 * seu no boot do provider — `nutricao-registro`, `medicina-registro`, `servicosocial-laudo` — e o
 * serviço único de assinatura chama o dono para montar o documento e conferir o alcance.
 */
class AlvosAssinaveis
{
    /** @var array<string, class-string<DocumentoAssinavel>> */
    private array $alvos = [];

    /** @param class-string<DocumentoAssinavel> $classe */
    public function registrar(string $alvo, string $classe): void
    {
        if (! preg_match('/^[a-z]+-[a-z]+$/', $alvo)) {
            throw new InvalidArgumentException("Alvo de assinatura inválido: {$alvo}");
        }
        $this->alvos[$alvo] = $classe;
    }

    public function existe(string $alvo): bool
    {
        return isset($this->alvos[$alvo]);
    }

    public function resolver(string $alvo): DocumentoAssinavel
    {
        abort_unless($this->existe($alvo), 404);

        return app($this->alvos[$alvo]);
    }

    /** @return list<string> */
    public function nomes(): array
    {
        return array_keys($this->alvos);
    }
}