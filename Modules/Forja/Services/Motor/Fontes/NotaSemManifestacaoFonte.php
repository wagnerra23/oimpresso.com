<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;

/**
 * Fiscal · manifestar as notas de fornecedor que estão com o prazo acabando.
 *
 * Fonte: o sinal `nota_recebida_sem_manifestacao` do NfeBrasil (`nfe_dfe_recebidos` pendentes ou só
 * com ciência, prazo em até `dias_manifestar_nota_recebida` dias, padrão 15, vencidas inclusive).
 * UMA candidata por empresa (chave `empresa`) com até 30 notas, as de prazo mais curto primeiro.
 * R$ em jogo = soma do valor das notas listadas. Risco fiscal sempre; prazo curto com 5 dias ou
 * menos na primeira nota. Urgência pelo prazo da primeira: vencido 3,0; até 5 dias 2,5; até 10 1,8.
 *
 * SÓ PROPÕE: o dono manifesta na tela de notas recebidas. O motor nunca manifesta, transmite nem
 * fala com a SEFAZ, e esta ação não tem executor.
 * Rendeu (janela 15 dias) = ao menos metade das notas listadas saiu de pendente; R$ recuperado =
 * o valor das notas manifestadas.
 */
final class NotaSemManifestacaoFonte implements FonteDeTarefas
{
    use LeSinalDoModuloDono;

    public const ACAO = 'manifestar_nota_recebida';

    public const SINAL = 'nota_recebida_sem_manifestacao';

    private const MAX_NOTAS = 30;

    public function objetivo(): string
    {
        return 'fiscal';
    }

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function janelaDias(): int
    {
        return (int) config('projectmgmt.motor.janela_manifestar_nota_recebida', 15);
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        $notas = [];
        foreach ($this->fatosDoSinal(self::SINAL, $ctx, ['dias' => (int) $ctx->cfg('dias_manifestar_nota_recebida', 15)]) as $f) {
            $d = $f['dados'];
            if ((int) ($d['dfe_id'] ?? 0) <= 0) {
                continue;
            }
            $notas[] = [
                'dfe_id'          => (int) $d['dfe_id'],
                'emitente'        => (string) ($d['emitente'] ?? 'Fornecedor sem nome'),
                'valor'           => round((float) ($d['valor'] ?? 0.0), 2),
                'prazo'           => (string) ($d['prazo'] ?? ''),
                'dias_para_prazo' => (int) ($d['dias_para_prazo'] ?? 0),
                'status'          => (string) ($d['status'] ?? 'pendente'),
            ];
        }
        $ctx->registrarSinal('fiscal', 'notas_sem_manifestacao', 'empresa', (float) count($notas));
        if ($notas === []) {
            return [];
        }

        usort($notas, static fn (array $a, array $b): int => [$a['prazo'], $a['dfe_id']] <=> [$b['prazo'], $b['dfe_id']]);
        $listadas = array_slice($notas, 0, self::MAX_NOTAS);
        $n = count($listadas);
        $soma = round(array_sum(array_column($listadas, 'valor')), 2);
        $primeira = $listadas[0]['dias_para_prazo'];
        $quando = match (true) {
            $primeira < 0   => sprintf('o prazo da primeira acabou há %d %s', -$primeira, self::plural(-$primeira, 'dia', 'dias')),
            $primeira === 0 => 'o prazo da primeira acaba hoje',
            default         => sprintf('o prazo da primeira acaba em %d %s', $primeira, self::plural($primeira, 'dia', 'dias')),
        };

        return [new Candidata(
            objetivo: 'fiscal',
            acaoTipo: self::ACAO,
            acaoChave: self::ACAO,
            chave: 'empresa',
            titulo: sprintf('Manifestar %d %s de fornecedor: %s, R$ %s em notas', $n, self::plural($n, 'nota', 'notas'), $quando, self::reais($soma)),
            rsEmJogo: $soma,
            urgencia: self::urgencia($primeira),
            minutosDono: (int) $ctx->cfg('minutos_manifestar_nota_recebida', 10),
            risco: (float) $ctx->cfg('risco_manifestar_nota_recebida', 0.05),
            prazoCurto: $primeira <= 5,
            riscoFiscal: true,
            explicacao: [
                'notas'          => $listadas,
                'listadas'       => $n,
                'pendentes_total' => count($notas),
                'soma'           => $soma,
                'regra'          => 'notas recebidas pendentes ou só com ciência, prazo em até N dias; R$ = soma do valor das notas',
                'so_propoe'      => 'O dono manifesta na tela de notas recebidas. O motor não transmite nada à SEFAZ.',
                'origem'         => 'NF-e recebidas (sinal '.self::SINAL.')',
            ],
            semControle: true,
        )];
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $notas = array_values((array) ($tarefa->explicacao['notas'] ?? []));
        if ($businessId <= 0 || $notas === []) {
            return null;
        }
        $feitas = [];
        $valorFeito = 0.0;
        $medidas = 0;
        foreach ($notas as $nota) {
            $id = (int) ($nota['dfe_id'] ?? 0);
            $agora = $id > 0 ? $this->situacaoDoSinal(self::SINAL, $businessId, 'dfe:'.$id, $hoje) : null;
            if ($agora === null) {
                continue;
            }
            $medidas++;
            if (! ($agora['pendente'] ?? true)) {
                $feitas[] = $id;
                $valorFeito += (float) ($nota['valor'] ?? 0.0);
            }
        }
        if ($medidas === 0) {
            return null;
        }
        $parcela = count($feitas) / count($notas);

        return [
            'sucesso'       => $parcela >= (float) config('projectmgmt.motor.sucesso_manifestar_nota_recebida', 0.5),
            'rs_recuperado' => round(min((float) $tarefa->rs_em_jogo, $valorFeito), 2),
            'dados'         => ['listadas' => count($notas), 'manifestadas' => $feitas, 'parcela' => round($parcela, 4)],
        ];
    }

    /** Pelo prazo da primeira nota: vencido ou hoje 3,0; até 5 dias 2,5; até 10 1,8; depois 1,2. */
    public static function urgencia(int $diasParaPrazo): float
    {
        return match (true) {
            $diasParaPrazo <= 0  => 3.0,
            $diasParaPrazo <= 5  => 2.5,
            $diasParaPrazo <= 10 => 1.8,
            default              => 1.2,
        };
    }
}
