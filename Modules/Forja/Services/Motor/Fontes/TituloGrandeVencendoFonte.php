<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\Coletores\TitulosVencidosColetor;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\Regras;

/**
 * Caixa · lembrar o dono de um título GRANDE a receber que vence nos próximos dias.
 *
 * Sinal: títulos a receber em aberto (`fin_titulos`) vencendo de hoje até hoje + 3 dias,
 * agrupados por cliente. Só entra o cliente cujo total vencendo chega ao limiar de aviso
 * da empresa (o mesmo do aviso na hora: maior entre o mínimo e % do faturamento de 30 dias,
 * ou o limiar da política). Prazo curto por definição: vence em até 3 dias.
 * Cliente que já deve vencido cai pela regra de conflito (`cobrar_cliente` no mesmo assunto).
 * Rendeu = ao menos `sucesso_min_percent` do valor em jogo baixado no banco em 7 dias.
 *
 * Tier 0 (ADR 0093/0141): `business_id` do ciclo em TODA consulta, inclusive em `contacts`.
 */
final class TituloGrandeVencendoFonte implements FonteDeTarefas
{
    public const ACAO = 'lembrar_titulo_grande';

    /** Dias à frente (inclusive) em que o vencimento conta. */
    private const DIAS_A_FRENTE = 3;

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
        return 7;
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        $grupos = $this->coletar($ctx->businessId, $ctx->hoje);
        if ($grupos === []) {
            return [];
        }

        $limiar = Regras::limiar(
            $ctx->faturamento30d,
            (float) $ctx->cfg('limiar_minimo', 2000),
            (float) $ctx->cfg('limiar_percent', 0.03),
            $ctx->politica?->limiar_aviso !== null ? (float) $ctx->politica->limiar_aviso : null,
        );

        $saida = [];
        foreach ($grupos as $g) {
            if ($g['total'] < $limiar) {
                $ctx->anotar('titulo_grande_abaixo_limiar');

                continue;
            }
            $quando = match ($g['menor_dias']) {
                0       => 'hoje',
                1       => 'amanhã',
                default => 'em '.$g['menor_dias'].' dias',
            };
            $c = new Candidata(
                objetivo: 'caixa',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO,
                chave: $g['chave'],
                titulo: $g['quantidade'] === 1
                    ? sprintf('Lembrar %s: título de R$ %s vence %s', $g['cliente'], number_format($g['total'], 2, ',', '.'), $quando)
                    : sprintf('Lembrar %s: R$ %s em %d títulos, o primeiro vence %s', $g['cliente'], number_format($g['total'], 2, ',', '.'), $g['quantidade'], $quando),
                rsEmJogo: $g['total'],
                urgencia: match (true) {
                    $g['menor_dias'] <= 0 => 2.0,
                    $g['menor_dias'] === 1 => 1.6,
                    default => 1.3,
                },
                minutosDono: (int) $ctx->cfg('minutos_'.self::ACAO, 2),
                risco: (float) $ctx->cfg('risco_'.self::ACAO, 0.05),
                prazoCurto: true,
                explicacao: [
                    'cliente'          => $g['cliente'],
                    'cliente_id'       => $g['cliente_id'],
                    'titulos'          => $g['titulos'],
                    'vencimentos'      => $g['vencimentos'],
                    'quantidade'       => $g['quantidade'],
                    'vence_em_dias'    => $g['menor_dias'],
                    'limiar'           => $limiar,
                    'faturamento_30d'  => round($ctx->faturamento30d, 2),
                    'janela_vencimento' => [$ctx->hoje->toDateString(), $ctx->hoje->addDays(self::DIAS_A_FRENTE)->toDateString()],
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
        $baixas = $this->titulos->baixasDesde($businessId, $titulos, CarbonImmutable::parse((string) $tarefa->ciclo_data));
        $recebido = $baixas !== null ? round(array_sum($baixas), 2) : max(0.0, round($original - $abertoHoje, 2));

        return [
            'sucesso'       => $recebido >= (float) config('projectmgmt.motor.sucesso_min_percent', 0.5) * $original,
            'rs_recuperado' => $recebido,
            'dados'         => ['aberto_na_proposta' => $original, 'aberto_hoje' => $abertoHoje, 'baixas' => $baixas ?? []],
        ];
    }

    /**
     * @return list<array{chave: string, cliente_id: ?int, cliente: string, total: float, quantidade: int, menor_dias: int, titulos: array<int, float>, vencimentos: array<int, string>}>
     */
    private function coletar(int $businessId, CarbonImmutable $hoje): array
    {
        if ($businessId <= 0 || ! Schema::hasTable('fin_titulos')) {
            return [];
        }

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo (CLI, sem sessão)
        $linhas = DB::table('fin_titulos')
            ->where('business_id', $businessId)
            ->where('tipo', 'receber')
            ->whereIn('status', ['aberto', 'parcial'])
            ->whereNull('deleted_at')
            ->where('valor_aberto', '>', 0)
            ->whereDate('vencimento', '>=', $hoje->toDateString())
            ->whereDate('vencimento', '<=', $hoje->addDays(self::DIAS_A_FRENTE)->toDateString())
            ->orderBy('id')
            ->get(['id', 'cliente_id', 'cliente_descricao', 'valor_aberto', 'vencimento']);

        $nomes = [];
        $ids = $linhas->pluck('cliente_id')->filter()->unique()->values()->all();
        if ($ids !== [] && Schema::hasTable('contacts')) {
            $nomes = DB::table('contacts')
                ->where('business_id', $businessId)
                ->whereIn('id', $ids)
                ->pluck('name', 'id')
                ->all();
        }

        $grupos = [];
        foreach ($linhas as $l) {
            $clienteId = $l->cliente_id !== null ? (int) $l->cliente_id : null;
            $descricao = trim((string) ($l->cliente_descricao ?? ''));
            $chave = $clienteId !== null ? 'cliente:'.$clienteId : 'avulso:'.mb_strtolower($descricao !== '' ? $descricao : 'sem-nome');
            $nome = $clienteId !== null && isset($nomes[$clienteId]) ? (string) $nomes[$clienteId] : ($descricao !== '' ? $descricao : 'Cliente sem nome');
            $venc = CarbonImmutable::parse((string) $l->vencimento)->startOfDay();
            $dias = (int) $hoje->startOfDay()->diffInDays($venc);

            $g = $grupos[$chave] ?? ['chave' => $chave, 'cliente_id' => $clienteId, 'cliente' => $nome, 'total' => 0.0, 'quantidade' => 0, 'menor_dias' => PHP_INT_MAX, 'titulos' => [], 'vencimentos' => []];
            $g['total'] = round($g['total'] + (float) $l->valor_aberto, 2);
            $g['quantidade']++;
            $g['menor_dias'] = min($g['menor_dias'], $dias);
            $g['titulos'][(int) $l->id] = round((float) $l->valor_aberto, 2);
            $g['vencimentos'][(int) $l->id] = $venc->toDateString();
            $grupos[$chave] = $g;
        }

        ksort($grupos);

        return array_values($grupos);
    }
}
