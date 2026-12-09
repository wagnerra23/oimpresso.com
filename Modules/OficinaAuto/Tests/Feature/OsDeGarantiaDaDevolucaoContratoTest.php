<?php
// @covers-us US-OFICINA-001

declare(strict_types=1);

use App\Contact;
use App\Domain\Fsm\Models\SaleProcessStage;
use App\Domain\Fsm\Services\ExecuteStageActionService;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\OficinaAuto\Database\Seeders\OficinaAutoFsmSeeder;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;
use Modules\OficinaAuto\Entities\Vehicle;
use Modules\OficinaAuto\Services\OsDeGarantiaDaDevolucao;
use Tests\Support\WithSeededTenant;

uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

/**
 * OS de garantia da oficina aberta pela devolução de venda (Devolução V3.2, onda 4, 2026-12-09).
 *
 * Quando a venda devolvida veio de uma OS da oficina, os itens "refazer" viram uma OS NOVA da
 * oficina ligada à original (`garantia_de_id`), na etapa inicial do fluxo — não uma OS da Produção.
 *
 * Contrato:
 *   - abre a OS ligada, com empresa, veículo, cliente e tipo da original, os campos da devolução,
 *     a nota "Retrabalho da devolução ..." e os itens a refazer (valor zero);
 *   - idempotente: a mesma ocorrência devolve a mesma OS, sem duplicar itens;
 *   - Tier 0 (ADR 0093): tenant 98 é o dono, 99 a vítima — a OS de origem, o produto e a OS a
 *     cancelar do 99 são recusados pelo 98, e nada do 99 muda;
 *   - cancelar: só na etapa inicial (vai para a etapa de cancelado, nunca exclui); depois que a OS
 *     anda, recusa com "já começou".
 *
 * As OS andam pelo fluxo de verdade (ExecuteStageActionService); nenhum teste escreve
 * `current_stage_id` na mão. ⚠️ SKIP em SQLite: leia as assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('service_orders', 'current_stage_id')
        || ! Schema::hasColumn('service_orders', 'devolucao_ocorrencia_id')) {
        $this->markTestSkipped('Requer MySQL com o schema UltimatePOS + OficinaAuto (lane oficinaauto-pest).');
    }

    $this->biz = (int) $this->seededTenant()->id;          // 98 — dono
    $this->outra = (int) $this->seededSupportClientTenant()->id; // 99 — vítima
    expect($this->biz)->not->toBe($this->outra);
    session(['user.business_id' => $this->biz, 'business.id' => $this->biz]);
    (new OficinaAutoFsmSeeder())->runForBusiness($this->biz);

    // O gate de pacote é outra regra (OficinaAutoPacoteGateTest): aqui a empresa tem o pacote.
    $fake = \Mockery::mock(\App\Utils\ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === 'oficina_auto_module');
    app()->instance(\App\Utils\ModuleUtil::class, $fake);

    $this->dono = User::factory()->create(['business_id' => $this->biz]);
    $this->operador = $this->usuarioComPermissoes([
        'oficinaauto.access', 'oficinaauto.service_order.view', 'oficinaauto.service_order.update',
    ]);
    $this->contato = (int) Contact::withoutGlobalScopes() // SUPERADMIN: fixture lê contato do tenant 98
        ->where('business_id', $this->biz)->value('id');
    expect($this->contato)->toBeGreaterThan(0);

    $this->servico = app(OsDeGarantiaDaDevolucao::class);
    expect($this->servico->disponivel())->toBeTrue();
});

function ogd_produto(int $biz, int $userId, bool $estoque): int
{
    $agora = now();
    $sku = 'OGD-' . uniqid();
    $unitId = (int) (DB::table('units')->where('business_id', $biz)->value('id')
        ?? DB::table('units')->insertGetId([
            'business_id' => $biz, 'actual_name' => 'Un ' . $sku, 'short_name' => 'un', 'allow_decimal' => 0,
            'created_by' => $userId, 'created_at' => $agora, 'updated_at' => $agora,
        ]));

    return (int) DB::table('products')->insertGetId([
        'business_id' => $biz, 'name' => ($estoque ? 'Peca ' : 'Servico ') . $sku, 'type' => 'single',
        'unit_id' => $unitId, 'sku' => $sku, 'enable_stock' => $estoque ? 1 : 0, 'alert_quantity' => 0,
        'tax_type' => 'exclusive', 'barcode_type' => 'C128',
        'created_by' => $userId, 'created_at' => $agora, 'updated_at' => $agora,
    ]);
}

/** OS de origem (a que gerou a venda devolvida), já concluída e faturada. */
function ogd_origem(int $biz, ?int $contato, int $transactionId): ServiceOrder
{
    $veiculo = Vehicle::withoutGlobalScopes()->create([ // SUPERADMIN: fixture em tenant explícito
        'business_id' => $biz, 'contact_id' => $contato, 'plate' => 'OGD' . random_int(1000, 9999),
        'vehicle_type' => 'caminhao',
    ]);

    return ServiceOrder::withoutGlobalScopes()->create([ // SUPERADMIN: fixture em tenant explícito
        'business_id' => $biz, 'vehicle_id' => $veiculo->id, 'contact_id' => $contato,
        'order_type' => 'mecanica', 'status' => 'entregue', 'transaction_id' => $transactionId,
        'entered_at' => now()->subDays(10), 'completed_at' => now()->subDays(8),
    ]);
}

function ogd_pedido(int $ocorrenciaId, int $origemId, array $itens, int $autor, string $tipo = 'garantia'): array
{
    return [
        'ocorrencia_id' => $ocorrenciaId,
        'ocorrencia_numero' => "DEV-{$ocorrenciaId}",
        'origem_id' => $origemId,
        'tipo' => $tipo,
        'motivo' => 'Vazamento no cilindro depois da troca',
        'itens' => $itens,
        'created_by' => $autor,
    ];
}

function ogd_os(int $id): ServiceOrder
{
    return ServiceOrder::withoutGlobalScopes()->findOrFail($id); // SUPERADMIN: releitura
}

function ogd_etapa(int $id): ?string
{
    $stageId = ogd_os($id)->current_stage_id;

    return $stageId === null ? null : (string) SaleProcessStage::query()->whereKey($stageId)->value('key');
}

function ogd_transacao(): int
{
    // service_orders.transaction_id não tem FK: um número que nenhuma venda de teste usa.
    return 2_000_000_000 + random_int(1, 99_999_999);
}

it('abre a OS de garantia ligada à original, na etapa inicial, com os campos da devolução e os itens', function () {
    $tx = ogd_transacao();
    $origem = ogd_origem($this->biz, $this->contato, $tx);
    $peca = ogd_produto($this->biz, $this->dono->id, true);
    $servico = ogd_produto($this->biz, $this->dono->id, false);
    $ocorrencia = random_int(100_000, 999_999);

    expect($this->servico->daVenda($this->biz, $tx))->toBe((int) $origem->id)
        ->and($this->servico->daVenda($this->outra, $tx))->toBeNull()
        ->and($this->servico->daVenda($this->biz, $tx + 1))->toBeNull();

    $id = $this->servico->abrir($this->biz, ogd_pedido($ocorrencia, (int) $origem->id, [
        ['product_id' => $peca, 'variation_id' => null, 'quantidade' => 2.0, 'descricao' => 'Cilindro hidráulico'],
        ['product_id' => $servico, 'variation_id' => null, 'quantidade' => 1.5, 'descricao' => 'Troca + sangria'],
    ], (int) $this->dono->id));

    $os = ogd_os($id);
    $numeroOrigem = 'OS-' . str_pad((string) $origem->id, 5, '0', STR_PAD_LEFT);
    expect($id)->not->toBe((int) $origem->id)
        ->and((int) $os->business_id)->toBe($this->biz)
        ->and((int) $os->garantia_de_id)->toBe((int) $origem->id)
        ->and((int) $os->vehicle_id)->toBe((int) $origem->vehicle_id)
        ->and((int) $os->contact_id)->toBe($this->contato)
        ->and($os->order_type)->toBe('mecanica')
        ->and($os->status)->toBe('aberta')
        ->and($os->transaction_id)->toBeNull()
        ->and((int) $os->devolucao_ocorrencia_id)->toBe($ocorrencia)
        ->and($os->retrabalho_tipo)->toBe('garantia')
        ->and($os->retrabalho_motivo)->toBe('Vazamento no cilindro depois da troca')
        ->and($os->notes)->toContain("Retrabalho da devolução DEV-{$ocorrencia} (garantia da OS {$numeroOrigem})")
        ->and(ogd_etapa($id))->toBe('recepcao');

    // A original não muda.
    $origemDepois = ogd_os((int) $origem->id);
    expect($origemDepois->status)->toBe('entregue')
        ->and((int) $origemDepois->transaction_id)->toBe($tx)
        ->and($origemDepois->garantia_de_id)->toBeNull();

    // Itens: peça (produto com estoque) e mão de obra (sem estoque), valor zero, nesta empresa.
    $itens = ServiceOrderItem::withoutGlobalScopes() // SUPERADMIN: releitura com tenant explícito
        ->where('business_id', $this->biz)->where('service_order_id', $id)->orderBy('id')->get();
    expect($itens)->toHaveCount(2)
        ->and($itens[0]->tipo)->toBe(ServiceOrderItem::TIPO_PECA)
        ->and((int) $itens[0]->product_id)->toBe($peca)
        ->and((float) $itens[0]->quantidade)->toBe(2.0)
        ->and((float) $itens[0]->valor_total)->toBe(0.0)
        ->and($itens[0]->descricao)->toBe('Cilindro hidráulico')
        ->and($itens[1]->tipo)->toBe(ServiceOrderItem::TIPO_MAO_OBRA)
        ->and((int) $itens[1]->product_id)->toBe($servico)
        ->and((float) $itens[1]->quantidade)->toBe(1.5)
        ->and((float) $itens[1]->valor_total)->toBe(0.0);

    // Veículo livre: a OS nova vira o documento vivo dele, como na criação pela web.
    expect((int) Vehicle::withoutGlobalScopes()->whereKey($origem->vehicle_id)->value('current_rental_id')) // SUPERADMIN: releitura
        ->toBe($id);

    $situacao = $this->servico->situacao($this->biz, $id);
    expect($situacao['id'])->toBe($id)
        ->and($situacao['numero'])->toBe('OS-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT))
        ->and($situacao['situacao'])->toBe('Recepção')
        ->and($situacao['url'])->toContain("/oficina-auto/ordens-servico/{$id}")
        ->and($this->servico->situacao($this->outra, $id))->toBeNull();
});

it('é idempotente: a mesma ocorrência devolve a mesma OS, sem duplicar OS nem itens', function () {
    $origem = ogd_origem($this->biz, $this->contato, ogd_transacao());
    $peca = ogd_produto($this->biz, $this->dono->id, true);
    $ocorrencia = random_int(100_000, 999_999);
    $pedido = ogd_pedido($ocorrencia, (int) $origem->id, [
        ['product_id' => $peca, 'variation_id' => null, 'quantidade' => 1.0, 'descricao' => 'Cilindro'],
    ], (int) $this->dono->id, 'cobravel');

    $primeira = $this->servico->abrir($this->biz, $pedido);
    $segunda = $this->servico->abrir($this->biz, $pedido);

    expect($segunda)->toBe($primeira)
        ->and(ServiceOrder::withoutGlobalScopes() // SUPERADMIN: contagem com tenant explícito
            ->where('business_id', $this->biz)->where('devolucao_ocorrencia_id', $ocorrencia)->count())->toBe(1)
        ->and(ServiceOrderItem::withoutGlobalScopes() // SUPERADMIN: contagem com tenant explícito
            ->where('business_id', $this->biz)->where('service_order_id', $primeira)->count())->toBe(1)
        ->and(ogd_os($primeira)->retrabalho_tipo)->toBe('cobravel');
});

it('Tier 0: o tenant 98 não abre garantia de OS do 99, nem com produto do 99, nem cancela OS do 99', function () {
    // Vítima (99): OS de origem, produto e uma OS de garantia já aberta lá.
    $txVitima = ogd_transacao();
    $origemVitima = ogd_origem($this->outra, null, $txVitima);
    $produtoVitima = ogd_produto($this->outra, $this->dono->id, true);
    $garantiaVitima = ServiceOrder::withoutGlobalScopes()->create([ // SUPERADMIN: fixture em tenant explícito
        'business_id' => $this->outra, 'vehicle_id' => $origemVitima->vehicle_id, 'order_type' => 'mecanica',
        'status' => 'aberta', 'entered_at' => now(), 'garantia_de_id' => $origemVitima->id,
        'devolucao_ocorrencia_id' => random_int(100_000, 999_999), 'retrabalho_tipo' => 'garantia',
    ]);
    $antes = ServiceOrder::withoutGlobalScopes()->where('business_id', $this->outra)->count(); // SUPERADMIN: contagem da vítima

    $peca = ogd_produto($this->biz, $this->dono->id, true);
    $ocorrencia = random_int(100_000, 999_999);

    // Origem do 99 pedida pelo 98.
    expect(fn () => $this->servico->abrir($this->biz, ogd_pedido($ocorrencia, (int) $origemVitima->id, [
        ['product_id' => $peca, 'variation_id' => null, 'quantidade' => 1.0, 'descricao' => 'Cilindro'],
    ], (int) $this->dono->id)))->toThrow(RuntimeException::class, 'não foi encontrada nesta empresa');

    // Origem do 98, mas produto do 99.
    $origem = ogd_origem($this->biz, $this->contato, ogd_transacao());
    expect(fn () => $this->servico->abrir($this->biz, ogd_pedido($ocorrencia, (int) $origem->id, [
        ['product_id' => $produtoVitima, 'variation_id' => null, 'quantidade' => 1.0, 'descricao' => 'Cilindro'],
    ], (int) $this->dono->id)))->toThrow(RuntimeException::class, 'não é desta empresa');

    // Nada foi aberto no 98 com essa ocorrência (a transação desfez tudo).
    expect(ServiceOrder::withoutGlobalScopes() // SUPERADMIN: contagem com tenant explícito
        ->where('business_id', $this->biz)->where('devolucao_ocorrencia_id', $ocorrencia)->count())->toBe(0);

    // OS de garantia do 99: o 98 não cancela, não lê e não acha a venda dela.
    expect(fn () => $this->servico->cancelar($this->biz, (int) $garantiaVitima->id))
        ->toThrow(RuntimeException::class, 'não encontrada nesta empresa');
    expect($this->servico->situacao($this->biz, (int) $garantiaVitima->id))->toBeNull()
        ->and($this->servico->daVenda($this->biz, $txVitima))->toBeNull();

    // A vítima segue intacta.
    $vitimaDepois = ogd_os((int) $garantiaVitima->id);
    expect($vitimaDepois->status)->toBe('aberta')
        ->and($vitimaDepois->deleted_at)->toBeNull()
        ->and(ServiceOrder::withoutGlobalScopes()->where('business_id', $this->outra)->count())->toBe($antes) // SUPERADMIN: contagem da vítima
        ->and(ogd_os((int) $origemVitima->id)->status)->toBe('entregue');
});

it('cancelar na etapa inicial leva a OS para Cancelado sem excluir; repetir não faz nada', function () {
    $origem = ogd_origem($this->biz, $this->contato, ogd_transacao());
    $peca = ogd_produto($this->biz, $this->dono->id, true);
    $id = $this->servico->abrir($this->biz, ogd_pedido(random_int(100_000, 999_999), (int) $origem->id, [
        ['product_id' => $peca, 'variation_id' => null, 'quantidade' => 1.0, 'descricao' => 'Cilindro'],
    ], (int) $this->dono->id));
    expect(ogd_etapa($id))->toBe('recepcao');

    $this->servico->cancelar($this->biz, $id);

    $os = ogd_os($id);
    expect($os->status)->toBe('cancelada')
        ->and($os->deleted_at)->toBeNull()
        ->and(ogd_etapa($id))->toBe('cancelado')
        ->and(DB::table('sale_stage_history')->where('business_id', $this->biz)->where('transaction_id', $id)
            ->where('to_stage_id', $os->current_stage_id)->exists())->toBeTrue()
        ->and(Vehicle::withoutGlobalScopes()->whereKey($origem->vehicle_id)->value('current_rental_id'))->toBeNull() // SUPERADMIN: releitura
        ->and($this->servico->situacao($this->biz, $id)['situacao'])->toBe('Cancelado');

    // Idempotente: já cancelada, nada a fazer.
    $this->servico->cancelar($this->biz, $id);
    expect(ogd_etapa($id))->toBe('cancelado');
});

it('cancelar depois que a OS andou no fluxo é recusado com "já começou", e a OS fica onde está', function () {
    $origem = ogd_origem($this->biz, $this->contato, ogd_transacao());
    $peca = ogd_produto($this->biz, $this->dono->id, true);
    $id = $this->servico->abrir($this->biz, ogd_pedido(random_int(100_000, 999_999), (int) $origem->id, [
        ['product_id' => $peca, 'variation_id' => null, 'quantidade' => 1.0, 'descricao' => 'Cilindro'],
    ], (int) $this->dono->id));

    app(ExecuteStageActionService::class)->execute(ogd_os($id), 'iniciar_diagnostico', $this->operador, []);
    expect(ogd_etapa($id))->toBe('em_diagnostico');

    expect(fn () => $this->servico->cancelar($this->biz, $id))
        ->toThrow(RuntimeException::class, 'já começou');

    $os = ogd_os($id);
    expect(ogd_etapa($id))->toBe('em_diagnostico')
        ->and($os->status)->toBe('aberta')
        ->and($os->deleted_at)->toBeNull();
});
