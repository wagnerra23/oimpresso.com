<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\Business;
use App\User;
use Illuminate\Support\Facades\DB;

/** Passar a empresa para outro dono: só para um administrador que já entra no sistema, com registro. */
final class TrocaDeDono
{
    /** @return array{id: int, nome: string}|null */
    public function atual(int $businessId): ?array
    {
        $u = User::withTrashed()->find(DB::table('business')->where('id', $businessId)->value('owner_id'));

        return $u ? ['id' => (int) $u->id, 'nome' => $this->nome($u)] : null;
    }

    /** Mensagem quando não dá; null quando trocou. */
    public function trocar(int $businessId, User $quem, User $novo): ?string
    {
        return DB::transaction(function () use ($businessId, $quem, $novo): ?string {
            $empresa = Business::query()->lockForUpdate()->findOrFail($businessId);
            if ((int) $empresa->owner_id !== (int) $quem->id && ! $quem->can('superadmin')) {
                return 'Só o dono da conta passa a empresa para outra pessoa.';
            }
            if ((int) $empresa->owner_id === (int) $novo->id) {
                return 'Esta pessoa já é a dona da conta.';
            }
            if (! in_array((int) $novo->id, app(ProtecaoDeConta::class)->administradoresAtivos($businessId, semPrazo: true), true)) {
                return 'O novo dono precisa ser administrador, com acesso ativo e sem data para acabar.';
            }
            $antigo = User::withTrashed()->find($empresa->owner_id);
            $empresa->owner_id = (int) $novo->id;
            $empresa->save();
            app(RegistroDeAcesso::class)->mudou($empresa, 'dono_alterado', ['dono' => $antigo ? $this->nome($antigo) : null], ['dono' => $this->nome($novo)], $businessId);

            return null;
        });
    }

    private function nome(User $u): string
    {
        return trim($u->first_name.' '.$u->last_name) ?: (string) $u->username;
    }
}
