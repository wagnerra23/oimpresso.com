<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;

/**
 * Entrega · cobrar do cliente a aprovação da arte que está parada.
 *
 * Fonte: o sinal `arte_esperando_cliente` da Produção (`pcp_aprovacoes_arte`, último pedido de cada
 * OS por item, sem resposta há `dias_cobrar_aprovacao_arte` dias ou mais, padrão 2). Uma candidata
 * por OS (chave `op:<id>`, a mesma da OS por item no aviso de atraso), assunto `cliente:<id>`.
 * R$ em jogo = valor da linha da venda da OS (0 sem venda da empresa): é o que fica parado.
 * Urgência sobe com os dias de espera; link vencido = prazo curto (vai precisar de link novo).
 *
 * Rendeu (janela 7 dias) = o cliente respondeu (aprovou ou pediu ajuste) até o fim da janela;
 * R$ recuperado só quando aprovou. Nada é enviado aqui: aprovar o cartão é o fim, até existir a
 * ação de reenviar o link (ADR 0497).
 */
final class ArteEsperandoAprovacaoFonte implements FonteDeTarefas
{
    use LeSinalDoModuloDono;

    public const ACAO = 'cobrar_aprovacao_arte';

    public const SINAL = 'arte_esperando_cliente';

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
        return (int) config('projectmgmt.motor.janela_cobrar_aprovacao_arte', 7);
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        $fatos = $this->fatosDoSinal(self::SINAL, $ctx, ['dias' => (int) $ctx->cfg('dias_cobrar_aprovacao_arte', 2)]);
        $saida = [];
        $valorTotal = 0.0;
        foreach ($fatos as $f) {
            $d = $f['dados'];
            $ordemId = (int) ($d['ordem_id'] ?? 0);
            if ($ordemId <= 0) {
                continue;
            }
            $valor = round((float) ($d['valor'] ?? 0.0), 2);
            $dias = (int) ($d['dias_esperando'] ?? 0);
            $vencido = (bool) ($d['link_vencido'] ?? false);
            $clienteId = isset($d['cliente_id']) ? (int) $d['cliente_id'] : null;
            $cliente = trim((string) ($d['cliente'] ?? ''));
            $valorTotal += $valor;

            $c = new Candidata(
                objetivo: 'entrega',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO.($vencido ? ':link_vencido' : ''),
                chave: 'op:'.$ordemId,
                titulo: sprintf(
                    'Cobrar %s pela aprovação da arte da %s: esperando há %d %s%s, R$ %s',
                    $cliente !== '' ? $cliente : 'o cliente',
                    (string) ($d['numero'] ?? 'OP '.$ordemId),
                    $dias,
                    self::plural($dias, 'dia', 'dias'),
                    $vencido ? ' e o link venceu' : '',
                    self::reais($valor),
                ),
                rsEmJogo: $valor,
                urgencia: self::urgencia($dias),
                minutosDono: (int) $ctx->cfg('minutos_cobrar_aprovacao_arte', 3),
                risco: (float) $ctx->cfg('risco_cobrar_aprovacao_arte', 0.1),
                prazoCurto: $vencido,
                explicacao: [
                    'ordem_id'       => $ordemId,
                    'numero'         => $d['numero'] ?? null,
                    'produto'        => $d['produto'] ?? null,
                    'cliente'        => $cliente !== '' ? $cliente : null,
                    'cliente_id'     => $clienteId,
                    'pedido_id'      => $d['pedido_id'] ?? null,
                    'versao'         => $d['versao'] ?? null,
                    'enviada_em'     => $d['enviada_em'] ?? null,
                    'dias_esperando' => $dias,
                    'link_vencido'   => $vencido,
                    'valor'          => $valor,
                    'origem'         => 'Produção · aprovação da arte (sinal '.self::SINAL.')',
                ],
            );
            $c->assunto = $clienteId !== null ? 'cliente:'.$clienteId : null;
            $saida[] = $c;
        }
        $ctx->registrarSinal('entrega', 'artes_esperando_cliente', 'empresa', (float) count($saida), ['valor' => round($valorTotal, 2)]);

        return $saida;
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $ordemId = (int) ($tarefa->explicacao['ordem_id'] ?? 0);
        $agora = $ordemId > 0 ? $this->situacaoDoSinal(self::SINAL, $businessId, 'ordem:'.$ordemId, $hoje) : null;
        if ($agora === null) {
            return null;
        }
        $limite = $this->limiteDaJanela((string) $tarefa->ciclo_data);
        $decidido = $agora['decisao'] ?? null;
        $em = $agora['decidido_em'] ?? null;
        $respondeu = $decidido !== null && ($em === null || $em <= $limite);

        return [
            'sucesso'       => $respondeu,
            'rs_recuperado' => $respondeu && $decidido === 'aprovada' ? round((float) $tarefa->rs_em_jogo, 2) : 0.0,
            'dados'         => ['ordem_id' => $ordemId, 'limite' => $limite] + $agora,
        ];
    }

    /** 0,25 por dia de espera a partir de 1,0; teto 2,5 (6 dias). */
    public static function urgencia(int $dias): float
    {
        return round(min(2.5, 1.0 + 0.25 * max(0, $dias)), 2);
    }
}
