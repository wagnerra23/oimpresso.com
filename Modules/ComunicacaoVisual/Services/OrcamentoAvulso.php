<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Modules\ComunicacaoVisual\Entities\Orcamento;

/**
 * Orçamento criado por outra parte do módulo: chamado fora da garantia, serviços do mês do contrato e loja da campanha.
 * REGRA MESTRE de valor: o número sai sempre do OrcamentoCalculator e a gravação do OrcamentoGravador. Tier 0 (ADR 0093).
 */
final class OrcamentoAvulso
{
    public function __construct(private readonly OrcamentoCalculator $calculadora, private readonly OrcamentoGravador $gravador) {}

    /** @param list<array<string, mixed>> $itens entrada da calculadora @param array<string, mixed> $x mais campos do cabeçalho */
    public function criar(int $businessId, ?int $contatoId, array $itens, ?string $observacoes, array $x = []): Orcamento
    {
        try {
            $calc = $this->calculadora->calcular($x + ['data_emissao' => now()->toDateString(), 'contato_id' => $contatoId, 'observacoes' => $observacoes, 'itens' => $itens], $businessId);
        } catch (\InvalidArgumentException $e) {
            throw new \DomainException('Não deu para calcular: '.$e->getMessage());
        }

        return $this->gravador->gravar($businessId, $calc);
    }

    /** Serviço sem medida: uma unidade de 1 × 1 ao valor dado. @return array<string, mixed> */
    public static function servico(string $descricao, string|int|float $valor, int $quantidade = 1): array
    {
        return ['descricao' => mb_substr($descricao, 0, 255), 'largura_m' => 1, 'altura_m' => 1, 'quantidade' => $quantidade, 'preco_unitario_m2' => round((float) $valor, 2)];
    }
}
