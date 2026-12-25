<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Escritorio;

use App\Services\Funcoes\FuncoesDaEmpresa;
use App\User;
use DomainException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Juridico\Entities\Advogado;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Prazo;
use Modules\Juridico\Services\RegistroDeAcesso;

/** Quem vê, quem cuida e quem substitui no escritório. */
final class EquipeDoEscritorio
{
    public const GESTOR = 'juridico.gestor';

    public const ESTAGIARIO = 'juridico.estagiario';

    public function __construct(private readonly FuncoesDaEmpresa $funcoes, private readonly RegistroDeAcesso $registro) {}

    /**
     * Tira da consulta o que a pessoa não pode ver: caso sigiloso fora da equipe dele (nem o gestor vê),
     * cliente atrás de barreira e caso de outra unidade.
     *
     * @param  Builder<Caso>  $q
     * @return Builder<Caso>
     */
    public function alcance(Builder $q, Authenticatable $u): Builder
    {
        $id = (int) $u->getAuthIdentifier();
        $q->where(fn ($w) => $w->where('jr_casos.sigiloso', false)
            ->orWhereIn('jr_casos.advogado_id', DB::table('jr_advogados')->where('user_id', $id)->select('id'))
            ->orWhereIn('jr_casos.id', DB::table('jr_equipes')->where('user_id', $id)->select('caso_id')))
            ->whereNotExists(fn ($s) => $s->selectRaw('1')->from('jr_barreiras as b')->whereColumn('b.business_id', 'jr_casos.business_id')->whereColumn('b.contact_id', 'jr_casos.contact_id')->where('b.user_id', $id)->whereNull('b.encerrada_em'));
        $biz = (int) session('user.business_id');
        if ($biz > 0 && $this->funcoes->ligada($biz, 'juridico', 'unidades') && ! $this->gestor($u)) {
            $q->where(fn ($w) => $w->whereNull('jr_casos.unidade_id')->orWhereIn('jr_casos.unidade_id', DB::table('jr_unidade_pessoas')->where('user_id', $id)->select('unidade_id')));
        }

        return $q;
    }

    public function gestor(Authenticatable $u): bool
    {
        return $u->can(self::GESTOR);
    }

    /** O papel vale pelo que foi dado à pessoa: o Admin não vira estagiário por poder tudo. */
    public function estagiario(Authenticatable $u, ?int $casoId = null): bool
    {
        if (! $u instanceof User || $u->hasRole('Admin#'.$u->business_id)) {
            return false;
        }

        // Na equipe do caso o papel vale só nele, para quem não é gestor.
        return $u->checkPermissionTo(self::ESTAGIARIO, 'web')
            || ($casoId !== null && ! $this->gestor($u) && DB::table('jr_equipes')->where('caso_id', $casoId)->where('user_id', (int) $u->id)->where('papel', 'estagiario')->exists());
    }

    public function recusarEstagiario(Authenticatable $u, ?int $casoId = null): void
    {
        abort_if($this->estagiario($u, $casoId), 403, 'O estagiário prepara. Quem encerra prazo, caso e cobrança é o advogado.');
    }

    /**
     * Quem responde hoje no lugar da pessoa ausente (segue até dois substitutos). Substituto que já não entra no
     * sistema, ou que está na barreira do cliente, não recebe: fica com quem estava.
     */
    public function hoje(int $businessId, ?int $userId, ?Carbon $dia = null, ?int $clienteId = null): ?int
    {
        $dia = ($dia ?? today())->toDateString();
        for ($i = 0; $userId !== null && $i < 3; $i++) {
            $s = DB::table('jr_ausencias')->where('business_id', $businessId)->where('user_id', $userId)->where('de', '<=', $dia)->where('ate', '>=', $dia)->orderByDesc('id')->value('substituto_id');
            if ($s === null || ! DB::table('users')->where('business_id', $businessId)->where('id', $s)->whereNull('deleted_at')->where('allow_login', 1)->where('status', 'active')->exists() || ($clienteId !== null && $this->barrado($businessId, (int) $s, $clienteId))) {
                break;
            }
            $userId = (int) $s;
        }

        return $userId;
    }

    public function barrado(int $businessId, int $userId, int $clienteId): bool
    {
        return DB::table('jr_barreiras')->where('business_id', $businessId)->where('user_id', $userId)->where('contact_id', $clienteId)->whereNull('encerrada_em')->exists();
    }

    /** Caso, prazo e compromisso não vão para quem não pode abrir os casos do cliente. */
    public function recusarBarrado(Caso $c, int $userId): void
    {
        if ($this->barrado((int) $c->business_id, $userId, (int) $c->contact_id)) {
            throw new DomainException('Esta pessoa está na barreira deste cliente e não abre o caso. Escolha outra.');
        }
    }

    /** A unidade em que o caso novo nasce: a escolhida ou a de quem abre. Null sem a função. */
    public function unidadeDoNovo(int $businessId, Authenticatable $quem, ?int $escolhida = null): ?int
    {
        if (! $this->funcoes->ligada($businessId, 'juridico', 'unidades')) {
            return null;
        }
        if ($escolhida !== null) {
            return DB::table('jr_unidades')->where('business_id', $businessId)->where('ativa', true)->where('id', $escolhida)->exists() ? $escolhida : throw new DomainException('Escolha uma unidade do escritório.');
        }
        $id = DB::table('jr_unidade_pessoas as p')->join('jr_unidades as u', 'u.id', '=', 'p.unidade_id')->where('u.business_id', $businessId)->where('u.ativa', true)->where('p.user_id', (int) $quem->getAuthIdentifier())->orderBy('u.id')->value('u.id');

        return $id !== null ? (int) $id : null;
    }

    public function responsavel(Caso $c): ?int
    {
        $r = DB::table('jr_equipes')->where('caso_id', $c->id)->where('papel', 'responsavel')->value('user_id')
            ?? DB::table('jr_advogados')->where('id', $c->advogado_id)->value('user_id');

        return $r !== null ? (int) $r : null;
    }

    public function definir(Caso $c, int $userId, string $papel, ?float $percentual, Authenticatable $quem): void
    {
        $this->daCasa((int) $c->business_id, $userId);
        if (! in_array($papel, ['responsavel', 'advogado', 'estagiario'], true) || ($percentual !== null && ($percentual < 0 || $percentual > 100))) {
            throw new DomainException('Confira o papel e a parte do honorário (0 a 100).');
        }
        $this->recusarBarrado($c, $userId);
        DB::transaction(function () use ($c, $userId, $papel, $percentual, $quem) {
            Caso::query()->whereKey($c->id)->lockForUpdate()->first(['id']);
            if ($papel === 'responsavel') {
                DB::table('jr_equipes')->where('caso_id', $c->id)->where('papel', 'responsavel')->update(['papel' => 'advogado', 'updated_at' => now()]);
            }
            DB::table('jr_equipes')->updateOrInsert(['caso_id' => $c->id, 'user_id' => $userId], ['business_id' => (int) $c->business_id, 'papel' => $papel, 'percentual' => $percentual, 'created_at' => now(), 'updated_at' => now()]);
            if ((float) DB::table('jr_equipes')->where('caso_id', $c->id)->sum('percentual') > 100.001) {
                throw new DomainException('A divisão do honorário passa de 100 por cento.');
            }
            $this->registro->doCaso($c, $quem, 'equipe_mudou', ['pessoa' => $userId, 'papel' => $papel]);
        });
    }

    /** Sigilo só com alguém na equipe, para o caso não sumir para todo mundo. */
    public function sigilo(Caso $c, bool $sim, Authenticatable $quem): void
    {
        if ($sim && $this->responsavel($c) === null) {
            throw new DomainException('Escolha antes quem cuida do caso.');
        }
        $c->forceFill(['sigiloso' => $sim])->save();
        $this->registro->doCaso($c, $quem, $sim ? 'sigilo_ligado' : 'sigilo_desligado');
    }

    public function ausencia(int $businessId, int $userId, int $substituto, Carbon $de, Carbon $ate): void
    {
        if ($userId === $substituto || $ate->lt($de)) {
            throw new DomainException('O substituto é outra pessoa, e o fim vem depois do começo.');
        }
        $this->daCasa($businessId, $userId);
        $this->daCasa($businessId, $substituto);
        DB::table('jr_ausencias')->insert(['business_id' => $businessId, 'user_id' => $userId, 'substituto_id' => $substituto, 'de' => $de->toDateString(), 'ate' => $ate->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Advogado que sai: casos, prazos e compromissos abertos vão para outro, a OAB dele fica inativa no
     * escritório e o acesso ao sistema é cortado.
     *
     * @return array{casos: int, prazos: int, compromissos: int}
     */
    public function saida(int $businessId, int $sai, int $entra, Authenticatable $quem): array
    {
        if ($sai === $entra || $sai === (int) $quem->getAuthIdentifier() || $sai === (int) DB::table('business')->where('id', $businessId)->value('owner_id')) {
            throw new DomainException('Escolha quem sai e quem recebe. O dono e você mesmo não saem por aqui.');
        }
        $this->daCasa($businessId, $sai);
        $perfil = Advogado::query()->ativos()->where('user_id', $entra)->first() ?? throw new DomainException('Quem recebe precisa ter o registro na OAB cadastrado no escritório.');

        return DB::transaction(function () use ($businessId, $sai, $entra, $quem, $perfil) {
            $deles = Advogado::query()->where('user_id', $sai)->pluck('id');
            $ids = Caso::query()->where('business_id', $businessId)->where('origem', Caso::ORIGEM_ESCRITORIO)->where('situacao', '!=', 'encerrado')
                ->where(fn ($q) => $q->whereIn('advogado_id', $deles)->orWhereIn('id', DB::table('jr_equipes')->where('user_id', $sai)->where('papel', 'responsavel')->select('caso_id')))->lockForUpdate()->pluck('id');
            if (($n = Caso::query()->whereIn('id', $ids)->whereIn('contact_id', DB::table('jr_barreiras')->where('business_id', $businessId)->where('user_id', $entra)->whereNull('encerrada_em')->select('contact_id'))->count()) > 0) {
                throw new DomainException('Quem recebe está na barreira do cliente de '.($n === 1 ? '1 caso' : $n.' casos').'. Passe '.($n === 1 ? 'esse caso' : 'esses casos').' antes para outra pessoa, na equipe de cada caso.');
            }
            Caso::query()->whereIn('id', $ids)->whereIn('advogado_id', $deles)->update(['advogado_id' => $perfil->id]);
            // Quem sai deixa de ser substituto: a ausência dos outros passa para quem recebe, e a dele acaba.
            $hoje = today()->toDateString();
            DB::table('jr_ausencias')->where('business_id', $businessId)->where('ate', '>=', $hoje)->where(fn ($q) => $q->where('user_id', $sai)->orWhere(fn ($w) => $w->where('substituto_id', $sai)->where('user_id', $entra)))->update(['ate' => today()->subDay()->toDateString(), 'updated_at' => now()]);
            DB::table('jr_ausencias')->where('business_id', $businessId)->where('ate', '>=', $hoje)->where('substituto_id', $sai)->update(['substituto_id' => $entra, 'updated_at' => now()]);
            foreach (DB::table('jr_equipes')->where('business_id', $businessId)->where('user_id', $sai)->whereIn('caso_id', $ids)->get() as $e) {
                // Quem recebe pode já estar na equipe: fica uma linha só, com o maior papel e a soma das partes.
                $ja = DB::table('jr_equipes')->where('caso_id', $e->caso_id)->where('user_id', $entra)->first();
                if ($ja !== null) {
                    DB::table('jr_equipes')->where('id', $ja->id)->update(['papel' => $e->papel === 'responsavel' ? 'responsavel' : $ja->papel, 'updated_at' => now()]);
                    DB::table('jr_equipes')->where('id', $e->id)->update(['papel' => 'advogado', 'updated_at' => now()]);
                } else {
                    DB::table('jr_equipes')->insert(['business_id' => $businessId, 'caso_id' => $e->caso_id, 'user_id' => $entra, 'papel' => $e->papel, 'percentual' => null, 'created_at' => now(), 'updated_at' => now()]);
                    // A parte no honorário já combinado continua de quem trabalhou.
                    DB::table('jr_equipes')->where('id', $e->id)->update(['papel' => 'advogado', 'updated_at' => now()]);
                }
            }
            $p = Prazo::query()->where('business_id', $businessId)->whereNull('cumprido_em')->where('responsavel_id', $sai)->get();
            foreach ($p as $x) {
                $x->forceFill(['responsavel_id' => $entra])->save();
            }
            $c = DB::table('jr_compromissos')->where('business_id', $businessId)->whereNull('feito_em')->whereNull('cancelado_em')->where('responsavel_id', $sai)->update(['responsavel_id' => $entra, 'updated_at' => now()]);
            Advogado::query()->whereIn('id', $deles)->update(['situacao' => 'inativo']);
            User::query()->where('business_id', $businessId)->whereKey($sai)->update(['allow_login' => 0, 'status' => 'inactive']);
            foreach (Caso::query()->whereIn('id', $ids)->get() as $caso) {
                $this->registro->doCaso($caso, $quem, 'caso_transferido', ['de' => $sai, 'para' => $entra]);
            }

            return ['casos' => $ids->count(), 'prazos' => $p->count(), 'compromissos' => $c];
        });
    }

    /** @param  list<int>  $pessoas */
    public function barreira(int $businessId, array $pessoas, int $contactId, string $motivo, int $autorId): int
    {
        if (trim($motivo) === '' || $pessoas === [] || ! DB::table('contacts')->where('business_id', $businessId)->where('id', $contactId)->exists()) {
            throw new DomainException('Escolha o cliente, quem não pode ver e o motivo.');
        }
        $n = 0;
        foreach (array_unique($pessoas) as $p) {
            $this->daCasa($businessId, $p);
            if (! DB::table('jr_barreiras')->where('business_id', $businessId)->where('user_id', $p)->where('contact_id', $contactId)->whereNull('encerrada_em')->exists()) {
                DB::table('jr_barreiras')->insert(['business_id' => $businessId, 'user_id' => $p, 'contact_id' => $contactId, 'motivo' => mb_substr(trim($motivo), 0, 255), 'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]);
                $n++;
            }
        }

        return $n;
    }

    public function daCasa(int $businessId, int $userId): void
    {
        if (! DB::table('users')->where('business_id', $businessId)->where('id', $userId)->whereNull('deleted_at')->exists()) {
            throw new DomainException('Escolha uma pessoa do escritório.');
        }
    }

    /** @return array<int, string> quem entra no jurídico deste escritório */
    public function pessoas(int $businessId): array
    {
        return User::query()->where('business_id', $businessId)->where('allow_login', 1)->orderBy('first_name')->get()
            ->filter(fn (User $u) => $u->can('juridico.access'))->mapWithKeys(fn (User $u) => [(int) $u->id => trim($u->first_name.' '.$u->last_name)])->all();
    }
}
