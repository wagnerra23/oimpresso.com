<?php

namespace Modules\Juridico\Services\Calculo;

use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Direitos\Services\SimuladorLc142;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Cnis;

/**
 * Cálculo previdenciário do caso (US-JURIDICO-009): monta a entrada do núcleo puro a partir da ÚLTIMA leitura do
 * CNIS do caso (vínculos e remunerações mês a mês, US-JURIDICO-004) + sexo e data de nascimento que o advogado
 * informa, e devolve aptidão por regra, RMI estimada e memória. Tudo pelo business_id do caso (ADR 0093).
 * Benefício (auxílio etc.) fica fora do tempo, como no LeitorCnis. Nada é gravado.
 */
class CalculoDoCaso
{
    public function __construct(private readonly SimuladorLc142 $lc142) {}

    /**
     * @param  array{sexo: string, nascimento: string, referencia?: string|null, acidentaria?: bool, deficiencia_seqs?: list<int>}  $dados
     * @return array<string, mixed>
     */
    public function calcular(Caso $caso, array $dados): array
    {
        $leitura = Cnis::query()->where('business_id', $caso->business_id)->where('caso_id', $caso->id)->orderByDesc('id')->first();
        if ($leitura === null) {
            throw ValidationException::withMessages(['cnis' => 'Leia o CNIS do caso antes de calcular.']);
        }

        $periodos = [];
        $com = 0;
        $sem = 0;
        $seqsDef = array_map('intval', (array) ($dados['deficiencia_seqs'] ?? []));
        foreach ((array) $leitura->vinculos as $v) {
            if (! empty($v['beneficio'])) {
                continue;
            }
            $periodos[] = ['inicio' => (string) $v['inicio'], 'fim' => $v['fim'] !== null ? (string) $v['fim'] : null];
            in_array((int) $v['seq'], $seqsDef, true) ? $com += (int) $v['dias'] : $sem += (int) $v['dias'];
        }

        $entrada = [
            'sexo' => $dados['sexo'],
            'nascimento' => $dados['nascimento'],
            'referencia' => $dados['referencia'] ?? (string) ($leitura->resumo['referencia'] ?? date('Y-m-d')),
            'periodos' => $periodos,
            'salarios' => (array) ($leitura->resumo['remuneracoes'] ?? []),
            'acidentaria' => (bool) ($dados['acidentaria'] ?? false),
        ];
        if ($seqsDef !== []) {
            // Meses aproximados (dias ÷ 30), como a SimulacaoDoCaso; concomitância dentro de cada grupo o advogado confere.
            $entrada['lc142'] = ['meses_com' => intdiv($com, 30), 'meses_sem' => intdiv($sem, 30)];
        }

        try {
            $r = (new CalculadoraPrevidenciaria(new Tabelas(), $this->lc142))->calcular($entrada);
        } catch (InvalidArgumentException|DadoOficialAusente $e) {
            throw ValidationException::withMessages(['calculo' => $e->getMessage()]);
        }

        $tabelas = new Tabelas();
        $alertas = (new ConferenciaDoCnis($tabelas))->alertas((array) $leitura->vinculos, $entrada['salarios'], $entrada['referencia']);

        return $r + ['alertas' => $alertas, 'cnis' => [
            'id' => $leitura->id,
            'lido_em' => $leitura->created_at?->toDateString(),
            'tem_remuneracoes' => ! empty($leitura->resumo['remuneracoes']),
            'observacao' => empty($leitura->resumo['remuneracoes'])
                ? 'Esta leitura do CNIS não tem as remunerações mês a mês: leia o extrato de novo (com as tabelas de remuneração) para estimar o valor.'
                : null,
        ]];
    }
}
