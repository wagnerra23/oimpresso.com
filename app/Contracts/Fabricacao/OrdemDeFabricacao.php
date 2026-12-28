<?php

declare(strict_types=1);

namespace App\Contracts\Fabricacao;

use App\Transaction;

/**
 * O que o núcleo pede à ordem de fabricação: abrir em rascunho, somar um serviço ao custo e abater a peça perdida.
 *
 * O núcleo não importa de módulo (tests/Feature/Architecture/DependencyDirectionTest). Quem implementa é
 * `Modules\Manufacturing\Services\OrdemEmRascunho`, ligado pelo ManufacturingServiceProvider.
 */
interface OrdemDeFabricacao
{
    /** Ordem em rascunho pela receita que vale hoje. Não move estoque. */
    public function criar(int $empresa, int $local, int $variacao, float $quantidade, string $nota, int $usuario): Transaction;

    /** O custo extra da ordem em rascunho passa a valor fixo: o que ela já tinha mais este valor. */
    public function somarNoCusto(int $empresa, Transaction $ordem, float $valor): void;

    /**
     * Peça perdida no caminho sai da quantidade boa da ordem em rascunho e vira perdida: o custo passa a se dividir pelas que
     * restam. Quantidade na unidade do estoque; negativa devolve a peça que apareceu.
     *
     * @throws \DomainException quando não sobraria peça boa, ou quando se devolve mais do que se perdeu
     */
    public function perder(int $empresa, Transaction $ordem, float $quantidade): void;
}
