<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Recursos;

use App\Contracts\Chamados\PrazoDoChamado;

final class PrazoDoChamadoDaEmpresa implements PrazoDoChamado
{
    public function __construct(private readonly RecursosDoAtendimento $recursos) {}

    public function horas(int $businessId): array
    {
        if (! $this->recursos->ligado($businessId, 'prazo_do_chamado')) {
            return [];
        }

        return array_filter(array_map('intval', (array) $this->recursos->ajuste($businessId, 'horas_do_chamado')));
    }
}
