<?php

declare(strict_types=1);

namespace App\Contracts\Fabricacao;

use App\Transaction;

/**
 * O que o núcleo pede à ordem de fabricação: abrir em rascunho, somar um serviço ao custo, abater a peça perdida e mudar o
 * insumo que ela consome.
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

    /**
     * A ordem em rascunho passa a consumir esta quantidade do insumo, na unidade do estoque. O custo e a reserva acompanham.
     *
     * @throws \DomainException quando a ordem não usa o insumo, ou o usa em mais de uma linha
     */
    public function usar(int $empresa, Transaction $ordem, int $variacao, float $quantidade): void;

    /**
     * Tira `$sai` de um insumo da ordem em rascunho e põe `$entra` de outro, ao custo do cadastro dele. O custo, a reserva e a
     * perda registrada acompanham.
     *
     * @throws \DomainException quando a ordem não tem essa quantidade do insumo que sai
     */
    public function trocar(int $empresa, Transaction $ordem, int $de, int $para, float $sai, float $entra): void;
}
