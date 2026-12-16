<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Memoria;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\DecisaoDoDono;

/**
 * "Cedo demais" na recusa (US-FORJA-015, onda C): o dono acha que aquele tipo de cartão, naquela
 * faixa de atraso, chega antes da hora. O motor passa a propor mais tarde por dois caminhos:
 *
 * 1. O MESMO cartão (ação + chave) não volta enquanto a dívida estiver na mesma faixa
 *    (`acao_chave` igual), por até `cedo_demais_adia_dias`. Na próxima faixa ele pode voltar.
 * 2. A chance daquele `acao_chave` cai uma fatia (`cedo_demais_queda`) por recusa assim nos
 *    últimos `cedo_demais_dias`, nunca abaixo de `cedo_demais_piso` vezes a chance medida: nunca zera.
 *    Com nota menor o cartão desce na lista e sai do resumo da manhã.
 *
 * Por que fora dos pesos: a tabela de pesos é a MEDIÇÃO (só tratado + aprovado conta). Recusa
 * não entra nela; o fator é aplicado por cima, na hora do ciclo, e fica escrito na explicação do
 * cartão (`cedo_demais`). O grupo de controle é sorteado por hash da chave, sem olhar a chance,
 * então continua valendo. Tirar a recusa da janela devolve a chance de antes.
 *
 * Só lê tarefas da empresa que chamou (`business_id` em toda consulta). Puro de efeito.
 */
class CedoDemais
{
    /**
     * Recusas "cedo demais" da empresa nos últimos dias, por `acao_chave`.
     *
     * @return array<string, int>
     */
    public function contagem(int $businessId, CarbonImmutable $hoje): array
    {
        $saida = [];
        foreach ($this->recusas($businessId, $hoje, self::dias()) as $t) {
            $saida[(string) $t->acao_chave] = ($saida[(string) $t->acao_chave] ?? 0) + 1;
        }

        return $saida;
    }

    /**
     * Os cartões que o dono adiou e ainda estão na mesma faixa: "acao_tipo|chave" → acao_chave.
     *
     * @return array<string, string>
     */
    public function adiados(int $businessId, CarbonImmutable $hoje): array
    {
        $saida = [];
        foreach ($this->recusas($businessId, $hoje, self::diasAdia()) as $t) {
            $saida[$t->acao_tipo.'|'.$t->chave] = (string) $t->acao_chave;
        }

        return $saida;
    }

    /** Fator sobre a chance para N recusas "cedo demais": 1 sem recusa, nunca abaixo do piso. */
    public static function fator(int $recusas): float
    {
        if ($recusas <= 0) {
            return 1.0;
        }
        $queda = min(0.9, max(0.0, (float) config('projectmgmt.motor.cedo_demais_queda', 0.15)));
        $piso = min(1.0, max(0.1, (float) config('projectmgmt.motor.cedo_demais_piso', 0.5)));

        return round(max($piso, (1 - $queda) ** $recusas), 4);
    }

    /**
     * Para o recibo da recusa: a chance do tipo de cartão antes e depois desta recusa.
     *
     * @return array{acao_chave: string, recusas: int, fator_antes: float, fator_depois: float, piso: float}
     */
    public function registro(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): array
    {
        $antes = $this->contagem($businessId, $hoje)[(string) $tarefa->acao_chave] ?? 0;

        return [
            'acao_chave'   => (string) $tarefa->acao_chave,
            'recusas'      => $antes + 1,
            'fator_antes'  => self::fator($antes),
            'fator_depois' => self::fator($antes + 1),
            'piso'         => min(1.0, max(0.1, (float) config('projectmgmt.motor.cedo_demais_piso', 0.5))),
        ];
    }

    public static function dias(): int
    {
        return max(1, min(365, (int) config('projectmgmt.motor.cedo_demais_dias', 90)));
    }

    public static function diasAdia(): int
    {
        return max(1, min(90, (int) config('projectmgmt.motor.cedo_demais_adia_dias', 30)));
    }

    /** @return \Illuminate\Support\Collection<int, Tarefa> */
    private function recusas(int $businessId, CarbonImmutable $hoje, int $dias): \Illuminate\Support\Collection
    {
        if ($businessId <= 0) {
            return collect();
        }

        return Tarefa::query()
            ->where('business_id', $businessId)
            ->where('status', Tarefa::RECUSADA)
            ->where('decidida_em', '>=', $hoje->startOfDay()->subDays($dias)->toDateTimeString())
            ->where('explicacao', 'like', '%'.DecisaoDoDono::MOTIVO_CEDO_DEMAIS.'%')
            ->limit(2000)
            ->get(['id', 'acao_tipo', 'acao_chave', 'chave', 'explicacao'])
            ->filter(static fn (Tarefa $t): bool => (((array) $t->explicacao)['recusa']['tipo'] ?? null) === DecisaoDoDono::MOTIVO_CEDO_DEMAIS)
            ->values();
    }
}
