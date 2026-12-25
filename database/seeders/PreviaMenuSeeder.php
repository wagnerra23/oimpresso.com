<?php

namespace Database\Seeders;

use Illuminate\Support\Facades\DB;

/** Só no ramo das fotos: uma empresa fictícia por ramo, com o pacote que um cliente teria, e a chave do menu ligada. */
class PreviaMenuSeeder extends VisregEspacoAssociacaoSeeder
{
    private array $modulos = [];

    public function run(): void
    {
        $base = ['financeiro_module', 'fiscal_module', 'nfebrasil_module', 'compras_module', 'jana_module', 'whatsapp_module', 'crm_module'];
        $empresas = [
            301 => ['Gráfica Fictícia', [...$base, 'comunicacao_visual_module', 'producao_module']],
            302 => ['Oficina Fictícia', [...$base, 'oficina_auto_module']],
            303 => ['Loja Fictícia', [...$base, 'vestuario_module']],
            304 => ['Clínica Fictícia', ['clinica_module', 'linhacuidado_module', 'nucleopaciente_module']],
        ];
        foreach ($empresas as $id => [$nome, $this->modulos]) {
            $this->empresa($id, $nome, 'previa_'.$id);
            DB::table('assoc_associacoes')->where('business_id', $id)->delete();
            DB::table('business')->where('id', $id)->update(['enabled_modules' => json_encode(['purchases', 'add_sale', 'pos_sale', 'stock_transfers', 'stock_adjustment', 'expenses', 'compras_module'])]);
        }
        \Modules\Clinica\Entities\Clinica::withoutGlobalScopes()->create(['business_id' => 304, 'nome' => 'Clínica Fictícia', 'plano' => 'gratis', 'responsavel_user_id' => 304]);
        $funcoes = app(\App\Services\Funcoes\FuncoesDaEmpresa::class);
        $regras = app(\App\Services\Loja\RegrasDaLoja::class);
        foreach (\App\Services\Loja\RegrasDaLoja::REGRAS as $regra => $def) {
            try {
                $regras->definir(303, $regra, true);
            } catch (\Throwable) {
                // Regra com valor, não liga/desliga: fica no padrão.
            }
        }
        foreach ([301, 302, 303, 304, self::BIZ_CHEIA] as $id) {
            $funcoes->definir($id, 'menu_novo', 'menu_por_ramo', true);
        }
    }

    protected function assinatura(int $biz): void
    {
        $detalhes = ['location_count' => 0, 'user_count' => 0, 'product_count' => 0, 'invoice_count' => 0] + array_fill_keys($this->modulos, '1');
        $pacote = DB::table('packages')->insertGetId([
            'name' => 'Prévia '.$biz, 'description' => 'fotos', 'location_count' => 0, 'user_count' => 0, 'product_count' => 0, 'invoice_count' => 0,
            'interval' => 'years', 'interval_count' => 10, 'trial_days' => 0, 'price' => 0, 'custom_permissions' => json_encode(array_fill_keys($this->modulos, '1')),
            'created_by' => 1, 'is_active' => 1, 'is_private' => 1,
        ]);
        DB::table('subscriptions')->insert([
            'business_id' => $biz, 'package_id' => $pacote, 'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addYears(10)->toDateString(),
            'package_price' => 0, 'package_details' => json_encode($detalhes), 'created_id' => 1, 'paid_via' => 'offline', 'status' => 'approved',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
