<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

/**
 * Tarefa candidata, antes de ir ao banco. Puro PHP — a mesma entrada dá a mesma
 * nota (ADR 0496 item 2). `explicacao` carrega os números que levaram à nota.
 */
final class Candidata
{
    public float $chance = 0.5;

    public float $pontuacao = 0.0;

    public string $grupo = 'tratado';

    public ?string $aviso = null;

    /**
     * @param  array<string, mixed>  $explicacao
     */
    public function __construct(
        public readonly string $objetivo,
        public readonly string $acaoTipo,
        public readonly string $acaoChave,
        public readonly string $chave,
        public readonly string $titulo,
        public readonly float $rsEmJogo,
        public readonly float $urgencia,
        public readonly int $minutosDono,
        public readonly float $risco,
        public readonly bool $prazoCurto = false,
        public readonly bool $riscoFiscal = false,
        public array $explicacao = [],
    ) {}
}
