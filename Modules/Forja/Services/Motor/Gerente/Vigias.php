<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Rotina;
use Modules\Forja\Services\Motor\Coletores\TitulosVencidosColetor;
use Modules\Forja\Services\Motor\Fontes\EstoqueMinimoFonte;

/**
 * Mede a condição de um vigia sobre as fontes que o motor já tem:
 * - `estoque` — saldo do produto ({@see EstoqueMinimoFonte::saldoDoProduto}) abaixo do limite;
 * - `cliente_vencido` — o cliente tem título vencido em aberto ({@see TitulosVencidosColetor});
 * - `vencido_total` — o total vencido a receber da empresa passou do limite.
 *
 * Só lê. Quem decide avisar (só quando a condição VIRA verdadeira) é {@see RotinasDoDono}.
 * Os vencidos são lidos uma vez por empresa e por chamada de {@see medirTodos}.
 */
class Vigias
{
    public const FONTES = ['estoque', 'cliente_vencido', 'vencido_total'];

    public function __construct(
        private readonly EstoqueMinimoFonte $estoque,
        private readonly TitulosVencidosColetor $vencidos,
    ) {}

    /**
     * @param  iterable<Rotina>  $vigias  da mesma empresa
     * @return array<int, array{ativo: bool, valor: float}> rotina_id => medida (sem a rotina = não deu para medir)
     */
    public function medirTodos(int $businessId, iterable $vigias, CarbonImmutable $hoje): array
    {
        $grupos = null;
        $saida = [];
        foreach ($vigias as $v) {
            if ((int) $v->business_id !== $businessId || $v->tipo !== Rotina::VIGIA) {
                continue;
            }
            $c = (array) ($v->condicao ?? []);
            $fonte = (string) ($c['fonte'] ?? '');
            if ($fonte !== 'estoque' && $grupos === null) {
                $grupos = $this->vencidos->coletar($businessId, $hoje);
            }
            $m = $this->medir($businessId, $c, $grupos ?? []);
            if ($m !== null) {
                $saida[(int) $v->id] = $m;
            }
        }

        return $saida;
    }

    /**
     * @param  array<string, mixed>  $condicao
     * @param  list<array<string, mixed>>  $grupos
     * @return array{ativo: bool, valor: float}|null
     */
    private function medir(int $businessId, array $condicao, array $grupos): ?array
    {
        $limite = (float) ($condicao['limite'] ?? 0);

        switch ((string) ($condicao['fonte'] ?? '')) {
            case 'estoque':
                $saldo = $this->estoque->saldoDoProduto($businessId, (int) ($condicao['alvo_id'] ?? 0));
                if ($saldo === null) {
                    return null;
                }

                return ['ativo' => self::compara($saldo, (string) ($condicao['comparacao'] ?? '<'), $limite), 'valor' => $saldo];
            case 'cliente_vencido':
                $id = (int) ($condicao['alvo_id'] ?? 0);
                $total = 0.0;
                foreach ($grupos as $g) {
                    if ((int) ($g['cliente_id'] ?? 0) === $id) {
                        $total += (float) $g['total'];
                    }
                }

                return ['ativo' => $total > 0, 'valor' => round($total, 2)];
            case 'vencido_total':
                $total = round(array_sum(array_map(static fn (array $g): float => (float) $g['total'], $grupos)), 2);

                return ['ativo' => self::compara($total, '>', $limite), 'valor' => $total];
            default:
                return null;
        }
    }

    public static function compara(float $valor, string $comparacao, float $limite): bool
    {
        return match ($comparacao) {
            '<=' => $valor <= $limite,
            '>'  => $valor > $limite,
            default => $valor < $limite,
        };
    }

    /**
     * "Lona 3m ficar abaixo de 10 rolos", "João Silva tiver conta vencida", "o vencido passar
     * de R$ [valor]". Puro PHP.
     *
     * @param  array<string, mixed>  $condicao
     */
    public static function descricao(array $condicao): string
    {
        $nome = (string) ($condicao['alvo_nome'] ?? $condicao['alvo'] ?? '');
        $limite = (float) ($condicao['limite'] ?? 0);
        $unidade = (string) ($condicao['unidade'] ?? '');

        return match ((string) ($condicao['fonte'] ?? '')) {
            'estoque' => match (true) {
                $limite <= 0 => 'Quando '.$nome.' zerar',
                ($condicao['comparacao'] ?? '<') === '<=' => 'Quando '.$nome.' chegar a '.self::numero($limite).($unidade !== '' ? ' '.$unidade : ''),
                default => 'Quando '.$nome.' ficar abaixo de '.self::numero($limite).($unidade !== '' ? ' '.$unidade : ''),
            },
            'cliente_vencido' => 'Quando '.$nome.' tiver conta vencida',
            'vencido_total'   => 'Quando o vencido a receber passar de '.Passos::rs($limite),
            default           => 'Vigia',
        };
    }

    /**
     * O valor medido, em palavras: "8 rolos", "R$ [valor]".
     *
     * @param  array<string, mixed>  $condicao
     */
    public static function valorEmPalavras(array $condicao, float $valor): string
    {
        $unidade = (string) ($condicao['unidade'] ?? '');

        return ($condicao['fonte'] ?? '') === 'estoque' ? self::numero($valor).($unidade !== '' ? ' '.$unidade : '') : Passos::rs($valor);
    }

    public static function numero(float $v): string
    {
        return floor($v) === $v ? number_format($v, 0, ',', '.') : rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
    }
}
