<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;

/**
 * Vendas · orçamento da oficina esperando a resposta do cliente.
 *
 * Fonte: o sinal `orcamento_oficina_esperando_cliente` da OficinaAuto, parado há
 * `dias_cobrar_aprovacao_oficina` dias ou mais (padrão 3, o mesmo de `lembrar_orcamento`).
 * Um cartão por OS (chave `os_oficina:<id>`), assunto `cliente:<id>`, R$ em jogo = total do orçamento.
 *
 * O cartão só avisa e leva à aba Aprovações ({@see \Modules\Forja\Services\Motor\TelaDoCartao}): dizer
 * sim nele não aprova o orçamento nem reenvia o link. Quem aprova é o cliente, pelo link com PIN.
 *
 * Rendeu (janela 7 dias) = o cliente respondeu; R$ recuperado só quando aprovou.
 */
final class OrcamentoOficinaEsperandoFonte implements FonteDeTarefas
{
    use LeSinalDoModuloDono;

    public const ACAO = 'cobrar_aprovacao_oficina';

    public const SINAL = 'orcamento_oficina_esperando_cliente';

    public function objetivo(): string
    {
        return 'vendas';
    }

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function janelaDias(): int
    {
        return (int) config('projectmgmt.motor.janela_cobrar_aprovacao_oficina', 7);
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        $saida = [];
        $valorTotal = 0.0;
        foreach ($this->fatosDoSinal(self::SINAL, $ctx, ['dias' => (int) $ctx->cfg('dias_cobrar_aprovacao_oficina', 3)]) as $f) {
            $d = $f['dados'];
            $osId = (int) ($d['oficina_os_id'] ?? 0);
            if ($osId <= 0) {
                continue;
            }
            $valor = round((float) ($d['valor'] ?? 0.0), 2);
            $dias = (int) ($d['dias_esperando'] ?? 0);
            $vencido = (bool) ($d['link_vencido'] ?? false);
            $clienteId = isset($d['cliente_id']) ? (int) $d['cliente_id'] : null;
            $cliente = trim((string) ($d['cliente'] ?? ''));
            $valorTotal += $valor;

            $c = new Candidata(
                objetivo: 'vendas',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO.($vencido ? ':link_vencido' : ''),
                chave: 'os_oficina:'.$osId,
                titulo: sprintf(
                    'Orçamento da OS %d%s espera resposta há %d %s%s, R$ %s',
                    $osId,
                    $cliente !== '' ? ' de '.$cliente : '',
                    $dias,
                    self::plural($dias, 'dia', 'dias'),
                    $vencido ? ' e o link venceu' : '',
                    self::reais($valor),
                ),
                rsEmJogo: $valor,
                urgencia: self::urgencia($dias),
                minutosDono: (int) $ctx->cfg('minutos_cobrar_aprovacao_oficina', 3),
                risco: (float) $ctx->cfg('risco_cobrar_aprovacao_oficina', 0.1),
                prazoCurto: $vencido,
                explicacao: [
                    'oficina_os_id'  => $osId,
                    'numero'         => 'OS '.$osId,
                    'cliente'        => $cliente !== '' ? $cliente : null,
                    'cliente_id'     => $clienteId,
                    'enviado_em'     => $d['enviado_em'] ?? null,
                    'dias_esperando' => $dias,
                    'link_vencido'   => $vencido,
                    'valor'          => $valor,
                    'origem'         => 'Oficina · aprovações (sinal '.self::SINAL.')',
                ],
            );
            $c->assunto = $clienteId !== null ? 'cliente:'.$clienteId : null;
            $saida[] = $c;
        }
        $ctx->registrarSinal('vendas', 'orcamentos_oficina_esperando', 'empresa', (float) count($saida), ['valor' => round($valorTotal, 2)]);

        return $saida;
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $osId = (int) ($tarefa->explicacao['oficina_os_id'] ?? 0);
        $agora = $osId > 0 ? $this->situacaoDoSinal(self::SINAL, $businessId, 'os:'.$osId, $hoje) : null;
        if ($agora === null) {
            return null;
        }
        $limite = $this->limiteDaJanela((string) $tarefa->ciclo_data);
        $decisao = $agora['decisao'] ?? null;
        $em = $agora['decidido_em'] ?? null;
        $respondeu = $decisao !== null && ($em === null || $em <= $limite);

        return [
            'sucesso'       => $respondeu,
            'rs_recuperado' => $respondeu && $decisao === 'approved' ? round((float) $tarefa->rs_em_jogo, 2) : 0.0,
            'dados'         => ['oficina_os_id' => $osId, 'limite' => $limite] + $agora,
        ];
    }

    /** 0,25 por dia de espera a partir de 1,0; teto 2,5 (6 dias): a mesma curva da arte parada. */
    public static function urgencia(int $dias): float
    {
        return ArteEsperandoAprovacaoFonte::urgencia($dias);
    }
}
