<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gap D1 da OficinaAuto (2026-12-07): a conclusão da OS passa pelo fluxo de etapas.
 *
 * No processo `oficina_mecanica_os` das empresas que JÁ o têm, liga os side effects:
 *   - `concluir_servico` (em_execucao → pronto_retirada) → ConcluirOsOficina
 *   - `entregar`         (pronto_retirada → entregue)    → EntregarOsOficina
 * O seeder não roda no deploy (firstOrCreate), por isso a migration de dados — mesmo molde da
 * 2026_10_16_140000 do núcleo.
 *
 * Só ações (`sale_stage_actions`, `sale_stage_action_roles`). NENHUMA linha de `service_orders`
 * é lida ou gravada: nenhuma OS muda de etapa, de status ou ganha venda com o deploy. O efeito
 * (venda + baixa de estoque) só acontece quando alguém executa a ação depois.
 *
 * - Só preenche `side_effect_class` NULO; se a empresa já pôs outro, fica o dela.
 * - `concluir_servico` é crítica: se não tiver papel cadastrado, recebe `mecanico#{biz}` e
 *   `gerente#{biz}` (os do seeder), senão o Service a recusa (fail-secure US-SELL-031).
 * - Idempotente. O down() volta para nulo só onde o valor ainda é o desta migration.
 */
return new class extends Migration
{
    private const LIGAR = [
        'concluir_servico' => 'Modules\\OficinaAuto\\SideEffects\\ConcluirOsOficina',
        'entregar' => 'Modules\\OficinaAuto\\SideEffects\\EntregarOsOficina',
    ];

    public function up(): void
    {
        if (! $this->temTabelas()) {
            return;
        }

        $comBusiness = Schema::hasColumn('roles', 'business_id');

        foreach (DB::table('sale_processes')->where('key', 'oficina_mecanica_os')->get(['id', 'business_id']) as $processo) {
            $etapas = DB::table('sale_process_stages')->where('process_id', $processo->id)->pluck('id');

            foreach (self::LIGAR as $chave => $classe) {
                $acoes = DB::table('sale_stage_actions')->whereIn('stage_id', $etapas)->where('key', $chave)->get(['id', 'side_effect_class', 'is_critical']);

                foreach ($acoes as $acao) {
                    if ($acao->side_effect_class === null) {
                        DB::table('sale_stage_actions')->where('id', $acao->id)
                            ->update(['side_effect_class' => $classe, 'updated_at' => now()]);
                    }

                    if ((bool) $acao->is_critical && ! DB::table('sale_stage_action_roles')->where('action_id', $acao->id)->exists()) {
                        foreach (['mecanico', 'gerente'] as $papel) {
                            DB::table('sale_stage_action_roles')->insertOrIgnore([
                                'action_id' => $acao->id,
                                'role_name' => $comBusiness ? "{$papel}#{$processo->business_id}" : $papel,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        }
                    }
                }
            }
        }
    }

    public function down(): void
    {
        if (! $this->temTabelas()) {
            return;
        }

        foreach (self::LIGAR as $chave => $classe) {
            DB::table('sale_stage_actions')->where('key', $chave)->where('side_effect_class', $classe)
                ->update(['side_effect_class' => null, 'updated_at' => now()]);
        }
    }

    private function temTabelas(): bool
    {
        foreach (['sale_processes', 'sale_process_stages', 'sale_stage_actions', 'sale_stage_action_roles', 'roles'] as $t) {
            if (! Schema::hasTable($t)) {
                return false;
            }
        }

        return true;
    }
};
