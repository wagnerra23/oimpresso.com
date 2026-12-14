<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;

/**
 * Entrega · marcar as férias de quem está perto do fim do prazo (ou já passou dele).
 *
 * Fonte: o sinal `ferias_vencendo` do Ponto (a conta de férias da CLT do `FeriasService`): período
 * com saldo cujo prazo para dar as férias acaba em até `dias_programar_ferias` dias (padrão 60), ou
 * já acabou. Depois do prazo, as férias são pagas em dobro (CLT art. 137). Uma candidata por
 * pessoa e período (chave `ferias:<colaborador>:<período>`), assunto `funcionario:<user>`.
 * O cartão mostra só o nome, os dias e o prazo; nunca salário ou documento. Por isso R$ em jogo
 * = 0 (o valor da dobra sai do salário, que não vai para o cartão).
 * Urgência: vencidas 3,0; até 15 dias 2,5; até 30 1,8; depois 1,2. Prazo curto até 15 dias.
 *
 * Rendeu (janela 30 dias) = o período ficou quitado: férias aprovadas no RH cobrem o saldo.
 * Ação interna, sem executor: quem marca as férias é o RH na tela dona.
 */
final class FeriasVencendoFonte implements FonteDeTarefas
{
    use LeSinalDoModuloDono;

    public const ACAO = 'programar_ferias';

    public const SINAL = 'ferias_vencendo';

    public function objetivo(): string
    {
        return 'entrega';
    }

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function janelaDias(): int
    {
        return (int) config('projectmgmt.motor.janela_programar_ferias', 30);
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        $saida = [];
        $vencidas = 0;
        foreach ($this->fatosDoSinal(self::SINAL, $ctx, ['dias' => (int) $ctx->cfg('dias_programar_ferias', 60)]) as $f) {
            $d = $f['dados'];
            $colabId = (int) ($d['colaborador_id'] ?? 0);
            $periodo = (int) ($d['periodo'] ?? 0);
            $saldo = (int) ($d['saldo_dias'] ?? 0);
            if ($colabId <= 0 || $periodo <= 0 || $saldo <= 0 || empty($d['prazo'])) {
                continue;
            }
            $nome = trim((string) ($d['nome'] ?? '')) !== '' ? trim((string) $d['nome']) : 'Funcionário sem nome';
            $prazo = (string) $d['prazo'];
            $vencida = (bool) ($d['vencidas'] ?? false);
            $dias = $vencida ? -1 : max(0, (int) ($d['dias_para_vencer'] ?? 0));
            $vencidas += $vencida ? 1 : 0;
            $userId = isset($d['user_id']) ? (int) $d['user_id'] : null;

            $titulo = $vencida
                ? sprintf('Marcar as férias de %s: %d %s vencidos desde %s, já pagam em dobro', $nome, $saldo, self::plural($saldo, 'dia', 'dias'), CarbonImmutable::parse($prazo)->format('d/m/Y'))
                : sprintf('Marcar as férias de %s: %d %s, o prazo acaba em %d %s (%s)', $nome, $saldo, self::plural($saldo, 'dia', 'dias'), $dias, self::plural($dias, 'dia', 'dias'), CarbonImmutable::parse($prazo)->format('d/m/Y'));

            $c = new Candidata(
                objetivo: 'entrega',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO.($vencida ? ':vencidas' : ''),
                chave: 'ferias:'.$colabId.':'.$periodo,
                titulo: $titulo,
                rsEmJogo: 0.0,
                urgencia: self::urgencia($vencida, $dias),
                minutosDono: (int) $ctx->cfg('minutos_programar_ferias', 10),
                risco: (float) $ctx->cfg('risco_programar_ferias', 0.02),
                prazoCurto: $vencida || $dias <= 15,
                explicacao: [
                    'colaborador_id'   => $colabId,
                    'nome'             => $nome,
                    'periodo'          => $periodo,
                    'saldo_dias'       => $saldo,
                    'prazo'            => $prazo,
                    'vencidas'         => $vencida,
                    'dias_para_vencer' => $vencida ? null : $dias,
                    'regra'            => 'período de férias da CLT com saldo e prazo para dar acabando em até N dias, ou acabado (paga em dobro)',
                    'origem'           => 'Ponto · férias da CLT (sinal '.self::SINAL.')',
                ],
            );
            $c->assunto = $userId !== null ? 'funcionario:'.$userId : null;
            $saida[] = $c;
        }
        $ctx->registrarSinal('entrega', 'ferias_vencendo', 'empresa', (float) count($saida), ['vencidas' => $vencidas]);

        return $saida;
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $colabId = (int) ($tarefa->explicacao['colaborador_id'] ?? 0);
        $periodo = (int) ($tarefa->explicacao['periodo'] ?? 0);
        $agora = $colabId > 0 && $periodo > 0 ? $this->situacaoDoSinal(self::SINAL, $businessId, 'ferias:'.$colabId.':'.$periodo, $hoje) : null;
        if ($agora === null) {
            return null;
        }

        return [
            'sucesso'       => (bool) ($agora['quitado'] ?? false),
            'rs_recuperado' => 0.0,
            'dados'         => ['colaborador_id' => $colabId, 'periodo' => $periodo, 'saldo_antes' => $tarefa->explicacao['saldo_dias'] ?? null] + $agora,
        ];
    }

    /** Vencidas 3,0; até 15 dias 2,5; até 30 dias 1,8; depois 1,2. */
    public static function urgencia(bool $vencidas, int $dias): float
    {
        return match (true) {
            $vencidas   => 3.0,
            $dias <= 15 => 2.5,
            $dias <= 30 => 1.8,
            default     => 1.2,
        };
    }
}
