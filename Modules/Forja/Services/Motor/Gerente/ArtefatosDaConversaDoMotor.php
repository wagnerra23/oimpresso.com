<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente;

use App\Contracts\Motor\ArtefatosDaConversa;
use Carbon\CarbonImmutable;

/** A Jana guarda em Artefatos o arquivo montado na conversa (UC-JUNICA-63). */
final class ArtefatosDaConversaDoMotor implements ArtefatosDaConversa
{
    public function __construct(private readonly ArtefatosDoDono $artefatos) {}

    public function guardar(int $businessId, int $userId, int $mensagemId, string $pedido, string $resposta): ?array
    {
        return $this->artefatos->guardarDaConversa($businessId, $userId, $mensagemId, $pedido, $resposta, CarbonImmutable::now());
    }
}
