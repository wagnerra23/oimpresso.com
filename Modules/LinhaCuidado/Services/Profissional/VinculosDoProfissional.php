<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Services\Profissional;

use App\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\LinhaCuidado\Entities\VinculoProfissional;

/**
 * A associação convida e remove o profissional que atende nela com o login de outra empresa
 * (US-LC-016 · ADR 0472). Só quem tem `linhacuidado.profissionais` na empresa da sessão.
 *
 * Convidar cria, NESTA empresa, um usuário novo para o profissional (sem senha conhecida por
 * ninguém): é nele que a associação dá papel, perfil de conselho e lugar na equipe. Por nascer
 * para o vínculo, o convite nunca entrega ao login de fora uma conta que já existia aqui — nem a
 * de um psicólogo com nota privada (C3-06). Remover desliga o vínculo; o usuário fica, com o
 * histórico do que ele escreveu, mas ninguém entra mais por ele.
 */
class VinculosDoProfissional
{
    public function convidar(int $businessId, string $login, Authenticatable $por): VinculoProfissional
    {
        // Só pelo usuário (único na plataforma): e-mail pode repetir entre empresas e vincularia a
        // conta errada. Login inativo ou desligado não recebe convite.
        $login = trim($login);
        $origem = $login === '' ? null : User::query()->where('username', $login)->first();
        if ($origem === null || (int) ($origem->allow_login ?? 1) !== 1 || ($origem->status ?? 'active') !== 'active') {
            throw ValidationException::withMessages(['login' => 'Nenhum profissional ativo com este usuário.']);
        }
        if ((int) $origem->business_id === $businessId) {
            throw ValidationException::withMessages(['login' => 'Este login já é desta associação: não precisa de vínculo.']);
        }
        if (($origem->user_type ?? 'user') !== 'user') {
            throw ValidationException::withMessages(['login' => 'Só usuário comum pode ser profissional vinculado.']);
        }

        return DB::transaction(function () use ($businessId, $origem, $por) {
            $vinculo = VinculoProfissional::query()->where('business_id', $businessId)
                ->where('origem_user_id', $origem->id)->lockForUpdate()->first();
            if ($vinculo !== null && $vinculo->ativo && $vinculo->removido_em === null) {
                throw ValidationException::withMessages(['login' => 'Este profissional já está vinculado.']);
            }
            $usuario = $vinculo?->usuario ?? $this->novoUsuario($businessId, $origem);

            $vinculo ??= new VinculoProfissional(['business_id' => $businessId, 'origem_user_id' => $origem->id]);
            $vinculo->fill([
                'user_id' => $usuario->id, 'ativo' => true, 'aceito_em' => null,
                'removido_em' => null, 'removido_por' => null, 'created_by' => (int) $por->getAuthIdentifier(),
            ])->save();

            return $vinculo;
        });
    }

    public function remover(VinculoProfissional $vinculo, Authenticatable $por): VinculoProfissional
    {
        $vinculo->fill(['ativo' => false, 'removido_em' => now(), 'removido_por' => (int) $por->getAuthIdentifier()])->save();

        return $vinculo;
    }

    private function novoUsuario(int $businessId, User $origem): User
    {
        $usuario = new User;
        // Campos fora do fillable do UltimatePOS: atribuição direta, nada vem do request.
        $usuario->forceFill([
            'surname' => '',
            'first_name' => (string) $origem->first_name,
            'last_name' => $origem->last_name,
            'username' => 'prof'.$origem->id.'_b'.$businessId.'_'.Str::lower(Str::random(4)),
            'email' => null,
            'password' => Hash::make(Str::random(64)),
            'language' => (string) ($origem->language ?: 'pt'),
            'business_id' => $businessId,
            'user_type' => 'user',
            'allow_login' => 1,
            'status' => 'active',
        ])->save();

        return $usuario;
    }
}