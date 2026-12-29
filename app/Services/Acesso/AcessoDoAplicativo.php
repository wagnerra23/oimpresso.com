<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;

/** Encerra o acesso do aplicativo e a renovação dele. */
final class AcessoDoAplicativo
{
    /**
     * Encerra todos de uma pessoa.
     *
     * @return int quantos estavam valendo
     */
    public static function encerrarDe(int $userId, ?string $menos = null): int
    {
        return self::encerrar(Passport::token()->newQuery()->where('user_id', $userId)->when($menos, fn ($q) => $q->whereKeyNot($menos)));
    }

    /**
     * A empresa passou a pedir o código: quem tirou o acesso do aplicativo só com a senha entra de novo, agora com ele.
     *
     * @return int quantos estavam valendo
     */
    public static function encerrarSemCodigo(int $businessId): int
    {
        $fator = app(SegundoFator::class);
        $centrais = array_map('intval', (array) config('connector.delphi_master_user_ids', []));
        $n = 0;
        foreach (User::query()->where('business_id', $businessId)->whereNotIn('id', $centrais)->with('roles')->lazyById(200) as $u) {
            if (! $fator->exigido($u)) {
                continue;
            }
            $desde = $fator->ligadoEm($u);
            $n += self::encerrar(Passport::token()->newQuery()->where('user_id', $u->id)
                ->whereIn('client_id', DB::table('oauth_clients')->where('password_client', 1)->select('id'))
                ->when($desde !== null, fn ($q) => $q->where('created_at', '<', $desde)));
        }

        return $n;
    }

    /** @param  Builder<\Laravel\Passport\Token>  $acessos */
    public static function encerrar(Builder $acessos): int
    {
        return DB::transaction(function () use ($acessos): int {
            $n = 0;
            $acessos->select(['id', 'revoked'])->toBase()->orderBy('id')->chunk(500, function ($lote) use (&$n): void {
                $ids = $lote->pluck('id')->all();
                Passport::refreshToken()->newQuery()->whereIn('access_token_id', $ids)->where('revoked', false)->update(['revoked' => true]);
                Passport::token()->newQuery()->whereIn('id', $ids)->where('revoked', false)->update(['revoked' => true]);
                $n += $lote->where('revoked', false)->count();
            });

            return $n;
        });
    }
}
