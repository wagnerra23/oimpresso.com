<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Throwable;

/**
 * Entrega · avisar o cliente do atraso da OS (atrasada ou vencendo hoje).
 *
 * Fonte dos cartões: o Quadro da Produção (`QuadroDaProducao::cartoes`), o mesmo que a
 * tela do PCP mostra — uma OS = um cartão, com `atraso` = 'atrasada' | 'vence hoje'.
 * O cartão não traz valor nem id do cliente, então esta fonte completa cada OS no módulo
 * dono, sempre com `business_id` explícito:
 *  - `comvis_os` → `comvis_os.valor_total` (ou o total do orçamento) e `comvis_orcamentos.contato_id`;
 *  - `pcp_ordem` → a linha da venda (`transaction_sell_lines`, via `transactions` da empresa)
 *    e `transactions.contact_id`.
 * OS de outra empresa nunca completa um cartão: a consulta filtra a empresa do ciclo.
 *
 * Rendeu = a OS foi entregue/concluída até o fim da janela (padrão 7 dias), medido no banco.
 * Nada é enviado ao cliente aqui: a fonte só propõe; o envio segue a ADR 0497.
 */
final class OsAtrasadaFonte implements FonteDeTarefas
{
    public const ACAO = 'avisar_atraso_os';

    private const QUADRO = \Modules\Producao\Services\QuadroDaProducao::class;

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
        return (int) config('projectmgmt.motor.janela_avisar_atraso_os', 7);
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        $cartoes = $this->cartoesAtrasados($ctx->businessId, $ctx->hoje);
        if ($cartoes === []) {
            $ctx->registrarSinal('entrega', 'os_atrasadas', 'empresa', 0.0, ['vence_hoje' => 0]);

            return [];
        }

        $cv = $this->dadosComvis($ctx->businessId, $this->idsDoTipo($cartoes, 'comvis_os'));
        $op = $this->dadosOrdens($ctx->businessId, $this->idsDoTipo($cartoes, 'pcp_ordem'));
        $nomes = $this->nomesDeContatos($ctx->businessId, array_merge(array_column($cv, 'contato_id'), array_column($op, 'contato_id')));

        $saida = [];
        $atrasadas = 0;
        $venceHoje = 0;
        $valorTotal = 0.0;
        foreach ($cartoes as $c) {
            $tipo = (string) $c['os_tipo'];
            $osId = (int) $c['os_id'];
            $dados = match ($tipo) {
                'comvis_os' => $cv[$osId] ?? null,
                'pcp_ordem' => $op[$osId] ?? null,
                default     => null,
            };
            $valor = round((float) ($dados['valor'] ?? 0.0), 2);
            $contatoId = isset($dados['contato_id']) ? (int) $dados['contato_id'] : null;
            $cliente = $contatoId !== null && isset($nomes[$contatoId]) ? $nomes[$contatoId] : trim((string) ($c['cliente'] ?? ''));
            $prazo = (string) $c['prazo'];
            $dias = max(0, (int) CarbonImmutable::parse($prazo)->startOfDay()->diffInDays($ctx->hoje->startOfDay(), false));
            $vence = $c['atraso'] === 'vence hoje';
            $vence ? $venceHoje++ : $atrasadas++;
            $valorTotal += $valor;
            $numero = (string) ($c['numero'] ?? ('OS '.$osId));
            if ($cliente === '') {
                // "Avisar Cliente sem nome" não dá para fazer. A OS conta no sinal e segue no Quadro da Produção.
                $ctx->anotar('os_sem_cliente');

                continue;
            }
            $quanto = $valor > 0 ? ', R$ '.self::rs($valor) : '';

            $titulo = $vence
                ? sprintf('Avisar %s: %s vence hoje%s', $cliente, $numero, $quanto)
                : sprintf('Avisar %s: %s atrasada há %d %s%s', $cliente, $numero, $dias, $dias === 1 ? 'dia' : 'dias', $quanto);

            $cand = new Candidata(
                objetivo: 'entrega',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO.':'.($vence ? 'vence_hoje' : 'atrasada'),
                chave: self::chave($tipo, $osId),
                titulo: $titulo,
                rsEmJogo: $valor,
                urgencia: self::urgencia($vence, $dias),
                minutosDono: (int) $ctx->cfg('minutos_avisar_atraso_os', 4),
                risco: (float) $ctx->cfg('risco_avisar_atraso_os', 0.1),
                prazoCurto: true,
                explicacao: [
                    'os_tipo'     => $tipo,
                    'os_id'       => $osId,
                    'numero'      => $numero,
                    'cliente'     => $cliente,
                    'cliente_id'  => $contatoId,
                    'prazo'       => $prazo,
                    'atraso'      => $c['atraso'],
                    'dias_atraso' => $dias,
                    'etapa'       => $c['etapa']['nome'] ?? null,
                    'valor'       => $valor,
                    'origem_valor' => $dados['origem_valor'] ?? 'sem valor no módulo dono',
                ],
            );
            $cand->assunto = $contatoId !== null ? 'cliente:'.$contatoId : null;
            $saida[] = $cand;
        }

        $ctx->registrarSinal('entrega', 'os_atrasadas', 'empresa', (float) $atrasadas, ['vence_hoje' => $venceHoje, 'valor' => round($valorTotal, 2)]);

        return $saida;
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $tipo = (string) ($tarefa->explicacao['os_tipo'] ?? '');
        $osId = (int) ($tarefa->explicacao['os_id'] ?? 0);
        if ($businessId <= 0 || $osId <= 0) {
            return null;
        }
        $limite = CarbonImmutable::parse((string) $tarefa->ciclo_data)->startOfDay()->addDays($this->janelaDias())->toDateString();
        $situacao = $this->situacao($businessId, $tipo, $osId);
        if ($situacao === null) {
            return null;
        }
        $concluida = $situacao['concluida'] && ($situacao['em'] === null || $situacao['em'] <= $limite);

        return [
            'sucesso'       => $concluida,
            'rs_recuperado' => $concluida ? round((float) $tarefa->rs_em_jogo, 2) : 0.0,
            'dados'         => ['os_tipo' => $tipo, 'os_id' => $osId, 'limite' => $limite] + $situacao,
        ];
    }

    /** @return list<array<string, mixed>> cartões com atraso, ordenados por chave */
    private function cartoesAtrasados(int $businessId, CarbonImmutable $hoje): array
    {
        if ($businessId <= 0 || ! class_exists(self::QUADRO)) {
            return [];
        }
        try {
            $cartoes = app(self::QUADRO)->cartoes($businessId, $hoje);
        } catch (Throwable $e) {
            report($e);

            return [];
        }

        $saida = [];
        foreach ((array) $cartoes as $c) {
            if (! in_array($c['atraso'] ?? null, ['atrasada', 'vence hoje'], true) || empty($c['prazo']) || empty($c['os_id'])) {
                continue;
            }
            $saida[(string) ($c['os_tipo'] ?? '').':'.str_pad((string) (int) $c['os_id'], 12, '0', STR_PAD_LEFT)] = $c;
        }
        ksort($saida);

        return array_values($saida);
    }

    /** @return list<int> */
    private function idsDoTipo(array $cartoes, string $tipo): array
    {
        $ids = [];
        foreach ($cartoes as $c) {
            if (($c['os_tipo'] ?? null) === $tipo) {
                $ids[] = (int) $c['os_id'];
            }
        }

        return array_values(array_unique($ids));
    }

    /** @return array<int, array{valor: float, contato_id: ?int, origem_valor: string}> */
    private function dadosComvis(int $businessId, array $ids): array
    {
        if ($ids === [] || ! Schema::hasTable('comvis_os')) {
            return [];
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito (CLI, sem sessão)
        $os = DB::table('comvis_os')
            ->where('business_id', $businessId)
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get(['id', 'orcamento_id', 'valor_total']);

        $orcamentos = [];
        $orcIds = $os->pluck('orcamento_id')->filter()->unique()->values()->all();
        if ($orcIds !== [] && Schema::hasTable('comvis_orcamentos')) {
            $orcamentos = DB::table('comvis_orcamentos')
                ->where('business_id', $businessId)
                ->whereIn('id', $orcIds)
                ->get(['id', 'contato_id', 'total'])
                ->keyBy('id')
                ->all();
        }

        $saida = [];
        foreach ($os as $o) {
            $orc = $o->orcamento_id !== null ? ($orcamentos[(int) $o->orcamento_id] ?? null) : null;
            $valorOs = (float) ($o->valor_total ?? 0);
            $saida[(int) $o->id] = [
                'valor'        => $valorOs > 0 ? $valorOs : (float) ($orc->total ?? 0),
                'contato_id'   => $orc !== null && $orc->contato_id !== null ? (int) $orc->contato_id : null,
                'origem_valor' => $valorOs > 0 ? 'comvis_os.valor_total' : ($orc !== null ? 'comvis_orcamentos.total' : 'sem valor no módulo dono'),
            ];
        }

        return $saida;
    }

    /** @return array<int, array{valor: float, contato_id: ?int, origem_valor: string}> */
    private function dadosOrdens(int $businessId, array $ids): array
    {
        if ($ids === [] || ! Schema::hasTable('pcp_ordens') || ! Schema::hasTable('transactions')) {
            return [];
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $ordens = DB::table('pcp_ordens as po')
            ->leftJoin('transactions as t', fn ($j) => $j->on('t.id', '=', 'po.transaction_id')->where('t.business_id', '=', $businessId))
            ->where('po.business_id', $businessId)
            ->whereIn('po.id', $ids)
            ->orderBy('po.id')
            ->get(['po.id', 'po.transaction_sell_line_id', 't.contact_id', 't.final_total']);

        $linhas = [];
        $linhaIds = $ordens->pluck('transaction_sell_line_id')->filter()->unique()->values()->all();
        if ($linhaIds !== [] && Schema::hasTable('transaction_sell_lines')) {
            // A linha não tem business_id: o filtro da empresa vem pela venda dona da linha.
            $linhas = DB::table('transaction_sell_lines as l')
                ->join('transactions as t', fn ($j) => $j->on('t.id', '=', 'l.transaction_id')->where('t.business_id', '=', $businessId))
                ->where('t.business_id', $businessId)
                ->whereIn('l.id', $linhaIds)
                ->get(['l.id', 'l.quantity', 'l.unit_price_inc_tax'])
                ->keyBy('id')
                ->all();
        }

        $saida = [];
        foreach ($ordens as $o) {
            $linha = $o->transaction_sell_line_id !== null ? ($linhas[(int) $o->transaction_sell_line_id] ?? null) : null;
            $valorLinha = $linha !== null ? (float) $linha->quantity * (float) $linha->unit_price_inc_tax : 0.0;
            $saida[(int) $o->id] = [
                'valor'        => $valorLinha > 0 ? $valorLinha : (float) ($o->final_total ?? 0),
                'contato_id'   => $o->contact_id !== null ? (int) $o->contact_id : null,
                'origem_valor' => $valorLinha > 0 ? 'linha da venda' : ($o->final_total !== null ? 'total da venda' : 'sem valor no módulo dono'),
            ];
        }

        return $saida;
    }

    /** @return array<int, string> */
    private function nomesDeContatos(int $businessId, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === [] || ! Schema::hasTable('contacts')) {
            return [];
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito

        return DB::table('contacts')
            ->where('business_id', $businessId)
            ->whereIn('id', $ids)
            ->pluck('name', 'id')
            ->map(fn ($n) => (string) $n)
            ->all();
    }

    /** @return array{concluida: bool, em: ?string, status: string}|null */
    private function situacao(int $businessId, string $tipo, int $osId): ?array
    {
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        if ($tipo === 'comvis_os' && Schema::hasTable('comvis_os')) {
            $os = DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->first(['status_etapa', 'data_conclusao']);
            if ($os === null) {
                return null;
            }
            $em = $os->data_conclusao !== null ? substr((string) $os->data_conclusao, 0, 10) : null;

            return ['concluida' => $os->status_etapa === 'concluida' || $em !== null, 'em' => $em, 'status' => (string) $os->status_etapa];
        }
        if ($tipo === 'pcp_ordem' && Schema::hasTable('pcp_ordens')) {
            $op = DB::table('pcp_ordens')->where('business_id', $businessId)->where('id', $osId)->first(['pronta_em']);
            if ($op === null) {
                return null;
            }
            $em = $op->pronta_em !== null ? substr((string) $op->pronta_em, 0, 10) : null;

            return ['concluida' => $em !== null, 'em' => $em, 'status' => $em !== null ? 'pronta' : 'em produção'];
        }
        // Outro tipo de OS: concluída quando não resta etapa aberta no PCP.
        if (! Schema::hasTable('pcp_programacoes')) {
            return null;
        }
        $etapas = DB::table('pcp_programacoes')->where('business_id', $businessId)->where('os_tipo', $tipo)->where('os_id', $osId)->where('status', '!=', 'cancelada')->pluck('status');
        if ($etapas->isEmpty()) {
            return null;
        }
        $abertas = $etapas->filter(fn ($s) => in_array($s, ['pendente', 'iniciada'], true))->count();

        return ['concluida' => $abertas === 0, 'em' => null, 'status' => $abertas === 0 ? 'etapas concluídas' : $abertas.' etapa(s) aberta(s)'];
    }

    /** OS da CV = `os:<id>`; OP por item = `op:<id>`; outro tipo leva o tipo, para não colidir ids. */
    public static function chave(string $tipo, int $osId): string
    {
        return match ($tipo) {
            'comvis_os' => 'os:'.$osId,
            'pcp_ordem' => 'op:'.$osId,
            default     => 'os:'.$tipo.':'.$osId,
        };
    }

    /** Vence hoje = 1,2; cada dia de atraso soma 0,2; teto 3,0. */
    public static function urgencia(bool $venceHoje, int $diasAtraso): float
    {
        if ($venceHoje) {
            return 1.2;
        }

        return round(min(3.0, max(1.2, 1.2 + 0.2 * $diasAtraso)), 2);
    }

    private static function rs(float $v): string
    {
        return number_format($v, 2, ',', '.');
    }
}
