<?php

declare(strict_types=1);

namespace App\Contracts\Oficina;

/**
 * Catálogo de peças por veículo, visto pelo balcão (US-AP-017).
 *
 * O núcleo não importa de módulo (tests/Feature/Architecture/DependencyDirectionTest). Quem implementa é
 * `Modules\OficinaAuto\Services\CatalogoDePecas`, o mesmo catálogo da OS. Sem o módulo a interface não está ligada e a
 * consulta não aparece. Tier 0: a empresa é sempre explícita.
 */
interface PecasPorVeiculo
{
    /**
     * As peças que servem neste carro.
     *
     * @return array{cadastrado: bool, produtos: array<int, string>} `cadastrado`: há alguma aplicação para a marca e o modelo, ainda que de outro ano ou motor. `produtos`: id => motor em que serve (vazio = qualquer)
     */
    public function servemNo(int $businessId, string $marca, string $modelo = '', string $motor = '', ?int $ano = null): array;

    /** Marcas, modelos e motores já cadastrados, para escolher sem errar o nome. @return list<array{marca: string, modelo: string, motor: string}> */
    public function carros(int $businessId): array;

    /** Registra que a peça serve no carro. Repetir atualiza os anos. Recusa com InvalidArgumentException. */
    public function marcarCompativel(int $businessId, int $productId, string $marca, ?string $modelo = null, ?int $anoDe = null, ?int $anoAte = null, ?string $motor = null, ?int $quem = null): int;

    public function desmarcar(int $businessId, int $id): bool;

    /** O que está cadastrado, o mais novo primeiro. @return list<\stdClass> com id, product_id, marca, modelo, motor, ano_de, ano_ate, created_by */
    public function aplicacoes(int $businessId, int $limite = 2000): array;
}
