<?php

declare(strict_types=1);

namespace Modules\Essentials\Services;

use App\Contracts\Tarefas\TarefasEssentials;
use App\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Essentials\Entities\ToDo;

/**
 * Implementação do contrato App\Contracts\Tarefas\TarefasEssentials (aba Tarefas do app das
 * lojas). Registrada no EssentialsServiceProvider. Reusa a regra de visibilidade da tela web
 * (TodoService::scopedQueryForUser) em vez de duplicá-la no núcleo.
 *
 * O gate de pacote (essentials_module) fica no núcleo, no TarefasController.
 */
final class TarefasDoApp implements TarefasEssentials
{
    public function __construct(private TodoService $todos)
    {
    }

    public function pendentes(User $user, int $businessId): array
    {
        return $this->todos->scopedQueryForUser($businessId, $user)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'completed'))
            ->orderBy('date')
            ->limit(100)
            ->get()
            ->map(function ($t) {
                /** @var ToDo $t */
                $prazo = $t->end_date ?? $t->date;

                return [
                    'id' => (int) $t->id,
                    'titulo' => trim(strip_tags((string) $t->task)),
                    'subtitulo' => $this->rotulo($t),
                    'prazo' => $prazo ? Carbon::parse($prazo)->toDateString() : null,
                ];
            })
            ->values()
            ->all();
    }

    public function concluir(User $user, int $businessId, int $id): bool
    {
        /** @var ToDo|null $todo */
        $todo = $this->todos->scopedQueryForUser($businessId, $user)->find($id);
        if (! $todo) {
            return false;
        }

        $todo->update(['status' => 'completed']);

        return true;
    }

    public function detalhe(User $user, int $businessId, int $id): ?array
    {
        /** @var ToDo|null $t */
        $t = $this->todos->scopedQueryForUser($businessId, $user)->find($id);
        if (! $t) {
            return null;
        }

        $prazo = $t->end_date ?? $t->date;
        $descricao = trim(strip_tags((string) $t->description));
        $responsaveis = $t->users()->get()->map(fn ($u) => $this->nome($u))->filter()->implode(', ');

        return [
            'id' => (int) $t->id,
            'titulo' => trim(strip_tags((string) $t->task)),
            'descricao' => $descricao !== '' ? $descricao : null,
            'rotulo' => $this->rotulo($t),
            'responsavel' => $responsaveis !== '' ? $responsaveis : null,
            'prazo' => $prazo ? Carbon::parse($prazo)->toDateString() : null,
            'concluida' => $t->status === 'completed',
            'comentarios' => $t->comments()->with('added_by')->reorder('id')->get()->map(fn ($c) => [
                'quando' => $c->created_at ? Carbon::parse($c->created_at)->toIso8601String() : null,
                'autor' => $c->added_by ? $this->nome($c->added_by) : null,
                'texto' => trim(strip_tags((string) $c->comment)),
            ])->values()->all(),
        ];
    }

    public function responsaveis(User $user, int $businessId): array
    {
        $eu = ['id' => (int) $user->id, 'nome' => $this->nome($user) ?? 'Eu'];
        if (! $user->can('essentials.assign_todos')) {
            return [$eu];
        }

        return $this->pessoasDaEmpresa($businessId)
            ->map(fn ($u) => ['id' => (int) $u->id, 'nome' => $this->nome($u) ?? (string) $u->username])
            ->values()
            ->all();
    }

    public function criar(User $user, int $businessId, string $titulo, ?int $responsavelId, ?string $prazo): array
    {
        // Tier 0 (ADR 0093): o responsável tem de ser da MESMA empresa — a validação da tela
        // (`exists:users,id`) não confere isso, então a trava fica aqui.
        if ($responsavelId !== null && ! $this->pessoasDaEmpresa($businessId)->contains('id', $responsavelId)) {
            throw new \InvalidArgumentException('Responsável não encontrado nesta empresa.');
        }

        $todo = $this->todos->criar($businessId, $user, [
            'task' => $titulo,
            'date' => Carbon::now()->toDateTimeString(),
            'end_date' => $prazo,
            'users' => $responsavelId !== null ? [$responsavelId] : [],
        ], $this->prefixo($businessId));

        $prazoFinal = $todo->end_date ?? $todo->date;
        $responsaveis = $todo->users()->get()->map(fn ($u) => $this->nome($u))->filter()->implode(', ');

        return [
            'id' => (int) $todo->id,
            'titulo' => trim(strip_tags((string) $todo->task)),
            'responsavel' => $responsaveis !== '' ? $responsaveis : null,
            'prazo' => $prazo !== null && $prazoFinal ? Carbon::parse($prazoFinal)->toDateString() : null,
        ];
    }

    /** Pessoas ativas da empresa, pelo nome. */
    private function pessoasDaEmpresa(int $businessId): \Illuminate\Support\Collection
    {
        $q = User::query()->where('business_id', $businessId);
        if (Schema::hasColumn('users', 'user_type')) {
            $q->where('user_type', 'user');
        }
        if (Schema::hasColumn('users', 'status')) {
            $q->where(fn ($w) => $w->whereNull('status')->orWhere('status', '!=', 'inactive'));
        }

        return $q->orderBy('first_name')->limit(300)->get(['id', 'first_name', 'last_name', 'username']);
    }

    /** Prefixo do número da tarefa, o mesmo que a tela usa (Configurações do Essentials). */
    private function prefixo(int $businessId): string
    {
        $json = DB::table('business')->where('id', $businessId)->value('essentials_settings');
        $cfg = is_string($json) ? (array) json_decode($json, true) : [];

        return (string) ($cfg['essentials_todos_prefix'] ?? '');
    }

    private function rotulo(ToDo $t): string
    {
        return 'Tarefa' . ($t->priority ? ' · ' . $this->prioridade((string) $t->priority) : '');
    }

    private function nome(object $u): ?string
    {
        $n = trim(preg_replace('/\s+/', ' ', ($u->first_name ?? '') . ' ' . ($u->last_name ?? '')));

        return $n !== '' ? $n : null;
    }

    private function prioridade(string $p): string
    {
        return ['low' => 'baixa', 'medium' => 'média', 'high' => 'alta', 'urgent' => 'urgente'][$p] ?? $p;
    }
}
