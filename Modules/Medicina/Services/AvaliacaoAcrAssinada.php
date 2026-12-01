<?php

namespace Modules\Medicina\Services;

use App\Contracts\Prontuario\ForneceAvaliacaoAssinada;

/**
 * WPI e SSS (ACR 2016) no prontuário médico, SEM calcular nada aqui (US-MED-003).
 *
 * A soma e o critério do ACR 2016 moram só no núcleo regulado do DiagnosticoFibro (ADR 0458 D7).
 * O Medicina mostra a avaliação ASSINADA mais recente de lá, pelo contrato do núcleo
 * {@see ForneceAvaliacaoAssinada} — nenhum dos dois módulos importa o outro. Só saem os escores
 * WPI e SSS, a data e quem assinou: o critério e a decisão do médico ficam no módulo dono. Sem
 * implementação ligada (`app()->bound()` falso), a tela diz que não há avaliação assinada.
 */
class AvaliacaoAcrAssinada
{
    public function __construct(private readonly PacienteDoPlano $pacientes) {}

    /** @return array{wpi: int, sss: int, assinado_em: string, medico: string}|null */
    public function maisRecente(int $businessId, int $pacienteId): ?array
    {
        if (! app()->bound(ForneceAvaliacaoAssinada::class)) {
            return null;
        }
        $contato = $this->pacientes->contatoId($pacienteId);
        if ($contato === null) {
            return null;
        }
        $a = app(ForneceAvaliacaoAssinada::class)->assinadaMaisRecente($businessId, $contato);
        if ($a === null) {
            return null;
        }

        return [
            'wpi' => (int) $a['escores']['wpi'],
            'sss' => (int) $a['escores']['sss'],
            'assinado_em' => (string) $a['assinado_em'],
            'medico' => trim($a['medico']['nome'].' · CRM '.$a['medico']['crm_numero'].'/'.$a['medico']['crm_uf']),
        ];
    }
}
