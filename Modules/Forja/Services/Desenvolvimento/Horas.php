<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Desenvolvimento;

use App\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Entities\Mcp\McpTask;

/**
 * Horas por tarefa e por cliente. Nada aqui gera cobrança: o relatório mostra, e quem cobra decide.
 *
 * O mês fechado não aceita lançar, corrigir, apagar nem aprovar; reabrir fica escrito.
 */
final class Horas
{
    public function __construct(private readonly PessoasDaEquipe $pessoas) {}

    /** @param  array{minutos: int, dia: string, tarefa?: ?string, cliente?: ?int, cobra?: bool, nota?: ?string}  $d */
    public function lancar(array $d, User $quem): int
    {
        $this->pessoas->exigir($quem, 'fazer');

        return DB::transaction(function () use ($d, $quem): int {
            $this->umaPorVez();
            $d = $this->conferir($d, $quem);
            $this->mesAberto($d['dia']);

            return (int) DB::table('forja_dev_horas')->insertGetId($d + ['user_id' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    /** @param  array{minutos: int, dia: string, tarefa?: ?string, cliente?: ?int, cobra?: bool, nota?: ?string}  $d */
    public function corrigir(int $id, array $d, User $quem): void
    {
        DB::transaction(function () use ($id, $d, $quem): void {
            $this->umaPorVez();
            $d = $this->conferir($d, $quem, $id);
            $this->mesAberto($this->minha($id, $quem)->dia);
            $this->mesAberto($d['dia']);
            // Corrigida, a hora volta para quem aprova.
            DB::table('forja_dev_horas')->where('id', $id)->update($d + ['situacao' => 'lancada', 'decidida_por' => null, 'devolvida_motivo' => null, 'updated_at' => now()]);
        });
    }

    public function apagar(int $id, User $quem): void
    {
        DB::transaction(function () use ($id, $quem): void {
            $this->umaPorVez();
            $this->mesAberto($this->minha($id, $quem)->dia);
            DB::table('forja_dev_horas')->where('id', $id)->delete();
        });
    }

    /** @param  list<int>  $ids */
    public function decidir(array $ids, bool $aprova, ?string $motivo, User $quem): int
    {
        $this->pessoas->exigir($quem, 'decidir');
        if (! $aprova && trim((string) $motivo) === '') {
            throw new DomainException('Escreva o que precisa corrigir.');
        }

        return DB::transaction(function () use ($ids, $aprova, $motivo, $quem): int {
            $this->umaPorVez();
            $linhas = DB::table('forja_dev_horas')->whereIn('id', $ids)->where('situacao', 'lancada')->lockForUpdate()->get();
            foreach ($linhas->map(fn (object $h): string => substr($h->dia, 0, 7))->unique() as $mes) {
                $this->mesAberto("{$mes}-01");
            }
            if (! $quem->can('superadmin') && $linhas->contains('user_id', $quem->id)) {
                throw new DomainException('Outra pessoa aprova as suas horas.');
            }

            return DB::table('forja_dev_horas')->whereIn('id', $linhas->pluck('id'))->update([
                'situacao' => $aprova ? 'aprovada' : 'devolvida', 'decidida_por' => $quem->id,
                'devolvida_motivo' => $aprova ? null : mb_substr((string) $motivo, 0, 200), 'updated_at' => now(),
            ]);
        });
    }

    public function fecharMes(string $mes, User $quem): void
    {
        $this->pessoas->exigir($quem, 'decidir');
        if ($mes > now()->format('Y-m')) {
            throw new DomainException('Este mês ainda não começou.');
        }
        DB::transaction(function () use ($mes, $quem): void {
            $this->umaPorVez();
            $this->mesAberto("{$mes}-01");
            $falta = $this->doMes($mes)->where('situacao', '!=', 'aprovada')->count();
            if ($falta > 0) {
                throw new DomainException($falta === 1 ? 'Falta aprovar 1 lançamento deste mês.' : "Falta aprovar {$falta} lançamentos deste mês.");
            }
            // O custo da pessoa neste mês fica gravado: mudar a ficha depois não muda o mês fechado.
            $this->doMes($mes)->update(['custo_hora' => 0]);
            foreach (DB::table('forja_dev_pessoas')->whereNotNull('custo_hora')->pluck('custo_hora', 'user_id') as $pessoa => $custo) {
                $this->doMes($mes)->where('user_id', $pessoa)->update(['custo_hora' => $custo]);
            }
            $this->ato($mes, 'fechado', $quem, null);
        });
    }

    public function reabrirMes(string $mes, string $motivo, User $quem): void
    {
        $this->pessoas->exigirDono($quem, 'reabrir o mês');
        if (! $this->fechado($mes)) {
            throw new DomainException('Este mês não está fechado.');
        }
        DB::transaction(function () use ($mes, $motivo, $quem): void {
            $this->umaPorVez();
            $this->doMes($mes)->update(['custo_hora' => null]);
            $this->ato($mes, 'reaberto', $quem, $motivo);
        });
    }

    public function fechado(string $mes): bool
    {
        return DB::table('forja_dev_meses')->where('mes', $mes)->orderByDesc('id')->value('acao') === 'fechado';
    }

    /** @return Collection<int, \stdClass>  quem fechou e reabriu, do mais novo para o mais antigo */
    public function atos(string $mes): Collection
    {
        return DB::table('forja_dev_meses as m')->leftJoin('users as u', 'u.id', '=', 'm.user_id')->where('m.mes', $mes)
            ->orderByDesc('m.id')->get(['m.acao', 'm.motivo', 'm.created_at', 'u.first_name as quem']);
    }

    /**
     * O mês, cliente por cliente: o que se cobra, o que não, o pacote do contrato e o saldo.
     *
     * @return list<array{id: int, cliente: string, cobra: int, nao_cobra: int, pacote: ?int, saldo: ?int, usado_pct: ?int, aviso: bool, custo: ?float}>
     */
    public function porCliente(string $mes, User $quem): array
    {
        $custos = $quem->can('superadmin') ? $this->pessoas->custos($quem) : null;
        $pacotes = DB::table('forja_dev_contratos')->whereNotNull('minutos_mes')->pluck('minutos_mes', 'business_id');
        $horas = $this->doMes($mes)->get()->groupBy('business_id');
        $ids = $horas->keys()->merge($pacotes->keys())->unique();
        $nomes = DB::table('business')->whereIn('id', $ids)->pluck('name', 'id');

        return $ids->map(function (int $id) use ($horas, $pacotes, $nomes, $custos): array {
            $h = $horas->get($id, collect());
            $cobra = (int) $h->where('cobra', 1)->sum('minutos');
            $pacote = isset($pacotes[$id]) ? (int) $pacotes[$id] : null;
            $pct = $pacote ? (int) floor($cobra * 100 / $pacote) : null;

            return [
                'id'        => $id,
                'cliente'   => $id === PessoasDaEquipe::empresa() ? 'Trabalho interno' : ($nomes[$id] ?? "Empresa {$id}"),
                'cobra'     => $cobra,
                'nao_cobra' => (int) $h->where('cobra', 0)->sum('minutos'),
                'pacote'    => $pacote,
                'saldo'     => $pacote === null ? null : $pacote - $cobra,
                'usado_pct' => $pct,
                'aviso'     => $pct !== null && $pct >= 80,
                'custo'     => $custos === null ? null : round($h->sum(fn (object $l): float => $l->minutos / 60 * (float) ($l->custo_hora ?? $custos[$l->user_id] ?? 0)), 2),
            ];
        })->sortBy('cliente', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    /** @return Collection<int, covariant array<string, mixed>> */
    public function lancamentos(string $mes, ?int $cliente = null, ?int $pessoa = null): Collection
    {
        $gente = $this->pessoas->todas();

        return $this->doMes($mes)->leftJoin('mcp_tasks as t', 't.task_id', '=', 'forja_dev_horas.task_id')->leftJoin('business as b', 'b.id', '=', 'forja_dev_horas.business_id')
            ->when($cliente, fn ($q) => $q->where('forja_dev_horas.business_id', $cliente))->when($pessoa, fn ($q) => $q->where('user_id', $pessoa))
            ->orderBy('dia')->orderBy('forja_dev_horas.id')->get(['forja_dev_horas.*', 't.title as tarefa_titulo', 'b.name as empresa'])
            ->map(fn (object $h): array => [
                'id' => (int) $h->id, 'dia' => $h->dia, 'minutos' => (int) $h->minutos, 'cobra' => (bool) $h->cobra, 'nota' => $h->nota,
                'tarefa' => $h->task_id, 'tarefa_titulo' => $h->tarefa_titulo, 'cliente_id' => (int) $h->business_id,
                'cliente' => (int) $h->business_id === PessoasDaEquipe::empresa() ? 'Trabalho interno' : $h->empresa,
                'pessoa_id' => (int) $h->user_id, 'pessoa' => $gente->get((int) $h->user_id)['nome'] ?? 'Saiu da equipe',
                'situacao' => $h->situacao, 'motivo' => $h->devolvida_motivo,
            ]);
    }

    /** Previsto e feito das tarefas que terminaram no período, para a próxima previsão ser melhor. */
    public function previstoEFeito(CarbonImmutable $de, CarbonImmutable $ate): array
    {
        $feito = DB::table('forja_dev_horas')->whereNotNull('task_id')->selectRaw('task_id, sum(minutos) as m')->groupBy('task_id');
        $linhas = DB::table('mcp_tasks as t')->joinSub($feito, 'h', 'h.task_id', '=', 't.task_id')->where('t.status', 'done')
            ->whereBetween('t.completed_at', [$de, $ate])->whereNotNull('t.estimate_h')
            ->get(['t.task_id', 't.title', 't.estimate_h', 'h.m'])
            ->map(fn (object $l): array => ['id' => $l->task_id, 'titulo' => $l->title, 'previsto' => (float) $l->estimate_h, 'feito' => round($l->m / 60, 1)]);

        return ['tarefas' => $linhas->sortByDesc(fn (array $l): float => $l['feito'] - $l['previsto'])->values()->all(),
            'previsto' => round($linhas->sum('previsto'), 1), 'feito' => round($linhas->sum('feito'), 1)];
    }

    /** @param  array{minutos: int, dia: string, tarefa?: ?string, cliente?: ?int, cobra?: bool, nota?: ?string}  $d */
    private function conferir(array $d, User $quem, ?int $menos = null): array
    {
        if ($d['dia'] > now()->toDateString()) {
            throw new DomainException('Lance depois de fazer: este dia ainda não chegou.');
        }
        $noDia = (int) DB::table('forja_dev_horas')->where('user_id', $quem->id)->where('dia', $d['dia'])->when($menos, fn ($q) => $q->where('id', '!=', $menos))->sum('minutos');
        if ($d['minutos'] < 1 || $noDia + $d['minutos'] > 1440) {
            throw new DomainException('O dia tem 24 horas. Confira o tempo lançado.');
        }
        $tarefa = null;
        if (! empty($d['tarefa'])) {
            $tarefa = McpTask::where('task_id', $d['tarefa'])->orWhere('identifier', $d['tarefa'])->value('task_id')
                ?? throw new DomainException("Não achei a tarefa {$d['tarefa']}.");
        }
        $cliente = ($d['cliente'] ?? null) ?: PessoasDaEquipe::empresa();
        if (! DB::table('business')->where('id', $cliente)->exists()) {
            throw new DomainException('Escolha o cliente.');
        }

        return ['business_id' => $cliente, 'task_id' => $tarefa, 'dia' => $d['dia'], 'minutos' => $d['minutos'],
            // Trabalho interno não se cobra de ninguém.
            'cobra' => $cliente !== PessoasDaEquipe::empresa() && ($d['cobra'] ?? true), 'nota' => ($d['nota'] ?? null) ?: null];
    }

    private function minha(int $id, User $quem): object
    {
        return DB::table('forja_dev_horas')->where('id', $id)->where('user_id', $quem->id)->lockForUpdate()->first()
            ?? throw new DomainException('Só dá para mudar as suas próprias horas.');
    }

    /**
     * Lançar, aprovar e fechar o mês esperam a vez: a soma do dia e o "falta aprovar" leem o que o outro
     * acabou de gravar. A linha presa é a das chaves, que existe sempre que a função está ligada.
     */
    private function umaPorVez(): void
    {
        DB::table('system')->where('key', 'desenvolvimento_recursos')->lockForUpdate()->value('value');
    }

    private function mesAberto(string $dia): void
    {
        $mes = substr($dia, 0, 7);
        if ($this->fechado($mes)) {
            throw new DomainException('Este mês está fechado.');
        }
    }

    private function doMes(string $mes): \Illuminate\Database\Query\Builder
    {
        return DB::table('forja_dev_horas')->whereBetween('dia', ["{$mes}-01", CarbonImmutable::parse("{$mes}-01")->endOfMonth()->toDateString()]);
    }

    private function ato(string $mes, string $acao, User $quem, ?string $motivo): void
    {
        DB::table('forja_dev_meses')->insert(['mes' => $mes, 'acao' => $acao, 'user_id' => $quem->id, 'motivo' => $motivo, 'created_at' => now(), 'updated_at' => now()]);
    }
}
