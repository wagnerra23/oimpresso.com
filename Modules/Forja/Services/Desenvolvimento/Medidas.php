<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Desenvolvimento;

use App\Contracts\Tarefas\PedidosDoCliente;
use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Entities\Mcp\McpTask;

/** Os números do trabalho: quanto demora, quanto sai, o que deu problema, o que parou e o que espera o dono. */
final class Medidas
{
    public function __construct(private readonly PessoasDaEquipe $pessoas, private readonly PedidosDoCliente $pedidos) {}

    /** @return array<string, mixed> */
    public function periodo(CarbonImmutable $de, CarbonImmutable $ate, ?int $equipe = null): array
    {
        $feitas = $this->tarefas($equipe)->where('status', 'done')->whereBetween('completed_at', [$de, $ate])->get(['task_id', 'created_at', 'started_at', 'completed_at', 'due_date']);
        $pedidos = $this->pedidos->porTarefa($feitas->pluck('task_id')->all());
        $dias = $feitas->map(fn (McpTask $t): float => CarbonImmutable::parse($pedidos[$t->task_id]['desde'] ?? $t->created_at)->diffInMinutes($t->completed_at, true) / 1440);
        $comPrazo = $feitas->whereNotNull('due_date');

        $versoes = DB::table('forja_dev_versoes')->whereBetween('publicada_em', [$de, $ate])->get();
        $ruins = $versoes->whereNotNull('desfeita_em');
        $voltas = $versoes->whereNotNull('normalizada_em')->map(fn (object $v): float => CarbonImmutable::parse($v->publicada_em)->diffInMinutes($v->normalizada_em, true) / 60);
        $semanas = max(1, $de->diffInDays($ate, true) / 7);
        $notas = DB::table('forja_dev_avaliacoes')->whereBetween('created_at', [$de, $ate])
            ->when($equipe, fn ($q) => $q->whereIn('task_id', $this->tarefas($equipe)->select('task_id')))->pluck('nota');

        return [
            'entregas'            => $feitas->count(),
            'entregas_por_semana' => round($feitas->count() / $semanas, 1),
            // A mediana: uma tarefa esquecida por um ano não muda o número de todas.
            'dias_ate_entregar'   => $dias->isEmpty() ? null : round((float) $dias->median(), 1),
            'no_prazo_pct'        => $comPrazo->isEmpty() ? null : (int) round($comPrazo->filter(fn (McpTask $t): bool => $t->completed_at->toDateString() <= $t->due_date->toDateString())->count() * 100 / $comPrazo->count()),
            'versoes'             => $versoes->count(),
            'versoes_por_semana'  => round($versoes->count() / $semanas, 1),
            'versoes_com_problema_pct' => $versoes->isEmpty() ? null : (int) round($ruins->count() * 100 / $versoes->count()),
            'horas_ate_normalizar' => $voltas->isEmpty() ? null : round((float) $voltas->median(), 1),
            'nota_dos_clientes'   => $notas->isEmpty() ? null : round((float) $notas->avg(), 1),
            'notas'               => $notas->count(),
            'por_semana'          => $this->porSemana($feitas, $de, $ate),
        ];
    }

    /** @return list<array{id: string, titulo: string, situacao: string, quem: ?string, dias: int}> */
    public function paradas(?int $equipe = null): array
    {
        $limite = now()->subDays(max(1, Recursos::ajuste('dias_parada')));

        return $this->tarefas($equipe)->whereIn('status', ['doing', 'review', 'blocked'])->where('updated_at', '<', $limite)
            ->whereNotExists(fn ($q) => $q->from('mcp_task_events as e')->whereColumn('e.task_id', 'mcp_tasks.task_id')->whereRaw('COALESCE(e.created_at, e.occurred_at) >= ?', [$limite]))
            ->orderBy('updated_at')->limit(100)->get()
            ->map(fn (McpTask $t): array => ['id' => $t->task_id, 'titulo' => $t->title, 'situacao' => $t->status, 'quem' => $this->pessoas->chama($t->owner),
                'dias' => (int) $t->updated_at->diffInDays(now(), true)])->all();
    }

    /** @return list<array{id: string, titulo: string, quem: string}>  de quem saiu da equipe */
    public function semDono(): array
    {
        return McpTask::whereNotIn('status', McpTask::CLOSED_STATUSES)->whereNotNull('owner')->where('owner', '!=', '')->limit(2000)->get(['task_id', 'title', 'owner'])
            ->filter(fn (McpTask $t): bool => $this->pessoas->saiu($t->owner))
            ->map(fn (McpTask $t): array => ['id' => $t->task_id, 'titulo' => $t->title, 'quem' => $this->pessoas->chama($t->owner)])->values()->take(100)->all();
    }

    /**
     * A semana do dono: o que saiu, o que atrasou e o que espera por ele.
     *
     * @return array{de: string, ate: string, saiu: list<array<string, mixed>>, atrasou: list<array<string, mixed>>, espera: list<array<string, mixed>>, paradas: list<array<string, mixed>>, versoes: list<string>, frase: string}
     */
    public function semana(?CarbonImmutable $ate = null, ?int $equipe = null): array
    {
        $ate ??= CarbonImmutable::now();
        $de = $ate->subDays(7);
        $curta = fn (Collection $c): array => $c->map(fn (McpTask $t): array => ['id' => $t->task_id, 'titulo' => $t->title, 'quem' => $this->pessoas->chama($t->owner), 'prazo' => $t->due_date?->toDateString()])->values()->all();
        $saiu = $curta($this->tarefas($equipe)->where('status', 'done')->whereBetween('completed_at', [$de, $ate])->orderByDesc('completed_at')->limit(100)->get());
        $atrasou = $curta($this->tarefas($equipe)->whereNotIn('status', [...McpTask::CLOSED_STATUSES, McpTask::AWAITING_HUMAN])->whereDate('due_date', '<', $ate->toDateString())->orderBy('due_date')->limit(100)->get());
        $espera = $curta($this->tarefas($equipe)->where('status', McpTask::AWAITING_HUMAN)->orderBy('id')->limit(100)->get());

        return [
            'de' => $de->toDateString(), 'ate' => $ate->toDateString(), 'saiu' => $saiu, 'atrasou' => $atrasou, 'espera' => $espera, 'paradas' => $this->paradas($equipe),
            'versoes' => DB::table('forja_dev_versoes')->whereBetween('publicada_em', [$de, $ate])->orderBy('publicada_em')->pluck('numero')->all(),
            'frase' => sprintf('Na semana: %s, %s e %s.',
                count($saiu) === 1 ? '1 tarefa entregue' : count($saiu) . ' tarefas entregues',
                count($atrasou) === 1 ? '1 atrasada' : count($atrasou) . ' atrasadas',
                count($espera) === 1 ? '1 esperando você' : count($espera) . ' esperando você'),
        ];
    }

    /**
     * Quando cada tarefa da fila deve sair, pelo que a equipe entregou nas últimas 8 semanas.
     *
     * @param  list<string>  $fila  na ordem
     * @return array{por_semana: float, datas: array<string, array{cedo: string, tarde: string}>}
     */
    public function previsao(array $fila, ?int $equipe = null): array
    {
        $agora = CarbonImmutable::now();
        $semanas = collect(range(1, 8))->map(fn (int $s): int => $this->tarefas($equipe)->where('status', 'done')
            ->whereBetween('completed_at', [$agora->subWeeks($s), $agora->subWeeks($s - 1)])->count());
        // Boa e fraca: o quarto melhor e o quarto pior. Data única promete o que ninguém sabe.
        $ord = $semanas->sort()->values();
        $boa = (float) max($ord[6], 0);
        $fraca = (float) max($ord[1], 0);
        if ($boa <= 0) {
            return ['por_semana' => 0.0, 'datas' => []];
        }
        $datas = [];
        foreach ($fila as $i => $id) {
            $datas[$id] = [
                'cedo'  => $agora->addDays((int) ceil(($i + 1) / $boa * 7))->toDateString(),
                'tarde' => $agora->addDays((int) ceil(($i + 1) / max($fraca, $boa / 3) * 7))->toDateString(),
            ];
        }

        return ['por_semana' => round((float) $semanas->avg(), 1), 'datas' => $datas];
    }

    /** @return Builder<McpTask>  de uma equipe, ou de todas */
    private function tarefas(?int $equipe): Builder
    {
        return McpTask::query()->when($equipe, fn (Builder $q) => $q->whereIn('project_id', PessoasDaEquipe::projetosDe($equipe) ?? []));
    }

    /** @return list<array{semana: string, entregas: int}> */
    private function porSemana(Collection $feitas, CarbonImmutable $de, CarbonImmutable $ate): array
    {
        $conta = $feitas->countBy(fn (McpTask $t): string => $t->completed_at->copy()->startOfWeek()->toDateString());
        $lista = [];
        for ($s = $de->startOfWeek(); $s->lte($ate); $s = $s->addWeek()) {
            $lista[] = ['semana' => $s->toDateString(), 'entregas' => (int) ($conta[$s->toDateString()] ?? 0)];
        }

        return $lista;
    }
}
