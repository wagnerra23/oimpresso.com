<?php

namespace Modules\EducacaoFisica\Services;

use Modules\Fisio\Entities\Checkin;
use Modules\Fisio\Entities\Record;

/**
 * Porta única do EducacaoFisica para o que é do Fisio (ADR 0461 D5 · US-EF-002/003). Lê SÓ pelos
 * Models do módulo dono, que já aplicam o escopo de empresa — nunca a tabela:
 *
 *  - `Record::secaoDoLaudo()` → diagnóstico, prognóstico e CIF da última avaliação ASSINADA da fisio,
 *    que vira o rascunho do resumo de alta na passagem;
 *  - `Checkin` → a dor que o paciente informou no app do Fisio nas últimas 24 h, sugerida como dor de 24 h
 *    no ajuste de dose (o profissional confirma).
 *
 * Sem o módulo Fisio instalado, devolve vazio e a tela pede o texto à mão.
 */
class DadosDaFisio
{
    public function disponivel(): bool
    {
        return class_exists(Record::class) && class_exists(Checkin::class);
    }

    /** @return array{texto: string, assinado_em: string|null}|null */
    public function resumoDeAlta(int $pacienteId): ?array
    {
        if (! $this->disponivel()) {
            return null;
        }
        $secao = Record::secaoDoLaudo($pacienteId);
        if ($secao === null) {
            return null;
        }
        $linhas = array_filter([
            $secao['diagnostico'] !== null ? 'Diagnóstico cinesiológico-funcional: '.$secao['diagnostico'] : null,
            $secao['prognostico'] !== null ? 'Prognóstico: '.$secao['prognostico'] : null,
            $secao['cif'] !== [] ? 'CIF: '.implode(', ', array_map(
                static fn (array $c) => $c['codigo'].'.'.$c['qualificador'],
                $secao['cif'],
            )) : null,
            $secao['crefito'] !== null ? 'Fisioterapeuta: CREFITO '.$secao['crefito'] : null,
        ]);
        if ($linhas === []) {
            return null;
        }

        return ['texto' => implode("\n", $linhas), 'assinado_em' => $secao['assinado_em']];
    }

    /** Dor do check-in do app num dia exato (a dor de 24 h depois da bateria · US-EF-004). */
    public function dorNoDia(int $pacienteId, string $dia): ?int
    {
        if (! $this->disponivel()) {
            return null;
        }
        $dor = Checkin::query()->where('patient_id', $pacienteId)->whereDate('date', $dia)->value('pain');

        return $dor === null ? null : (int) $dor;
    }

    /** Dor do check-in do app de hoje ou de ontem. @return array{data: string, dor: int}|null */
    public function dor24h(int $pacienteId, ?string $hoje = null): ?array
    {
        if (! $this->disponivel()) {
            return null;
        }
        $hoje ??= now()->toDateString();
        $c = Checkin::query()->where('patient_id', $pacienteId)->whereNotNull('pain')
            ->whereBetween('date', [now()->parse($hoje)->subDay()->toDateString(), $hoje])
            ->orderByDesc('date')->first();

        return $c === null ? null : ['data' => $c->date->toDateString(), 'dor' => (int) $c->pain];
    }
}
