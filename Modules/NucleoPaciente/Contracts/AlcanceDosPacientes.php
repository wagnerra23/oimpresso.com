<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Modules\NucleoPaciente\Entities\Paciente;

/**
 * Quem vê quais pacientes na lista "Pacientes" da SAÚDE (ADR 0466 item 5 · ADR 0485 D1).
 *
 * O cadastro é do NucleoPaciente; a regra de alcance (carteira ou equipe do plano) e a ficha que a
 * linha abre (o Dossiê, ADR 0485 D2) são do LinhaCuidado, que implementa este contrato. Assim o
 * núcleo não depende do LinhaCuidado (ADR 0461 D5). Sem implementação ligada, a lista não existe.
 */
interface AlcanceDosPacientes
{
    /** A lista abre para este usuário nesta empresa? */
    public function liberado(Authenticatable $user, int $businessId): bool;

    /**
     * Restringe a consulta de pacientes ao que o usuário pode ver.
     *
     * @param  Builder<Paciente>  $pacientes
     * @return Builder<Paciente>
     */
    public function restringir(Builder $pacientes, Authenticatable $user): Builder;

    /** Endereço da ficha do paciente (o Dossiê). */
    public function endereco(int $pacienteId): string;
}
