<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use DateTimeImmutable;

/**
 * Alcance pelo tempo de CNPJ — Lei 13.019/2014 (MROSC), art. 33, V, a: no mínimo 1, 2 ou 3 anos de
 * existência com cadastro ativo, "conforme, respectivamente, a parceria seja celebrada no âmbito dos
 * Municípios, do Distrito Federal ou dos Estados e da União" (ADR 0477 D4).
 *
 * Serviço puro (sem banco): recebe a abertura como veio do levantamento ("AAAA-MM-DD", "AAAA-MM",
 * "AAAA" ou "dd/mm/aaaa") e devolve, para cada âmbito, se já pode e a partir de quando pode pedir.
 * Quando só se sabe o mês (ou o ano), conta do ÚLTIMO dia do período — a data mais segura — e marca
 * `aproximada`, para ninguém prometer uma parceria antes do tempo.
 */
final class AlcanceMrosc
{
    /** Anos mínimos de CNPJ por âmbito da parceria. */
    public const ANOS = ['municipio' => 1, 'df' => 2, 'estado_uniao' => 3];

    public const ROTULOS = ['municipio' => 'Município', 'df' => 'Distrito Federal', 'estado_uniao' => 'Estado e União'];

    /** @return array{data: DateTimeImmutable, aproximada: bool}|null */
    public static function abertura(?string $texto): ?array
    {
        $s = trim((string) $texto);
        if ($s === '') {
            return null;
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return ['data' => new DateTimeImmutable("{$m[1]}-{$m[2]}-{$m[3]}"), 'aproximada' => false];
        }
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $s, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return ['data' => new DateTimeImmutable("{$m[3]}-{$m[2]}-{$m[1]}"), 'aproximada' => false];
        }
        if (preg_match('/^(\d{4})-(\d{2})$/', $s, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            return ['data' => (new DateTimeImmutable("{$m[1]}-{$m[2]}-01"))->modify('last day of this month'), 'aproximada' => true];
        }
        if (preg_match('/^(\d{4})$/', $s, $m)) {
            return ['data' => new DateTimeImmutable("{$m[1]}-12-31"), 'aproximada' => true];
        }

        return null;
    }

    /** Anos completos de CNPJ em `hoje` (0 sem abertura conhecida). */
    public static function anos(?string $abertura, DateTimeImmutable $hoje): int
    {
        $a = self::abertura($abertura);

        return $a === null || $a['data'] > $hoje ? 0 : (int) $a['data']->diff($hoje)->y;
    }

    /**
     * @return array{
     *   abertura: ?string, aproximada: bool, anos: int,
     *   ambitos: list<array{chave: string, rotulo: string, anos: int, pode: bool, a_partir_de: ?string}>,
     *   resumo: string
     * }
     */
    public static function calcular(?string $abertura, ?string $uf, DateTimeImmutable $hoje): array
    {
        $a = self::abertura($abertura);
        $hoje = $hoje->setTime(0, 0);
        $ambitos = [];
        foreach (self::ANOS as $chave => $anos) {
            // O Distrito Federal só interessa a quem está no DF.
            if ($chave === 'df' && strtoupper((string) $uf) !== 'DF') {
                continue;
            }
            $data = $a ? $a['data']->modify("+{$anos} years") : null;
            $ambitos[] = [
                'chave' => $chave,
                'rotulo' => self::ROTULOS[$chave],
                'anos' => $anos,
                'pode' => $data !== null && $data <= $hoje,
                'a_partir_de' => $data?->format('Y-m-d'),
            ];
        }

        return [
            'abertura' => $a ? $a['data']->format('Y-m-d') : null,
            'aproximada' => $a['aproximada'] ?? false,
            'anos' => self::anos($abertura, $hoje),
            'ambitos' => $ambitos,
            'resumo' => self::resumo($ambitos, $a !== null),
        ];
    }

    /**
     * "Município. Estado e União a partir de 04/01/2027 (3 anos de CNPJ, art. 33 da Lei 13.019)."
     *
     * @param  list<array{chave: string, rotulo: string, anos: int, pode: bool, a_partir_de: ?string}>  $ambitos
     */
    public static function resumo(array $ambitos, bool $temAbertura = true): string
    {
        if (! $temAbertura) {
            return 'Sem data de abertura do CNPJ: confira na Receita antes de pedir parceria.';
        }
        $ja = array_values(array_filter($ambitos, fn ($x) => $x['pode']));
        $falta = array_values(array_filter($ambitos, fn ($x) => ! $x['pode']));
        $partes = [];
        $partes[] = $ja === [] ? 'Ainda nenhum âmbito' : implode(', ', array_map(fn ($x) => $x['rotulo'], $ja));
        foreach ($falta as $x) {
            $data = DateTimeImmutable::createFromFormat('Y-m-d', (string) $x['a_partir_de']);
            $partes[] = $x['rotulo'].' a partir de '.($data ? $data->format('d/m/Y') : '—')
                ." ({$x['anos']} ".($x['anos'] === 1 ? 'ano' : 'anos').' de CNPJ, art. 33 da Lei 13.019)';
        }

        return implode('. ', $partes).'.';
    }
}
