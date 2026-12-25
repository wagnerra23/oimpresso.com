<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\User;
use Illuminate\Support\Facades\DB;

/**
 * Substituto temporário: até a data combinada, a pessoa pode também o que o titular pode, nas lojas dele.
 * Não copia função nem permissão: passou a data, acaba sozinho. Administrador não é substituído (isso
 * daria a empresa inteira), e a substituição de um não passa para o substituto do outro.
 */
final class Substituicao
{
    public const MAXIMO_DIAS = 90;

    /** @var array<int, User|false> */
    private array $titulares = [];

    /** @var array<int, array<int, string>> */
    private array $negadas = [];

    /** Quem esta pessoa substitui hoje. */
    public function de(User $pessoa): ?User
    {
        $id = (int) $pessoa->id;
        if (! array_key_exists($id, $this->titulares)) {
            $this->titulares[$id] = $this->buscar($id, (int) $pessoa->business_id) ?? false;
        }

        return $this->titulares[$id] ?: null;
    }

    /** O titular de hoje tem esta permissão, e emprestá-la não junta tarefas que a empresa separa? */
    public function permite(User $pessoa, string $permissao): bool
    {
        return $this->de($pessoa)?->checkPermissionTo($permissao) === true && ! in_array($permissao, $this->naoEmpresta($pessoa), true);
    }

    /**
     * Com a regra `separar_tarefas`, o que o titular pode e o substituto não recebe: junto do que ele já faz, seria uma pessoa
     * só fazendo os dois lados. É conferido no uso, e não só ao definir, porque a função dos dois pode mudar no meio do período.
     *
     * @return array<int, string>
     */
    public function naoEmpresta(User $pessoa): array
    {
        $titular = $this->de($pessoa);
        if ($titular === null || ! app(RegrasDaEmpresa::class)->vale('separar_tarefas', (int) $pessoa->business_id)) {
            return [];
        }

        return $this->negadas[(int) $pessoa->id] ??= app(ConflitosDeFuncao::class)->aRetirar(
            $pessoa->getAllPermissions()->pluck('name')->all(), $titular->getAllPermissions()->pluck('name')->all());
    }

    /** Mensagem quando não pode; null quando gravou. */
    public function definir(User $substituto, User $titular, string $ate, int $businessId): ?string
    {
        $motivo = match (true) {
            (int) $substituto->id === (int) $titular->id => 'Escolha outra pessoa para substituir.',
            (int) $substituto->business_id !== $businessId || (int) $titular->business_id !== $businessId => 'As duas pessoas precisam ser da empresa.',
            app(ProtecaoDeConta::class)->administra($titular, $businessId) => 'Administrador não é substituído. Dê a função a outra pessoa, se for o caso.',
            app(ProtecaoDeConta::class)->administra($substituto, $businessId) => 'Quem administra a empresa já pode tudo.',
            $ate < now()->toDateString() || $ate > now()->addDays(self::MAXIMO_DIAS)->toDateString() => 'A data vai de hoje a '.self::MAXIMO_DIAS.' dias.',
            default => app(ConflitosDeFuncao::class)->recusaDoSubstituto($businessId, $substituto, $titular),
        };
        if ($motivo !== null) {
            return $motivo;
        }
        $this->gravar($substituto, $businessId, (int) $titular->id, $ate);

        return null;
    }

    public function encerrar(User $substituto, int $businessId): void
    {
        $this->gravar($substituto, $businessId, null, null);
    }

    /** @return array<int, array{id: int, pessoa: string, titular: string, ate: string, sem: array<int, string>}> `sem` = tarefas que ele não recebe, porque a empresa as separa */
    public function daEmpresa(int $businessId): array
    {
        return DB::table('acesso_contas as c')->join('users as s', 's.id', '=', 'c.user_id')->join('users as t', 't.id', '=', 'c.substitui_user_id')
            ->where('c.business_id', $businessId)->where('c.substitui_ate', '>=', now()->toDateString())->orderBy('c.substitui_ate')
            ->get(['s.id', 's.first_name as s1', 's.last_name as s2', 't.first_name as t1', 't.last_name as t2', 'c.substitui_ate'])
            ->map(fn ($l) => ['id' => (int) $l->id, 'pessoa' => trim($l->s1.' '.$l->s2), 'titular' => trim($l->t1.' '.$l->t2), 'ate' => (string) $l->substitui_ate,
                'sem' => app(ConflitosDeFuncao::class)->entre(User::find($l->id), $this)])->all();
    }

    private function gravar(User $substituto, int $businessId, ?int $titular, ?string $ate): void
    {
        $antes = DB::table('acesso_contas')->where('user_id', $substituto->id)->first(['substitui_user_id', 'substitui_ate']);
        DB::table('acesso_contas')->updateOrInsert(['user_id' => $substituto->id],
            ['business_id' => $businessId, 'substitui_user_id' => $titular, 'substitui_ate' => $ate, 'updated_at' => now()]);
        unset($this->titulares[(int) $substituto->id], $this->negadas[(int) $substituto->id]);
        app(RegistroDeAcesso::class)->mudou($substituto, 'substituicao_alterada',
            ['substitui' => $this->nome($antes?->substitui_user_id), 'ate' => $antes?->substitui_ate],
            ['substitui' => $this->nome($titular), 'ate' => $ate], $businessId);
    }

    private function nome(mixed $id): ?string
    {
        return $id === null ? null : (string) User::withTrashed()->where('id', $id)->value('username');
    }

    private function buscar(int $userId, int $businessId): ?User
    {
        try {
            $id = DB::table('acesso_contas')->where('user_id', $userId)->where('substitui_ate', '>=', now()->toDateString())->value('substitui_user_id');
        } catch (\Illuminate\Database\QueryException) {
            return null; // tabela ainda não migrada
        }
        $titular = $id === null ? null : User::query()->where('business_id', $businessId)->find($id);

        return $titular !== null && ! $titular->hasRole('Admin#'.$businessId) ? $titular : null;
    }
}
