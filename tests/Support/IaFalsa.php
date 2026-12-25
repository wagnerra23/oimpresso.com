<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Contracts\Ia\LimiteDeIa;
use App\Exceptions\LimiteDeIaAtingido;

/**
 * O limite de IA trocado por um dublê, para os testes das funções da loja: conta os usos em memória e para quando mandam.
 * Junto com `Agente::fake()`, nenhuma chamada real sai daqui.
 */
final class IaFalsa implements LimiteDeIa
{
    /** @var list<array{empresa: int, funcao: string, user: int|null}> */
    public array $usos = [];

    /** nulo = sem limite definido; 0 = acabou */
    public ?int $franquia = 1000;

    public static function ligar(): self
    {
        $falsa = new self;
        app()->instance(LimiteDeIa::class, $falsa);
        config(['copiloto.dry_run' => false]);

        return $falsa;
    }

    public function estado(int $businessId): array
    {
        $parada = $this->franquia === null || count($this->usos) >= $this->franquia;

        return ['respostas' => count($this->usos), 'franquia' => $this->franquia, 'parada' => $parada, 'conversa_parada' => $parada, 'volta_em' => '2027-01-01'];
    }

    public function usar(int $businessId, string $funcao, callable $chamada, ?int $userId = null): mixed
    {
        if (($e = $this->estado($businessId))['parada']) {
            throw new LimiteDeIaAtingido($e);
        }
        $r = $chamada();
        $this->usos[] = ['empresa' => $businessId, 'funcao' => $funcao, 'user' => $userId];

        return $r;
    }
}
