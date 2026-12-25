<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Desenvolvimento;

use App\Models\ErrorGroup;
use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use App\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Entities\Mcp\McpInboxNotification;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Services\TaskRegistry\PessoaDaTarefa;
use Modules\Jana\Services\TaskRegistry\RegrasDaTarefa;
use Modules\Jana\Services\TaskRegistry\TaskCrudService;
use Throwable;

/**
 * O erro que o sistema registrou sozinho (`error_groups`) vira tarefa, tem prazo pela gravidade e
 * volta para a equipe se acontecer de novo.
 *
 * `error_groups` guarda um grupo por empresa; aqui o mesmo erro no mesmo lugar é um só, e a conta
 * diz quantas empresas ele pegou. Nenhum dado de cliente entra na tarefa.
 */
final class Defeitos
{
    /** S0..S3 do classificador => 4..1 da gravidade da equipe. */
    private const GRAVIDADE = ['S0' => 4, 'S1' => 3, 'S2' => 2, 'S3' => 1];

    private const PRIORIDADE = [4 => 'p0', 3 => 'p1', 2 => 'p2', 1 => 'p3'];

    public function __construct(
        private readonly PessoasDaEquipe $pessoas,
        private readonly TaskCrudService $tarefas,
        private readonly HorasUteis $uteis,
        private readonly PessoaDaTarefa $nomes,
    ) {}

    public static function assinatura(?array $amostra, string $chave): string
    {
        $erro = $amostra['exception'] ?? null;
        $local = $amostra['local'] ?? null;

        return sha1($erro && $local ? "{$erro}|{$local}" : $chave);
    }

    /** @return Collection<string, covariant array<string, mixed>>  pela assinatura, o mais grave e mais frequente primeiro */
    public function lista(int $dias = 30): Collection
    {
        $grupos = ErrorGroup::where('last_seen', '>=', now()->subDays($dias))->where('status', '!=', ErrorGroup::STATUS_MUTED)
            ->orderByDesc('last_seen')->limit(2000)->get()
            ->groupBy(fn (ErrorGroup $g): string => self::assinatura($g->sample_payload, (string) $g->getAttribute('dedup_key')));
        $ligados = DB::table('forja_dev_defeitos as d')->join('mcp_tasks as t', 't.task_id', '=', 'd.task_id')
            ->leftJoin('forja_dev_versoes as v', 'v.id', '=', 'd.versao_id')
            ->whereIn('d.assinatura', $grupos->keys())->get(['d.*', 't.title', 't.status', 't.owner', 'v.numero as versao'])->keyBy('assinatura');

        return $grupos->map(function (Collection $g, string $assinatura) use ($ligados): array {
            /** @var ErrorGroup $um */
            $um = $g->first();
            $d = $ligados->get($assinatura);
            $gravidade = (int) ($d?->gravidade ?? $g->max(fn (ErrorGroup $x): int => self::GRAVIDADE[$x->getAttribute('severity')] ?? 1));

            return [
                'assinatura' => $assinatura,
                'erro'       => class_basename((string) ($um->sample_payload['exception'] ?? 'Erro sem nome')),
                'local'      => $um->sample_payload['local'] ?? null,
                'gravidade'  => $gravidade,
                'vezes'      => (int) $g->sum('count'),
                // Um grupo por empresa: o classificador põe a empresa na chave. O da rotina, sem empresa, não conta.
                'empresas'   => $g->reject(fn (ErrorGroup $x): bool => ! empty($x->sample_payload['sem_empresa']))->count(),
                'primeira'   => (string) $g->min(fn (ErrorGroup $x) => $x->first_seen?->toDateTimeString()),
                'ultima'     => (string) $g->max(fn (ErrorGroup $x) => $x->last_seen?->toDateTimeString()),
                'tarefa'     => $d === null ? null : ['id' => $d->task_id, 'titulo' => $d->title, 'situacao' => $d->status, 'quem' => $this->pessoas->chama($d->owner)],
                'prazo_em'   => $d?->prazo_em,
                'estourou'   => $d !== null && $d->resolvido_em === null && $d->prazo_em !== null && $d->prazo_em < now()->toDateTimeString(),
                'versao'     => $d?->versao,
                'versao_id'  => $d?->versao_id,
                'voltou_em'  => $d?->voltou_em,
                'resolvido_em' => $d?->resolvido_em,
                'o_que_houve'  => $d?->o_que_houve,
                'o_que_evita'  => $d?->o_que_evita,
            ];
        })->sortBy([['gravidade', 'desc'], ['vezes', 'desc']]);
    }

    /** O segundo clique, mesmo ao mesmo tempo, devolve a mesma tarefa. */
    public function virarTarefa(string $assinatura, ?string $quemFaz, User $quem): string
    {
        $this->pessoas->exigir($quem, 'fazer');
        try {
            return $this->criarTarefa($assinatura, $quemFaz, $quem);
        } catch (QueryException $e) {
            // Outro clique ao mesmo tempo chegou antes: a tarefa é a dele.
            return DB::table('forja_dev_defeitos')->where('assinatura', $assinatura)->value('task_id') ?? throw $e;
        }
    }

    private function criarTarefa(string $assinatura, ?string $quemFaz, User $quem): string
    {
        return DB::transaction(function () use ($assinatura, $quemFaz, $quem): string {
            $ja = DB::table('forja_dev_defeitos')->where('assinatura', $assinatura)->lockForUpdate()->value('task_id');
            if ($ja !== null) {
                return $ja;
            }
            $e = $this->lista(365)->get($assinatura) ?? throw new DomainException('Este erro não aparece mais.');
            $autor = PessoaDaTarefa::nome($quem);
            $id = $this->tarefas->create([
                'project' => TarefasDaEquipe::PROJETO, 'type' => 'bug', 'title' => mb_substr("{$e['erro']} em {$e['local']}", 0, 200),
                'description' => "Erro registrado pelo sistema.\nLocal: {$e['local']}\nPrimeira vez: {$e['primeira']}\nVezes até agora: {$e['vezes']}\nEmpresas atingidas: " . ($e['empresas'] ?: 'nenhuma, foi numa rotina'),
                'priority' => self::PRIORIDADE[$e['gravidade']] ?? 'p2', 'labels' => ['erro'], 'author' => $autor,
            ])['task_id'];
            if ($quemFaz) {
                $this->tarefas->update($id, ['owner' => $quemFaz], $autor);
            }
            DB::table('forja_dev_defeitos')->insert([
                'assinatura' => $assinatura, 'task_id' => $id, 'gravidade' => $e['gravidade'], 'prazo_em' => $this->prazo($e['gravidade'], CarbonImmutable::now()),
                'versao_id' => $this->versaoQueTrouxe($e['primeira']), 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $id;
        }, attempts: 3); // cliques juntos travam um ao outro: o segundo tenta de novo e acha a tarefa do primeiro
    }

    /** @param  array{gravidade?: int, versao_id?: ?int, o_que_houve?: ?string, o_que_evita?: ?string}  $campos */
    public function anotar(string $assinatura, array $campos, User $quem): void
    {
        $this->pessoas->exigir($quem, 'fazer');
        $d = DB::table('forja_dev_defeitos')->where('assinatura', $assinatura)->first() ?? throw new DomainException('Crie a tarefa antes de anotar.');
        if (isset($campos['gravidade']) && $campos['gravidade'] !== (int) $d->gravidade) {
            $this->pessoas->exigir($quem, 'decidir');
            $campos['prazo_em'] = $this->prazo($campos['gravidade'], CarbonImmutable::parse($d->created_at));
            $campos['avisado_em'] = null;
        }
        DB::table('forja_dev_defeitos')->where('id', $d->id)->update($campos + ['updated_at' => now()]);
    }

    /**
     * Roda de 10 em 10 minutos: marca o que foi resolvido, reabre o que voltou e avisa o prazo que
     * estourou. Cada aviso sai uma vez.
     *
     * @return array{resolvidos: int, voltaram: int, estouraram: int}
     */
    public function cuidar(): array
    {
        $r = ['resolvidos' => 0, 'voltaram' => 0, 'estouraram' => 0];
        $abertos = DB::table('forja_dev_defeitos')->get();
        if ($abertos->isEmpty()) {
            return $r;
        }
        $tarefas = McpTask::whereIn('task_id', $abertos->pluck('task_id'))->get()->keyBy('task_id');
        $erros = $this->lista(30);
        $noAr = DB::table('forja_dev_versao_tarefas as vt')->join('forja_dev_versoes as v', 'v.id', '=', 'vt.versao_id')
            ->whereIn('vt.task_id', $abertos->pluck('task_id'))->where('v.situacao', 'publicada')->groupBy('vt.task_id')
            ->selectRaw('vt.task_id, max(v.publicada_em) as em')->pluck('em', 'task_id');

        foreach ($abertos as $d) {
            $t = $tarefas->get($d->task_id);
            if ($t === null) {
                continue;
            }
            if ($t->status === 'done') {
                // Conta a partir da versão que levou o conserto, quando há; o erro entre o término e a
                // publicação ainda é o antigo.
                $desde = max((string) $t->completed_at, (string) ($noAr[$d->task_id] ?? ''));
                if ($d->resolvido_em === null) {
                    DB::table('forja_dev_defeitos')->where('id', $d->id)->update(['resolvido_em' => $desde, 'updated_at' => now()]);
                    $r['resolvidos']++;
                }
                if (($erros->get($d->assinatura)['ultima'] ?? '') > CarbonImmutable::parse($desde)->addMinutes(5)->toDateTimeString()) {
                    try {
                        $this->voltou($d, $t);
                        $r['voltaram']++;
                    } catch (Throwable $e) {
                        report($e); // um defeito que não reabre não segura os outros nem o resumo da semana
                    }
                }
            } elseif (! $t->isClosed() && $d->prazo_em !== null && $d->avisado_em === null && $d->prazo_em < now()->toDateTimeString()) {
                DB::table('forja_dev_defeitos')->where('id', $d->id)->update(['avisado_em' => now(), 'updated_at' => now()]);
                $this->avisar($t, "O prazo do defeito {$t->task_id} passou", 'due_soon');
                $r['estouraram']++;
            }
        }

        return $r;
    }

    private function voltou(object $d, McpTask $t): void
    {
        // O defeito voltou por conta própria: o limite de quem faz não segura a reabertura.
        RegrasDaTarefa::comoSistema(fn () => DB::transaction(function () use ($d, $t): void {
            // `done` só reabre pela conferência; dali volta para quem fez.
            $this->tarefas->update($t->task_id, ['status' => 'review'], 'sistema');
            $this->tarefas->update($t->task_id, ['status' => 'doing'], 'sistema');
            $this->tarefas->comment($t->task_id, 'O erro voltou a acontecer depois do conserto.', 'sistema');
            DB::table('forja_dev_defeitos')->where('id', $d->id)->update([
                'resolvido_em' => null, 'voltou_em' => now(), 'avisado_em' => null, 'prazo_em' => $this->prazo((int) $d->gravidade, CarbonImmutable::now()), 'updated_at' => now(),
            ]);
        }));
        $this->avisar($t, "O defeito {$t->task_id} voltou", 'status_changed');
    }

    /** Avisa quem faz e quem decide. */
    private function avisar(McpTask $t, string $texto, string $tipo): void
    {
        $gente = $this->pessoas->todas()->filter(fn (array $p): bool => $p['dono'] || in_array('decidir', $p['papeis'], true))->pluck('id')
            ->push($this->nomes->id($t->owner))->filter()->unique();
        foreach ($gente as $id) {
            McpInboxNotification::notify(userId: (int) $id, type: $tipo, taskId: $t->task_id, body: $texto);
        }
    }

    private function prazo(int $gravidade, CarbonImmutable $de): CarbonImmutable
    {
        return $this->uteis->depois($de, Recursos::ajuste('horas_gravidade_' . max(1, min(4, $gravidade))));
    }

    /** A última versão publicada antes da primeira vez que o erro apareceu; a pessoa pode trocar. */
    private function versaoQueTrouxe(string $primeira): ?int
    {
        $id = DB::table('forja_dev_versoes')->where('produto', 'online')->whereNotNull('publicada_em')->where('publicada_em', '<=', $primeira)
            ->orderByDesc('publicada_em')->value('id');

        return $id === null ? null : (int) $id;
    }
}
