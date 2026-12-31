<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\Coletores\OsAtrasadaBloqueio;
use Modules\Forja\Services\Motor\Coletores\TitulosVencidosColetor;
use Modules\Forja\Services\Motor\ConferenciaDeCobrancas;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\PrevisaoDeAtraso;
use Modules\Forja\Services\Motor\Regras;

/**
 * Caixa · cobrar cliente com títulos vencidos (fase 1, agora como fonte).
 * Cliente com OS atrasada não é cobrado (regra de conflito com Entrega).
 * Rendeu = ao menos `sucesso_min_percent` do valor em jogo baixado no banco.
 * A explicação leva a previsão de atraso do cliente (PrevisaoDeAtraso, chave `previsao`),
 * só para mostrar no cartão: a nota da cobrança não muda.
 * Título suspeito na conferência das cobranças (ConferenciaDeCobrancas), com motivo que o
 * dono ainda não conferiu, nunca é cobrado: sai do grupo e a conta do cliente é refeita
 * (contador `conferencia_suspeitos`). O sinal `inadimplencia_total` segue com o total bruto,
 * para não quebrar a comparação com as semanas anteriores.
 */
final class CobrancaVencidosFonte implements FonteDeTarefas
{
    public const ACAO = 'cobrar_cliente';

    public function __construct(
        private readonly TitulosVencidosColetor $titulos,
        private readonly PrevisaoDeAtraso $previsao = new PrevisaoDeAtraso,
        private readonly ConferenciaDeCobrancas $conferencia = new ConferenciaDeCobrancas,
    ) {}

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

        // Uma leitura da conferência por ciclo: título suspeito não conferido não é cobrado.
        if ($grupos !== []) {
            $grupos = self::semSuspeitos($grupos, $this->conferencia->idsBloqueados($ctx->businessId, $ctx->hoje), $ctx);
        }

        // Uma consulta para todos os clientes do ciclo (sem N+1).
        $previsoes = ['empresa' => null, 'clientes' => []];
        if ($grupos !== []) {
            $ids = array_values(array_filter(array_column($grupos, 'cliente_id'), static fn (?int $id): bool => $id !== null));
            $previsoes = $this->previsao->prever($ctx->businessId, $ids, $ctx->hoje);
        }

        $saida = [];
        foreach ($grupos as $g) {
            if (isset($ctx->clientesComOsAtrasada[OsAtrasadaBloqueio::normalizar($g['cliente'])])) {
                $ctx->anotar('bloqueadas');

                continue; // conflito: não cobrar quem espera entrega atrasada
            }
            $faixa = Regras::faixaAtraso($g['maior_atraso_dias']);
            $c = new Candidata(
                objetivo: 'caixa',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO.':'.$faixa,
                chave: $g['chave'],
                // O valor vai à parte (rs_em_jogo) e a tela o mostra ao lado: no título ele aparecia duas vezes ([W] 2026-12-18).
                titulo: sprintf('Cobrar %s', $g['cliente']),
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
                    'previsao'          => self::previsaoParaCartao($previsoes, $g['cliente_id']),
                ],
            );
            $c->assunto = $g['cliente_id'] !== null ? 'cliente:'.$g['cliente_id'] : $g['chave'];
            $saida[] = $c;
        }

        return $saida;
    }

    /**
     * Tira dos grupos os títulos bloqueados pela conferência e refaz total, quantidade e
     * maior atraso. Grupo que fica vazio sai.
     *
     * @param  list<array{chave: string, cliente_id: ?int, cliente: string, total: float, quantidade: int, maior_atraso_dias: int, titulos: array<int, float>, atrasos: array<int, int>}>  $grupos
     * @param  array<int, true>  $bloqueados
     * @return list<array{chave: string, cliente_id: ?int, cliente: string, total: float, quantidade: int, maior_atraso_dias: int, titulos: array<int, float>, atrasos: array<int, int>}>
     */
    private static function semSuspeitos(array $grupos, array $bloqueados, ContextoDoCiclo $ctx): array
    {
        if ($bloqueados === []) {
            return $grupos;
        }
        $saida = [];
        foreach ($grupos as $g) {
            $titulos = array_diff_key($g['titulos'], $bloqueados);
            $tirados = count($g['titulos']) - count($titulos);
            if ($tirados === 0) {
                $saida[] = $g;

                continue;
            }
            $ctx->anotar('conferencia_suspeitos', $tirados);
            if ($titulos === []) {
                continue;
            }
            $atrasos = array_intersect_key($g['atrasos'], $titulos);
            $g['titulos'] = $titulos;
            $g['atrasos'] = $atrasos;
            $g['total'] = round(array_sum($titulos), 2);
            $g['quantidade'] = count($titulos);
            $g['maior_atraso_dias'] = $atrasos !== [] ? max($atrasos) : 0;
            $saida[] = $g;
        }

        return $saida;
    }

    /**
     * Resumo da previsão para o cartão. Cliente avulso (sem cadastro) usa a média da empresa.
     *
     * @param  array{empresa: array{n: int, atrasados: int, pct_atrasados: float, atraso_medio_dias: float, atraso_mediano_dias: float, prob_atraso: float, sem_historico: bool}|null, clientes: array<int, array{cliente_id: int, n: int, atrasados: int, pct_atrasados: float, atraso_medio_dias: float, atraso_mediano_dias: float, prob_atraso: float, base: 'cliente'|'empresa', sem_historico: bool}>}  $previsoes
     * @return array{prob_atraso: float, atraso_medio_dias: float, atraso_mediano_dias: float, pct_atrasados: float, n: int, base: 'cliente'|'empresa', sem_historico: bool, frase: string}|null
     */
    private static function previsaoParaCartao(array $previsoes, ?int $clienteId): ?array
    {
        $p = $clienteId !== null ? ($previsoes['clientes'][$clienteId] ?? null) : null;
        if ($p !== null) {
            return [
                'prob_atraso'         => $p['prob_atraso'],
                'atraso_medio_dias'   => $p['atraso_medio_dias'],
                'atraso_mediano_dias' => $p['atraso_mediano_dias'],
                'pct_atrasados'       => $p['pct_atrasados'],
                'n'                   => $p['n'],
                'base'                => $p['base'],
                'sem_historico'       => $p['sem_historico'],
                'frase'               => PrevisaoDeAtraso::frase($p['prob_atraso'], $p['atraso_medio_dias'], $p['n'], $p['base']),
            ];
        }
        $e = $previsoes['empresa'];
        if ($e === null) {
            return null;
        }

        return [
            'prob_atraso'         => $e['prob_atraso'],
            'atraso_medio_dias'   => $e['atraso_medio_dias'],
            'atraso_mediano_dias' => $e['atraso_mediano_dias'],
            'pct_atrasados'       => $e['pct_atrasados'],
            'n'                   => 0,
            'base'                => 'empresa',
            'sem_historico'       => true,
            'frase'               => PrevisaoDeAtraso::frase($e['prob_atraso'], $e['atraso_medio_dias'], 0, 'empresa'),
        ];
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
        $baixas = $this->titulos->baixasDesde($businessId, $titulos, CarbonImmutable::parse((string) $tarefa->ciclo_data));
        $recuperado = $baixas !== null ? round(array_sum($baixas), 2) : max(0.0, round($original - $abertoHoje, 2));

        return [
            'sucesso'       => $recuperado >= (float) config('projectmgmt.motor.sucesso_min_percent', 0.5) * $original,
            'rs_recuperado' => $recuperado,
            'dados'         => ['aberto_na_proposta' => $original, 'aberto_hoje' => $abertoHoje, 'baixas' => $baixas ?? []],
        ];
    }
}
