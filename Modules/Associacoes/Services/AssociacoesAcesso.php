<?php

namespace Modules\Associacoes\Services;

use App\Utils\ModuleUtil;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Associacoes\Entities\Representante;

/**
 * Regra única de acesso do módulo (ADR 0451 D4). Usada pelo middleware, pelo menu e por toda
 * consulta das telas, para que menu, rota e lista nunca discordem.
 *
 *  1. pacote `associacoes_module` da empresa (superadmin dispensa só a permissão, nunca o pacote);
 *  2. permissão `associacoes.access`;
 *  3. alcance (ADR 0469, sem papel de rede): numa empresa de associação — ou em qualquer empresa
 *     que não seja a da PLATAFORMA — quem tem `associacoes.access` vê a empresa inteira, que é só a
 *     própria associação. Outras associações nunca abrem: moram em outras empresas (ADR 0093).
 *  4. Na empresa da plataforma (a que guarda as fichas das associações, {@see ehEmpresaDaPlataforma})
 *     o superadmin vê todas as fichas; qualquer outro usuário, só as associações em que é
 *     representante (`assoc_representantes`). Não existe mais permissão que abra "a rede"
 *     (`associacoes.rede` saiu na ADR 0469).
 *
 * O ModuleUtil vem do container (app()), nunca `new`: os testes trocam o pacote por empresa.
 */
class AssociacoesAcesso
{
    public const PACOTE = 'associacoes_module';

    public const PERMISSAO = 'associacoes.access';

    public const PERMISSAO_EDITAR = 'associacoes.editar';

    public function liberado(?Authenticatable $user, $businessId): bool
    {
        if ($user === null || empty($businessId)) {
            return false;
        }
        if (! $this->pacoteAtivo((int) $businessId)) {
            return false;
        }

        return $user->can(self::PERMISSAO) || $user->can('superadmin');
    }

    public function pacoteAtivo(int $businessId): bool
    {
        return (bool) app(ModuleUtil::class)
            ->hasThePermissionInSubscription($businessId, self::PACOTE, 'superadmin_package');
    }

    /** @var array<string, bool> */
    private array $memo = [];

    /** Pedido a que o memo pertence (comparado por identidade). */
    private ?object $memoDoPedido = null;

    /**
     * Memo da instância, válido só dentro do MESMO pedido. O controller (e este serviço injetado nele)
     * fica preso na rota e sobrevive de um pedido para o outro no mesmo processo (testes, workers): com
     * memo só na instância, uma ficha criada depois do primeiro pedido não mudava o papel da empresa e
     * o alcance ficava velho (UC-ASSOCG-07). Trocou o pedido, o memo recomeça.
     */
    private function memo(string $tipo, int $businessId, \Closure $calcular): bool
    {
        $pedido = request();
        if ($this->memoDoPedido !== $pedido) {
            $this->memo = [];
            $this->memoDoPedido = $pedido;
        }

        return $this->memo[$tipo.'.'.$businessId] ??= (bool) $calcular();
    }

    /**
     * Superadmin fora da empresa de uma associação (ADR 0469): é quem vê o painel da plataforma,
     * cria fichas e gere vínculos. Dentro da empresa de uma associação o superadmin está em
     * suporte (Modo Suporte, ADR 0305) — vê o que a associação vê, com registro de acesso.
     * O `Gate::before` do Admin de empresa não concede `superadmin`, então o Admin de uma
     * associação nunca chega aqui.
     */
    public function vePlataforma(Authenticatable $user): bool
    {
        return (bool) $user->can('superadmin') && ! $this->ehEmpresaDeAssociacao($this->empresaDe($user));
    }

    /**
     * A empresa guarda fichas de associações (mais de uma, ou alguma já com empresa própria)?
     * É o papel da plataforma (ADR 0469; antes, da "rede" da ADR 0464). Só conta fichas da
     * própria empresa: nenhum dado de outra empresa.
     */
    public function ehEmpresaDaPlataforma(int $businessId): bool
    {
        if ($businessId <= 0 || $this->ehEmpresaDeAssociacao($businessId)) {
            return false;
        }

        return $this->memo('plataforma', $businessId, function () use ($businessId) {
            $fichas = DB::table('assoc_associacoes')->where('business_id', $businessId)->get(['empresa_id']);

            return $fichas->count() > 1 || $fichas->contains(fn ($f) => $f->empresa_id !== null);
        });
    }

    /**
     * A empresa é a de uma associação que aderiu a uma federação (ADR 0464)? Lê a ficha da
     * federação pela coluna `empresa_id`, fora do escopo de empresa: só devolve sim/não,
     * nenhum dado da outra empresa.
     */
    public function ehEmpresaDeAssociacao(int $businessId): bool
    {
        if ($businessId <= 0) {
            return false;
        }

        return $this->memo('membro', $businessId, fn () => DB::table('assoc_associacoes')
            ->where('empresa_id', $businessId)
            ->where('business_id', '!=', $businessId)
            ->exists());
    }

    /** Empresa do contexto: a da sessão (troca de empresa do superadmin) ou a do usuário. */
    public function empresaDe(Authenticatable $user): int
    {
        $sessao = session('user.business_id');

        return (int) ($sessao ?: ($user->business_id ?? 0));
    }

    /**
     * IDs de associação que o usuário alcança; `null` = todas as da empresa. Lista vazia = nenhuma
     * (usuário com acesso ao módulo mas sem vínculo de representante).
     *
     * @return list<int>|null
     */
    public function associacoesVisiveis(Authenticatable $user): ?array
    {
        // Fora da empresa da plataforma, tudo da empresa é da própria associação (ADR 0464 D5 · ADR 0469).
        if (! $this->ehEmpresaDaPlataforma($this->empresaDe($user))) {
            return null;
        }
        if ($user->can('superadmin')) {
            return null;
        }

        return Representante::query()
            ->where('user_id', (int) $user->getAuthIdentifier())
            ->pluck('associacao_id')
            ->map(static fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Restringe uma consulta ao alcance do usuário. `$coluna` é a coluna com o id da associação
     * (`id` em assoc_associacoes, `associacao_id` nas demais). O escopo de empresa já vem do Model.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function restringir(Builder $query, Authenticatable $user, string $coluna = 'associacao_id'): Builder
    {
        $ids = $this->associacoesVisiveis($user);

        return $ids === null ? $query : $query->whereIn($query->qualifyColumn($coluna), $ids);
    }
}
