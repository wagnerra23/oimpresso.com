<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\Ferramentas;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Sinal;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\FerramentaDeLeitura;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\Formato;

/**
 * Os números do caixa que o motor já mediu (os mesmos sinais do resumo do MCP de negócio):
 * inadimplência, vendas do mês, faturamento de 30 dias e furo de caixa previsto. Só leitura do que
 * o ciclo gravou; não recalcula nada.
 */
class CaixaDaEmpresaFerramenta implements FerramentaDeLeitura
{
    /** @var array<string, string> tipo do sinal => rótulo */
    private const SINAIS = [
        'inadimplencia_total' => 'Vencido a receber',
        'vendas_mes'          => 'Vendas do mês',
        'faturamento_30d'     => 'Faturamento dos últimos 30 dias',
        'furo_caixa_30d'      => 'Furo de caixa previsto em 30 dias',
    ];

    public function nome(): string
    {
        return 'caixa_da_empresa';
    }

    public function descricao(): string
    {
        return 'Números do caixa que o motor mediu por último: vencido a receber, vendas do mês, faturamento de 30 dias e furo de caixa previsto.';
    }

    public function parametros(): array
    {
        return [];
    }

    public function passo(array $args): string
    {
        return 'Ler os números do caixa que o motor mediu';
    }

    public function ler(int $businessId, array $args, CarbonImmutable $hoje): array
    {
        $linhas = [];
        $chaves = [];
        $partes = [];
        foreach (self::SINAIS as $tipo => $rotulo) {
            $s = Sinal::query()
                ->where('business_id', $businessId)
                ->where('tipo', $tipo)
                ->where('chave', 'empresa')
                ->whereDate('ciclo_data', '<=', $hoje->toDateString())
                ->orderByDesc('ciclo_data')
                ->orderByDesc('id')
                ->first();
            if ($s === null) {
                continue;
            }
            $valor = Formato::rs(round((float) $s->valor, 2));
            $linhas[] = [$rotulo, $valor, Formato::data($s->ciclo_data->toDateString())];
            $chaves[] = null;
            $partes[] = mb_strtolower($rotulo).': '.$valor;
        }

        return [
            'resumo'  => $partes === [] ? 'O motor ainda não mediu o caixa desta empresa.' : ucfirst(implode('; ', $partes)).'.',
            'colunas' => ['Número', 'Valor', 'Medido em'],
            'linhas'  => $linhas,
            'chaves'  => $chaves,
            'de_onde' => 'Sinais que o ciclo do motor grava todo dia a partir do financeiro e das vendas da empresa.',
        ];
    }
}
