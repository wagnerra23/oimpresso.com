<?php

declare(strict_types=1);

namespace App\Contracts\Motor;

use Carbon\CarbonImmutable;

/**
 * Um módulo conta ao gerente (o motor da Forja) os fatos dele que pedem atenção, sem a Forja ler
 * as tabelas do módulo (onda D, "o gerente passa a ver a empresa inteira").
 *
 * Por que existe: a catraca de acoplamento (catalog-graph) reprova `DB::table` de um módulo na
 * tabela de outro. Aqui o dono da tabela lê os próprios dados e entrega fatos prontos; a Forja só
 * transforma os fatos em cartões (título, urgência, R$ em jogo) e mede o resultado pelo mesmo
 * módulo. O módulo depende do núcleo (`app/`), nunca da Forja.
 *
 * Cada módulo implementa uma classe por sinal e a marca com a tag {@see self::TAG} no próprio
 * ServiceProvider. Sem o módulo ligado, a tag não traz o sinal e a fonte do motor fica vazia.
 *
 * O que toda implementação garante:
 *  - SÓ LEITURA: nunca grava, envia ou muda nada.
 *  - SÓ A EMPRESA PEDIDA: `businessId` entra em toda consulta (Tier 0, ADR 0093). O motor roda
 *    no CLI, sem sessão: nada de escopo global por sessão nem `auth()`.
 *  - DETERMINÍSTICA: a mesma entrada dá os mesmos fatos, na mesma ordem (ordenados pela referência).
 *  - TABELA AUSENTE = lista vazia ou null, nunca exceção.
 *
 * @phpstan-type Fato array{
 *     referencia: string,
 *     dados: array<string, mixed>
 * }
 */
interface SinaisDoModulo
{
    public const TAG = 'motor.sinais-do-modulo';

    /** Nome estável do sinal, em snake_case. Ex.: `contas_a_pagar_vencendo`. */
    public function sinal(): string;

    /**
     * Os fatos de hoje que pedem atenção. `referencia` identifica o fato dentro do sinal
     * (ex.: `titulo:123`) e volta em {@see self::situacao()} para medir o resultado.
     *
     * @param  array<string, scalar|null>  $parametros  limites vindos da configuração do motor (dias, quantidades)
     * @return list<Fato>
     */
    public function fatos(int $businessId, CarbonImmutable $hoje, array $parametros = []): array;

    /**
     * Como o fato está agora, para o motor medir se a tarefa rendeu. `null` = não dá para medir
     * (fato apagado de um jeito que não diz nada, ou módulo sem a tabela).
     *
     * @return array<string, mixed>|null
     */
    public function situacao(int $businessId, string $referencia, CarbonImmutable $hoje): ?array;
}
