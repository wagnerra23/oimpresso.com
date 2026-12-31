<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Desenvolvimento;

use App\Contracts\Rh\CalendarioDaEmpresa;
use App\Contracts\Tarefas\PapeisDaEquipe;
use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use App\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Services\TaskRegistry\PessoaDaTarefa;

/** Quem trabalha na empresa de software: papel, horas por semana, folgas e custo da hora. */
final class PessoasDaEquipe implements PapeisDaEquipe
{
    public const PAPEIS = ['fazer' => 'Faz', 'decidir' => 'Decide', 'publicar' => 'Publica'];

    /** @var Collection<int, covariant array<string, mixed>>|null */
    private ?Collection $lista = null;

    /** @var array<string, string>|null */
    private ?array $nomes = null;

    public static function empresa(): int
    {
        return (int) config('constants.operator_business_id');
    }

    /** @return Collection<int, covariant array<string, mixed>>  pela chave do usuário */
    public function todas(): Collection
    {
        if ($this->lista !== null) {
            return $this->lista;
        }
        $fichas = DB::table('forja_dev_pessoas')->get()->keyBy('user_id');

        return $this->lista = User::where('business_id', self::empresa())->where('allow_login', 1)->orderBy('first_name')->get()
            ->filter(fn (User $u): bool => $u->can('jana.mcp.usage.all'))
            ->mapWithKeys(fn (User $u): array => [$u->id => [
                'id'           => $u->id,
                'nome'         => trim($u->first_name . ' ' . $u->last_name) ?: PessoaDaTarefa::nome($u),
                'usuario'      => PessoaDaTarefa::nome($u),
                'papeis'       => json_decode((string) $fichas->get($u->id)?->papeis, true) ?: [],
                'horas_semana' => (float) ($fichas->get($u->id)?->horas_semana ?? 0),
                'equipe_id'    => $fichas->get($u->id)?->equipe_id,
                'dono'         => $u->can('superadmin'),
            ]]);
    }

    /**
     * Como a tela chama quem está escrito na tarefa: a tarefa guarda o login ou o primeiro nome, e a
     * pessoa lê o nome inteiro. Quem já saiu entra; quem não é gente da casa ("claude") fica como está.
     *
     * @return array<string, string>  em minúsculas => nome
     */
    public function nomes(): array
    {
        if ($this->nomes !== null) {
            return $this->nomes;
        }
        $gente = DB::table('users')->where('business_id', self::empresa())->orderBy('id')->get(['username', 'first_name', 'last_name'])
            ->map(static fn (object $u): array => ['login' => mb_strtolower((string) $u->username), 'primeiro' => mb_strtolower(trim((string) $u->first_name)), 'nome' => trim("{$u->first_name} {$u->last_name}")])
            ->filter(static fn (array $u): bool => $u['nome'] !== '');
        // Dois com o mesmo primeiro nome: não dá para saber qual, então fica o que está escrito.
        $primeiros = $gente->groupBy('primeiro')->filter(static fn (Collection $g): bool => $g->count() === 1)->map(static fn (Collection $g): string => $g->first()['nome']);

        return $this->nomes = $gente->pluck('nome', 'login')->all() + $primeiros->all();
    }

    public function chama(?string $escrito): ?string
    {
        return $escrito === null ? null : ($this->nomes()[mb_strtolower($escrito)] ?? $escrito);
    }

    public function pode(User $quem, string $papel): bool
    {
        if ($quem->can('superadmin')) {
            return true;
        }
        if (! $quem->can('jana.mcp.usage.all')) {
            return false;
        }

        return ! Recursos::ligado('papeis') || in_array($papel, $this->todas()->get($quem->id)['papeis'] ?? [], true);
    }

    public function quemFaz(): array
    {
        return $this->todas()
            ->filter(static fn (array $p): bool => $p['dono'] || ! Recursos::ligado('papeis') || in_array('fazer', $p['papeis'], true))
            ->pluck('nome', 'usuario')->all();
    }

    public function exigir(User $quem, string $papel): void
    {
        if (! $this->pode($quem, $papel)) {
            throw new DomainException(match ($papel) {
                'decidir' => 'Só quem decide pode fazer isso.',
                'publicar' => 'Só quem publica pode fazer isso.',
                default => 'Seu papel na equipe é só ver.',
            });
        }
    }

    public function exigirDono(User $quem, string $o = 'fazer isso'): void
    {
        if (! $quem->can('superadmin')) {
            throw new DomainException("Só o dono pode {$o}.");
        }
    }

    /** @param  array{papeis?: list<string>, horas_semana?: float|null, equipe_id?: int|null, custo_hora?: float|null}  $ficha */
    public function gravar(int $userId, array $ficha): void
    {
        if (! $this->todas()->has($userId)) {
            throw new DomainException('Esta pessoa não é da equipe.');
        }
        if (isset($ficha['papeis'])) {
            $ficha['papeis'] = json_encode(array_values(array_intersect($ficha['papeis'], array_keys(self::PAPEIS))));
        }
        DB::table('forja_dev_pessoas')->updateOrInsert(['user_id' => $userId], $ficha + ['updated_at' => now()]);
        $this->lista = null;
    }

    /** @return array<int, float>  custo da hora por pessoa; só quem chama com o dono na mão */
    public function custos(User $dono): array
    {
        $this->exigirDono($dono, 'ver o custo');

        return DB::table('forja_dev_pessoas')->whereNotNull('custo_hora')->pluck('custo_hora', 'user_id')->map(floatval(...))->all();
    }

    public function folga(int $userId, string $de, string $ate): void
    {
        if ($ate < $de) {
            throw new DomainException('A volta precisa ser depois da saída.');
        }
        DB::table('forja_dev_ausencias')->insert(['user_id' => $userId, 'de' => $de, 'ate' => $ate, 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Horas da equipe entre duas datas, sem fim de semana, feriado cadastrado no RH nem folga.
     *
     * @param  list<int>|null  $so  só estas pessoas
     * @return array<int, float>  por pessoa
     */
    public function horasEntre(CarbonInterface $de, CarbonInterface $ate, ?array $so = null): array
    {
        $dias = $this->diasUteis($de, $ate);
        $folgas = DB::table('forja_dev_ausencias')->where('ate', '>=', $de->toDateString())->where('de', '<=', $ate->toDateString())->get();

        return $this->todas()->when($so !== null, fn ($c) => $c->only($so))->map(function (array $p) use ($dias, $folgas): float {
            $fora = $folgas->where('user_id', $p['id']);
            $uteis = array_filter($dias, static fn (string $d): bool => ! $fora->contains(fn (object $f): bool => $f->de <= $d && $f->ate >= $d));

            return round($p['horas_semana'] / 5 * count($uteis), 1);
        })->all();
    }

    /** @return list<string>  Y-m-d */
    public function diasUteis(CarbonInterface $de, CarbonInterface $ate): array
    {
        $feriados = app()->bound(CalendarioDaEmpresa::class)
            ? app(CalendarioDaEmpresa::class)->diasNaoUteis(self::empresa(), null, $de, $ate) : [];
        $dias = [];
        for ($d = CarbonImmutable::parse($de)->startOfDay(); $d->lte($ate); $d = $d->addDay()) {
            if (! $d->isWeekend() && ! in_array($d->toDateString(), $feriados, true)) {
                $dias[] = $d->toDateString();
            }
        }

        return $dias;
    }

    /** @return list<int>|null  os projetos que a equipe cuida; nulo = sem recorte */
    public static function projetosDe(?int $equipe): ?array
    {
        if ($equipe === null) {
            return null;
        }
        $chaves = json_decode((string) DB::table('forja_dev_equipes')->where('id', $equipe)->value('projetos'), true) ?: [];

        return array_values(array_map(intval(...), DB::table('mcp_jira_projects')->whereIn('key', $chaves)->pluck('id')->all()));
    }

    /** Tarefas abertas de quem não está mais na equipe: ninguém está cuidando delas. */
    public function saiu(?string $dono): bool
    {
        if ($dono === null || $dono === '' || str_starts_with($dono, 'claude')) {
            return false;
        }

        return ! $this->todas()->contains(fn (array $p): bool => $p['usuario'] === mb_strtolower($dono)
            || str_starts_with(mb_strtolower($p['nome']), mb_strtolower($dono)));
    }
}
