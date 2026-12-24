<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers\Concerns;

use Illuminate\Support\Facades\DB;

/** Clientes e pessoas da empresa para os campos de escolha das telas. Tier 0 (ADR 0093): só do `$biz` recebido. */
trait ListasDaTela
{
    /** @return list<array{id: int, nome: string}> */
    private function clientes(int $biz): array
    {
        return DB::table('contacts')->where('business_id', $biz)->whereIn('type', ['customer', 'both'])->whereNull('deleted_at')->orderBy('name')->limit(500)->get(['id', 'name'])
            ->map(fn ($c) => ['id' => (int) $c->id, 'nome' => (string) $c->name])->all();
    }

    /** @return list<array{id: int, nome: string}> */
    private function pessoas(int $biz): array
    {
        return DB::table('users')->where('business_id', $biz)->where('user_type', 'user')->whereNull('deleted_at')->orderBy('first_name')->orderBy('last_name')->get(['id', 'first_name', 'last_name'])
            ->map(fn ($u) => ['id' => (int) $u->id, 'nome' => trim($u->first_name.' '.$u->last_name)])->all();
    }
}
