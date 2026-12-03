<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\Contracts\Busca\FonteDePessoas;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Pacientes da clínica na busca global (PR U2 · U2-02). Quem não vê pacientes não acha ninguém; quem
 * vê dado clínico abre a ficha; a Recepção vai para a agenda já com a pessoa escolhida — a ficha ela
 * nunca abre (C4-09).
 */
final class PacientesNaBusca implements FonteDePessoas
{
    public function __construct(private readonly PacientesDaClinica $pacientes) {}

    public function buscar(Authenticatable $user, int $businessId, string $busca, int $limite): array
    {
        if (! $user instanceof \App\User || ! $user->can('clinica.pacientes.ver')) {
            return [];
        }
        $clinico = $user->can('clinica.clinico.ver');
        $agenda = $user->can('clinica.agenda');

        return array_map(function (array $p) use ($clinico, $agenda) {
            $detalhe = array_filter([
                $p['celular_final'] !== null ? 'celular final '.$p['celular_final'] : null,
                $p['cpf_final'] !== null ? 'CPF final '.$p['cpf_final'] : null,
            ]);

            return [
                'id' => $p['id'],
                'nome' => $p['nome'],
                'detalhe' => $detalhe === [] ? 'Paciente' : 'Paciente · '.implode(' · ', $detalhe),
                'href' => $clinico ? '/clinica/pacientes/'.$p['id'] : ($agenda ? '/clinica/consultas?paciente='.$p['id'] : '/clinica/pacientes?busca='.rawurlencode($p['nome'])),
            ];
        }, $this->pacientes->listar($businessId, $busca, $limite));
    }
}
