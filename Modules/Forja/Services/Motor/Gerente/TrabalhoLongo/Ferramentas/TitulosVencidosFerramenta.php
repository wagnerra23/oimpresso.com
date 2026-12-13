<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\Ferramentas;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\CobrancaPedidaPeloDono;
use Modules\Forja\Services\Motor\Coletores\TitulosVencidosColetor;
use Modules\Forja\Services\Motor\ConferenciaDeCobrancas;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\FerramentaDeLeitura;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\Formato;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\ProponeCartoes;
use Modules\Forja\Services\Motor\RegrasDoDono;

/**
 * Contas a receber vencidas, por cliente, pelo mesmo {@see TitulosVencidosColetor} que o motor e a
 * ferramenta `financeiro-titulos-vencidos` do MCP de negócio usam, com a mesma "situação" de cada
 * cliente (cartão já proposto, regra de não cobrar, título na conferência). Linha vira cartão de
 * cobrança pela {@see CobrancaPedidaPeloDono::pedirParaGrupo} (as mesmas travas do "cobra todos").
 */
class TitulosVencidosFerramenta implements FerramentaDeLeitura, ProponeCartoes
{
    public function __construct(
        private readonly TitulosVencidosColetor $coletor,
        private readonly ConferenciaDeCobrancas $conferencia,
        private readonly CobrancaPedidaPeloDono $cobranca,
    ) {}

    public function nome(): string
    {
        return 'titulos_vencidos';
    }

    public function descricao(): string
    {
        return 'Contas a receber vencidas, somadas por cliente (total, quantos títulos, maior atraso) e a situação de cada um para cobrar, os de maior valor primeiro.';
    }

    public function parametros(): array
    {
        return [
            'dias_minimos' => ['tipo' => 'inteiro', 'padrao' => 0, 'min' => 0, 'max' => 365, 'descricao' => 'só clientes com atraso de pelo menos estes dias'],
            'limite'       => ['tipo' => 'inteiro', 'padrao' => 20, 'min' => 1, 'max' => 50, 'descricao' => 'quantos clientes listar'],
        ];
    }

    public function passo(array $args): string
    {
        $dias = (int) $args['dias_minimos'];

        return $dias > 0
            ? 'Somar os vencidos com mais de '.$dias.' dias de atraso, por cliente'
            : 'Somar as contas a receber vencidas, por cliente';
    }

    public function acao(): string
    {
        return 'cobrar';
    }

    public function ler(int $businessId, array $args, CarbonImmutable $hoje): array
    {
        $grupos = $this->grupos($businessId, $args, $hoje);
        $top = array_slice($grupos, 0, (int) $args['limite']);
        $vivas = $this->vivas($businessId, array_column($top, 'chave'));
        $bloqueados = $top === [] ? [] : $this->conferencia->idsBloqueados($businessId, $hoje);

        $linhas = [];
        $chaves = [];
        foreach ($top as $g) {
            $linhas[] = [
                $g['cliente'],
                Formato::rs((float) $g['total']),
                Formato::n((int) $g['quantidade']),
                Formato::n((int) $g['maior_atraso_dias']),
                $this->situacao($businessId, $g, $vivas, $bloqueados),
            ];
            $chaves[] = $g['chave'];
        }

        $total = round(array_sum(array_column($grupos, 'total')), 2);
        $resumo = $grupos === []
            ? 'Nenhuma conta a receber vencida'.((int) $args['dias_minimos'] > 0 ? ' com mais de '.(int) $args['dias_minimos'].' dias de atraso.' : '.')
            : sprintf(
                '%s em contas vencidas, de %s (%s).',
                Formato::rs($total),
                Formato::plural(count($grupos), 'cliente', 'clientes'),
                Formato::plural((int) array_sum(array_column($grupos, 'quantidade')), 'título', 'títulos'),
            );

        return [
            'resumo'  => $resumo,
            'colunas' => ['Cliente', 'Vencido', 'Títulos', 'Maior atraso (dias)', 'Situação'],
            'linhas'  => $linhas,
            'chaves'  => $chaves,
            'de_onde' => 'Contas a receber do financeiro da empresa (abertas ou parciais, vencidas até ontem), somadas por cliente.',
        ];
    }

    public function propor(int $businessId, array $args, string $chave, CarbonImmutable $hoje, array $extra): array
    {
        foreach ($this->grupos($businessId, $args, $hoje) as $g) {
            if ($g['chave'] !== $chave) {
                continue;
            }
            // Título com motivo sem conferir: o motor não cobra (a conferência vem antes).
            if (array_intersect_key($g['titulos'], $this->conferencia->idsBloqueados($businessId, $hoje)) !== []) {
                return ['status' => 'conferencia', 'tarefa' => null];
            }

            return $this->cobranca->pedirParaGrupo($businessId, $g, $hoje, $extra);
        }

        return ['status' => 'sem_linha', 'tarefa' => null];
    }

    /**
     * @param  array<string, int|string>  $args
     * @return list<array{chave: string, cliente_id: ?int, cliente: string, total: float, quantidade: int, maior_atraso_dias: int, titulos: array<int, float>, atrasos: array<int, int>}>
     */
    private function grupos(int $businessId, array $args, CarbonImmutable $hoje): array
    {
        $minimo = (int) $args['dias_minimos'];
        $grupos = array_values(array_filter(
            $this->coletor->coletar($businessId, $hoje->startOfDay()),
            static fn (array $g): bool => $g['maior_atraso_dias'] >= $minimo,
        ));
        usort($grupos, static fn (array $a, array $b): int => [$b['total'], $a['chave']] <=> [$a['total'], $b['chave']]);

        return $grupos;
    }

    /**
     * @param  list<string>  $chaves
     * @return array<string, true>
     */
    private function vivas(int $businessId, array $chaves): array
    {
        if ($chaves === []) {
            return [];
        }

        $vivas = [];
        $achadas = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->where('acao_tipo', CobrancaPedidaPeloDono::ACAO)
            ->whereIn('status', [Tarefa::PROPOSTA, Tarefa::APROVADA])
            ->whereIn('chave', $chaves)
            ->pluck('chave');
        foreach ($achadas as $c) {
            $vivas[(string) $c] = true;
        }

        return $vivas;
    }

    /**
     * @param  array<string, mixed>  $g
     * @param  array<string, true>  $vivas
     * @param  array<int, true>  $bloqueados
     */
    private function situacao(int $businessId, array $g, array $vivas, array $bloqueados): string
    {
        return match (true) {
            isset($vivas[$g['chave']])                              => 'cobrança já proposta',
            $g['cliente_id'] === null                               => 'sem cadastro de cliente',
            RegrasDoDono::naoCobrar($businessId, $g['cliente_id'])  => 'regra de não cobrar',
            array_intersect_key($g['titulos'], $bloqueados) !== []  => 'tem título na conferência',
            default                                                 => 'pode cobrar',
        };
    }
}
