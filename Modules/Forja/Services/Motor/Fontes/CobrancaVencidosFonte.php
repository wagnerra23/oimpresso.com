<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\Coletores\OsAtrasadaBloqueio;
use Modules\Forja\Services\Motor\Coletores\TitulosVencidosColetor;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\Regras;

/**
 * Caixa · cobrar cliente com títulos vencidos (fase 1, agora como fonte).
 * Cliente com OS atrasada não é cobrado (regra de conflito com Entrega).
 * Rendeu = ao menos `sucesso_min_percent` do valor em jogo baixado no banco.
 */
final class CobrancaVencidosFonte implements FonteDeTarefas
{
    public const ACAO = 'cobrar_cliente';

    public function __construct(private readonly TitulosVencidosColetor $titulos) {}

    public function objetivo(): string
    {
        return 'caixa';
    }

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function janelaDias(): int
    {
        return (int) config('projectmgmt.motor.janela_resultado_dias', 14);
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        $grupos = $this->titulos->coletar($ctx->businessId, $ctx->hoje);
        $total = round(array_sum(array_column($grupos, 'total')), 2);
        $ctx->registrarSinal('caixa', 'inadimplencia_total', 'empresa', $total, ['clientes' => count($grupos)]);

        $saida = [];
        foreach ($grupos as $g) {
            if (isset($ctx->clientesComOsAtrasada[OsAtrasadaBloqueio::normalizar($g['cliente'])])) {
                $ctx->anotar('bloqueadas');

                continue; // conflito: não cobrar quem espera entrega atrasada
            }
            $faixa = Regras::faixaAtraso($g['maior_atraso_dias']);
            $plural = $g['quantidade'] === 1 ? 'título vencido' : 'títulos vencidos';
            $c = new Candidata(
                objetivo: 'caixa',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO.':'.$faixa,
                chave: $g['chave'],
                titulo: sprintf('Cobrar %s: R$ %s em %d %s', $g['cliente'], number_format($g['total'], 2, ',', '.'), $g['quantidade'], $plural),
                rsEmJogo: $g['total'],
                urgencia: Regras::urgenciaPorAtraso($g['maior_atraso_dias']),
                minutosDono: (int) $ctx->cfg('minutos_cobranca', 3),
                risco: (float) $ctx->cfg('risco_cobranca', 0.1),
                explicacao: [
                    'cliente'           => $g['cliente'],
                    'cliente_id'        => $g['cliente_id'],
                    'titulos'           => $g['titulos'],
                    'quantidade'        => $g['quantidade'],
                    'maior_atraso_dias' => $g['maior_atraso_dias'],
                    'faixa'             => $faixa,
                ],
            );
            $c->assunto = $g['cliente_id'] !== null ? 'cliente:'.$g['cliente_id'] : $g['chave'];
            $saida[] = $c;
        }

        return $saida;
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $titulos = (array) ($tarefa->explicacao['titulos'] ?? []);
        $ids = array_map('intval', array_keys($titulos));
        $original = round((float) array_sum($titulos), 2);
        if ($original <= 0) {
            return null;
        }
        $abertoHoje = $this->titulos->abertoHoje($businessId, $ids);
        $recuperado = max(0.0, round($original - $abertoHoje, 2));

        return [
            'sucesso'       => $recuperado >= (float) config('projectmgmt.motor.sucesso_min_percent', 0.5) * $original,
            'rs_recuperado' => $recuperado,
            'dados'         => ['aberto_na_proposta' => $original, 'aberto_hoje' => $abertoHoje],
        ];
    }
}
