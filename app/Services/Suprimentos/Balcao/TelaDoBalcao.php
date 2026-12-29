<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Balcao;

use App\Contracts\Oficina\PecasPorVeiculo;
use App\Services\Suprimentos\RegrasDeSuprimentos;

/** O que a venda mostra do balcão de peças nesta empresa. */
final class TelaDoBalcao
{
    /** Regra de achar a peça pelo carro. O catálogo é o da oficina (US-AUTO-008). */
    public const CARRO = 'peca_pelo_carro';

    public function __construct(private readonly RegrasDeSuprimentos $regras) {}

    /** @return array{similares: bool, carro: bool, perdida: bool, casco: bool}|null nulo com tudo desligado: a tela fica como sempre foi */
    public function props(int $empresa): ?array
    {
        $ligadas = [
            'similares' => $this->regras->ligada($empresa, PecasSimilares::REGRA),
            'carro' => $this->carro($empresa),
            'perdida' => $this->regras->ligada($empresa, VendaPerdida::REGRA),
            'casco' => $this->regras->ligada($empresa, CascoDaVenda::REGRA),
        ];

        return in_array(true, $ligadas, true) ? $ligadas : null;
    }

    public function carro(int $empresa): bool
    {
        return app()->bound(PecasPorVeiculo::class) && $this->regras->ligada($empresa, self::CARRO);
    }
}
