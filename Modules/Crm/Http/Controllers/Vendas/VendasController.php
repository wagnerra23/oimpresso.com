<?php

declare(strict_types=1);

namespace Modules\Crm\Http\Controllers\Vendas;

use App\Exceptions\LimiteDeIaAtingido;
use App\Http\Controllers\Controller;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Modules\Crm\Services\Vendas\RecursosDeVendas;
use Modules\Crm\Services\Vendas\VisaoDoVendedor;

/**
 * O que toda tela de venda e implantação confere: empresa, permissão, função ligada e de quem é o negócio.
 * As mesmas ações servem a tela e a integração (`/connector/api/crm/*`). Na tela a empresa é a da sessão; na integração, a do usuário do token.
 */
abstract class VendasController extends Controller
{
    protected function empresa(string $permissao, ?string $recurso = null): int
    {
        $user = $this->pessoa();
        abort_unless($user->can($permissao), 403);
        $biz = $this->porIntegracao() ? (int) $user->business_id : (int) request()->session()->get('user.business_id');
        abort_if($biz <= 0, 403);
        if ($recurso !== null) {
            app(RecursosDeVendas::class)->exigir($biz, $recurso);
        }

        return $biz;
    }

    protected function porIntegracao(): bool
    {
        return request()->is('connector/api/*');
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
    protected function tentar(callable $fazer, string $feito): RedirectResponse|JsonResponse
    {
        try {
            $r = $fazer();
        } catch (\DomainException|LimiteDeIaAtingido $e) {
            return $this->porIntegracao() ? response()->json(['message' => $e->getMessage()], 422) : back()->withErrors(['geral' => $e->getMessage()])->withInput();
        }
        if ($this->porIntegracao()) {
            return response()->json(is_array($r) ? $r : ['message' => is_string($r) ? $r : $feito]);
        }

        return $r instanceof RedirectResponse ? $r : back()->with('success', is_string($r) ? $r : $feito);
    }

    /** Depois de criar: a tela vai para a página do que nasceu; a integração recebe o número dele. */
    protected function indoPara(string $endereco, int $id, string $feito): RedirectResponse|array
    {
        return $this->porIntegracao() ? ['message' => $feito, 'id' => $id] : redirect($endereco.$id)->with('success', $feito);
    }

    /** O que veio no endereço, como texto; lista no lugar de texto (`?q[]=x`) vale como vazio. */
    protected function texto(\Illuminate\Http\Request $request, string $chave): string
    {
        $v = $request->input($chave);

        return is_scalar($v) ? trim((string) $v) : '';
    }

    /** @return array{0: \Illuminate\Support\Carbon, 1: \Illuminate\Support\Carbon} de e até; sem nada, o mês até hoje */
    protected function periodo(\Illuminate\Http\Request $request): array
    {
        // O `de` primeiro e sozinho: comparar o `ate` com uma lista no lugar da data quebraria a página.
        $request->validate(['de' => ['nullable', 'string', 'date'], 'ate' => ['nullable', 'string', 'date']]);
        $request->validate(['ate' => ['nullable', 'after_or_equal:de']]);

        return [\Illuminate\Support\Carbon::parse($request->input('de') ?? now()->startOfMonth()), \Illuminate\Support\Carbon::parse($request->input('ate') ?? now())];
    }

    /** @return list<array{value: string, label: string}> */
    protected function equipe(int $biz): array
    {
        return DB::table('users')->where('business_id', $biz)->whereNull('deleted_at')->where('allow_login', 1)->where('user_type', 'user')->orderBy('first_name')->get(['id', 'first_name', 'last_name'])
            ->map(fn ($u) => ['value' => (string) $u->id, 'label' => trim($u->first_name.' '.$u->last_name) ?: 'Sem nome'])->all();
    }
}
