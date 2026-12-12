<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Forja\Entities\Motor\Peso;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Resultado;
use Modules\Forja\Entities\Motor\Sinal;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Coletores\FaturamentoColetor;
use Modules\Forja\Services\Motor\Coletores\OsAtrasadaBloqueio;
use Modules\Forja\Services\Motor\Coletores\TitulosVencidosColetor;

/**
 * Um ciclo diário do motor para UMA empresa (ADR 0496):
 * 1. expira propostas velhas; 2. mede o resultado das tarefas maduras e ajusta pesos;
 * 3. lê os sinais; 4. monta candidatas; 5. nota, sorteia controle, classifica aviso; 6. grava.
 *
 * Regras de casa:
 * - `business_id` vem do chamador e entra em TODA consulta (CLI não tem sessão).
 * - Idempotente por dia: rodar de novo no mesmo dia não duplica nem mexe em decisão.
 * - Não envia nada a ninguém. Só propõe; o dono decide na tela.
 */
final class CicloDoMotor
{
    public const OBJETIVO_CAIXA = 'caixa';
    public const ACAO_COBRAR = 'cobrar_cliente';

    public function __construct(
        private readonly TitulosVencidosColetor $titulos,
        private readonly FaturamentoColetor $faturamento,
        private readonly OsAtrasadaBloqueio $bloqueio,
    ) {}

    /**
     * @return array{business_id: int, ciclo_data: string, ligado: bool, expiradas: int, medidas: int, candidatas: int, criadas: int, bloqueadas: int, ja_abertas: int, limiar: float, inadimplencia: float, desvio: array<string, mixed>}
     */
    public function rodar(int $businessId, CarbonImmutable $hoje): array
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório no ciclo do motor.');
        }

        $hoje = $hoje->startOfDay();
        $cfg = (array) config('projectmgmt.motor', []);
        $resumo = ['business_id' => $businessId, 'ciclo_data' => $hoje->toDateString(), 'ligado' => true, 'expiradas' => 0, 'medidas' => 0, 'candidatas' => 0, 'criadas' => 0, 'bloqueadas' => 0, 'ja_abertas' => 0, 'limiar' => 0.0, 'inadimplencia' => 0.0, 'desvio' => []];

        $politica = Politica::query()->where('business_id', $businessId)->first();
        if ($politica !== null && ! $politica->ligado) {
            $resumo['ligado'] = false;

            return $resumo;
        }

        $resumo['expiradas'] = $this->expirar($businessId, $hoje, (int) ($cfg['expira_dias'] ?? 7));
        $resumo['medidas'] = $this->medirResultados($businessId, $hoje, $cfg);

        // ── sinais ──────────────────────────────────────────────────────────
        $grupos = $this->titulos->coletar($businessId, $hoje);
        $fat30 = $this->faturamento->ultimos30Dias($businessId, $hoje);
        $inadimplencia = round(array_sum(array_column($grupos, 'total')), 2);
        $limiar = Regras::limiar($fat30, (float) ($cfg['limiar_minimo'] ?? 2000), (float) ($cfg['limiar_percent'] ?? 0.03), $politica?->limiar_aviso);
        $desvio = Regras::desvioHistorico($inadimplencia, $this->historicoSemanal($businessId, $hoje, 'inadimplencia_total'));

        $this->gravarSinal($businessId, $hoje, 'faturamento_30d', 'empresa', $fat30, []);
        $this->gravarSinal($businessId, $hoje, 'inadimplencia_total', 'empresa', $inadimplencia, ['clientes' => count($grupos), 'desvio' => $desvio]);

        $resumo['limiar'] = $limiar;
        $resumo['inadimplencia'] = $inadimplencia;
        $resumo['desvio'] = $desvio;

        // ── candidatas ──────────────────────────────────────────────────────
        $bloqueados = $this->bloqueio->clientesBloqueados($businessId, $hoje);
        $abertas = $this->chavesAbertas($businessId, $hoje, $cfg);
        $hojeExistentes = Tarefa::query()->where('business_id', $businessId)->whereDate('ciclo_data', $hoje->toDateString())->where('acao_tipo', self::ACAO_COBRAR)->pluck('chave')->flip()->all();

        $candidatas = [];
        foreach ($grupos as $g) {
            if (isset($bloqueados[OsAtrasadaBloqueio::normalizar($g['cliente'])])) {
                $resumo['bloqueadas']++;

                continue;
            }
            if (isset($abertas[$g['chave']]) || isset($hojeExistentes[$g['chave']])) {
                $resumo['ja_abertas']++;

                continue;
            }
            $candidatas[] = $this->candidataCobranca($businessId, $g, $cfg);
        }
        $resumo['candidatas'] = count($candidatas);

        $controle = (int) ($cfg['controle_percent'] ?? 10);
        foreach ($candidatas as $c) {
            $c->grupo = Regras::grupo($businessId, $c->chave, $controle);
        }
        $ordenadas = Regras::ordenar($candidatas);
        $imediatosHoje = Tarefa::query()->where('business_id', $businessId)->whereDate('ciclo_data', $hoje->toDateString())->where('aviso', 'imediato')->count();
        $maxImediatos = (int) ($politica?->max_imediatos_dia ?? $cfg['max_imediatos_dia'] ?? 2);
        Regras::classificarAvisos($ordenadas, $limiar, $imediatosHoje, $maxImediatos, (int) ($cfg['top_resumo'] ?? 3));

        DB::transaction(function () use ($ordenadas, $businessId, $hoje, $limiar, &$resumo): void {
            foreach ($ordenadas as $c) {
                $c->explicacao['limiar_aviso'] = $limiar;
                Tarefa::query()->create([
                    'business_id'  => $businessId,
                    'ciclo_data'   => $hoje->toDateString(),
                    'objetivo'     => $c->objetivo,
                    'acao_tipo'    => $c->acaoTipo,
                    'acao_chave'   => $c->acaoChave,
                    'chave'        => $c->chave,
                    'titulo'       => $c->titulo,
                    'explicacao'   => $c->explicacao,
                    'rs_em_jogo'   => $c->rsEmJogo,
                    'chance'       => $c->chance,
                    'urgencia'     => $c->urgencia,
                    'minutos_dono' => $c->minutosDono,
                    'risco'        => $c->risco,
                    'pontuacao'    => $c->pontuacao,
                    'grupo'        => $c->grupo,
                    'aviso'        => $c->aviso,
                    'status'       => $c->grupo === Tarefa::GRUPO_CONTROLE ? Tarefa::CONTROLE : Tarefa::PROPOSTA,
                ]);
                $resumo['criadas']++;
            }
        });

        return $resumo;
    }

    /** @param  array{chave: string, cliente_id: ?int, cliente: string, total: float, quantidade: int, maior_atraso_dias: int, titulos: array<int, float>}  $g */
    private function candidataCobranca(int $businessId, array $g, array $cfg): Candidata
    {
        $faixa = Regras::faixaAtraso($g['maior_atraso_dias']);
        $acaoChave = self::ACAO_COBRAR.':'.$faixa;
        $peso = Peso::query()->where('business_id', $businessId)->where('acao_chave', $acaoChave)->first();
        $s = (int) ($peso?->sucessos ?? 0);
        $t = (int) ($peso?->tentativas ?? 0);

        $urgencia = Regras::urgenciaPorAtraso($g['maior_atraso_dias']);
        $minutos = (int) ($cfg['minutos_cobranca'] ?? 3);
        $risco = (float) ($cfg['risco_cobranca'] ?? 0.1);

        $plural = $g['quantidade'] === 1 ? 'título vencido' : 'títulos vencidos';
        $c = new Candidata(
            objetivo: self::OBJETIVO_CAIXA,
            acaoTipo: self::ACAO_COBRAR,
            acaoChave: $acaoChave,
            chave: $g['chave'],
            titulo: sprintf('Cobrar %s: R$ %s em %d %s', $g['cliente'], number_format($g['total'], 2, ',', '.'), $g['quantidade'], $plural),
            rsEmJogo: $g['total'],
            urgencia: $urgencia,
            minutosDono: $minutos,
            risco: $risco,
            explicacao: [
                'cliente'          => $g['cliente'],
                'cliente_id'       => $g['cliente_id'],
                'titulos'          => $g['titulos'],
                'quantidade'       => $g['quantidade'],
                'maior_atraso_dias'=> $g['maior_atraso_dias'],
                'faixa'            => $faixa,
                'historico'        => ['sucessos' => $s, 'tentativas' => $t],
                'fonte_chance'     => $t === 0 ? 'sem histórico: chance neutra 50%' : 'histórico desta empresa',
            ],
        );
        $c->chance = Regras::chance($s, $t);
        $c->pontuacao = Regras::pontuacao($c->rsEmJogo, $c->chance, $c->urgencia, $c->minutosDono, $c->risco);
        $c->explicacao['conta'] = sprintf('R$ %.2f × chance %.2f × urgência %.1f ÷ %d min × (1 − risco %.2f) = %.2f', $c->rsEmJogo, $c->chance, $c->urgencia, $c->minutosDono, $c->risco, $c->pontuacao);

        return $c;
    }

    private function expirar(int $businessId, CarbonImmutable $hoje, int $dias): int
    {
        return Tarefa::query()
            ->where('business_id', $businessId)
            ->where('status', Tarefa::PROPOSTA)
            ->whereDate('ciclo_data', '<=', $hoje->subDays($dias)->toDateString())
            ->update(['status' => Tarefa::EXPIRADA, 'decidida_em' => now()]);
    }

    /**
     * Chaves que já têm tarefa viva: proposta, aprovada ou controle ainda sem resultado,
     * ou parqueada há menos de `expira_dias`. Evita cobrar duas vezes o mesmo cliente.
     *
     * @return array<string, true>
     */
    private function chavesAbertas(int $businessId, CarbonImmutable $hoje, array $cfg): array
    {
        $janela = (int) ($cfg['janela_resultado_dias'] ?? 14);
        $expira = (int) ($cfg['expira_dias'] ?? 7);

        $vivas = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('acao_tipo', self::ACAO_COBRAR)
            ->where(function ($q) use ($hoje, $janela, $expira): void {
                $q->where(function ($q) use ($hoje, $janela): void {
                    $q->whereIn('status', [Tarefa::PROPOSTA, Tarefa::APROVADA, Tarefa::CONTROLE])
                        ->whereDate('ciclo_data', '>', $hoje->subDays($janela)->toDateString());
                })->orWhere(function ($q) use ($hoje, $expira): void {
                    $q->where('status', Tarefa::PARQUEADA)
                        ->whereDate('ciclo_data', '>', $hoje->subDays($expira)->toDateString());
                });
            })
            ->pluck('chave');

        return array_fill_keys($vivas->all(), true);
    }

    /** Mede o que rendeu `janela` dias depois e ajusta os pesos (só tratado + aprovado conta). */
    private function medirResultados(int $businessId, CarbonImmutable $hoje, array $cfg): int
    {
        $janela = (int) ($cfg['janela_resultado_dias'] ?? 14);
        $minimo = (float) ($cfg['sucesso_min_percent'] ?? 0.5);

        $maduras = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('acao_tipo', self::ACAO_COBRAR)
            ->whereIn('status', [Tarefa::APROVADA, Tarefa::CONTROLE])
            ->whereDate('ciclo_data', '<=', $hoje->subDays($janela)->toDateString())
            ->whereNotIn('id', Resultado::query()->where('business_id', $businessId)->select('tarefa_id'))
            ->orderBy('id')
            ->get();

        $n = 0;
        foreach ($maduras as $t) {
            $titulos = (array) ($t->explicacao['titulos'] ?? []);
            $ids = array_map('intval', array_keys($titulos));
            $original = round((float) array_sum($titulos), 2);
            $abertoHoje = $this->titulos->abertoHoje($businessId, $ids);
            $recuperado = max(0.0, round($original - $abertoHoje, 2));
            $sucesso = $original > 0 && $recuperado >= $minimo * $original;
            $conta = $t->grupo === Tarefa::GRUPO_TRATADO && $t->status === Tarefa::APROVADA;

            DB::transaction(function () use ($t, $businessId, $hoje, $recuperado, $sucesso, $conta, $original, $abertoHoje): void {
                Resultado::query()->create([
                    'business_id'      => $businessId,
                    'tarefa_id'        => $t->id,
                    'acao_chave'       => $t->acao_chave,
                    'grupo'            => $t->grupo,
                    'contou_para_peso' => $conta,
                    'sucesso'          => $sucesso,
                    'rs_em_jogo'       => $t->rs_em_jogo,
                    'rs_recuperado'    => $recuperado,
                    'medido_em'        => $hoje->toDateString(),
                    'dados'            => ['aberto_na_proposta' => $original, 'aberto_hoje' => $abertoHoje],
                ]);
                if ($conta) {
                    $peso = Peso::query()->firstOrCreate(
                        ['business_id' => $businessId, 'acao_chave' => $t->acao_chave],
                        ['sucessos' => 0, 'tentativas' => 0],
                    );
                    Peso::query()->where('business_id', $businessId)->whereKey($peso->getKey())->update([
                        'tentativas' => DB::raw('tentativas + 1'),
                        'sucessos'   => DB::raw('sucessos + '.($sucesso ? 1 : 0)),
                    ]);
                }
            });
            $n++;
        }

        return $n;
    }

    /** @return list<float> um ponto por semana, 8 semanas para trás, mesmo dia da semana */
    private function historicoSemanal(int $businessId, CarbonImmutable $hoje, string $tipo): array
    {
        $datas = [];
        for ($i = 1; $i <= 8; $i++) {
            $datas[] = $hoje->subWeeks($i)->toDateString();
        }

        return Sinal::query()
            ->where('business_id', $businessId)
            ->where('tipo', $tipo)
            ->where('chave', 'empresa')
            ->whereIn(DB::raw('DATE(ciclo_data)'), $datas)
            ->pluck('valor')
            ->map(fn ($v) => (float) $v)
            ->values()
            ->all();
    }

    /** @param  array<string, mixed>  $dados */
    private function gravarSinal(int $businessId, CarbonImmutable $hoje, string $tipo, string $chave, float $valor, array $dados): void
    {
        $existente = Sinal::query()->where('business_id', $businessId)->whereDate('ciclo_data', $hoje->toDateString())->where('tipo', $tipo)->where('chave', $chave)->first();
        if ($existente !== null) {
            $existente->update(['valor' => $valor, 'dados' => $dados]);

            return;
        }
        Sinal::query()->create(['business_id' => $businessId, 'ciclo_data' => $hoje->toDateString(), 'objetivo' => self::OBJETIVO_CAIXA, 'tipo' => $tipo, 'chave' => $chave, 'valor' => $valor, 'dados' => $dados]);
    }
}
