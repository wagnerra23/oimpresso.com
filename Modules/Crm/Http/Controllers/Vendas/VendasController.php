<?php

declare(strict_types=1);

namespace Modules\Crm\Http\Controllers\Vendas;

use App\Exceptions\LimiteDeIaAtingido;
use App\Http\Controllers\Controller;
use App\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Modules\Crm\Services\Vendas\RecursosDeVendas;
use Modules\Crm\Services\Vendas\VisaoDoVendedor;

/** O que toda tela de venda e implantação confere: empresa da sessão, permissão, função ligada e de quem é o negócio. */
abstract class VendasController extends Controller
{
    protected function empresa(string $permissao, ?string $recurso = null): int
    {
        $user = $this->pessoa();
        abort_unless($user->can($permissao), 403);
        $biz = (int) request()->session()->get('user.business_id');
        abort_if($biz <= 0, 403);
        if ($recurso !== null) {
            app(RecursosDeVendas::class)->exigir($biz, $recurso);
        }

        return $biz;
    }

    protected function pessoa(): User
    {
        /** @var User|null $user */
        $user = auth()->user();
        abort_if($user === null, 403);

        return $user;
    }

    /** @return list<int>|null */
    protected function donos(int $biz): ?array
    {
        return app(VisaoDoVendedor::class)->donos($biz, $this->pessoa());
    }

    /** O negócio da empresa que esta pessoa pode ver; senão, 404. */
    protected function negocio(int $biz, int $id): object
    {
        $d = DB::table('crm_deals')->where('business_id', $biz)->whereNull('deleted_at')->where('id', $id)->first();
        abort_if($d === null, 404);
        app(VisaoDoVendedor::class)->exigir($biz, $this->pessoa(), (int) $d->owner_user_id);

        return $d;
    }

    /** Regra recusada vira aviso na tela; o resto é erro de verdade e sobe. */
    protected function tentar(callable $fazer, string $feito): RedirectResponse
    {
        try {
            $r = $fazer();
        } catch (\DomainException|LimiteDeIaAtingido $e) {
            return back()->withErrors(['geral' => $e->getMessage()])->withInput();
        }

        return $r instanceof RedirectResponse ? $r : back()->with('success', is_string($r) ? $r : $feito);
    }

    /** @return list<array{value: string, label: string}> */
    protected function equipe(int $biz): array
    {
        return DB::table('users')->where('business_id', $biz)->whereNull('deleted_at')->where('allow_login', 1)->where('user_type', 'user')->orderBy('first_name')->get(['id', 'first_name', 'last_name'])
            ->map(fn ($u) => ['value' => (string) $u->id, 'label' => trim($u->first_name.' '.$u->last_name) ?: 'Sem nome'])->all();
    }
}
