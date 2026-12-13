<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\Ferramentas;

use Carbon\CarbonImmutable;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\Fontes\TituloGrandeVencendoFonte;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\CartaoDoTrabalho;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\FerramentaDeLeitura;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\Formato;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\ProponeCartoes;

/**
 * Contas a receber que vencem de hoje até daqui a 3 dias, por cliente, pela MESMA fonte do motor
 * ({@see TituloGrandeVencendoFonte}), com um valor mínimo escolhido no pedido em vez do limiar de
 * aviso da empresa (o dono pediu a lista; não é o motor decidindo sozinho o que é grande). Linha vira
 * cartão "lembrar título" quando o dono pediu para preparar a cobrança da semana.
 */
class TitulosAVencerFerramenta implements FerramentaDeLeitura, ProponeCartoes
{
    public function __construct(
        private readonly TituloGrandeVencendoFonte $fonte,
        private readonly CartaoDoTrabalho $cartoes,
    ) {}

    public function nome(): string
    {
        return 'titulos_a_vencer';
    }

    public function descricao(): string
    {
        return 'Contas a receber que vencem de hoje até daqui a 3 dias, somadas por cliente, com o primeiro vencimento; dá para filtrar por valor mínimo.';
    }

    public function parametros(): array
    {
        return [
            'valor_minimo' => ['tipo' => 'inteiro', 'padrao' => 0, 'min' => 0, 'max' => 10000000, 'descricao' => 'só clientes com pelo menos este total vencendo, em reais'],
            'limite'       => ['tipo' => 'inteiro', 'padrao' => 20, 'min' => 1, 'max' => 50, 'descricao' => 'quantos clientes listar'],
        ];
    }

    public function passo(array $args): string
    {
        return 'Ver o que vence de hoje até daqui a 3 dias, por cliente';
    }

    public function acao(): string
    {
        return 'lembrar';
    }

    public function ler(int $businessId, array $args, CarbonImmutable $hoje): array
    {
        $todas = $this->candidatas($businessId, $args, $hoje);
        $top = array_slice($todas, 0, (int) $args['limite']);

        $linhas = [];
        $chaves = [];
        foreach ($top as $c) {
            $e = $c->explicacao;
            $vencimentos = array_values((array) ($e['vencimentos'] ?? []));
            sort($vencimentos);
            $linhas[] = [
                (string) ($e['cliente'] ?? ''),
                Formato::rs($c->rsEmJogo),
                Formato::n((int) ($e['quantidade'] ?? 0)),
                Formato::data((string) ($vencimentos[0] ?? '')),
            ];
            $chaves[] = $c->chave;
        }

        $total = round(array_sum(array_map(static fn (Candidata $c): float => $c->rsEmJogo, $todas)), 2);
        $resumo = $todas === []
            ? 'Nada a receber vencendo de hoje até daqui a 3 dias.'
            : sprintf('%s a receber vencendo de hoje até daqui a 3 dias, de %s.', Formato::rs($total), Formato::plural(count($todas), 'cliente', 'clientes'));

        return [
            'resumo'  => $resumo,
            'colunas' => ['Cliente', 'Vence', 'Títulos', 'Primeiro vencimento'],
            'linhas'  => $linhas,
            'chaves'  => $chaves,
            'de_onde' => 'Contas a receber do financeiro da empresa (abertas ou parciais) com vencimento de hoje até daqui a 3 dias, somadas por cliente.',
        ];
    }

    public function propor(int $businessId, array $args, string $chave, CarbonImmutable $hoje, array $extra): array
    {
        foreach ($this->candidatas($businessId, $args, $hoje) as $c) {
            if ($c->chave === $chave) {
                return $this->cartoes->daCandidata($businessId, $c, $hoje, $extra);
            }
        }

        return ['status' => 'sem_linha', 'tarefa' => null];
    }

    /**
     * @param  array<string, int|string>  $args
     * @return list<Candidata>
     */
    private function candidatas(int $businessId, array $args, CarbonImmutable $hoje): array
    {
        $cfg = array_merge((array) config('projectmgmt.motor', []), [
            'limiar_minimo'  => (float) $args['valor_minimo'],
            'limiar_percent' => 0.0,
        ]);
        $ctx = new ContextoDoCiclo($businessId, $hoje->startOfDay(), $cfg, null, 0.0);
        $lista = $this->fonte->candidatas($ctx);
        usort($lista, static fn (Candidata $a, Candidata $b): int => [$b->rsEmJogo, $a->chave] <=> [$a->rsEmJogo, $b->chave]);

        return $lista;
    }
}
