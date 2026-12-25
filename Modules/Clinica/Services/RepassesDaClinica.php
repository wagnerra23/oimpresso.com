<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\Services\Funcoes\FuncoesDaEmpresa;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Clinica\Entities\Consulta;
use Modules\Clinica\Entities\Membro;
use Modules\Financeiro\Dto\NovoTituloAReceber;

/**
 * Repasse ao profissional: a parte dele sobre o que a clínica recebeu e não estornou, uma linha por consulta. A regra
 * do serviço vale antes da regra geral da pessoa. Contas em centavos inteiros. Mudar a regra não muda
 * o que já foi calculado.
 */
final class RepassesDaClinica
{
    public function __construct(private readonly FuncoesDaEmpresa $funcoes) {}

    public function definirRegra(int $businessId, int $autorId, int $userId, ?int $servicoId, string $tipo, float $valor): void
    {
        if (! Membro::query()->where('business_id', $businessId)->where('user_id', $userId)->exists()) {
            throw new DomainException('Escolha uma pessoa da equipe.');
        }
        if ($servicoId !== null && ! DB::table('clinica_servicos')->where('business_id', $businessId)->where('id', $servicoId)->exists()) {
            throw new DomainException('Escolha um serviço da lista.');
        }
        if (! in_array($tipo, ['percentual', 'valor'], true) || $valor < 0 || ($tipo === 'percentual' && $valor > 100)) {
            throw new DomainException('Use uma porcentagem de 0 a 100 ou um valor por consulta.');
        }
        // O que já entrou fecha com a regra antiga antes de ela mudar.
        $this->sincronizar($businessId, now()->subMonths(3), now());
        DB::transaction(function () use ($businessId, $autorId, $userId, $servicoId, $tipo, $valor) {
            DB::table('clinica_repasse_regras')->where('business_id', $businessId)->where('user_id', $userId)
                ->when($servicoId === null, fn ($q) => $q->whereNull('servico_id'), fn ($q) => $q->where('servico_id', $servicoId))->delete();
            DB::table('clinica_repasse_regras')->insert(['business_id' => $businessId, 'user_id' => $userId, 'servico_id' => $servicoId, 'tipo' => $tipo,
                'valor' => round($valor, 2), 'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    /**
     * Refaz a linha da consulta pelo que está recebido agora no Financeiro. Quem chama já gravou a baixa.
     * Sem a função, sem profissional ou sem regra, não faz nada.
     */
    public function daConsulta(int $businessId, int $consultaId): void
    {
        $this->refazer($businessId, [$consultaId]);
    }

    /**
     * Baixa direta no Financeiro, estorno e glosa recuperada também contam: as consultas com movimento no
     * período são refeitas pelo que ficou recebido. Repetir não muda nada.
     */
    public function sincronizar(int $businessId, Carbon $de, Carbon $ate): void
    {
        if (! $this->funcoes->ligada($businessId, 'clinica', 'repasse')) {
            return;
        }
        $dias = [$de->toDateString(), $ate->toDateString()];
        $chaves = DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')
            ->where('b.business_id', $businessId)->where('t.business_id', $businessId)->whereBetween(DB::raw('DATE(b.data_baixa)'), $dias)
            ->where(fn ($q) => $q->where('t.origem_chave', 'like', DesfechoDaConsulta::ORIGEM.':%')->orWhere('t.origem_chave', 'like', ConveniosDaClinica::ORIGEM_LOTE.':%')->orWhere('t.origem_chave', 'like', ConveniosDaClinica::ORIGEM_RECURSO.':%'))
            ->distinct()->pluck('t.origem_chave');
        $porOrigem = $chaves->groupBy(fn ($c) => explode(':', (string) $c)[0])->map(fn ($g) => $g->map(fn ($c) => (int) explode(':', (string) $c)[1])->all());
        $guias = DB::table('clinica_guias')->where('business_id', $businessId)
            ->where(fn ($q) => $q->whereIn('lote_id', $porOrigem[ConveniosDaClinica::ORIGEM_LOTE] ?? [])->orWhereIn('id', $porOrigem[ConveniosDaClinica::ORIGEM_RECURSO] ?? []))->pluck('consulta_id');
        $ja = DB::table('clinica_repasses')->where('business_id', $businessId)
            ->where(fn ($q) => $q->whereBetween('recebido_em', $dias)->orWhereNull('pago_em'))->pluck('consulta_id');
        $ids = collect($porOrigem[DesfechoDaConsulta::ORIGEM] ?? [])->concat($guias)->concat($ja)->map(fn ($i) => (int) $i)->unique();
        foreach ($ids->chunk(500) as $lote) {
            $this->refazer($businessId, $lote->values()->all());
        }
    }

    /** @param  list<int>  $ids */
    private function refazer(int $businessId, array $ids): void
    {
        if ($ids === [] || ! $this->funcoes->ligada($businessId, 'clinica', 'repasse')) {
            return;
        }
        DB::transaction(function () use ($businessId, $ids) {
            $consultas = Consulta::query()->where('business_id', $businessId)->whereIn('id', $ids)->whereNotNull('profissional_user_id')->orderBy('id')->lockForUpdate()->get();
            $linhas = DB::table('clinica_repasses')->where('business_id', $businessId)->whereIn('consulta_id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('consulta_id');
            $recebido = $this->recebido($businessId, $ids);
            $regras = DB::table('clinica_repasse_regras')->where('business_id', $businessId)->get();
            foreach ($consultas as $c) {
                $atual = $linhas->get($c->id);
                $base = $recebido[(int) $c->id]['centavos'] ?? 0;
                if ($atual === null && $base === 0) {
                    continue;
                }
                // A regra que valia no primeiro recebimento continua valendo para esta consulta.
                $regra = $atual !== null ? (object) ['tipo' => $atual->regra_tipo, 'valor' => $atual->regra_valor]
                    : ($regras->first(fn ($r) => (int) $r->user_id === (int) $c->profissional_user_id && $r->servico_id !== null && (int) $r->servico_id === (int) $c->servico_id)
                        ?? $regras->first(fn ($r) => (int) $r->user_id === (int) $c->profissional_user_id && $r->servico_id === null));
                // Recebimento de antes da regra existir não gera repasse.
                if ($regra === null || ($atual === null && $recebido[(int) $c->id]['em'] < substr((string) $regra->created_at, 0, 10))) {
                    continue;
                }
                // Valor fixo nunca passa do que a clínica recebeu daquela consulta.
                $valor = $regra->tipo === 'percentual'
                    ? intdiv($base * (int) round(((float) $regra->valor) * 100) + 5000, 10000)
                    : min($base, (int) round(((float) $regra->valor) * 100));
                if ($atual !== null && (int) round(((float) $atual->base) * 100) === $base && (int) round(((float) $atual->valor) * 100) === $valor) {
                    continue;
                }
                if ($atual !== null && $base === 0 && $atual->pago_em === null) {
                    DB::table('clinica_repasses')->where('id', $atual->id)->delete();

                    continue;
                }
                $dados = ['base' => $base / 100, 'valor' => $valor / 100, 'meio' => $recebido[(int) $c->id]['meio'] ?? $atual?->meio, 'updated_at' => now(), 'conferido_em' => null, 'conferido_por' => null,
                    'recebido_em' => $recebido[(int) $c->id]['em'] ?? $atual?->recebido_em];
                $atual === null
                    ? DB::table('clinica_repasses')->insert($dados + ['business_id' => $businessId, 'consulta_id' => (int) $c->id, 'user_id' => (int) $c->profissional_user_id,
                        'regra_tipo' => $regra->tipo, 'regra_valor' => $regra->valor, 'created_at' => now(),
                        'regra' => $regra->tipo === 'percentual' ? rtrim(rtrim(number_format((float) $regra->valor, 2, ',', ''), '0'), ',').'% do recebido' : 'valor por consulta'])
                    : DB::table('clinica_repasses')->where('id', $atual->id)->update($dados);
            }
        });
    }

    /**
     * Quanto entrou de verdade em cada consulta: baixas do paciente, parte dela no lote do convênio e glosa
     * recuperada. Baixa estornada não conta.
     *
     * @param  list<int>  $ids
     * @return array<int, array{centavos: int, em: string, meio: string}>
     */
    private function recebido(int $businessId, array $ids): array
    {
        $guias = DB::table('clinica_guias')->where('business_id', $businessId)->whereIn('consulta_id', $ids)->get(['id', 'consulta_id', 'lote_id', 'valor_pago']);
        $lotes = $guias->pluck('lote_id')->filter()->map(fn ($l) => (int) $l)->unique();
        $chave = fn (string $o) => fn ($id) => NovoTituloAReceber::chave($o, (int) $id);
        $chaves = collect($ids)->map($chave(DesfechoDaConsulta::ORIGEM))->concat($lotes->map($chave(ConveniosDaClinica::ORIGEM_LOTE)))->concat($guias->pluck('id')->map($chave(ConveniosDaClinica::ORIGEM_RECURSO)));
        $baixas = DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')
            ->where('b.business_id', $businessId)->where('t.business_id', $businessId)->whereNull('t.deleted_at')->whereIn('t.origem_chave', $chaves->values()->all())->whereNull('b.estorno_de_id')
            ->whereNotExists(fn ($e) => $e->selectRaw('1')->from('fin_titulo_baixas as x')->whereColumn('x.estorno_de_id', 'b.id'))
            ->orderBy('b.data_baixa')->orderBy('b.id')->get(['t.origem_chave', 't.valor_total', 'b.valor_baixa', 'b.data_baixa', 'b.meio_pagamento'])->groupBy('origem_chave');
        $out = [];
        $somar = function (int $consulta, int $centavos, $linhas) use (&$out) {
            if ($centavos > 0) {
                $em = substr((string) $linhas->last()->data_baixa, 0, 10);
                $out[$consulta] = ['centavos' => ($out[$consulta]['centavos'] ?? 0) + $centavos, 'em' => max($em, $out[$consulta]['em'] ?? ''), 'meio' => (string) $linhas->last()->meio_pagamento];
            }
        };
        $soma = fn ($linhas) => (int) $linhas->sum(fn ($b) => (int) round(((float) $b->valor_baixa) * 100));
        foreach ($ids as $id) {
            $l = $baixas->get(NovoTituloAReceber::chave(DesfechoDaConsulta::ORIGEM, $id));
            $l !== null && $somar($id, $soma($l), $l);
        }
        foreach ($guias as $g) {
            $l = $g->lote_id !== null ? $baixas->get(NovoTituloAReceber::chave(ConveniosDaClinica::ORIGEM_LOTE, (int) $g->lote_id)) : null;
            $total = $l !== null ? (int) round(((float) $l->first()->valor_total) * 100) : 0;
            if ($total > 0) {
                // Lote recebido em parte: cada guia leva a parte dela.
                $somar((int) $g->consulta_id, intdiv((int) round(((float) $g->valor_pago) * 100) * min($soma($l), $total), $total), $l);
            }
            $r = $baixas->get(NovoTituloAReceber::chave(ConveniosDaClinica::ORIGEM_RECURSO, (int) $g->id));
            $r !== null && $somar((int) $g->consulta_id, $soma($r), $r);
        }

        return $out;
    }

    /** @param  list<int>  $ids */
    public function conferir(int $businessId, int $autorId, array $ids): int
    {
        return DB::table('clinica_repasses')->where('business_id', $businessId)->whereIn('id', $ids)->whereNull('conferido_em')
            ->update(['conferido_em' => now(), 'conferido_por' => $autorId, 'updated_at' => now()]);
    }

    /**
     * Marca como pago ao profissional o que já foi conferido no período. O que mudou depois de pago (estorno
     * ou recebimento novo) entra aqui como acréscimo ou desconto.
     *
     * @return array{quantos: int, valor: float}
     */
    public function pagar(int $businessId, int $autorId, int $userId, Carbon $de, Carbon $ate): array
    {
        $this->sincronizar($businessId, $de, $ate);

        return DB::transaction(function () use ($businessId, $autorId, $userId, $de, $ate) {
            $linhas = DB::table('clinica_repasses')->where('business_id', $businessId)->where('user_id', $userId)
                ->where(fn ($q) => $q->where(fn ($w) => $w->whereNull('pago_em')->whereBetween('recebido_em', [$de->toDateString(), $ate->toDateString()]))
                    ->orWhere(fn ($w) => $w->whereNotNull('pago_em')->whereColumn('valor', '!=', 'valor_pago')))
                ->orderBy('id')->lockForUpdate()->get(['id', 'valor', 'valor_pago', 'conferido_em']);
            if ($linhas->isEmpty()) {
                throw new DomainException('Não há repasse em aberto neste período.');
            }
            if ($linhas->contains(fn ($l) => $l->conferido_em === null)) {
                throw new DomainException('Confira cada atendimento do período antes de pagar o repasse.');
            }
            $centavos = $linhas->sum(fn ($l) => (int) round(((float) $l->valor) * 100) - (int) round(((float) $l->valor_pago) * 100));
            if ($centavos < 0) {
                throw new DomainException('O desconto do que foi estornado passa do que há para pagar. Junte com o próximo período.');
            }
            DB::table('clinica_repasses')->whereIn('id', $linhas->pluck('id'))->update(['valor_pago' => DB::raw('valor'), 'pago_em' => now(), 'pago_por' => $autorId, 'updated_at' => now()]);

            return ['quantos' => $linhas->count(), 'valor' => round($centavos / 100, 2)];
        });
    }

    /** @return list<array<string, mixed>> uma linha por consulta, com a conta aberta */
    public function doPeriodo(int $businessId, Carbon $de, Carbon $ate, ?int $userId = null): array
    {
        $this->sincronizar($businessId, $de, $ate);

        return DB::table('clinica_repasses as r')->join('clinica_consultas as c', 'c.id', '=', 'r.consulta_id')
            ->join('contacts as p', 'p.id', '=', 'c.contact_id')->join('users as u', 'u.id', '=', 'r.user_id')
            ->where('r.business_id', $businessId)
            ->where(fn ($q) => $q->whereBetween('r.recebido_em', [$de->toDateString(), $ate->toDateString()])->orWhere(fn ($w) => $w->whereNotNull('r.pago_em')->whereColumn('r.valor', '!=', 'r.valor_pago')))
            ->when($userId !== null, fn ($q) => $q->where('r.user_id', $userId))
            ->orderBy('u.first_name')->orderBy('c.inicio')
            ->get(['r.id', 'r.user_id', 'r.base', 'r.regra', 'r.valor', 'r.valor_pago', 'r.conferido_em', 'r.pago_em', 'c.inicio', 'p.name', 'u.first_name', 'u.last_name'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'user_id' => (int) $r->user_id, 'profissional' => trim($r->first_name.' '.$r->last_name), 'paciente' => (string) $r->name,
                'inicio' => Carbon::parse($r->inicio)->format('Y-m-d H:i'), 'base' => (float) $r->base, 'regra' => (string) $r->regra, 'valor' => (float) $r->valor,
                'diferenca' => $r->pago_em !== null ? round((float) $r->valor - (float) $r->valor_pago, 2) : 0.0,
                'situacao' => $r->pago_em !== null && (float) $r->valor === (float) $r->valor_pago ? 'pago' : ($r->conferido_em !== null ? 'conferido' : 'a conferir')])->values()->all();
    }

    /**
     * Fechamento: o que entrou no dia, por profissional e por forma de pagamento, lido das baixas do
     * Financeiro (estorno sai da conta).
     *
     * @return array{linhas: list<array{profissional: string, meio: string, consultas: int, valor: float}>, total: float}
     */
    public function fechamentoDoDia(int $businessId, Carbon $dia, ?int $unidadeId = null): array
    {
        $linhas = DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')
            ->join('clinica_consultas as c', fn ($j) => $j->on('c.business_id', '=', 't.business_id')
                ->on(DB::raw("CONCAT('".DesfechoDaConsulta::ORIGEM.":', c.id)"), '=', 't.origem_chave'))
            ->leftJoin('users as u', 'u.id', '=', 'c.profissional_user_id')
            ->where('b.business_id', $businessId)->where('t.business_id', $businessId)->whereDate('b.data_baixa', $dia->toDateString())
            ->where('t.origem_chave', 'like', DesfechoDaConsulta::ORIGEM.':%')->whereNull('b.estorno_de_id')
            ->whereNotExists(fn ($e) => $e->selectRaw('1')->from('fin_titulo_baixas as x')->whereColumn('x.estorno_de_id', 'b.id'))
            ->when($unidadeId !== null, fn ($q) => $q->where('c.unidade_id', $unidadeId))
            ->groupBy('c.profissional_user_id', 'u.first_name', 'u.last_name', 'b.meio_pagamento')
            ->orderBy('u.first_name')->orderBy('b.meio_pagamento')
            ->get(['u.first_name', 'u.last_name', 'b.meio_pagamento', DB::raw('COUNT(DISTINCT c.id) as n'), DB::raw('SUM(b.valor_baixa) as v')])
            ->map(fn ($r) => ['profissional' => $r->first_name !== null ? trim($r->first_name.' '.$r->last_name) : 'A definir', 'meio' => (string) $r->meio_pagamento,
                'consultas' => (int) $r->n, 'valor' => round((float) $r->v, 2)])->values()->all();

        return ['linhas' => $linhas, 'total' => array_sum(array_map(fn ($l) => (int) round($l['valor'] * 100), $linhas)) / 100];
    }
}
