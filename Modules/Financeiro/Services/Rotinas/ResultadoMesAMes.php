<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Carbon\CarbonImmutable;

/** Doze meses do resultado lado a lado, uma coluna por mês (US-FIN-105). */
final class ResultadoMesAMes extends ConsultaDoResultado
{
    public function chave(): string
    {
        return 'resultado_mes_a_mes';
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'mes', 'rotulo' => 'Último mês', 'tipo' => 'mes', 'obrigatorio' => true, 'padrao' => now()->format('Y-m'), 'dica' => 'A tabela mostra ele e os onze anteriores.']];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$mes] = self::mesInteiro($d);
        $meses = array_map(fn (int $n) => CarbonImmutable::parse($mes.'-01')->subMonthsNoOverflow($n)->format('Y-m'), range(11, 0));
        $rotulos = [];
        $valores = [];
        foreach ($meses as $m) {
            foreach (self::linhas($biz, $m) as $chave => $l) {
                $rotulos[$chave] = $l['rotulo'];
                $valores[$chave][$m] = $l['centavos'];
            }
        }
        // A seção fica na ordem da tela; as contas dela, juntas logo abaixo.
        $ordem = array_flip(array_values(array_unique(array_map(fn (string $c) => explode(' › ', $c)[0], array_keys($rotulos)))));
        uksort($rotulos, fn (string $a, string $b) => [$ordem[explode(' › ', $a)[0]], str_contains($a, ' › '), $a] <=> [$ordem[explode(' › ', $b)[0]], str_contains($b, ' › '), $b]);
        $linhas = [];
        foreach ($rotulos as $chave => $rotulo) {
            $linhas[] = [$rotulo, ...array_map(fn (string $m) => self::reais($valores[$chave][$m] ?? 0), $meses), self::reais(array_sum($valores[$chave]))];
        }

        return $this->quadro(['Conta', ...array_map(fn (string $m) => implode('/', array_reverse(explode('-', $m))), $meses), 'Total'], $linhas);
    }
}
