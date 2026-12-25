<?php

declare(strict_types=1);

namespace App\Contracts\Privacidade;

/** Cada módulo entrega o que guarda da pessoa quando ela pede uma cópia (LGPD, art. 18 e 19). Só lê. */
interface MostraDadosDaPessoa
{
    public const ETIQUETA = 'privacidade.mostra_dados';

    /** @return array<string, array{colunas: list<string>, linhas: iterable<int, list<mixed>>}> nome do arquivo => conteúdo */
    public function mostrar(int $businessId, int $contactId): array;
}
