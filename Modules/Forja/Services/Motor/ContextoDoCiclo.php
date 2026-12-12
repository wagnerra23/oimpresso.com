<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Politica;

/**
 * O que o ciclo já sabe da empresa no dia, passado a cada fonte. Fontes registram
 * sinais aqui; o ciclo grava depois (um upsert por dia, idempotente).
 */
final class ContextoDoCiclo
{
    /** @var array<string, array{objetivo: string, tipo: string, chave: string, valor: float, dados: array<string, mixed>}> */
    private array $sinais = [];

    /** @var array<string, int> */
    private array $contadores = [];

    /**
     * @param  array<string, mixed>  $cfg  config('projectmgmt.motor')
     * @param  array<string, true>  $clientesComOsAtrasada  nomes normalizados (OsAtrasadaBloqueio::normalizar)
     */
    public function __construct(
        public readonly int $businessId,
        public readonly CarbonImmutable $hoje,
        public readonly array $cfg,
        public readonly ?Politica $politica,
        public readonly float $faturamento30d,
        public readonly array $clientesComOsAtrasada = [],
    ) {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório no contexto do ciclo.');
        }
    }

    public function cfg(string $chave, mixed $padrao = null): mixed
    {
        return $this->cfg[$chave] ?? $padrao;
    }

    /** @param  array<string, mixed>  $dados */
    public function registrarSinal(string $objetivo, string $tipo, string $chave, float $valor, array $dados = []): void
    {
        $this->sinais[$tipo.'|'.$chave] = ['objetivo' => $objetivo, 'tipo' => $tipo, 'chave' => $chave, 'valor' => round($valor, 2), 'dados' => $dados];
    }

    /** @return list<array{objetivo: string, tipo: string, chave: string, valor: float, dados: array<string, mixed>}> */
    public function sinais(): array
    {
        return array_values($this->sinais);
    }

    /** Conta algo que a fonte deixou de propor e por quê (ex.: bloqueadas por OS atrasada). */
    public function anotar(string $contador, int $n = 1): void
    {
        $this->contadores[$contador] = ($this->contadores[$contador] ?? 0) + $n;
    }

    public function contador(string $contador): int
    {
        return $this->contadores[$contador] ?? 0;
    }

    /** @return array<string, int> */
    public function contadores(): array
    {
        return $this->contadores;
    }

    /** @return array{objetivo: string, tipo: string, chave: string, valor: float, dados: array<string, mixed>}|null */
    public function sinal(string $tipo, string $chave = 'empresa'): ?array
    {
        return $this->sinais[$tipo.'|'.$chave] ?? null;
    }

    /** @param  array<string, mixed>  $dados */
    public function completarSinal(string $tipo, string $chave, array $dados): void
    {
        if (isset($this->sinais[$tipo.'|'.$chave])) {
            $this->sinais[$tipo.'|'.$chave]['dados'] = array_merge($this->sinais[$tipo.'|'.$chave]['dados'], $dados);
        }
    }
}
