<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\Ferramentas;

use Carbon\CarbonImmutable;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\Fontes\ClienteParadoFonte;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\CartaoDoTrabalho;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\FerramentaDeLeitura;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\Formato;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\ProponeCartoes;

/**
 * Clientes que pararam de comprar há mais de N dias, pela MESMA fonte do motor
 * ({@see ClienteParadoFonte}: vendas finalizadas, cliente balcão fora, ticket médio dos 12 meses
 * antes da última compra), só com o corte de dias e o tamanho da lista do pedido. Linha vira
 * cartão "reativar cliente" quando o dono pediu a reativação.
 */
class ClientesParadosFerramenta implements FerramentaDeLeitura, ProponeCartoes
{
    public function __construct(
        private readonly ClienteParadoFonte $fonte,
        private readonly CartaoDoTrabalho $cartoes,
    ) {}

    public function nome(): string
    {
        return 'clientes_parados';
    }

    public function descricao(): string
    {
        return 'Clientes que compravam e pararam: última compra há mais de N dias, ticket médio e quantas compras, os de maior ticket primeiro (vendas finalizadas da empresa).';
    }

    public function parametros(): array
    {
        return [
            'dias'   => ['tipo' => 'inteiro', 'padrao' => 90, 'min' => 30, 'max' => 1095, 'descricao' => 'dias sem comprar, no mínimo'],
            'limite' => ['tipo' => 'inteiro', 'padrao' => 20, 'min' => 1, 'max' => 50, 'descricao' => 'quantos clientes listar'],
        ];
    }

    public function passo(array $args): string
    {
        return 'Levantar os clientes sem comprar há mais de '.(int) $args['dias'].' dias';
    }

    public function acao(): string
    {
        return 'reativar';
    }

    public function ler(int $businessId, array $args, CarbonImmutable $hoje): array
    {
        $dias = (int) $args['dias'];
        $candidatas = $this->candidatas($businessId, $args, $hoje);
        $linhas = [];
        $chaves = [];
        foreach ($candidatas as $c) {
            $e = $c->explicacao;
            $linhas[] = [
                (string) ($e['cliente'] ?? ''),
                Formato::data((string) ($e['ultima_compra'] ?? '')),
                Formato::n((int) ($e['dias_sem_comprar'] ?? 0)),
                Formato::rs((float) ($e['ticket_medio'] ?? 0)),
                Formato::n((int) ($e['vendas_na_base'] ?? 0)),
            ];
            $chaves[] = $c->chave;
        }

        if ($candidatas === []) {
            $resumo = 'Nenhum cliente sem comprar há mais de '.$dias.' dias.';
        } else {
            $maior = $candidatas[0]->explicacao;
            $resumo = sprintf(
                '%s sem comprar há mais de %d dias (os de maior ticket médio, até %d). O maior ticket médio é de %s (%s), parado há %s dias.',
                Formato::plural(count($candidatas), 'cliente', 'clientes'), $dias, (int) $args['limite'],
                Formato::rs((float) ($maior['ticket_medio'] ?? 0)), (string) ($maior['cliente'] ?? ''), Formato::n((int) ($maior['dias_sem_comprar'] ?? 0)),
            );
        }

        return [
            'resumo'  => $resumo,
            'colunas' => ['Cliente', 'Última compra', 'Dias sem comprar', 'Ticket médio', 'Compras na base'],
            'linhas'  => $linhas,
            'chaves'  => $chaves,
            'de_onde' => 'Vendas finalizadas da empresa, pela fonte "cliente parado" do motor (ticket médio dos 12 meses antes da última compra; cliente balcão fora).',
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
            'reativar_dias_sem_compra' => (int) $args['dias'],
            'reativar_top_n'           => (int) $args['limite'],
        ]);
        // Contexto só em memória: os sinais que a fonte registrasse aqui não vão ao banco.
        $ctx = new ContextoDoCiclo($businessId, $hoje->startOfDay(), $cfg, null, 0.0);

        return $this->fonte->candidatas($ctx);
    }
}
