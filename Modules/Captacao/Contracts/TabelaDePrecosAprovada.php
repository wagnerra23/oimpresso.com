<?php

declare(strict_types=1);

namespace Modules\Captacao\Contracts;

/**
 * A tabela de preços APROVADA dos planos de tecnologia, vista pela Captação (E1-08 · ADR 0478).
 *
 * A proposta "paga pelo edital" orça o plano como rubrica de tecnologia do projeto. O valor nunca
 * vem da tela nem é digitado: sai daqui. Hoje a fonte é a cobrança da VivaFibro aprovada por [W] em
 * 2026-12-02 ({@see \Modules\Captacao\Services\PrecosDaVivaFibro}); quando o PR C1 trouxer a config
 * `vivafibro.planos`, só a implementação muda.
 */
interface TabelaDePrecosAprovada
{
    /** @return list<array{plano: string, rotulo: string}> planos que podem ser orçados */
    public function planos(): array;

    /** Valor mensal do plano para a quantidade de associados ativos; null = sob consulta. */
    public function mensal(string $plano, int $associadosAtivos): ?float;

    /** De onde veio o preço, para constar na proposta. */
    public function fonte(): string;
}
