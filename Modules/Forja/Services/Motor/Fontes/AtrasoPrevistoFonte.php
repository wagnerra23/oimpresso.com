<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ConferenciaDeCobrancas;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\PrevisaoDeAtraso;

/**
 * Caixa · lembrar ANTES do vencimento o cliente que costuma pagar atrasado.
 *
 * Sinal: títulos a receber em aberto (`fin_titulos`) que vencem de hoje até hoje +
 * `previsao_atraso_dias_a_frente` (padrão 5), agrupados por cliente cadastrado. Só entra o
 * cliente com base própria (≥ `previsao_atraso_min_titulos` títulos pagos em 12 meses) e
 * chance de atraso ≥ `previsao_atraso_limiar` (padrão 0,6), pela PrevisaoDeAtraso.
 * R$ em jogo = valor em aberto × chance de atraso (o que provavelmente atrasaria).
 * Urgência pelos dias até o vencimento. A chance de dar certo vem do ciclo (ChanceComPrior).
 * Quem já deve vencido ou tem título grande vencendo cai pela regra de conflito
 * (`cobrar_cliente` / `lembrar_titulo_grande` no mesmo assunto): um cartão por cliente.
 * Rendeu = ao menos `sucesso_min_percent` do valor em jogo baixado ATÉ o vencimento.
 * Título suspeito na conferência das cobranças (ConferenciaDeCobrancas), com motivo que o
 * dono ainda não conferiu, nunca entra no lembrete: sai do grupo e a conta é refeita
 * (contador `conferencia_suspeitos`). Uma leitura da conferência por ciclo.
 *
 * Tier 0 (ADR 0093/0141): `business_id` do ciclo em TODA consulta, inclusive em `contacts`.
 */
final class AtrasoPrevistoFonte implements FonteDeTarefas
{
    public const ACAO = 'lembrar_antes_vencimento';

    public function __construct(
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
        return self::diasAFrente() + 2;
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        $diasAFrente = max(0, (int) $ctx->cfg('previsao_atraso_dias_a_frente', 5));
        $grupos = $this->coletar($ctx->businessId, $ctx->hoje, $diasAFrente);
        if ($grupos === []) {
            return [];
        }
        $grupos = self::semSuspeitos($grupos, $this->conferencia->idsBloqueados($ctx->businessId, $ctx->hoje), $ctx);
        if ($grupos === []) {
            return [];
        }

        $limiarProb = (float) $ctx->cfg('previsao_atraso_limiar', 0.6);
        $minTitulos = max(1, (int) $ctx->cfg('previsao_atraso_min_titulos', PrevisaoDeAtraso::MIN_TITULOS_PADRAO));
        $previsoes = $this->previsao->prever($ctx->businessId, array_keys($grupos), $ctx->hoje);

        $saida = [];
        foreach ($grupos as $clienteId => $g) {
            $p = $previsoes['clientes'][$clienteId] ?? null;
            if ($p === null || $p['base'] !== 'cliente' || $p['n'] < $minTitulos) {
                $ctx->anotar('atraso_previsto_sem_historico');

                continue;
            }
            if ($p['prob_atraso'] < $limiarProb) {
                $ctx->anotar('atraso_previsto_abaixo_limiar');

                continue;
            }
            $quando = match ($g['menor_dias']) {
                0       => 'hoje',
                1       => 'amanhã',
                default => 'em '.$g['menor_dias'].' dias',
            };
            $frase = PrevisaoDeAtraso::frase($p['prob_atraso'], $p['atraso_medio_dias'], $p['n'], $p['base']);
            $c = new Candidata(
                objetivo: 'caixa',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO,
                chave: 'cliente:'.$clienteId,
                titulo: sprintf('Lembrar %s antes do vencimento: R$ %s vence %s', $g['cliente'], number_format($g['total'], 2, ',', '.'), $quando),
                rsEmJogo: round($g['total'] * $p['prob_atraso'], 2),
                urgencia: self::urgenciaPorDias($g['menor_dias']),
                minutosDono: (int) $ctx->cfg('minutos_'.self::ACAO, 2),
                risco: (float) $ctx->cfg('risco_'.self::ACAO, 0.05),
                prazoCurto: $g['menor_dias'] <= 1,
                explicacao: [
                    'cliente'        => $g['cliente'],
                    'cliente_id'     => $clienteId,
                    'titulos'        => $g['titulos'],
                    'vencimentos'    => $g['vencimentos'],
                    'quantidade'     => $g['quantidade'],
                    'valor_aberto'   => $g['total'],
                    'vence_em_dias'  => $g['menor_dias'],
                    'limiar_prob'    => $limiarProb,
                    'previsao'       => [
                        'prob_atraso'         => $p['prob_atraso'],
                        'atraso_medio_dias'   => $p['atraso_medio_dias'],
                        'atraso_mediano_dias' => $p['atraso_mediano_dias'],
                        'pct_atrasados'       => $p['pct_atrasados'],
                        'n'                   => $p['n'],
                        'base'                => $p['base'],
                        'sem_historico'       => $p['sem_historico'],
                        'frase'               => $frase,
                    ],
                    'janela_vencimento' => [$ctx->hoje->toDateString(), $ctx->hoje->addDays($diasAFrente)->toDateString()],
                ],
            );
            $c->assunto = 'cliente:'.$clienteId;
            $saida[] = $c;
        }

        return $saida;
    }

    /**
     * Rendeu = recebido ATÉ o vencimento de cada título, contando só baixas feitas a partir
     * do dia da proposta e sem estorno. Mede no banco, nunca pela palavra de alguém.
     */
    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $titulos = (array) ($tarefa->explicacao['titulos'] ?? []);
        $vencimentos = (array) ($tarefa->explicacao['vencimentos'] ?? []);
        $original = round((float) array_sum($titulos), 2);
        if ($businessId <= 0 || $original <= 0 || ! Schema::hasTable('fin_titulo_baixas')) {
            return null;
        }
        $ids = array_map('intval', array_keys($titulos));
        $desde = CarbonImmutable::parse((string) $tarefa->ciclo_data)->toDateString();

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo
        $q = DB::table('fin_titulo_baixas as b')
            ->where('b.business_id', $businessId)
            ->whereIn('b.titulo_id', $ids)
            ->whereDate('b.data_baixa', '>=', $desde);
        if (Schema::hasColumn('fin_titulo_baixas', 'estorno_de_id')) {
            $q->leftJoin('fin_titulo_baixas as e', static function (JoinClause $j): void {
                $j->on('e.estorno_de_id', '=', 'b.id')->on('e.business_id', '=', 'b.business_id');
            })
                ->whereNull('b.estorno_de_id')
                ->whereNull('e.id');
        }
        if (Schema::hasColumn('fin_titulo_baixas', 'meio_pagamento')) {
            // A perda não é "o cliente pagou": não rende.
            TituloBaixa::semPerda($q, 'b.meio_pagamento');
        }
        $baixas = $q->orderBy('b.id')->get(['b.titulo_id', 'b.valor_baixa', 'b.data_baixa']);

        /** @var array<int, float> $emDia */
        $emDia = [];
        foreach ($baixas as $b) {
            $id = (int) $b->titulo_id;
            $venc = isset($vencimentos[$id]) ? (string) $vencimentos[$id] : null;
            if ($venc === null || CarbonImmutable::parse((string) $b->data_baixa)->toDateString() > $venc) {
                continue;
            }
            $emDia[$id] = ($emDia[$id] ?? 0.0) + (float) $b->valor_baixa;
        }
        $recebido = 0.0;
        foreach ($titulos as $id => $valor) {
            $recebido += min((float) $valor, $emDia[(int) $id] ?? 0.0);
        }
        $recebido = round($recebido, 2);

        return [
            'sucesso'       => $recebido >= (float) config('projectmgmt.motor.sucesso_min_percent', 0.5) * $original,
            'rs_recuperado' => $recebido,
            'dados'         => ['aberto_na_proposta' => $original, 'recebido_ate_vencimento' => $recebido],
        ];
    }

    /**
     * Tira dos grupos os títulos bloqueados pela conferência e refaz total, quantidade e
     * menor prazo. Grupo que fica vazio sai.
     *
     * @param  array<int, array{cliente: string, total: float, quantidade: int, menor_dias: int, titulos: array<int, float>, vencimentos: array<int, string>}>  $grupos
     * @param  array<int, true>  $bloqueados
     * @return array<int, array{cliente: string, total: float, quantidade: int, menor_dias: int, titulos: array<int, float>, vencimentos: array<int, string>}>
     */
    private static function semSuspeitos(array $grupos, array $bloqueados, ContextoDoCiclo $ctx): array
    {
        if ($bloqueados === []) {
            return $grupos;
        }
        $hoje = $ctx->hoje->startOfDay();
        $saida = [];
        foreach ($grupos as $clienteId => $g) {
            $titulos = array_diff_key($g['titulos'], $bloqueados);
            $tirados = count($g['titulos']) - count($titulos);
            if ($tirados === 0) {
                $saida[$clienteId] = $g;

                continue;
            }
            $ctx->anotar('conferencia_suspeitos', $tirados);
            if ($titulos === []) {
                continue;
            }
            $vencimentos = array_intersect_key($g['vencimentos'], $titulos);
            $g['titulos'] = $titulos;
            $g['vencimentos'] = $vencimentos;
            $g['total'] = round(array_sum($titulos), 2);
            $g['quantidade'] = count($titulos);
            $g['menor_dias'] = min(array_map(static fn (string $v): int => (int) $hoje->diffInDays(CarbonImmutable::parse($v)->startOfDay()), $vencimentos));
            $saida[$clienteId] = $g;
        }

        return $saida;
    }

    /** Quanto mais perto do vencimento, mais pressa: lembrar depois não adianta. */
    public static function urgenciaPorDias(int $diasAteVencer): float
    {
        return match (true) {
            $diasAteVencer <= 0 => 1.5,
            $diasAteVencer === 1 => 1.4,
            $diasAteVencer <= 3 => 1.2,
            default => 1.0,
        };
    }

    private static function diasAFrente(): int
    {
        return max(0, (int) config('projectmgmt.motor.previsao_atraso_dias_a_frente', 5));
    }

    /**
     * Títulos em aberto que vencem na janela, só de cliente cadastrado (avulso não tem histórico).
     *
     * @return array<int, array{cliente: string, total: float, quantidade: int, menor_dias: int, titulos: array<int, float>, vencimentos: array<int, string>}>
     */
    private function coletar(int $businessId, CarbonImmutable $hoje, int $diasAFrente): array
    {
        if ($businessId <= 0 || ! Schema::hasTable('fin_titulos')) {
            return [];
        }
        $hoje = $hoje->startOfDay();

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo (CLI, sem sessão)
        $linhas = DB::table('fin_titulos')
            ->where('business_id', $businessId)
            ->where('tipo', 'receber')
            ->whereIn('status', ['aberto', 'parcial'])
            ->whereNull('deleted_at')
            ->whereNotNull('cliente_id')
            ->where('valor_aberto', '>', 0)
            ->whereDate('vencimento', '>=', $hoje->toDateString())
            ->whereDate('vencimento', '<=', $hoje->addDays($diasAFrente)->toDateString())
            ->orderBy('id')
            ->get(['id', 'cliente_id', 'cliente_descricao', 'valor_aberto', 'vencimento']);
        if ($linhas->isEmpty()) {
            return [];
        }

        $nomes = [];
        $ids = $linhas->pluck('cliente_id')->map(static fn ($id): int => (int) $id)->unique()->values()->all();
        if (Schema::hasTable('contacts')) {
            $nomes = DB::table('contacts')
                ->where('business_id', $businessId)
                ->whereIn('id', $ids)
                ->pluck('name', 'id')
                ->all();
        }

        $grupos = [];
        foreach ($linhas as $l) {
            $clienteId = (int) $l->cliente_id;
            $descricao = trim((string) ($l->cliente_descricao ?? ''));
            $nome = isset($nomes[$clienteId]) ? (string) $nomes[$clienteId] : ($descricao !== '' ? $descricao : 'Cliente sem nome');
            $venc = CarbonImmutable::parse((string) $l->vencimento)->startOfDay();
            $dias = (int) $hoje->diffInDays($venc);

            $g = $grupos[$clienteId] ?? ['cliente' => $nome, 'total' => 0.0, 'quantidade' => 0, 'menor_dias' => PHP_INT_MAX, 'titulos' => [], 'vencimentos' => []];
            $g['total'] = round($g['total'] + (float) $l->valor_aberto, 2);
            $g['quantidade']++;
            $g['menor_dias'] = min($g['menor_dias'], $dias);
            $g['titulos'][(int) $l->id] = round((float) $l->valor_aberto, 2);
            $g['vencimentos'][(int) $l->id] = $venc->toDateString();
            $grupos[$clienteId] = $g;
        }

        ksort($grupos);

        return $grupos;
    }
}
