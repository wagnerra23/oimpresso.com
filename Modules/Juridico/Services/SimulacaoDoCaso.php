<?php

namespace Modules\Juridico\Services;

use Carbon\CarbonImmutable;
use Modules\Direitos\Services\SimuladorLc142;

/**
 * Simulador LC 142 do Direitos aplicado ao CNIS do caso (US-JURIDICO-006). A regra é a do Direitos
 * ({@see SimuladorLc142::simular()}) — aqui só se transformam os vínculos lidos do CNIS em meses com e sem
 * deficiência, sem contar duas vezes o período concomitante:
 *
 *  - o advogado marca quais vínculos foram na condição de pessoa com deficiência (quem decide o grau é a
 *    avaliação do INSS: o simulador mostra os três);
 *  - meses com deficiência = dias da união dos vínculos marcados ÷ 30; meses sem = dias da união de todos os
 *    vínculos menos os com deficiência, ÷ 30 (arredonda para baixo, como o simulador);
 *  - benefício fica fora; vínculo sem data de fim conta até a referência da leitura.
 *
 * Só tempo — nunca valor de benefício.
 */
class SimulacaoDoCaso
{
    public function __construct(private readonly SimuladorLc142 $simulador) {}

    /**
     * @param  list<array<string, mixed>>  $vinculos  como gravados em jr_cnis.vinculos
     * @param  list<int>  $seqsComDeficiencia
     * @return array<string, mixed>
     */
    public function simular(array $vinculos, array $seqsComDeficiencia, string $sexo, ?int $idade, string $referencia): array
    {
        $ref = CarbonImmutable::parse($referencia)->startOfDay();
        $todos = [];
        $com = [];
        foreach ($vinculos as $v) {
            if (! empty($v['beneficio'])) {
                continue;
            }
            $intervalo = [CarbonImmutable::parse((string) $v['inicio']), $v['fim'] !== null ? CarbonImmutable::parse((string) $v['fim']) : $ref];
            $todos[] = $intervalo;
            if (in_array((int) $v['seq'], $seqsComDeficiencia, true)) {
                $com[] = $intervalo;
            }
        }
        $diasCom = $this->diasDaUniao($com);
        $diasSem = max(0, $this->diasDaUniao($todos) - $diasCom);

        $periodos = [];
        foreach (['com' => [intdiv($diasCom, 30), true], 'sem' => [intdiv($diasSem, 30), false]] as [$meses, $def]) {
            while ($meses > 0) {
                $parte = min($meses, SimuladorLc142::MAX_MESES_POR_PERIODO);
                $periodos[] = ['meses' => $parte, 'deficiencia' => $def];
                $meses -= $parte;
            }
        }

        return $this->simulador->simular($sexo, $periodos, $idade) + ['dias_com_deficiencia' => $diasCom, 'dias_sem_deficiencia' => $diasSem];
    }

    /** @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $intervalos */
    private function diasDaUniao(array $intervalos): int
    {
        usort($intervalos, static fn ($a, $b) => $a[0] <=> $b[0]);
        $dias = 0;
        $atual = null;
        foreach ($intervalos as [$i, $f]) {
            if ($f->lessThan($i)) {
                continue;
            }
            if ($atual !== null && $i->lessThanOrEqualTo($atual[1]->addDay())) {
                if ($f->greaterThan($atual[1])) {
                    $atual[1] = $f;
                }

                continue;
            }
            if ($atual !== null) {
                $dias += (int) $atual[0]->diffInDays($atual[1]) + 1;
            }
            $atual = [$i, $f];
        }
        if ($atual !== null) {
            $dias += (int) $atual[0]->diffInDays($atual[1]) + 1;
        }

        return $dias;
    }
}
