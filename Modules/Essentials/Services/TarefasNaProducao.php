<?php

declare(strict_types=1);

namespace Modules\Essentials\Services;

use App\Contracts\Producao\OrdemDaTarefa;
use App\Contracts\Tarefas\TarefaRecusada;
use App\Contracts\Tarefas\TarefasDaProducao;
use App\User;
use App\Utils\Util;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Essentials\Entities\EssentialsTodoComment;
use Modules\Essentials\Entities\ToDo;
use Modules\Essentials\Notifications\NewTaskCommentNotification;
use Modules\Essentials\Notifications\NewTaskNotification;

/**
 * As tarefas do Essentials vistas e mudadas pela aba Tarefas da Produção (US-PCP-037). Registrada no EssentialsServiceProvider.
 *
 * Cada mudança grava só o campo dela, com a linha travada, e registra o `activityLog` como a tela do Essentials faz.
 * O formulário inteiro (`ToDoController::update`) segue como está; aqui não passa título, descrição nem data de início.
 *
 * @phpstan-import-type Linha from TarefasDaProducao
 * @phpstan-import-type Ficha from TarefasDaProducao
 * @phpstan-import-type OsDaLinha from TarefasDaProducao
 */
final class TarefasNaProducao implements TarefasDaProducao
{
    private const TETO = 300;

    private const TETO_FEITAS = 50;

    private const DIAS_FEITAS = 14;

    /** A mesma ordem da tela: vence antes, depois urgente; sem prazo no fim. */
    private const ORDEM = "COALESCE(end_date, date) IS NULL, DATE(COALESCE(end_date, date)), FIELD(COALESCE(priority, 'medium'), 'urgent', 'high', 'medium', 'low'), id";

    public function __construct(
        private readonly TodoService $todos,
        private readonly OrdemDaTarefa $ordens,
        private readonly Util $util,
    ) {}

    public function disponivel(User $user, int $businessId): bool
    {
        return $this->todos->canAccess($user, $businessId);
    }

    public function pode(User $user, int $businessId): array
    {
        return ['criar' => $this->todos->canAdd($user, $businessId), 'atribuir' => $this->atribui($user)];
    }

    public function lista(User $user, int $businessId, bool $coordena): array
    {
        if (! $this->disponivel($user, $businessId)) {
            return ['itens' => [], 'por_os' => [], 'teto' => null, 'teto_feitas' => null];
        }
        $ordens = $coordena ? $this->ordens->varias($user, $businessId, $this->pares($this->daEmpresa($businessId)->where(fn ($q) => $q
            ->where(fn ($a) => $this->abertas($a))->orWhere(fn ($f) => $this->feitasHaPouco($f))))) : [];
        $visiveis = fn (): Builder => $this->visiveis($user, $businessId, array_values($ordens))->withCount('comments');

        $abertas = $visiveis()->where(fn ($q) => $this->abertas($q))->orderByRaw(self::ORDEM)->limit(self::TETO + 1)->get()->load('users');
        $feitas = $visiveis()->where(fn ($q) => $this->feitasHaPouco($q))->orderByDesc('updated_at')->orderByDesc('id')->limit(self::TETO_FEITAS + 1)->get()->load('users');
        $linhas = $abertas->take(self::TETO)->concat($feitas->take(self::TETO_FEITAS));

        $ids = $linhas->pluck('id')->all();
        if (! $coordena) {
            $ordens = $this->ordens->varias($user, $businessId, $this->pares($this->daEmpresa($businessId)->whereIn('id', $ids)));
        }
        $dela = $this->todos->scopedQueryForUser($businessId, $user)->whereIn('id', $ids)->pluck('id')->flip();
        $itens = [];
        $naLista = [];
        foreach ($linhas as $t) {
            /** @var ToDo $t */
            $linha = $this->linha($t, $user, $businessId, $coordena || $dela->has($t->id), $ordens);
            $itens[] = $linha;
            if ($linha['os'] !== null) {
                $naLista[$linha['os']['tipo'].':'.$linha['os']['id']] = $linha['os'];
            }
        }

        return ['itens' => $itens, 'por_os' => $this->contagem($businessId, array_values($naLista)),
            'teto' => $abertas->count() > self::TETO ? self::TETO : null, 'teto_feitas' => $feitas->count() > self::TETO_FEITAS ? self::TETO_FEITAS : null];
    }

    public function abrir(User $user, int $businessId, bool $coordena, int $id): array
    {
        $this->exigirPacote($user, $businessId);

        return $this->ficha($this->achar($user, $businessId, $coordena, $id), $user, $businessId, $coordena);
    }

    public function pessoas(User $user, int $businessId): array
    {
        if (! $this->disponivel($user, $businessId) || ! $this->atribui($user)) {
            return [];
        }

        return $this->gente($this->todos->pessoasDaEmpresa($businessId)->get());
    }

    public function criar(User $user, int $businessId, bool $coordena, string $titulo, string $prazo, ?array $os, ?int $responsavelId, string $chave): array
    {
        if (! $this->todos->canAdd($user, $businessId)) {
            throw TarefaRecusada::semPermissao('Você não tem permissão para criar tarefas.');
        }
        if ($os !== null && $this->ordens->achar($user, $businessId, $os[0], $os[1]) === null) {
            throw TarefaRecusada::porque('Esta OS não existe ou você não pode vê-la.');
        }
        if ($responsavelId !== null) {
            $this->exigirDaEmpresa($businessId, [$responsavelId]);
        }
        $id = $this->umaVez("criar:{$businessId}:{$user->id}:{$chave}", fn (): int => (int) DB::transaction(function () use ($user, $businessId, $titulo, $prazo, $os, $responsavelId) {
            $dia = Carbon::parse($prazo)->startOfDay();

            return $this->todos->criar($businessId, $user, [
                'task' => $titulo,
                // Tarefa que já nasce vencida começa no dia em que vence, e não depois dele.
                'date' => Carbon::now()->min($dia)->toDateTimeString(),
                'end_date' => $dia->toDateTimeString(),
                'os_tipo' => $os[0] ?? null,
                'os_id' => $os[1] ?? null,
                'users' => $responsavelId !== null ? [$responsavelId] : [],
            ], $this->todos->prefixo($businessId), true)->id;
        }));

        return $this->abrir($user, $businessId, $coordena, $id);
    }

    public function situar(User $user, int $businessId, bool $coordena, int $id, string $situacao, ?string $motivo, bool $desfazer): array
    {
        $nota = null;
        $this->mudar($user, $businessId, $coordena, $id, function (ToDo $t) use ($user, $situacao, $motivo, $desfazer, &$nota): bool {
            $atual = $this->situacao($t);
            if ($atual === $situacao) {
                return false; // o mesmo pedido de novo: nem muda nem repete o comentário
            }
            if ($desfazer && $atual !== 'completed') {
                throw TarefaRecusada::porque('A situação desta tarefa já mudou. Confira antes de desfazer.');
            }
            if ($situacao === 'on_hold' && ! $desfazer) {
                $motivo = trim((string) $motivo);
                if ($motivo === '') {
                    throw TarefaRecusada::porque('Diga por que a tarefa parou.');
                }
                $nota = EssentialsTodoComment::create(['task_id' => $t->id, 'comment' => 'Parou: '.$motivo, 'comment_by' => $user->id]);
            }
            $t->update(['status' => $situacao]);

            return true;
        });
        $this->avisarComentario($nota, $user);

        return $this->abrir($user, $businessId, $coordena, $id);
    }

    public function comentar(User $user, int $businessId, bool $coordena, int $id, string $texto, string $chave): array
    {
        $this->exigirPacote($user, $businessId);
        if (! $this->mexe($user, $businessId, $coordena, $this->achar($user, $businessId, $coordena, $id))) {
            throw TarefaRecusada::semPermissao('Só quem está na tarefa ou coordena a produção comenta.');
        }
        $nova = null;
        $this->umaVez("comentar:{$businessId}:{$user->id}:{$id}:{$chave}", function () use ($user, $id, $texto, &$nova): int {
            $nova = EssentialsTodoComment::create(['task_id' => $id, 'comment' => $texto, 'comment_by' => $user->id]);

            return (int) $nova->id;
        });
        $this->avisarComentario($nova, $user);

        return $this->abrir($user, $businessId, $coordena, $id);
    }

    public function assumir(User $user, int $businessId, bool $coordena, int $id): array
    {
        $this->exigirPacote($user, $businessId);
        DB::transaction(function () use ($user, $businessId, $id): void {
            // Sem o filtro de quem vê: quem perdeu a disputa já não vê a tarefa, e precisa saber que foi assumida, não um 404.
            /** @var ToDo|null $t */
            $t = $this->daEmpresa($businessId)->lockForUpdate()->find($id);
            if ($t === null) {
                throw TarefaRecusada::naoEncontrada();
            }
            $quem = $t->users()->pluck('users.id')->map(fn ($u) => (int) $u)->all();
            if (in_array((int) $user->id, $quem, true)) {
                return;
            }
            if ($quem !== []) {
                throw TarefaRecusada::porque('Outra pessoa já assumiu esta tarefa.');
            }
            if ($this->situacao($t) === 'completed') {
                throw TarefaRecusada::porque('Esta tarefa já foi concluída.');
            }
            $t->users()->attach($user->id);
            $this->util->activityLog($t, 'edited', $t->replicate());
        });

        return $this->abrir($user, $businessId, $coordena, $id);
    }

    public function mudarPrazo(User $user, int $businessId, bool $coordena, int $id, string $dia): array
    {
        $this->mudar($user, $businessId, $coordena, $id, function (ToDo $t) use ($dia): bool {
            if ($this->prazo($t) === $dia) {
                return false;
            }
            // Troca o dia e mantém a hora que a tarefa já tinha no prazo.
            $hora = $t->end_date !== null ? Carbon::parse($t->end_date)->format('H:i:s') : '00:00:00';
            $t->update(['end_date' => $dia.' '.$hora]);

            return true;
        }, edita: true);

        return $this->abrir($user, $businessId, $coordena, $id);
    }

    public function mudarPrioridade(User $user, int $businessId, bool $coordena, int $id, string $prioridade): array
    {
        $this->mudar($user, $businessId, $coordena, $id, function (ToDo $t) use ($prioridade): bool {
            if ($t->priority === $prioridade) {
                return false;
            }
            $t->update(['priority' => $prioridade]);

            return true;
        }, edita: true);

        return $this->abrir($user, $businessId, $coordena, $id);
    }

    public function mudarPessoas(User $user, int $businessId, bool $coordena, int $id, array $entram, array $saem): ?array
    {
        $novos = [];
        $t = $this->mudar($user, $businessId, $coordena, $id, function (ToDo $t) use ($user, $businessId, $entram, $saem, &$novos): bool {
            if (! $this->atribui($user)) {
                throw TarefaRecusada::semPermissao('Você não tem permissão para escolher quem faz a tarefa.');
            }
            $quem = $t->users()->pluck('users.id')->map(fn ($u) => (int) $u)->all();
            $novos = array_values(array_diff(array_unique($entram), $quem));
            $fora = array_values(array_intersect($quem, array_diff($saem, $entram)));
            $this->exigirDaEmpresa($businessId, $novos);
            $t->users()->attach($novos);
            $t->users()->detach($fora);

            return $novos !== [] || $fora !== [];
        }, edita: true);
        $avisar = array_values(array_diff($novos, [(int) $user->id]));
        if ($avisar !== []) {
            Notification::send($this->todos->pessoasDaEmpresa($businessId)->whereKey($avisar)->get(), new NewTaskNotification($t));
        }
        try {
            return $this->abrir($user, $businessId, $coordena, $id);
        } catch (TarefaRecusada) {
            return null; // passou a tarefa adiante e deixou de vê-la: a mudança já está gravada
        }
    }

    /**
     * Trava a tarefa, confere quem pode e registra a mudança. `$acao` devolve se mudou alguma coisa.
     *
     * @param  \Closure(ToDo): bool  $acao
     */
    private function mudar(User $user, int $businessId, bool $coordena, int $id, \Closure $acao, bool $edita = false): ToDo
    {
        $this->exigirPacote($user, $businessId);

        return DB::transaction(function () use ($user, $businessId, $coordena, $id, $acao, $edita): ToDo {
            $t = $this->achar($user, $businessId, $coordena, $id, true);
            if (! $this->mexe($user, $businessId, $coordena, $t) || ($edita && ! $this->todos->canEdit($user, $businessId))) {
                throw TarefaRecusada::semPermissao('Você não tem permissão para mudar esta tarefa.');
            }
            $antes = $t->replicate();
            if ($acao($t)) {
                $this->util->activityLog($t, 'edited', $antes);
            }

            return $t;
        });
    }

    private function exigirPacote(User $user, int $businessId): void
    {
        if (! $this->disponivel($user, $businessId)) {
            throw TarefaRecusada::semPermissao('As tarefas não fazem parte do pacote desta empresa.');
        }
    }

    /** @param  list<int>  $ids */
    private function exigirDaEmpresa(int $businessId, array $ids): void
    {
        if ($ids !== [] && $this->todos->pessoasDaEmpresa($businessId)->whereKey($ids)->count() !== count($ids)) {
            throw TarefaRecusada::porque('Pessoa não encontrada nesta empresa.');
        }
    }

    private function atribui(User $user): bool
    {
        return $user->can('superadmin') || $user->can('essentials.assign_todos');
    }

    /** Uma tarefa que a pessoa pode ver, pelas mesmas regras da lista. */
    private function achar(User $user, int $businessId, bool $coordena, int $id, bool $trava = false): ToDo
    {
        /** @var ToDo|null $t */
        $t = $this->daEmpresa($businessId)->when($trava, fn ($q) => $q->lockForUpdate())->find($id);
        $ve = $t !== null && ($this->ehDela($user, $businessId, $id) || ! $t->users()->exists()
            || ($coordena && $t->os_id !== null && $this->ordens->achar($user, $businessId, (string) $t->os_tipo, $t->os_id) !== null));
        if (! $ve) {
            throw TarefaRecusada::naoEncontrada();
        }

        return $t;
    }

    /** Criou, está nela ou é admin: a regra da tela do Essentials. */
    private function ehDela(User $user, int $businessId, int $id): bool
    {
        return $this->todos->scopedQueryForUser($businessId, $user)->whereKey($id)->exists();
    }

    /** Pode mudar situação e comentar. Quem só vê a tarefa por ela não ter responsável, apenas assume. */
    private function mexe(User $user, int $businessId, bool $coordena, ToDo $t): bool
    {
        return $coordena || $this->ehDela($user, $businessId, (int) $t->id);
    }

    /** @return Builder<ToDo> */
    private function daEmpresa(int $businessId): Builder
    {
        return ToDo::query()->where('business_id', $businessId);
    }

    /**
     * @param  list<OsDaLinha>  $ordens  as OS que quem coordena pode ver
     * @return Builder<ToDo>
     */
    private function visiveis(User $user, int $businessId, array $ordens): Builder
    {
        $porTipo = [];
        foreach ($ordens as $os) {
            $porTipo[$os['tipo']][] = $os['id'];
        }

        return $this->daEmpresa($businessId)->where(function ($q) use ($user, $businessId, $porTipo): void {
            $q->whereIn('id', $this->todos->scopedQueryForUser($businessId, $user)->select('id'))
                ->orWhereNotExists(fn ($n) => $n->from('essentials_todos_users as de_alguem')
                    ->join('users as alguem', 'alguem.id', '=', 'de_alguem.user_id')->whereNull('alguem.deleted_at')->whereColumn('de_alguem.todo_id', 'essentials_to_dos.id'));
            foreach ($porTipo as $tipo => $ids) {
                $q->orWhere(fn ($o) => $o->where('os_tipo', $tipo)->whereIn('os_id', $ids));
            }
        });
    }

    /** @param  Builder<ToDo>  $q */
    private function abertas(Builder $q): void
    {
        $q->whereNull('status')->orWhere('status', '!=', 'completed');
    }

    /** @param  Builder<ToDo>  $q */
    private function feitasHaPouco(Builder $q): void
    {
        $q->where('status', 'completed')->where('updated_at', '>=', Carbon::now()->subDays(self::DIAS_FEITAS));
    }

    /**
     * @param  Builder<ToDo>  $q
     * @return list<array{0: string, 1: int}>
     */
    private function pares(Builder $q): array
    {
        $pares = [];
        foreach ($q->whereNotNull('os_id')->whereNotNull('os_tipo')->toBase()->distinct()->get(['os_tipo', 'os_id']) as $p) {
            $pares[] = [(string) $p->os_tipo, (int) $p->os_id];
        }

        return $pares;
    }

    /**
     * @param  list<OsDaLinha>  $ordens
     * @return array<string, array{feitas: int, total: int}>
     */
    private function contagem(int $businessId, array $ordens): array
    {
        if ($ordens === []) {
            return [];
        }
        $n = [];
        $linhas = $this->daEmpresa($businessId)->where(function ($q) use ($ordens): void {
            foreach (collect($ordens)->groupBy('tipo') as $tipo => $grupo) {
                $q->orWhere(fn ($o) => $o->where('os_tipo', $tipo)->whereIn('os_id', $grupo->pluck('id')->all()));
            }
        })->toBase()->groupBy('os_tipo', 'os_id')->selectRaw("os_tipo, os_id, COUNT(*) as total, SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as feitas")->get();
        foreach ($linhas as $l) {
            $n[$l->os_tipo.':'.$l->os_id] = ['feitas' => (int) $l->feitas, 'total' => (int) $l->total];
        }

        return $n;
    }

    /**
     * @param  array<string, OsDaLinha>  $ordens
     * @return Linha
     */
    private function linha(ToDo $t, User $user, int $businessId, bool $mexe, array $ordens): array
    {
        $os = $t->os_id !== null ? ($ordens[$t->os_tipo.':'.$t->os_id] ?? null) : null;
        $pessoas = $this->gente($t->getRelation('users'));
        $edita = $mexe && $this->todos->canEdit($user, $businessId);

        return [
            'id' => (int) $t->id,
            'ref' => $t->task_id !== null ? (string) $t->task_id : null,
            'titulo' => trim(strip_tags((string) $t->task)),
            'prazo' => $this->prazo($t),
            'situacao' => $this->situacao($t),
            'prioridade' => in_array($t->priority, self::PRIORIDADES, true) ? (string) $t->priority : null,
            'pessoas' => $pessoas,
            'comentarios' => (int) $t->getAttribute('comments_count'),
            'os' => $os,
            'os_oculta' => $t->os_id !== null && $os === null,
            'pode' => ['andar' => $mexe, 'assumir' => $pessoas === [] && $this->situacao($t) !== 'completed', 'editar' => $edita, 'pessoas' => $edita && $this->atribui($user)],
        ];
    }

    /** @return Ficha */
    private function ficha(ToDo $t, User $user, int $businessId, bool $coordena): array
    {
        $t->load('users')->loadCount('comments');
        $ordens = $t->os_id !== null ? $this->ordens->varias($user, $businessId, [[(string) $t->os_tipo, $t->os_id]]) : [];
        $descricao = trim(strip_tags((string) $t->description));
        $notas = [];
        foreach ($t->comments()->with('added_by')->reorder('id')->get() as $c) {
            $autor = $c->getRelation('added_by');
            $notas[] = ['id' => (int) $c->getKey(), 'quem' => $autor instanceof User ? $this->nome($autor) : null,
                'quando' => $c->created_at !== null ? Carbon::parse($c->created_at)->format('Y-m-d H:i') : null, 'texto' => trim(strip_tags((string) $c->getAttribute('comment')))];
        }

        return $this->linha($t, $user, $businessId, $this->mexe($user, $businessId, $coordena, $t), $ordens)
            + ['descricao' => $descricao !== '' ? $descricao : null, 'notas' => $notas];
    }

    /**
     * @param  iterable<User>  $pessoas
     * @return list<array{id: int, nome: string}>
     */
    private function gente(iterable $pessoas): array
    {
        $lista = [];
        foreach ($pessoas as $u) {
            $lista[] = ['id' => (int) $u->id, 'nome' => $this->nome($u)];
        }

        return $lista;
    }

    private function nome(User $u): string
    {
        $n = trim((string) preg_replace('/\s+/', ' ', $u->first_name.' '.$u->last_name));

        return $n !== '' ? $n : (string) $u->username;
    }

    private function prazo(ToDo $t): ?string
    {
        $p = $t->end_date ?? $t->date;

        return $p !== null ? Carbon::parse($p)->toDateString() : null;
    }

    /** Tarefa antiga pode não ter situação: vale "a fazer". */
    private function situacao(ToDo $t): string
    {
        return in_array($t->status, self::SITUACOES, true) ? (string) $t->status : 'new';
    }

    private function avisarComentario(?EssentialsTodoComment $c, User $autor): void
    {
        if ($c === null) {
            return;
        }
        /** @var ToDo|null $t */
        $t = $c->task()->first();
        if ($t !== null) {
            Notification::send($t->users()->get()->filter(fn ($u) => (int) $u->id !== (int) $autor->id), new NewTaskCommentNotification($c));
        }
    }

    /**
     * O mesmo pedido (clique duplo, reenvio depois de queda) grava uma vez e devolve o registro da primeira.
     *
     * @param  \Closure(): int  $gravar
     */
    private function umaVez(string $pedido, \Closure $gravar): int
    {
        $chave = 'tarefa-producao:'.$pedido;

        return (int) Cache::lock($chave.':trava', 30)->block(10, function () use ($chave, $gravar): int {
            $feito = Cache::get($chave);
            if ($feito !== null) {
                return (int) $feito;
            }
            $id = $gravar();
            Cache::put($chave, $id, Carbon::now()->addDay());

            return $id;
        });
    }
}
