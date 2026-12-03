<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use DateTimeImmutable;

/**
 * Prioridade de contato de uma entidade mapeada (ADR 0472 D2 · [W] 2026-12-03).
 *
 * Pontos: SC +4, PR/RS +2 · tem CNPJ +2 · CNPJ com 1 ano ou mais +1, com 3 anos ou mais +1 ·
 * liderança identificada +1 · respondeu +4 (ou só mensagem enviada +1) · tem grupo de homens +1 ·
 * dados verificados +1.
 *
 * Fora da fila (não recebem posição): o que não é associação (grupo informal, núcleo, federação),
 * associação já na plataforma (ficha da rede ou cliente ativado), CNPJ baixado/inativo e quem o
 * administrador marcou como descartada ou "não contatar".
 *
 * Serviço puro: nada de banco nem de relógio próprio — `hoje` entra de fora, para o teste fixar.
 */
final class PrioridadeDaEntidade
{
    public const PESOS = [
        'sc' => 4, 'sul' => 2, 'cnpj' => 2, 'cnpj_1ano' => 1, 'cnpj_3anos' => 1,
        'lider' => 1, 'respondeu' => 4, 'enviada' => 1, 'homens' => 1, 'verificada' => 1,
    ];

    public const DECISOES = ['descartada' => 'Descartada', 'nao_contatar' => 'Não contatar'];

    /** Vazio, traço ou "(não informada)" vindos do levantamento contam como vazio. */
    public static function texto(mixed $v): ?string
    {
        $s = trim((string) $v);

        return $s === '' || preg_match('/^(—|-|–|\?|\(n[ãa]o informad[ao]\)|n\/?a)$/iu', $s) ? null : $s;
    }

    public static function cnpjValido(?string $cnpj): bool
    {
        return strlen((string) preg_replace('/\D/', '', (string) $cnpj)) === 14;
    }

    /** respondeu | enviada | null, a partir do texto livre do levantamento ou da ficha. */
    public static function situacaoDoContato(?string $contato): ?string
    {
        $s = mb_strtolower((string) self::texto($contato));
        if ($s === '') {
            return null;
        }
        if (preg_match('/n[ãa]o respond|sem respost|sem retorno/u', $s)) {
            return 'enviada';
        }
        if (preg_match('/respond|retorn|conversa|reuni/u', $s)) {
            return 'respondeu';
        }
        if (preg_match('/envi|mensagem|aguard/u', $s)) {
            return 'enviada';
        }

        return null;
    }

    public static function liderancaIdentificada(?string $lider): bool
    {
        $s = self::texto($lider);

        return $s !== null && ! preg_match('/descobrir|n[ãa]o (informad|identificad|sabe)|desconhecid/iu', $s);
    }

    public static function verificada(?string $verificacao): bool
    {
        $s = self::texto($verificacao);

        return $s !== null && ! preg_match('/n[ãa]o|pendente|a verificar|duvid/iu', $s);
    }

    /** Motivo de ficar fora da fila, ou null se é candidata. */
    public static function foraDaFila(array $e): ?string
    {
        if (! empty($e['cliente'])) {
            return 'cliente';
        }
        if (! empty($e['na_rede'])) {
            return 'na_rede';
        }
        $decisao = (string) ($e['decisao'] ?? '');
        if (isset(self::DECISOES[$decisao])) {
            return $decisao;
        }
        $tipo = mb_strtolower((string) self::texto($e['tipo'] ?? null));
        if (preg_match('/federa/u', $tipo)) {
            return 'federacao';
        }
        if (preg_match('/n[úu]cleo/u', $tipo)) {
            return 'nucleo';
        }
        if ($tipo !== '' && ! preg_match('/associa/u', $tipo)) {
            return 'nao_associacao';
        }
        if (preg_match('/baixad|inapt|extint|inativ|encerrad|suspens/u', mb_strtolower((string) ($e['status'] ?? '')))) {
            return 'inativa';
        }

        return null;
    }

    public const MOTIVOS = [
        'cliente' => 'Já é cliente',
        'na_rede' => 'Já está na plataforma',
        'descartada' => 'Descartada',
        'nao_contatar' => 'Não contatar',
        'federacao' => 'Federação',
        'nucleo' => 'Núcleo',
        'nao_associacao' => 'Não é associação',
        'inativa' => 'CNPJ inativo',
    ];

    /**
     * @param  array<string, mixed>  $e  uf, cnpj, abertura, lider, contato, homens, verificacao, tipo, status, decisao, na_rede, cliente
     * @return array{pontos: int, itens: list<array{t: string, v: int}>, na_fila: bool, motivo: ?string}
     */
    public static function calcular(array $e, DateTimeImmutable $hoje): array
    {
        $itens = [];
        $uf = strtoupper((string) ($e['uf'] ?? ''));
        if ($uf === 'SC') {
            $itens[] = ['t' => 'Região: Santa Catarina', 'v' => self::PESOS['sc']];
        } elseif (in_array($uf, ['PR', 'RS'], true)) {
            $itens[] = ['t' => 'Região: Sul ('.$uf.')', 'v' => self::PESOS['sul']];
        } else {
            $itens[] = ['t' => 'Região (fora do Sul)', 'v' => 0];
        }

        $contato = self::situacaoDoContato($e['contato'] ?? null);
        if ($contato === 'respondeu') {
            $itens[] = ['t' => 'Já respondeu ao contato', 'v' => self::PESOS['respondeu']];
        } elseif ($contato === 'enviada') {
            $itens[] = ['t' => 'Mensagem enviada', 'v' => self::PESOS['enviada']];
        }

        if (self::cnpjValido($e['cnpj'] ?? null)) {
            $itens[] = ['t' => 'Tem CNPJ', 'v' => self::PESOS['cnpj']];
            $anos = AlcanceMrosc::anos($e['abertura'] ?? null, $hoje);
            if ($anos >= 1) {
                $itens[] = ['t' => 'CNPJ com 1 ano ou mais', 'v' => self::PESOS['cnpj_1ano']];
            }
            if ($anos >= 3) {
                $itens[] = ['t' => 'CNPJ com 3 anos ou mais', 'v' => self::PESOS['cnpj_3anos']];
            }
        }
        if (self::liderancaIdentificada($e['lider'] ?? null)) {
            $itens[] = ['t' => 'Liderança conhecida', 'v' => self::PESOS['lider']];
        }
        if (! empty($e['homens'])) {
            $itens[] = ['t' => 'Tem homens no grupo', 'v' => self::PESOS['homens']];
        }
        if (self::verificada($e['verificacao'] ?? null)) {
            $itens[] = ['t' => 'Dados verificados', 'v' => self::PESOS['verificada']];
        }

        $motivo = self::foraDaFila($e);

        return [
            'pontos' => array_sum(array_column($itens, 'v')),
            'itens' => $itens,
            'na_fila' => $motivo === null,
            'motivo' => $motivo,
        ];
    }

    /**
     * Ordena e numera a fila: maior pontuação primeiro; empate pelo nome. Fora da fila vai para o fim, sem posição.
     *
     * @param  list<array<string, mixed>>  $linhas  cada uma com 'nome' e 'prioridade' (saída de calcular)
     * @return list<array<string, mixed>>
     */
    public static function ordenar(array $linhas): array
    {
        usort($linhas, function ($a, $b) {
            $fa = $a['prioridade']['na_fila'] ? 0 : 1;
            $fb = $b['prioridade']['na_fila'] ? 0 : 1;

            return [$fa, -$a['prioridade']['pontos'], mb_strtolower((string) $a['nome'])]
                <=> [$fb, -$b['prioridade']['pontos'], mb_strtolower((string) $b['nome'])];
        });
        $pos = 0;
        foreach ($linhas as &$l) {
            $l['posicao'] = $l['prioridade']['na_fila'] ? ++$pos : null;
        }
        unset($l);

        return $linhas;
    }
}
