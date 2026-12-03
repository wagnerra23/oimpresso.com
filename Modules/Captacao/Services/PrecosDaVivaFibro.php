<?php

declare(strict_types=1);

namespace Modules\Captacao\Services;

use Modules\Captacao\Contracts\TabelaDePrecosAprovada;

/**
 * Preços aprovados dos planos VivaFibro (US-ASSOC-018 · [W] 2026-12-02), lidos da própria cobrança
 * do Modules/Associacoes — a mesma conta que fatura. Sem o módulo instalado, nada pode ser orçado.
 * Nenhum valor mora aqui (E1-08 · ADR 0478).
 */
final class PrecosDaVivaFibro implements TabelaDePrecosAprovada
{
    private const COBRANCA = \Modules\Associacoes\Services\CobrancaVivaFibro::class;

    private const ROTULOS = ['associacao' => 'Associação', 'premium' => 'Premium'];

    public function planos(): array
    {
        if (! class_exists(self::COBRANCA)) {
            return [];
        }

        return array_map(
            static fn (string $p) => ['plano' => $p, 'rotulo' => self::ROTULOS[$p]],
            // A tabela aprovada mora em config('vivafibro.planos') (ADR 0476 · C1-04); a cobrança lê de lá.
            array_values(array_filter(array_keys((array) config('vivafibro.planos', [])), static fn ($p) => isset(self::ROTULOS[$p]))),
        );
    }

    public function mensal(string $plano, int $associadosAtivos): ?float
    {
        return class_exists(self::COBRANCA) ? \Modules\Associacoes\Services\CobrancaVivaFibro::valor($plano, max(0, $associadosAtivos), 'mensal') : null;
    }

    public function fonte(): string
    {
        return 'Tabela de preços VivaFibro aprovada em 02/12/2026 (faixa pelo número de associados ativos).';
    }
}
