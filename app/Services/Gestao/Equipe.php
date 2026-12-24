<?php

declare(strict_types=1);

namespace App\Services\Gestao;

use App\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Setores, responsáveis e quem enxerga quem.
 *
 * O responsável (ou o substituto, nas datas dele) vê as pessoas do setor e dos setores abaixo. Quem
 * tem `user.view` vê todos. As outras pessoas veem só a si mesmas.
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta.
 */
final class Equipe
{
    public function setores(int $biz): Collection
    {
        return DB::table('categories as c')
            ->leftJoin('gestao_setor_responsaveis as r', fn ($j) => $j->on('r.setor_id', '=', 'c.id')->where('r.business_id', $biz))
            ->where('c.business_id', $biz)->where('c.category_type', 'hrm_department')->whereNull('c.deleted_at')->orderBy('c.name')
            ->get(['c.id', 'c.name as nome', 'r.user_id as responsavel_id', 'r.substituto_id', 'r.substituto_de', 'r.substituto_ate', 'r.setor_pai_id']);
    }

    /** Setores que a pessoa comanda hoje, com os que ficam abaixo deles. @return list<int> */
    public function setoresDe(int $biz, int $userId, ?CarbonImmutable $hoje = null): array
    {
        $setores = $this->setores($biz);
        $comanda = $setores->filter(fn ($s) => (int) $s->responsavel_id === $userId || $this->substitui($s, $userId, $hoje))->pluck('id')->all();
        for ($i = 0; $i < count($comanda); $i++) {
            foreach ($setores->where('setor_pai_id', $comanda[$i]) as $filho) {
                if (! in_array($filho->id, $comanda, true)) {
                    $comanda[] = $filho->id;
                }
            }
        }

        return array_map('intval', $comanda);
    }

    /** Pessoas que o usuário pode ver. `null` = todas da empresa. @return list<int>|null */
    public function visiveis(User $user): ?array
    {
        $biz = (int) $user->business_id;
        if ($user->can('user.view')) {
            return null;
        }
        $setores = $this->setoresDe($biz, (int) $user->id);

        return DB::table('users')->where('business_id', $biz)->where(fn ($q) => $q->where('id', $user->id)->orWhereIn('essentials_department_id', $setores ?: [0]))
            ->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    public function podeVer(User $user, int $pessoa): bool
    {
        $v = $this->visiveis($user);

        return $v === null ? DB::table('users')->where('business_id', $user->business_id)->where('id', $pessoa)->exists() : in_array($pessoa, $v, true);
    }

    public function comanda(User $user, int $pessoa): bool
    {
        $setor = DB::table('users')->where('business_id', $user->business_id)->where('id', $pessoa)->value('essentials_department_id');

        return $setor && (int) $user->id !== $pessoa && in_array((int) $setor, $this->setoresDe((int) $user->business_id, (int) $user->id), true);
    }

    /**
     * Quem aprova um pedido da pessoa, do nível mais perto para o mais alto. O substituto vale no lugar
     * do responsável enquanto durar a data dele; a própria pessoa e quem já saiu nunca entram.
     *
     * @return list<int>
     */
    public function aprovadores(int $biz, int $pessoa, ?CarbonImmutable $hoje = null): array
    {
        $setores = $this->setores($biz)->keyBy('id');
        $setor = $setores->get((int) DB::table('users')->where('business_id', $biz)->where('id', $pessoa)->value('essentials_department_id'));
        $ativos = DB::table('users')->where('business_id', $biz)->where('status', 'active')->where('allow_login', 1)->whereNull('deleted_at')
            ->whereIn('id', $setores->pluck('responsavel_id')->merge($setores->pluck('substituto_id'))->filter())->pluck('id')->flip();
        $niveis = [];
        $vistos = [];
        while ($setor && ! isset($vistos[$setor->id])) {
            $vistos[$setor->id] = true;
            $quem = $setor->substituto_id && $ativos->has($setor->substituto_id) && $this->substitui($setor, (int) $setor->substituto_id, $hoje) ? (int) $setor->substituto_id : (int) $setor->responsavel_id;
            if ($quem && $ativos->has($quem) && $quem !== $pessoa && ! in_array($quem, $niveis, true)) {
                $niveis[] = $quem;
            }
            $setor = $setor->setor_pai_id ? $setores->get((int) $setor->setor_pai_id) : null;
        }

        return $niveis;
    }

    /** @param array{responsavel_id?:?int, substituto_id?:?int, substituto_de?:?string, substituto_ate?:?string, setor_pai_id?:?int} $d */
    public function definirSetor(int $biz, int $setorId, array $d): void
    {
        $setores = $this->setores($biz)->keyBy('id');
        if (! $setores->has($setorId)) {
            throw new DomainException('Setor não encontrado.');
        }
        foreach (['responsavel_id', 'substituto_id'] as $c) {
            if (! empty($d[$c]) && ! DB::table('users')->where('business_id', $biz)->where('id', $d[$c])->exists()) {
                throw new DomainException('Pessoa não encontrada nesta empresa.');
            }
        }
        for ($pai = (int) ($d['setor_pai_id'] ?? 0), $n = 0; $pai && $n <= $setores->count(); $n++) {
            if ($pai === $setorId || ! $setores->has($pai)) {
                throw new DomainException('Um setor não pode ficar abaixo dele mesmo.');
            }
            $pai = (int) $setores[$pai]->setor_pai_id;
        }
        if (empty($d['responsavel_id'])) {
            throw new DomainException('Escolha o responsável do setor.');
        }
        DB::table('gestao_setor_responsaveis')->updateOrInsert(['business_id' => $biz, 'setor_id' => $setorId], [
            'user_id' => $d['responsavel_id'], 'substituto_id' => $d['substituto_id'] ?? null, 'substituto_de' => $d['substituto_de'] ?? null,
            'substituto_ate' => $d['substituto_ate'] ?? null, 'setor_pai_id' => $d['setor_pai_id'] ?? null, 'updated_at' => now(), 'created_at' => now(),
        ]);
    }

    /** Árvore de setores com o responsável e as pessoas ativas de cada um. */
    public function organograma(int $biz): array
    {
        $setores = $this->setores($biz);
        $pessoas = DB::table('users as u')->leftJoin('categories as d', fn ($j) => $j->on('d.id', '=', 'u.essentials_designation_id')->where('d.business_id', $biz))
            ->where('u.business_id', $biz)->where('u.status', 'active')->whereNull('u.deleted_at')->whereNotNull('u.essentials_department_id')->orderBy('u.first_name')
            ->get(['u.id', 'u.first_name', 'u.last_name', 'u.essentials_department_id as setor', 'd.name as cargo'])
            ->map(fn ($p) => ['id' => $p->id, 'nome' => trim("{$p->first_name} {$p->last_name}"), 'cargo' => $p->cargo, 'setor' => $p->setor])->groupBy('setor');
        $no = function ($s) use (&$no, $setores, $pessoas) {
            $da = $pessoas->get($s->id, collect());

            return [
                'id' => $s->id, 'nome' => $s->nome, 'responsavel_id' => $s->responsavel_id,
                'pessoas' => $da->map(fn ($p) => ['id' => $p['id'], 'nome' => $p['nome'], 'cargo' => $p['cargo'], 'responsavel' => (int) $p['id'] === (int) $s->responsavel_id])->values()->all(),
                'abaixo' => $setores->where('setor_pai_id', $s->id)->map($no)->values()->all(),
            ];
        };

        return $setores->whereNull('setor_pai_id')->map($no)->values()->all();
    }

    private function substitui(object $s, int $userId, ?CarbonImmutable $hoje): bool
    {
        $dia = ($hoje ?? CarbonImmutable::now())->toDateString();

        return (int) $s->substituto_id === $userId && ($s->substituto_de === null || $s->substituto_de <= $dia) && ($s->substituto_ate === null || $s->substituto_ate >= $dia);
    }
}
