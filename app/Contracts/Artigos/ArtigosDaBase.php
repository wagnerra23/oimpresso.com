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

    /**
     * O que o assistente pode dizer: só artigo liberado ao cliente e que tenha a ver com o texto.
     *
     * @return list<array{id: int, titulo: string, resumo: string, texto: string, revisado_em: ?string}>
     */
    public function paraOCliente(int $businessId, string $texto, int $limite = 3): array;

    /**
     * Artigo aprovado que ninguém confere há `$meses`, do mais antigo ao mais novo.
     *
     * @return list<array{id: int, titulo: string, desde: string, autor_id: ?int}>
     */
    public function paraRever(int $businessId, int $meses, int $limite = 100): array;

    /** Alguém leu e o artigo continua certo. @return bool falso se não é um artigo desta empresa */
    public function conferir(int $businessId, int $id): bool;

    /** @return array{id: int, titulo: string, resumo: string, texto: string, revisado_em: ?string}|null */
    public function publico(int $businessId, int $id): ?array;

    /** Rascunho: ninguém o vê como resposta até alguém aprovar. @return int o id do artigo */
    public function rascunhar(int $businessId, string $titulo, string $texto, int $autorId): int;
}
