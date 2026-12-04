<?php

declare(strict_types=1);

namespace Modules\Fisio\Services;

use Modules\Fisio\Entities\Patient;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Services\Portal\ExtensoesDoPortal as ExtensoesDoNucleo;

/**
 * Cartões dos outros módulos no app do paciente. A lista e o contrato são do NucleoPaciente
 * (`nucleopaciente.portal_extensoes`, `Modules\NucleoPaciente\Contracts\CartaoDoPortal` · ADR 0485 D4).
 * Aqui só se troca a ficha do Fisio pelo paciente do núcleo, que tem o mesmo id.
 */
class ExtensoesDoPortal
{
    public function __construct(private readonly ExtensoesDoNucleo $nucleo) {}

    /** @return list<array{chave: string, titulo: string, descricao: string, href: string, alerta: bool}> */
    public function cartoes(Patient $ficha, string $token): array
    {
        $paciente = Paciente::withoutGlobalScopes() // SUPERADMIN: rota pública; empresa da ficha, explícita.
            ->where('business_id', (int) $ficha->business_id)
            ->whereKey((int) $ficha->id)
            ->first();

        return $paciente === null ? [] : $this->nucleo->cartoes($paciente, $token);
    }
}
