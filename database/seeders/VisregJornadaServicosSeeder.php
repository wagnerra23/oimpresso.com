<?php

namespace Database\Seeders;

use App\Domain\Fsm\Services\ExecuteStageActionService;
use App\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\OficinaAuto\Database\Seeders\OficinaAutoFsmSeeder;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;
use Modules\OficinaAuto\Entities\Vehicle;
use Modules\OficinaAuto\Services\ServiceOrderItemService;
use Modules\OficinaAuto\Services\ServiceOrderPipelineStarter;
use Modules\Repair\Entities\JobSheet;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

/**
 * Fixture das tarefas T27 (OS da oficina → faturar) e T28 (OS do reparo → cobrança) do e2e-gate.
 * Só tenant fictício 98 (ADR 0358); nomes com "UX98" para o teste de isolamento. Idempotente.
 * Chamado pelo VisregUsabilidadeTarefasSeeder.
 *
 * As OS andam pelo caminho da aplicação: a da oficina pelo ExecuteStageActionService (nunca UPDATE em
 * current_stage_id) e a do reparo por `status_id` gravado no Eloquent, que dispara o JobSheetObserver.
 */
class VisregJornadaServicosSeeder extends Seeder
{
    private const BIZ = VisregEmptyTenantSeeder::BIZ_EMPTY;

    private const USER = VisregEmptyTenantSeeder::BIZ_EMPTY;

    /** Atendente que VÊ a OS e não fatura nem abre o Financeiro (QA de permissão das T27/T28). */
    public const USER_ATENDENTE = 98031;

    private const PERMISSOES_ATENDENTE = [
        'oficinaauto.access', 'oficinaauto.vehicle.view', 'oficinaauto.service_order.view',
        'job_sheet.view_all', 'access_all_locations',
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(static::class . ': seeder de fixture NAO roda em producao (APP_ENV=production).');
        }

        $this->atendente();
        $this->oficina();
        $this->reparo();
    }

    /**
     * T27: OS de caminhão com o serviço feito (Em execução), pronta para concluir e faturar. Conta à mão:
     * peça 2 × 150,00 = 300,00 + mão de obra 3 × 120,00 = 360,00 → 660,00; estoque da peça 10 → 8.
     * As outras duas são do QA: uma igual (permissão/isolamento) e uma sem cliente (não há a quem cobrar).
     */
    private function oficina(): void
    {
        if (! Schema::hasTable('service_orders') || ! Schema::hasTable('oficina_service_order_items')) {
            return;
        }
        // O seeder do fluxo roda depois deste no CI; aqui é chamado só para o 98 (idempotente).
        (new OficinaAutoFsmSeeder())->runForBusiness(self::BIZ);

        $cliente = $this->contato('UX-CO0031', 'Transportadora Basculante Fictícia UX98');
        $peca = $this->produtoComEstoque('UX-0031', 'Filtro hidráulico UX98', 150.00, 10);

        $this->osDaOficina('UXF2A25', $cliente, $peca);
        $this->osDaOficina('UXF2A26', $cliente, $peca);
        $this->osDaOficina('UXF2A27', null, $peca);
    }

    private function osDaOficina(string $placa, ?int $cliente, int $peca): void
    {
        $existe = DB::table('vehicles')->where('business_id', self::BIZ)->where('plate', $placa)->exists();
        if ($existe) {
            return;
        }
        $veiculo = Vehicle::query()->create([
            'business_id' => self::BIZ, 'contact_id' => $cliente, 'plate' => $placa, 'vehicle_type' => 'caminhao',
        ]);
        $os = ServiceOrder::query()->create([
            'business_id' => self::BIZ, 'vehicle_id' => $veiculo->id, 'contact_id' => $cliente,
            'order_type' => 'mecanica', 'status' => 'aberta', 'entered_at' => now()->subDays(2),
            'notes' => 'Troca do filtro hidráulico UX98',
        ]);
        $itens = app(ServiceOrderItemService::class);
        $itens->addItem(self::BIZ, (int) $os->id, [
            'tipo' => ServiceOrderItem::TIPO_PECA, 'descricao' => 'Filtro hidráulico UX98',
            'quantidade' => 2, 'valor_unitario' => 150, 'product_id' => $peca,
        ]);
        $itens->addItem(self::BIZ, (int) $os->id, [
            'tipo' => ServiceOrderItem::TIPO_MAO_OBRA, 'descricao' => 'Mão de obra mecânica UX98',
            'quantidade' => 3, 'valor_unitario' => 120,
        ]);

        app(ServiceOrderPipelineStarter::class)->start($os, null, self::USER);
        $usuario = User::query()->findOrFail(self::USER);
        foreach (['iniciar_diagnostico', 'enviar_orcamento', 'aprovar_executar'] as $acao) {
            app(ExecuteStageActionService::class)->execute($os->refresh(), $acao, $usuario);
        }
    }

    /**
     * T28: aparelho entregue ao cliente, com o serviço (320,00) e uma peça (180,00) na OS. A venda de 500,00 e
     * o título nascem do JobSheetObserver quando a etapa vira a de entregue. As outras duas são do QA:
     * uma ainda no conserto (não há cobrança) e uma entregue sem serviço nem peça.
     */
    private function reparo(): void
    {
        if (! Schema::hasTable('repair_job_sheets') || ! Schema::hasTable('repair_statuses')) {
            return;
        }
        $etapa = fn (string $nome) => (int) DB::table('repair_statuses')->where('business_id', self::BIZ)->where('name', $nome)->value('id');
        $conserto = $etapa('Em conserto UX98');
        $entregue = $etapa('Entregue ao cliente UX98');
        if (! $conserto || ! $entregue) {
            return;
        }
        $cliente = $this->contato('UX-CO0032', 'Cliente da Assistência Fictício UX98');
        $variacao = (int) DB::table('variations')->where('sub_sku', 'UX-0006')
            ->whereIn('product_id', DB::table('products')->where('business_id', self::BIZ)->pluck('id'))->value('id');

        $this->osDoReparo('UX98-COBRAR', $cliente, 320.00, $conserto, $entregue, $variacao);
        $this->osDoReparo('UX98-NOCONSERTO', $cliente, 210.00, $conserto, null, $variacao);
        $this->osDoReparo('UX98-SEMVALOR', $cliente, null, $conserto, $entregue, 0);
    }

    private function osDoReparo(string $serie, int $cliente, ?float $valor, int $inicio, ?int $fim, int $variacao): void
    {
        if (DB::table('repair_job_sheets')->where('business_id', self::BIZ)->where('serial_no', $serie)->exists()) {
            return;
        }
        $modelo = DB::table('repair_device_models')->where('business_id', self::BIZ)->where('name', 'Modelo X1 UX98')->first();
        $os = JobSheet::query()->create([
            'business_id' => self::BIZ, 'location_id' => self::BIZ, 'contact_id' => $cliente,
            'job_sheet_no' => 'OS-' . $serie, 'service_type' => 'carry_in', 'serial_no' => $serie,
            'brand_id' => $modelo?->brand_id, 'device_id' => $modelo?->device_id, 'device_model_id' => $modelo?->id,
            'status_id' => $inicio, 'estimated_cost' => $valor, 'defects' => 'Tela quebrada UX98',
            'parts' => $variacao ? [$variacao => ['variation_id' => $variacao, 'quantity' => 1]] : null,
            'service_staff' => self::USER, 'created_by' => self::USER,
        ]);
        if ($fim !== null) {
            $os->status_id = $fim;
            $os->save();
        }
    }

    private function atendente(): void
    {
        if (! DB::table('users')->where('id', self::USER_ATENDENTE)->exists()) {
            DB::table('users')->insert([
                'id' => self::USER_ATENDENTE, 'user_type' => 'user', 'surname' => 'Sr.',
                'first_name' => 'Artur', 'last_name' => 'Atendente UX98', 'username' => 'ux98_atendente_servicos',
                'email' => 'ux98-atendente-servicos@example.test', 'password' => bcrypt(bin2hex(random_bytes(12))),
                'language' => 'pt', 'business_id' => self::BIZ, 'status' => 'active', 'allow_login' => 1,
            ]);
        }
        $papel = 'AtendenteServicos#' . self::BIZ;
        $roleId = DB::table('roles')->where('name', $papel)->where('guard_name', 'web')->value('id')
            ?: DB::table('roles')->insertGetId(['name' => $papel, 'guard_name' => 'web', 'business_id' => self::BIZ]);
        foreach (self::PERMISSOES_ATENDENTE as $nome) {
            $permId = DB::table('permissions')->where('name', $nome)->where('guard_name', 'web')->value('id')
                ?: DB::table('permissions')->insertGetId(['name' => $nome, 'guard_name' => 'web']);
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permId, 'role_id' => $roleId]);
        }
        DB::table('model_has_roles')->insertOrIgnore([
            'role_id' => $roleId, 'model_type' => User::class, 'model_id' => self::USER_ATENDENTE,
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function contato(string $codigo, string $nome): int
    {
        return (int) (DB::table('contacts')->where('business_id', self::BIZ)->where('contact_id', $codigo)->value('id')
            ?: DB::table('contacts')->insertGetId([
                'business_id' => self::BIZ, 'type' => 'customer', 'name' => $nome, 'contact_id' => $codigo,
                'mobile' => '', 'created_by' => self::USER, 'is_default' => 0, 'is_customer' => 1,
            ]));
    }

    private function produtoComEstoque(string $sku, string $nome, float $preco, float $saldo): int
    {
        $id = DB::table('products')->where('business_id', self::BIZ)->where('sku', $sku)->value('id');
        if ($id) {
            return (int) $id;
        }
        $unidade = DB::table('units')->where('business_id', self::BIZ)->value('id');
        $id = (int) DB::table('products')->insertGetId([
            'name' => $nome, 'business_id' => self::BIZ, 'type' => 'single', 'unit_id' => $unidade, 'sku' => $sku,
            'barcode_type' => 'C128', 'enable_stock' => 1, 'not_for_selling' => 0, 'is_inactive' => 0,
            'tax_type' => 'exclusive', 'created_by' => self::USER,
        ]);
        $grupo = DB::table('product_variations')->insertGetId(['product_id' => $id, 'name' => 'DUMMY', 'is_dummy' => 1]);
        $variacao = DB::table('variations')->insertGetId([
            'name' => 'DUMMY', 'product_id' => $id, 'product_variation_id' => $grupo, 'sub_sku' => $sku,
            'default_purchase_price' => $preco / 2, 'dpp_inc_tax' => $preco / 2, 'profit_percent' => 100,
            'default_sell_price' => $preco, 'sell_price_inc_tax' => $preco,
        ]);
        DB::table('product_locations')->insert(['product_id' => $id, 'location_id' => self::BIZ]);
        DB::table('variation_location_details')->insert([
            'product_id' => $id, 'product_variation_id' => $grupo, 'variation_id' => $variacao,
            'location_id' => self::BIZ, 'qty_available' => $saldo, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }
}
