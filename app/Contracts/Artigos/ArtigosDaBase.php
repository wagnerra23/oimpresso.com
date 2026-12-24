<?php

declare(strict_types=1);

namespace App\Contracts\Artigos;

use App\User;

/**
 * Artigos da base de conhecimento da empresa, para quem está fora do módulo KB (o atendimento). Só
 * artigo aprovado (situação `ok`) e, quando há pessoa, só o que ela pode ver. Empresa sempre explícita.
 */
interface ArtigosDaBase
{
    /** Etiqueta que libera o artigo para o cliente ler sem entrar no sistema. */
    public const PUBLICO = 'publico';

    /** @return list<array{id: int, titulo: string, resumo: string, texto: string, revisado_em: ?string}> do mais parecido ao menos */
    public function procurar(int $businessId, string $texto, ?User $para = null, int $limite = 5, bool $soPublicos = false): array;

    /** @return array{id: int, titulo: string, resumo: string, texto: string, revisado_em: ?string}|null */
    public function publico(int $businessId, int $id): ?array;

    /** Rascunho: ninguém o vê como resposta até alguém aprovar. @return int o id do artigo */
    public function rascunhar(int $businessId, string $titulo, string $texto, int $autorId): int;
}
