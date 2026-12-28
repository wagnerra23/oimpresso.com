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
        // O cliente padrão do balcão e o cadastro que ficou sem nome não têm contrato, loja nem placa. Nome repetido leva o código.
        $lista = DB::table('contacts')->where('business_id', $biz)->whereIn('type', ['customer', 'both'])->whereNull('deleted_at')->where('is_default', 0)->whereRaw("TRIM(COALESCE(name, '')) <> ''")
            ->orderBy('name')->orderBy('id')->limit(500)->get(['id', 'name', 'contact_id']);
        $chave = fn (object $c): string => mb_strtolower(trim((string) $c->name));
        $vezes = $lista->countBy($chave);

        return $lista->map(fn ($c) => ['id' => (int) $c->id, 'nome' => trim((string) $c->name).($vezes[$chave($c)] > 1 ? ' ('.($c->contact_id ?: "nº {$c->id}").')' : '')])->values()->all();
    }

    /** @return list<array{id: int, nome: string}> */
    private function pessoas(int $biz): array
    {
        return DB::table('users')->where('business_id', $biz)->where('user_type', 'user')->whereNull('deleted_at')->orderBy('first_name')->orderBy('last_name')->get(['id', 'first_name', 'last_name'])
            ->map(fn ($u) => ['id' => (int) $u->id, 'nome' => trim($u->first_name.' '.$u->last_name)])->all();
    }
}
