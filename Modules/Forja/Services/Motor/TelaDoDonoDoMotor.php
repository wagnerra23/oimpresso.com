<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use App\Contracts\Motor\TelaDoDono;
use Illuminate\Http\Request;
use Modules\Forja\Http\Controllers\Motor\MotorController;

/**
 * A parte do dono na tela única da Jana: entrega a mesma montagem de /forja/motor
 * ({@see MotorController::dadosDaTela}), que confere o dono de novo e recusa com 403.
 */
final class TelaDoDonoDoMotor implements TelaDoDono
{
    public function __construct(private readonly MotorController $motor) {}

    public function disponivelPara(Request $request): bool
    {
        return $this->motor->podeDecidir($request);
    }

    public function dados(Request $request): array
    {
        return array_intersect_key($this->motor->dadosDaTela($request), array_flip(self::PARTES));
    }
}
