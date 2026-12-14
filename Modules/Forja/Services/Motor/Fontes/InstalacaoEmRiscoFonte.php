<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;

/**
 * Entrega · confirmar a instalação que atrasou ou que é amanhã sem equipe.
 *
 * Fonte: o sinal `instalacao_em_risco` da Comunicação Visual (`cv_instalacoes`): instalação aberta
 * cujo dia já passou sem ser feita, ou agendada para amanhã sem ninguém na equipe. Uma candidata
 * por instalação (chave `instalacao:<id>`), assunto `cliente:<id>`. Prazo curto sempre.
 * R$ em jogo = valor da OS da instalação (0 sem valor no módulo dono).
 * Urgência: amanhã sem equipe = 2,0; atrasada = 1,5 + 0,25 por dia, teto 3,0.
 *
 * Rendeu (janela 7 dias), medido no módulo dono:
 *  - atrasada: a instalação foi feita, ou ganhou data nova a partir do dia do cartão;
 *  - sem equipe: a equipe foi definida, ou a instalação foi feita.
 * R$ recuperado = o valor só quando a instalação foi feita. Nada é enviado aqui.
 */
final class InstalacaoEmRiscoFonte implements FonteDeTarefas
{
    use LeSinalDoModuloDono;

    public const ACAO = 'confirmar_instalacao';

    public const SINAL = 'instalacao_em_risco';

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
        return (int) config('projectmgmt.motor.janela_confirmar_instalacao', 7);
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        $saida = [];
        $atrasadas = 0;
        foreach ($this->fatosDoSinal(self::SINAL, $ctx, []) as $f) {
            $d = $f['dados'];
            $id = (int) ($d['instalacao_id'] ?? 0);
            $motivo = (string) ($d['motivo'] ?? '');
            if ($id <= 0 || ! in_array($motivo, ['atrasada', 'sem_equipe'], true)) {
                continue;
            }
            $valor = round((float) ($d['valor'] ?? 0.0), 2);
            $clienteId = isset($d['cliente_id']) ? (int) $d['cliente_id'] : null;
            $cliente = trim((string) ($d['cliente'] ?? ''));
            $de = $cliente !== '' ? ' de '.$cliente : '';
            $numero = isset($d['numero']) && trim((string) $d['numero']) !== '' ? trim((string) $d['numero']) : null;
            $alvo = $numero !== null ? 'a instalação da '.$numero : 'a instalação nº '.$id;
            $quando = CarbonImmutable::parse((string) ($d['data_agendada'] ?? $ctx->hoje->toDateString()));
            $dias = (int) ($d['dias_atraso'] ?? 0);
            $atrasada = $motivo === 'atrasada';
            $atrasadas += $atrasada ? 1 : 0;

            $titulo = $atrasada
                ? sprintf('Confirmar %s%s: era para %s, atrasada há %d %s, R$ %s', $alvo, $de, $quando->format('d/m'), $dias, self::plural($dias, 'dia', 'dias'), self::reais($valor))
                : sprintf('Confirmar %s%s amanhã às %s: falta definir a equipe, R$ %s', $alvo, $de, $quando->format('H:i'), self::reais($valor));

            $c = new Candidata(
                objetivo: 'entrega',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO.':'.$motivo,
                chave: 'instalacao:'.$id,
                titulo: $titulo,
                rsEmJogo: $valor,
                urgencia: self::urgencia($atrasada, $dias),
                minutosDono: (int) $ctx->cfg('minutos_confirmar_instalacao', 5),
                risco: (float) $ctx->cfg('risco_confirmar_instalacao', 0.1),
                prazoCurto: true,
                explicacao: [
                    'instalacao_id' => $id,
                    'os_id'         => $d['os_id'] ?? null,
                    'numero'        => $numero,
                    'cliente'       => $cliente !== '' ? $cliente : null,
                    'cliente_id'    => $clienteId,
                    'motivo'        => $motivo,
                    'status'        => $d['status'] ?? null,
                    'data_agendada' => $d['data_agendada'] ?? null,
                    'dias_atraso'   => $dias,
                    'valor'         => $valor,
                    'origem'        => 'Comunicação visual · agenda de instalação (sinal '.self::SINAL.')',
                ],
            );
            $c->assunto = $clienteId !== null ? 'cliente:'.$clienteId : null;
            $saida[] = $c;
        }
        $ctx->registrarSinal('entrega', 'instalacoes_em_risco', 'empresa', (float) count($saida), ['atrasadas' => $atrasadas]);

        return $saida;
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $id = (int) ($tarefa->explicacao['instalacao_id'] ?? 0);
        $agora = $id > 0 ? $this->situacaoDoSinal(self::SINAL, $businessId, 'instalacao:'.$id, $hoje) : null;
        if ($agora === null) {
            return null;
        }
        $limite = $this->limiteDaJanela((string) $tarefa->ciclo_data);
        $diaDoCartao = CarbonImmutable::parse((string) $tarefa->ciclo_data)->toDateString();
        $feita = (bool) ($agora['concluida'] ?? false) && (($agora['realizada_em'] ?? null) === null || $agora['realizada_em'] <= $limite);
        $resolvida = match ((string) ($tarefa->explicacao['motivo'] ?? '')) {
            'sem_equipe' => $feita || (int) ($agora['pessoas_na_equipe'] ?? 0) > 0,
            default      => $feita || (! ($agora['apagada'] ?? false) && ($agora['status'] ?? '') === 'agendada'
                && ($agora['data_agendada'] ?? '') >= $diaDoCartao),
        };

        return [
            'sucesso'       => $resolvida,
            'rs_recuperado' => $feita ? round((float) $tarefa->rs_em_jogo, 2) : 0.0,
            'dados'         => ['instalacao_id' => $id, 'limite' => $limite] + $agora,
        ];
    }

    /** Amanhã sem equipe = 2,0; atrasada = 1,5 + 0,25 por dia de atraso, teto 3,0. */
    public static function urgencia(bool $atrasada, int $dias): float
    {
        return $atrasada ? round(min(3.0, 1.5 + 0.25 * max(0, $dias)), 2) : 2.0;
    }
}
