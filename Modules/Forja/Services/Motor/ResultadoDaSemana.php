<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Resultado;
use Modules\Forja\Entities\Motor\Tarefa;

/**
 * O resultado da semana em uma linha (onda B): quanto o motor trouxe a mais que o grupo de
 * controle na última semana fechada (segunda a domingo), em quantos cartões aprovados.
 *
 * Mesma base do RelatorioMensal (`forja_motor_resultados`): tratado = caso do grupo tratado que o
 * dono aprovou (`contou_para_peso`), medido na semana; controle = casos sorteados que ficaram sem
 * a ação. Uma semana tem poucos casos de controle, então a comparação usa o controle dos últimos
 * 90 dias até o fim da semana, por tipo de ação:
 *
 *     a mais = Σ por tipo (recuperado dos tratados na semana − tratados × média por caso do controle)
 *
 * Um tipo só entra quando o controle dele tem ao menos {@see RelatorioMensal::AMOSTRA_MINIMA} casos
 * medidos. Sem tratado medido na semana, ou sem controle suficiente, a linha diz isso em vez de
 * inventar número. Tudo por regra, sem IA; `business_id` explícito em toda consulta.
 */
final class ResultadoDaSemana
{
    /** Dias de controle usados como base de comparação, contados até o fim da semana. */
    public const DIAS_DE_CONTROLE = 90;

    /**
     * @return array{inicio: string, fim: string, texto: string, suficiente: bool, a_mais: ?float, cartoes: int, sem_base: int}
     */
    public function calcular(int $businessId, CarbonImmutable $hoje): array
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório no resultado da semana.');
        }
        [$inicio, $fim] = self::semanaFechada($hoje);

        $tratados = Resultado::query()
            ->where('business_id', $businessId)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->where('contou_para_peso', true)
            ->whereDate('medido_em', '>=', $inicio->toDateString())
            ->whereDate('medido_em', '<=', $fim->toDateString())
            ->orderBy('id')
            ->get(['id', 'tarefa_id', 'acao_chave', 'rs_recuperado']);
        $controle = Resultado::query()
            ->where('business_id', $businessId)
            ->where('grupo', Tarefa::GRUPO_CONTROLE)
            ->whereDate('medido_em', '>=', $fim->subDays(self::DIAS_DE_CONTROLE - 1)->toDateString())
            ->whereDate('medido_em', '<=', $fim->toDateString())
            ->orderBy('id')
            ->get(['id', 'tarefa_id', 'acao_chave', 'rs_recuperado']);

        $ids = $tratados->pluck('tarefa_id')->merge($controle->pluck('tarefa_id'))->unique()->values()->all();
        $tipos = $ids === [] ? collect() : Tarefa::query()
            ->where('business_id', $businessId)
            ->whereIn('id', $ids)
            ->pluck('acao_tipo', 'id');
        $tipo = static fn (Resultado $r): string => (string) ($tipos[$r->tarefa_id] ?? strtok((string) $r->acao_chave, ':'));

        /** @var array<string, array{n: int, rs: float}> $porTipoControle */
        $porTipoControle = [];
        foreach ($controle as $r) {
            $k = $tipo($r);
            $porTipoControle[$k] ??= ['n' => 0, 'rs' => 0.0];
            $porTipoControle[$k]['n']++;
            $porTipoControle[$k]['rs'] += (float) $r->rs_recuperado;
        }
        /** @var array<string, array{n: int, rs: float}> $porTipoTratado */
        $porTipoTratado = [];
        foreach ($tratados as $r) {
            $k = $tipo($r);
            $porTipoTratado[$k] ??= ['n' => 0, 'rs' => 0.0];
            $porTipoTratado[$k]['n']++;
            $porTipoTratado[$k]['rs'] += (float) $r->rs_recuperado;
        }

        $aMais = 0.0;
        $cartoes = 0;
        $semBase = 0;
        foreach ($porTipoTratado as $k => $t) {
            $c = $porTipoControle[$k] ?? ['n' => 0, 'rs' => 0.0];
            if ($c['n'] < RelatorioMensal::AMOSTRA_MINIMA) {
                $semBase += $t['n'];

                continue;
            }
            $aMais += $t['rs'] - $t['n'] * ($c['rs'] / $c['n']);
            $cartoes += $t['n'];
        }
        $suficiente = $cartoes > 0;
        $aMais = $suficiente ? round($aMais, 2) : null;

        return [
            'inicio'     => $inicio->toDateString(),
            'fim'        => $fim->toDateString(),
            'texto'      => self::texto($inicio, $fim, $aMais, $cartoes, $semBase),
            'suficiente' => $suficiente,
            'a_mais'     => $aMais,
            'cartoes'    => $cartoes,
            'sem_base'   => $semBase,
        ];
    }

    /**
     * A última semana fechada (segunda a domingo) antes do dia de hoje (a data de `$hoje`, como o
     * chamador a passou: o dia do dono).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function semanaFechada(CarbonImmutable $hoje): array
    {
        $inicio = CarbonImmutable::parse($hoje->toDateString(), 'America/Sao_Paulo')->startOfWeek(CarbonImmutable::MONDAY)->subWeek();

        return [$inicio, $inicio->addDays(6)];
    }

    /** A linha, montada por regra (pura: a mesma entrada dá o mesmo texto). */
    public static function texto(CarbonImmutable $inicio, CarbonImmutable $fim, ?float $aMais, int $cartoes, int $semBase): string
    {
        $semana = 'Na semana passada ('.$inicio->format('d/m').' a '.$fim->format('d/m').')';
        if ($aMais === null) {
            if ($semBase === 0) {
                return $semana.', nenhum cartão aprovado teve o resultado medido ainda: sem número para comparar com o grupo de controle.';
            }

            return sprintf(
                '%s, %d %s o resultado medido, mas o grupo de controle ainda é pequeno (menos de %d casos por tipo): sem número confiável ainda.',
                $semana, $semBase, $semBase === 1 ? 'cartão aprovado teve' : 'cartões aprovados tiveram', RelatorioMensal::AMOSTRA_MINIMA,
            );
        }

        $quanto = match (true) {
            $aMais > 0 => 'trouxe '.self::brl($aMais).' a mais que o grupo de controle',
            $aMais < 0 => 'trouxe '.self::brl(abs($aMais)).' a menos que o grupo de controle',
            default    => 'trouxe o mesmo que o grupo de controle',
        };
        $linha = sprintf('%s, o motor %s, em %d %s.', $semana, $quanto, $cartoes, $cartoes === 1 ? 'cartão aprovado' : 'cartões aprovados');
        if ($semBase > 0) {
            $linha .= sprintf(' %d %s de fora: o grupo de controle desse tipo ainda é pequeno.', $semBase, $semBase === 1 ? 'cartão ficou' : 'cartões ficaram');
        }

        return $linha;
    }

    private static function brl(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }
}
