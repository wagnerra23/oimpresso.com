<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Coletores;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Services\Motor\EmailEAgenda\DadoDeFora;

/**
 * Nome e tipo dos contatos (`contacts`, tabela do núcleo) de UMA empresa, para o título dos cartões
 * das fontes da onda D. Nome limpo numa linha ({@see DadoDeFora::limpar}): o cadastro pode ter vindo
 * de fora (formulário de captura, WhatsApp). Id de outra empresa simplesmente não volta.
 */
final class NomesDosContatos
{
    /**
     * @param  list<int>  $ids
     * @return array<int, array{nome: string, tipo: string}>
     */
    public function deIds(int $businessId, array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
        if ($businessId <= 0 || $ids === [] || ! Schema::hasTable('contacts')) {
            return [];
        }
        $colunas = ['id', 'name'];
        $temTipo = Schema::hasColumn('contacts', 'type');
        if ($temTipo) {
            $colunas[] = 'type';
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $saida = [];
        foreach (DB::table('contacts')->where('business_id', $businessId)->whereIn('id', $ids)->orderBy('id')->get($colunas) as $c) {
            $saida[(int) $c->id] = [
                'nome' => DadoDeFora::limpar((string) $c->name, 60),
                'tipo' => $temTipo ? (string) ($c->type ?? 'customer') : 'customer',
            ];
        }

        return $saida;
    }
}
