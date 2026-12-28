<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\Http\Controllers\RoleController;
use App\User;
use App\Utils\FormularioDeFuncao;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;

/**
 * As duas perguntas de quem administra: "o que esta pessoa pode?" e "quem pode isto?".
 * Os nomes das permissões são os mesmos do formulário de função. Só lê.
 */
final class QuemPode
{
    /** @return array<string, array{titulo: string, rotulo: string}> por nome de permissão, na ordem do formulário */
    public function catalogo(): array
    {
        $lista = [];
        foreach (FormularioDeFuncao::extrair(app(RoleController::class)->create()->render(), 'role_add_form')['grupos'] as $grupo) {
            foreach ($grupo['itens'] as $i) {
                if ($i['campo'] !== 'is_service_staff') {
                    $lista[$i['valor']] ??= ['titulo' => $grupo['titulo'] ?: 'Geral', 'rotulo' => $i['rotulo']];
                }
            }
        }

        return $lista;
    }

    /** @return array{id: int, nome: string, funcoes: array<int, string>, tudo: bool, lojas: string, grupos: array<int, array{titulo: string, itens: array<int, string>}>} */
    public function pessoa(int $businessId, int $userId): array
    {
        $u = $this->pessoas($businessId)->firstWhere('id', $userId) ?? abort(404);
        $tem = $this->permissoesDe($u);
        $grupos = [];
        foreach ($this->catalogo() as $nome => $p) {
            if (in_array($nome, $tem, true)) {
                $grupos[$p['titulo']][] = $p['rotulo'];
            }
        }
        $lojas = count(preg_grep('/^location\.\d+$/', $tem) ?: []);

        return [
            'id' => (int) $u->id,
            'nome' => $this->nome($u),
            'funcoes' => $this->funcoes($u),
            'tudo' => $this->administra($u, $businessId),
            'lojas' => $this->administra($u, $businessId) || in_array('access_all_locations', $tem, true) ? 'Todas as lojas' : ($lojas === 1 ? '1 loja' : "{$lojas} lojas"),
            'grupos' => collect($grupos)->map(fn ($itens, $titulo) => ['titulo' => $titulo, 'itens' => $itens])->values()->all(),
        ];
    }

    /** @return array<int, array{id: int, nome: string, por: string}> */
    public function permissao(int $businessId, string $permissao): array
    {
        $dao = Role::query()->where('business_id', $businessId)->whereHas('permissions', fn ($q) => $q->where('name', $permissao))->pluck('name');

        return $this->pessoas($businessId)->map(function (User $u) use ($businessId, $permissao, $dao): ?array {
            $por = match (true) {
                $this->administra($u, $businessId) => 'Administrador',
                $u->getDirectPermissions()->contains('name', $permissao) => 'Dada direto à pessoa',
                default => $u->getRoleNames()->intersect($dao)->first(),
            };

            return $por === null ? null : ['id' => (int) $u->id, 'nome' => $this->nome($u), 'por' => (string) preg_replace('/#\d+$/', '', $por)];
        })->filter()->values()->all();
    }

    /** Uma linha por pessoa e permissão, para conferência fora do sistema. @return iterable<int, array<int, string>> */
    public function linhas(int $businessId): iterable
    {
        $catalogo = $this->catalogo();
        foreach ($this->pessoas($businessId) as $u) {
            $funcoes = implode(', ', $this->funcoes($u));
            if ($this->administra($u, $businessId)) {
                yield [$this->nome($u), (string) $u->username, $funcoes, 'Tudo', 'Administrador da empresa'];

                continue;
            }
            $tem = $this->permissoesDe($u);
            foreach ($catalogo as $nome => $p) {
                if (in_array($nome, $tem, true)) {
                    yield [$this->nome($u), (string) $u->username, $funcoes, $p['titulo'], $p['rotulo']];
                }
            }
        }
    }

    /** @return Collection<int, User> quem entra no sistema */
    private function pessoas(int $businessId): Collection
    {
        return User::query()->where('business_id', $businessId)->where('user_type', 'user')->where('allow_login', 1)->where('status', 'active')
            ->with(['roles.permissions', 'permissions'])->orderBy('first_name')->get();
    }

    /** @return array<int, string> */
    private function permissoesDe(User $u): array
    {
        return $u->getAllPermissions()->pluck('name')->all();
    }

    private function administra(User $u, int $businessId): bool
    {
        return $u->getRoleNames()->contains('Admin#'.$businessId);
    }

    /** @return array<int, string> sem o sufixo da empresa */
    private function funcoes(User $u): array
    {
        return $u->getRoleNames()->map(fn ($n) => (string) preg_replace('/#\d+$/', '', (string) $n))->values()->all();
    }

    private function nome(User $u): string
    {
        return trim($u->first_name.' '.$u->last_name) ?: (string) $u->username;
    }
}
