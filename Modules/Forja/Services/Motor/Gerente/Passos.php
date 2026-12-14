<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Trabalho;

/**
 * Os passos de uma tarefa do gerente e o estado que sai deles. Puro PHP.
 *
 * Passo: `chave`, `texto` (o que é, no imperativo), `quem` (gerente | dono), `estado`
 * (a_fazer | feito | parado), `detalhe` (como está agora), `resultado` (quando feito), `motivo`
 * (quando parado), `cartoes` (ids dos cartões que o passo gerou ou espera) e `feito_em` (ISO).
 *
 * Estado do trabalho, pelo primeiro passo ainda não feito:
 * - nenhum → `feito`, com o resultado do último passo que tem resultado;
 * - parado → `parado`, com o motivo do passo;
 * - do dono → `precisa_de_voce`, a próxima ação é o passo;
 * - do gerente → `trabalhando`.
 */
final class Passos
{
    public const GERENTE = 'gerente';
    public const DONO = 'dono';

    public const A_FAZER = 'a_fazer';
    public const FEITO = 'feito';
    public const PARADO = 'parado';

    /** @return array<string, mixed> */
    public static function novo(string $chave, string $texto, string $quem): array
    {
        return ['chave' => $chave, 'texto' => $texto, 'quem' => $quem, 'estado' => self::A_FAZER, 'detalhe' => null, 'resultado' => null, 'motivo' => null, 'cartoes' => [], 'feito_em' => null];
    }

    /**
     * Índice do primeiro passo ainda não feito; null = todos feitos.
     *
     * @param  list<array<string, mixed>>  $passos
     */
    public static function atual(array $passos): ?int
    {
        foreach ($passos as $i => $p) {
            if (($p['estado'] ?? self::A_FAZER) !== self::FEITO) {
                return $i;
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $passos
     * @param  list<int>|null  $cartoes
     * @return list<array<string, mixed>>
     */
    public static function feito(array $passos, int $i, ?string $resultado, ?array $cartoes = null, ?CarbonImmutable $quando = null): array
    {
        $passos[$i]['estado'] = self::FEITO;
        $passos[$i]['resultado'] = $resultado;
        $passos[$i]['motivo'] = null;
        $passos[$i]['detalhe'] = null;
        $passos[$i]['feito_em'] = ($quando ?? CarbonImmutable::now())->toIso8601String();
        if ($cartoes !== null) {
            $passos[$i]['cartoes'] = array_values(array_unique(array_map('intval', $cartoes)));
        }

        return $passos;
    }

    /**
     * @param  list<array<string, mixed>>  $passos
     * @return list<array<string, mixed>>
     */
    public static function parado(array $passos, int $i, string $motivo): array
    {
        $passos[$i]['estado'] = self::PARADO;
        $passos[$i]['motivo'] = $motivo;

        return $passos;
    }

    /**
     * @param  list<array<string, mixed>>  $passos
     * @return list<array<string, mixed>>
     */
    public static function aFazer(array $passos, int $i, ?string $detalhe): array
    {
        $passos[$i]['estado'] = self::A_FAZER;
        $passos[$i]['motivo'] = null;
        $passos[$i]['detalhe'] = $detalhe;

        return $passos;
    }

    /**
     * Fecha o trabalho a partir do passo `$i`: os que faltam ficam feitos sem resultado e o último
     * leva o resultado (ex.: "Nenhum vencido: nada a cobrar").
     *
     * @param  list<array<string, mixed>>  $passos
     * @return list<array<string, mixed>>
     */
    public static function encerrar(array $passos, int $i, string $resultado, ?CarbonImmutable $quando = null): array
    {
        $ultimo = count($passos) - 1;
        for ($k = $i; $k <= $ultimo; $k++) {
            $passos = self::feito($passos, $k, $k === $ultimo ? $resultado : ($passos[$k]['resultado'] ?? null), null, $quando);
            if ($k !== $ultimo && $passos[$k]['resultado'] === null) {
                $passos[$k]['resultado'] = 'Não foi preciso.';
            }
        }

        return $passos;
    }

    /**
     * @param  list<array<string, mixed>>  $passos
     * @return array{estado: string, proxima_acao: string, motivo: ?string, resultado: ?string}
     */
    public static function andamento(array $passos): array
    {
        $i = self::atual($passos);
        if ($i === null) {
            $resultado = null;
            foreach ($passos as $p) {
                if (($p['resultado'] ?? null) !== null && $p['resultado'] !== '') {
                    $resultado = (string) $p['resultado'];
                }
            }

            return ['estado' => Trabalho::FEITO, 'proxima_acao' => 'Nada a fazer: a tarefa terminou.', 'motivo' => null, 'resultado' => $resultado ?? 'Feito.'];
        }
        $p = $passos[$i];
        $texto = (string) ($p['texto'] ?? '');
        $detalhe = isset($p['detalhe']) && $p['detalhe'] !== '' ? ' ('.$p['detalhe'].')' : '';
        if (($p['estado'] ?? null) === self::PARADO) {
            return ['estado' => Trabalho::PARADO, 'proxima_acao' => $texto.$detalhe, 'motivo' => (string) ($p['motivo'] ?? 'Parado.'), 'resultado' => null];
        }
        if (($p['quem'] ?? null) === self::DONO) {
            return ['estado' => Trabalho::PRECISA_DE_VOCE, 'proxima_acao' => $texto.$detalhe, 'motivo' => null, 'resultado' => null];
        }

        return ['estado' => Trabalho::TRABALHANDO, 'proxima_acao' => 'O gerente vai '.self::minuscula($texto).$detalhe.'.', 'motivo' => null, 'resultado' => null];
    }

    /** "R$ [valor]", com duas casas, como o resto do motor mostra dinheiro na tela. */
    public static function rs(float $valor): string
    {
        return 'R$ '.number_format($valor, 2, ',', '.');
    }

    private static function minuscula(string $t): string
    {
        return mb_strtolower(mb_substr($t, 0, 1)).mb_substr($t, 1);
    }
}
