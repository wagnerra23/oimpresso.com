<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente\TrabalhoLongo;

use Carbon\CarbonImmutable;

/**
 * Uma ferramenta de LEITURA do trabalhador do gerente (US-FORJA-017): lê dados da própria empresa
 * e devolve já formatado, do jeito que o dono lê (R$ com duas casas, datas dd/mm/aaaa).
 *
 * Contrato de casa:
 * - Só lê. Nada grava, nada envia, nada sai da empresa. Sem internet.
 * - `business_id` vem do trabalho, nunca dos argumentos (que a IA pode ter escrito), e entra em
 *   TODA consulta (roda na fila, sem sessão; ADR 0093).
 * - Os argumentos já chegam conferidos pela {@see CaixaDeFerramentas} (tipo, faixa, tamanho).
 *   Texto livre (nome de produto) nunca entra em SQL: o filtro é feito em PHP.
 * - Reaproveita as fontes e coletores do motor (as mesmas que o MCP de negócio lê): os números
 *   batem com a tela do motor e com o que o dono vê pelo Claude.
 * - Todo número que o resultado final citar precisa estar no texto que a ferramenta devolveu
 *   (`resumo`, `linhas`, `parametros`): é a conferência de números do trabalhador.
 */
interface FerramentaDeLeitura
{
    /** Nome curto, único (vai para a IA e fica gravado no passo). Ex.: `clientes_parados`. */
    public function nome(): string;

    /** Uma frase do que a ferramenta lê, para o dono ("de onde veio") e para a IA escolher. */
    public function descricao(): string;

    /**
     * Argumentos aceitos. `tipo`: inteiro | texto. Inteiro com `min`/`max`; texto com `max` (caracteres).
     *
     * @return array<string, array{tipo: string, padrao: int|string, min?: int, max?: int, descricao: string}>
     */
    public function parametros(): array;

    /**
     * O passo como aparece na tarefa, no infinitivo: "Levantar os clientes sem comprar há mais de 90 dias".
     *
     * @param  array<string, int|string>  $args
     */
    public function passo(array $args): string;

    /**
     * @param  array<string, int|string>  $args
     * @return array{resumo: string, colunas: list<string>, linhas: list<list<string>>, chaves: list<string|null>, de_onde: string}
     *   `chaves`: uma por linha (ex.: `cliente:10`), para a ação sugerida achar a linha; null = sem ação.
     */
    public function ler(int $businessId, array $args, CarbonImmutable $hoje): array;
}
