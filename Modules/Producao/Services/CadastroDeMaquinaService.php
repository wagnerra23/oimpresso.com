<?php

declare(strict_types=1);

namespace Modules\Producao\Services;

use App\Contracts\Producao\CadastroDeMaquina;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Acha ou cria o posto de máquina pelo código, para quem não é dono de `pcp_postos`.
 *
 * Idempotente por (business_id, codigo): rodar de novo não duplica e não sobrescreve o que a
 * empresa já editou no posto (nome, custo da hora).
 *
 * Tier 0 (ADR 0093): sempre o `$businessId` recebido, filtrado explicitamente — quem chama
 * (um seeder) não tem sessão, então o global scope do Model não serve aqui.
 */
final class CadastroDeMaquinaService implements CadastroDeMaquina
{
    public function garantirMaquina(int $businessId, string $codigo, string $nome, string $custoHora): ?int
    {
        if ($businessId <= 0 || $codigo === '' || ! Schema::hasTable('pcp_postos')) {
            return null;
        }

        $id = DB::table('pcp_postos')->where('business_id', $businessId)->where('codigo', $codigo)->value('id');
        if ($id !== null) {
            return (int) $id;
        }

        $agora = now();

        return (int) DB::table('pcp_postos')->insertGetId([
            'business_id' => $businessId,
            'codigo'      => $codigo,
            'nome'        => $nome,
            'tipo_custo'  => 'maquina',
            'custo_hora'  => $custoHora,
            'created_at'  => $agora,
            'updated_at'  => $agora,
        ]);
    }
}
