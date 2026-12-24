<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Automacao;

use App\Contracts\Ia\LimiteDeIa;
use App\Exceptions\LimiteDeIaAtingido;
use Closure;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;

/** Única porta da oficina para a IA paga: a chamada passa pelo limite da empresa, que confere antes e conta o uso depois. */
final class ChamadaDeIa
{
    public function __construct(private readonly LimiteDeIa $limite) {}

    /** @param Closure():mixed $chamar */
    public function pedir(int $businessId, string $uso, Closure $chamar): mixed
    {
        try {
            return $this->limite->usar($businessId, $uso, $chamar, auth()->id() === null ? null : (int) auth()->id());
        } catch (LimiteDeIaAtingido $e) {
            throw $e; // a mensagem do limite já é a da tela
        } catch (\Throwable $e) {
            report($e);
            throw new RegraDaOficina('A IA não respondeu agora. Tente de novo daqui a pouco.');
        }
    }
}
