<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;

/**
 * Margem · revisar a OS que refugou bem acima do normal da empresa.
 *
 * Fonte: o sinal `refugo_acima_do_normal` da Produção (`pcp_refugos`): OS por item com refugo nos
 * últimos `dias_revisar_refugo` dias (padrão 7) cuja taxa (refugo ÷ quantidade) passa do maior
 * entre `limite_revisar_refugo_percent` (padrão 10%) e `fator_revisar_refugo` (padrão 2) × o normal
 * dos últimos 90 dias. Uma candidata por OS (chave `op:<id>`).
 * R$ em jogo = o material reposto pelas peças refugadas (`pcp_consumos` do refugo), 0 sem baixa.
 * Urgência: taxa de 3× o corte ou mais = 2,0; de 2× = 1,5; acima do corte = 1,2.
 *
 * Rendeu (janela 14 dias) = nenhum refugo novo apontado na OS depois do dia do cartão. O material
 * refugado já foi gasto: R$ recuperado é sempre 0, a medida diz só se o refugo parou. Ação interna.
 */
final class RefugoAcimaDoNormalFonte implements FonteDeTarefas
{
    use LeSinalDoModuloDono;

    public const ACAO = 'revisar_refugo';

    public const SINAL = 'refugo_acima_do_normal';

    public function objetivo(): string
    {
        return 'margem';
    }

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function janelaDias(): int
    {
        return (int) config('projectmgmt.motor.janela_revisar_refugo', 14);
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        $fatos = $this->fatosDoSinal(self::SINAL, $ctx, [
            'dias'           => (int) $ctx->cfg('dias_revisar_refugo', 7),
            'base_dias'      => (int) $ctx->cfg('base_dias_revisar_refugo', 90),
            'limite_percent' => (float) $ctx->cfg('limite_revisar_refugo_percent', 10),
            'fator'          => (float) $ctx->cfg('fator_revisar_refugo', 2),
        ]);
        $saida = [];
        $custoTotal = 0.0;
        foreach ($fatos as $f) {
            $d = $f['dados'];
            $ordemId = (int) ($d['ordem_id'] ?? 0);
            if ($ordemId <= 0) {
                continue;
            }
            $custo = round((float) ($d['custo_refugo'] ?? 0.0), 2);
            $taxa = (float) ($d['taxa_percent'] ?? 0.0);
            $corte = max(0.1, (float) ($d['corte_percent'] ?? 0.0));
            $produto = trim((string) ($d['produto'] ?? ''));
            $custoTotal += $custo;

            $saida[] = new Candidata(
                objetivo: 'margem',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO,
                chave: 'op:'.$ordemId,
                titulo: sprintf(
                    'Revisar o refugo da %s%s: %s%% refugado, o normal é %s%%, R$ %s de material perdido',
                    (string) ($d['numero'] ?? 'OP '.$ordemId),
                    $produto !== '' ? ' ('.$produto.')' : '',
                    self::percentual($taxa),
                    self::percentual((float) ($d['normal_percent'] ?? 0.0)),
                    self::reais($custo),
                ),
                rsEmJogo: $custo,
                urgencia: self::urgencia($taxa, $corte),
                minutosDono: (int) $ctx->cfg('minutos_revisar_refugo', 10),
                risco: (float) $ctx->cfg('risco_revisar_refugo', 0.02),
                explicacao: [
                    'ordem_id'         => $ordemId,
                    'numero'           => $d['numero'] ?? null,
                    'produto'          => $produto !== '' ? $produto : null,
                    'quantidade'       => $d['quantidade'] ?? null,
                    'refugado'         => $d['refugado'] ?? null,
                    'taxa_percent'     => $taxa,
                    'normal_percent'   => $d['normal_percent'] ?? null,
                    'corte_percent'    => $corte,
                    'motivo_principal' => $d['motivo_principal'] ?? null,
                    'custo_refugo'     => $custo,
                    'ultimo_refugo_em' => $d['ultimo_refugo_em'] ?? null,
                    'regra'            => 'taxa da OS ≥ o maior entre o limite e o fator × o normal de 90 dias; R$ = material reposto pelo refugo',
                    'origem'           => 'Produção · refugo apontado (sinal '.self::SINAL.')',
                ],
            );
        }
        $ctx->registrarSinal('margem', 'os_com_refugo_alto', 'empresa', (float) count($saida), ['custo' => round($custoTotal, 2)]);

        return $saida;
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $ordemId = (int) ($tarefa->explicacao['ordem_id'] ?? 0);
        $agora = $ordemId > 0 ? $this->situacaoDoSinal(self::SINAL, $businessId, 'ordem:'.$ordemId, $hoje) : null;
        if ($agora === null) {
            return null;
        }
        $diaDoCartao = CarbonImmutable::parse((string) $tarefa->ciclo_data)->toDateString();
        $ultimo = $agora['ultimo_refugo_em'] ?? null;

        return [
            'sucesso'       => $ultimo === null || $ultimo <= $diaDoCartao,
            'rs_recuperado' => 0.0,
            'dados'         => ['ordem_id' => $ordemId, 'dia_do_cartao' => $diaDoCartao, 'refugado_antes' => $tarefa->explicacao['refugado'] ?? null] + $agora,
        ];
    }

    public static function urgencia(float $taxaPercent, float $cortePercent): float
    {
        $vezes = $cortePercent > 0 ? $taxaPercent / $cortePercent : 0.0;

        return match (true) {
            $vezes >= 3 => 2.0,
            $vezes >= 2 => 1.5,
            default     => 1.2,
        };
    }

    private static function percentual(float $v): string
    {
        return number_format($v, $v === floor($v) ? 0 : 1, ',', '.');
    }
}
