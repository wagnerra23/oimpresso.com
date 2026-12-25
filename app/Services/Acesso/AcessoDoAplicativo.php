<?php

declare(strict_types=1);

namespace App\Services\Acesso;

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
