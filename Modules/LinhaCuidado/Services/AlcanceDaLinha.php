<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\NucleoPaciente\Contracts\AlcanceDosPacientes;

/**
 * Alcance da lista "Pacientes" do NucleoPaciente (ADR 0466 item 5): a MESMA regra do Dossiê
 * ({@see DossieDoPaciente::podeVer}). Com a carteira, todos os pacientes da empresa; sem ela, só os
 * pacientes de planos em que o usuário está na equipe. Cada linha abre o Dossiê.
 */
class AlcanceDaLinha implements AlcanceDosPacientes
{
    public function __construct(private readonly LinhaCuidadoAcesso $acesso) {}

    public function liberado(Authenticatable $user, int $businessId): bool
    {
        return $this->acesso->liberado($user, $businessId);
    }

    public function restringir(Builder $pacientes, Authenticatable $user): Builder
    {
        if ($this->acesso->veCarteira($user)) {
            return $pacientes;
        }

        return $pacientes->whereIn(
            $pacientes->qualifyColumn('id'),
            $this->acesso->restringir(Plano::query(), $user)->select('paciente_id')
        );
    }

    public function endereco(int $pacienteId): string
    {
        return '/linha-cuidado/pacientes/'.$pacienteId;
    }
}
