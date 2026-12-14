<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\Ferramentas;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\FerramentaDeLeitura;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\Formato;

/**
 * Os cartões do motor esperando o dono (os mesmos da tela e da ferramenta `motor-cartoes` do MCP de
 * negócio), de maior nota primeiro. Grupo de controle nunca aparece.
 */
class CartoesDoMotorFerramenta implements FerramentaDeLeitura
{
    public function nome(): string
    {
        return 'cartoes_do_motor';
    }

    public function descricao(): string
    {
        return 'Cartões de proposta do motor esperando o dono decidir (título, valor em jogo e nota), os de maior nota primeiro.';
    }

    public function parametros(): array
    {
        return [
            'limite' => ['tipo' => 'inteiro', 'padrao' => 10, 'min' => 1, 'max' => 50, 'descricao' => 'quantos cartões listar'],
        ];
    }

    public function passo(array $args): string
    {
        return 'Ver os cartões do motor que estão esperando você';
    }

    public function ler(int $businessId, array $args, CarbonImmutable $hoje): array
    {
        $base = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->where('status', Tarefa::PROPOSTA);
        $total = (clone $base)->count();
        $cartoes = $base->orderByDesc('pontuacao')->orderBy('id')->limit((int) $args['limite'])->get();

        $linhas = [];
        $chaves = [];
        foreach ($cartoes as $t) {
            $linhas[] = [(string) $t->titulo, Formato::rs(round((float) $t->rs_em_jogo, 2)), number_format((float) $t->pontuacao, 2, ',', '')];
            $chaves[] = null;
        }

        return [
            'resumo'  => $total === 0 ? 'Nenhum cartão do motor esperando você.' : Formato::plural($total, 'cartão', 'cartões').' do motor esperando você.',
            'colunas' => ['Cartão', 'Em jogo', 'Nota'],
            'linhas'  => $linhas,
            'chaves'  => $chaves,
            'de_onde' => 'Cartões de proposta do motor desta empresa, ainda sem decisão.',
        ];
    }
}
