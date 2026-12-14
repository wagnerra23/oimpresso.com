<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;

/**
 * Entrega · ajustar o ponto do dia anterior (batida faltando ou fora do horário).
 *
 * Fonte: o sinal `ponto_com_divergencia` do Ponto (`ponto_apuracao_dia` em divergência), dos
 * últimos `dias_ajustar_ponto` dias (padrão 1: ontem). UMA candidata por dia (chave
 * `ponto:<data>`) com até 20 pessoas. O cartão mostra só o nome e o que falta ajustar: nunca CPF,
 * matrícula, minutos ou motivo de licença ou atestado (o sinal nem entrega isso).
 * R$ em jogo = 0: o ponto não tem valor a recuperar; a urgência sobe com o número de pessoas.
 *
 * Rendeu (janela 7 dias) = todos os dias listados saíram da divergência (ajustados na tela do
 * Ponto). Ação interna, sem executor: quem ajusta é o RH na tela dona.
 */
final class PontoComDivergenciaFonte implements FonteDeTarefas
{
    use LeSinalDoModuloDono;

    public const ACAO = 'ajustar_ponto';

    public const SINAL = 'ponto_com_divergencia';

    private const MAX_PESSOAS = 20;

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
        return (int) config('projectmgmt.motor.janela_ajustar_ponto', 7);
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        /** @var array<string, list<array{apuracao_id: int, nome: string, ajustes: list<string>}>> $porDia */
        $porDia = [];
        foreach ($this->fatosDoSinal(self::SINAL, $ctx, ['dias' => (int) $ctx->cfg('dias_ajustar_ponto', 1)]) as $f) {
            $d = $f['dados'];
            $ajustes = array_values(array_filter((array) ($d['ajustes'] ?? []), 'is_string'));
            if ((int) ($d['apuracao_id'] ?? 0) <= 0 || empty($d['data']) || $ajustes === []) {
                continue;
            }
            $porDia[(string) $d['data']][] = ['apuracao_id' => (int) $d['apuracao_id'], 'nome' => (string) ($d['nome'] ?? 'Funcionário sem nome'), 'ajustes' => $ajustes];
        }
        ksort($porDia);

        $ontem = $ctx->hoje->subDay()->toDateString();
        $saida = [];
        $total = 0;
        foreach ($porDia as $data => $pessoas) {
            usort($pessoas, static fn (array $a, array $b): int => [$a['nome'], $a['apuracao_id']] <=> [$b['nome'], $b['apuracao_id']]);
            $listadas = array_slice($pessoas, 0, self::MAX_PESSOAS);
            $n = count($listadas);
            $total += count($pessoas);
            $dia = $data === $ontem ? 'de ontem ('.self::diaMes($data).')' : 'de '.self::diaMes($data);
            $titulo = $n === 1
                ? sprintf('Ajustar o ponto de %s %s: %s', $listadas[0]['nome'], $dia, implode(' e ', $listadas[0]['ajustes']))
                : sprintf('Ajustar o ponto %s: %d pessoas com batida faltando ou fora do horário', $dia, $n);

            $saida[] = new Candidata(
                objetivo: 'entrega',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO,
                chave: 'ponto:'.$data,
                titulo: $titulo,
                rsEmJogo: 0.0,
                urgencia: round(1.2 + 0.1 * min(6, $n), 2),
                minutosDono: (int) $ctx->cfg('minutos_ajustar_ponto', 5),
                risco: (float) $ctx->cfg('risco_ajustar_ponto', 0.02),
                explicacao: [
                    'data'     => $data,
                    'pessoas'  => $listadas,
                    'listadas' => $n,
                    'total'    => count($pessoas),
                    'regra'    => 'dia apurado em divergência por batida faltando, dia sem batida ou entrada fora do horário',
                    'origem'   => 'Ponto · apuração do dia (sinal '.self::SINAL.')',
                ],
            );
        }
        $ctx->registrarSinal('entrega', 'ponto_com_divergencia', 'empresa', (float) $total);

        return $saida;
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $pessoas = array_values((array) ($tarefa->explicacao['pessoas'] ?? []));
        if ($businessId <= 0 || $pessoas === []) {
            return null;
        }
        $ajustadas = [];
        $medidas = 0;
        foreach ($pessoas as $p) {
            $id = (int) ($p['apuracao_id'] ?? 0);
            $agora = $id > 0 ? $this->situacaoDoSinal(self::SINAL, $businessId, 'apuracao:'.$id, $hoje) : null;
            if ($agora === null) {
                continue;
            }
            $medidas++;
            if ($agora['ajustado'] ?? false) {
                $ajustadas[] = $id;
            }
        }
        if ($medidas === 0) {
            return null;
        }

        return [
            'sucesso'       => count($ajustadas) === count($pessoas),
            'rs_recuperado' => 0.0,
            'dados'         => ['listadas' => count($pessoas), 'ajustadas' => $ajustadas],
        ];
    }
}
