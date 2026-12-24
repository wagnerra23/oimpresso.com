<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\Services\Funcoes\FuncoesDaEmpresa;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Clinica\Entities\Consulta;
use Modules\Clinica\Entities\Membro;

/**
 * Repasse ao profissional: a parte dele sobre o que a clínica recebeu, uma linha por consulta. A regra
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
        DB::transaction(function () use ($businessId, $autorId, $userId, $servicoId, $tipo, $valor) {
            DB::table('clinica_repasse_regras')->where('business_id', $businessId)->where('user_id', $userId)
                ->when($servicoId === null, fn ($q) => $q->whereNull('servico_id'), fn ($q) => $q->where('servico_id', $servicoId))->delete();
            DB::table('clinica_repasse_regras')->insert(['business_id' => $businessId, 'user_id' => $userId, 'servico_id' => $servicoId, 'tipo' => $tipo,
                'valor' => round($valor, 2), 'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    /** Soma o recebimento na linha da consulta. Sem a função, sem profissional ou sem regra, não faz nada. */
    public function doRecebimento(Consulta $c, float $recebido, string $meio): void
    {
        $biz = (int) $c->business_id;
        if ($c->profissional_user_id === null || $recebido <= 0 || ! $this->funcoes->ligada($biz, 'clinica', 'repasse')) {
            return;
        }
        $atual = DB::table('clinica_repasses')->where('business_id', $biz)->where('consulta_id', (int) $c->id)->lockForUpdate()->first();
        if ($atual !== null && $atual->pago_em !== null) {
            throw new DomainException('O repasse desta consulta já foi pago ao profissional. Confira antes de receber mais.');
        }
        $regra = DB::table('clinica_repasse_regras')->where('business_id', $biz)->where('user_id', (int) $c->profissional_user_id)
            ->where(fn ($q) => $q->whereNull('servico_id')->when($c->servico_id !== null, fn ($w) => $w->orWhere('servico_id', (int) $c->servico_id)))
            ->orderByRaw('servico_id is null')->first();
        if ($regra === null) {
            return;
        }
        $base = (int) round(((float) ($atual->base ?? 0)) * 100) + (int) round($recebido * 100);
        // Valor fixo nunca passa do que a clínica recebeu daquela consulta.
        $valor = $regra->tipo === 'percentual'
            ? intdiv($base * (int) round(((float) $regra->valor) * 100) + 5000, 10000)
            : min($base, (int) round(((float) $regra->valor) * 100));
        $dados = ['base' => $base / 100, 'valor' => $valor / 100, 'meio' => $meio, 'recebido_em' => now()->toDateString(), 'updated_at' => now(), 'conferido_em' => null, 'conferido_por' => null,
            'regra' => $regra->tipo === 'percentual' ? rtrim(rtrim(number_format((float) $regra->valor, 2, ',', ''), '0'), ',').'% do recebido' : 'valor por consulta'];
        $atual === null
            ? DB::table('clinica_repasses')->insert($dados + ['business_id' => $biz, 'consulta_id' => (int) $c->id, 'user_id' => (int) $c->profissional_user_id, 'created_at' => now()])
            : DB::table('clinica_repasses')->where('id', $atual->id)->update($dados);
    }

    /** @param  list<int>  $ids */
    public function conferir(int $businessId, int $autorId, array $ids): int
    {
        return DB::table('clinica_repasses')->where('business_id', $businessId)->whereIn('id', $ids)->whereNull('conferido_em')
            ->update(['conferido_em' => now(), 'conferido_por' => $autorId, 'updated_at' => now()]);
    }

    /** Marca como pago ao profissional tudo que já foi conferido no período. @return array{quantos: int, valor: float} */
    public function pagar(int $businessId, int $autorId, int $userId, Carbon $de, Carbon $ate): array
    {
        return DB::transaction(function () use ($businessId, $autorId, $userId, $de, $ate) {
            $linhas = DB::table('clinica_repasses')->where('business_id', $businessId)->where('user_id', $userId)->whereNull('pago_em')
                ->whereBetween('recebido_em', [$de->toDateString(), $ate->toDateString()])->lockForUpdate()->get(['id', 'valor', 'conferido_em']);
            if ($linhas->isEmpty()) {
                throw new DomainException('Não há repasse em aberto neste período.');
            }
            if ($linhas->contains(fn ($l) => $l->conferido_em === null)) {
                throw new DomainException('Confira cada atendimento do período antes de pagar o repasse.');
            }
            DB::table('clinica_repasses')->whereIn('id', $linhas->pluck('id'))->update(['pago_em' => now(), 'pago_por' => $autorId, 'updated_at' => now()]);

            return ['quantos' => $linhas->count(), 'valor' => $linhas->sum(fn ($l) => (int) round(((float) $l->valor) * 100)) / 100];
        });
    }

    /** @return list<array<string, mixed>> uma linha por consulta, com a conta aberta */
    public function doPeriodo(int $businessId, Carbon $de, Carbon $ate, ?int $userId = null): array
    {
        return DB::table('clinica_repasses as r')->join('clinica_consultas as c', 'c.id', '=', 'r.consulta_id')
            ->join('contacts as p', 'p.id', '=', 'c.contact_id')->join('users as u', 'u.id', '=', 'r.user_id')
            ->where('r.business_id', $businessId)->whereBetween('r.recebido_em', [$de->toDateString(), $ate->toDateString()])
            ->when($userId !== null, fn ($q) => $q->where('r.user_id', $userId))
            ->orderBy('u.first_name')->orderBy('c.inicio')
            ->get(['r.id', 'r.user_id', 'r.base', 'r.regra', 'r.valor', 'r.conferido_em', 'r.pago_em', 'c.inicio', 'p.name', 'u.first_name', 'u.last_name'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'user_id' => (int) $r->user_id, 'profissional' => trim($r->first_name.' '.$r->last_name), 'paciente' => (string) $r->name,
                'inicio' => Carbon::parse($r->inicio)->format('Y-m-d H:i'), 'base' => (float) $r->base, 'regra' => (string) $r->regra, 'valor' => (float) $r->valor,
                'situacao' => $r->pago_em !== null ? 'pago' : ($r->conferido_em !== null ? 'conferido' : 'a conferir')])->values()->all();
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
