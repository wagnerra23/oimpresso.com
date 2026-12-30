<?php

// @covers-us US-COM-003

declare(strict_types=1);

use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Services\ExpedicaoDaDevolucaoCompra;
use App\Domain\Devolucao\Services\OcorrenciaDevolucaoCompra;
use App\User;
use App\Utils\TransactionUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\NfeBrasil\Events\NFeAutorizada;
use Modules\NfeBrasil\Models\NfeEmissao;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Onda 7 do roteiro "Devolução V3.2 em produção" — Compras: expedição e conta a pagar.
 * Chave própria COMPRAS_DEVOLUCAO_EXPEDICAO (desligada por padrão; ligada = como abaixo).
 *
 *   Expedição (decisão 1 do Luiz, 2026-12-11): "Emitiu a nota, baixou do estoque." Cada item sai
 *   do local escolhido (ex.: o local "garantia"). Compra com NF-e: concluir só separa, o estoque sai
 *   com a NF-e de devolução AUTORIZADA (estado "expedida") e volta se ela for cancelada. Compra sem
 *   nota: sai ao concluir e já nasce "expedida".
 *   Acerto (Luiz): abater (parcela a receber para o Financeiro agrupar com a parcela a pagar),
 *   receber (o fornecedor devolve o dinheiro: conta a receber) ou crédito com o fornecedor.
 *
 * UCs de tela: PurchaseReturn/Registrar.casos.md (UC-DCREG-12..21) e Index.casos.md (UC-DEVC-16..21).
 *
 * Tenants: 98 (dono) × 99 (vítima). Nunca biz=4.
 *
 * REGRA MESTRE — CONTA À MÃO (independente do código):
 *
 *   compra C do 98: 80 un × 12,50 = 1.000,00, lançada no local L (estoque 50); a mercadoria a
 *   devolver está no local G, "garantia" (estoque 20)
 *   devolução de 16 un do local G: 16 × 12,50 = 200,00
 *     estoque:  G 20 → 4 · L 50 → 50 (o local da compra não muda)
 *     devolvido na linha: 0 → 16
 *   extrato do fornecedor (getLedgerDetails, all_balance_due) = (compras − devoluções) − (pago nas
 *   compras − pago nas devoluções):
 *     abater  (compra a pagar):  (1.000 − 200) − (0 − 0)       =   800
 *             Financeiro: 1.000 a pagar − 200 a receber          =   800  → agrupadas: 800 a pagar
 *     receber (compra paga):     (1.000 − 200) − (1.000 − 0)   =  −200 (o fornecedor deve)
 *             Financeiro: 0 a pagar − 200 a receber              =  −200
 *     crédito (compra a pagar):  (1.000 − 200) − (0 − 200)     = 1.000 ("continua a parcela de 1000")
 *             Financeiro: 1.000 a pagar (sem mudança)            = 1.000 · saldo com o fornecedor 0 → 200
 *
 * Não roda local (proibicoes.md: Pest só no CI). Lane: domain-pest.yml (MySQL, descobre a pasta).
 * Prefixo `dc7` nas funções (o escopo global do Pest é compartilhado).
 */
uses(DatabaseTransactions::class);

const DC7_CNPJ_FORNECEDOR = '11444777000161'; // pii-allowlist (CNPJ fictício de documentação)
const DC7_CNPJ_FORNECEDOR_99 = '99888777000166'; // pii-allowlist (CNPJ fictício de documentação)

function dc7Usuario(int $bizId, array $permissoes): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => 'DC7 Devolucao Compra Expedicao',
        'username' => 'dc7_'.uniqid(),
        'password' => bcrypt('ci'),
        'business_id' => $bizId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $user = User::findOrFail($id);
    foreach ($permissoes as $p) {
        Permission::findOrCreate($p, 'web');
        $user->givePermissionTo($p);
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function dc7Como(object $test, User $user): void
{
    $test->actingAs($user)->withSession([
        'user' => ['id' => $user->id, 'business_id' => (int) $user->business_id],
        'business' => [
            'id' => (int) $user->business_id,
            'date_format' => 'd/m/Y',
            'time_format' => 24,
            'currency_precision' => 2,
            'quantity_precision' => 2,
            'enabled_modules' => [],
            'ref_no_prefixes' => ['purchase_return' => 'DC7', 'purchase_payment' => 'PP7'],
        ],
        'currency' => ['id' => 1, 'thousand_separator' => '.', 'decimal_separator' => ',', 'symbol' => 'R$', 'code' => 'BRL'],
    ]);
    request()->setLaravelSession(app('session')->driver());
    request()->session()->put('user.business_id', (int) $user->business_id);
    request()->session()->put('business.date_format', 'd/m/Y');
}

function dc7Json(): array
{
    return ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
}

function dc7Inertia(): array
{
    $manifest = public_path('build-inertia/manifest.json');

    return [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => file_exists($manifest) ? md5_file($manifest) : '1',
        'X-Requested-With' => 'XMLHttpRequest',
    ];
}

/** Compra recebida com 1 linha. @return array{compra:int, linha:int, fornecedor:int} */
function dc7Compra(int $bizId, int $localId, int $userId, $produto, float $qtd, float $preco, string $cnpj): array
{
    $fornecedor = DB::table('contacts')->insertGetId([
        'business_id' => $bizId, 'type' => 'supplier', 'name' => 'Fornecedor DC7', 'mobile' => '',
        'tax_number' => $cnpj, 'contact_id' => 'DC7-'.uniqid(), 'created_by' => $userId, 'balance' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $total = round($qtd * $preco, 2);
    $compra = DB::table('transactions')->insertGetId([
        'business_id' => $bizId, 'location_id' => $localId, 'created_by' => $userId, 'contact_id' => $fornecedor,
        'type' => 'purchase', 'status' => 'received', 'payment_status' => 'due',
        'ref_no' => 'DC7C-'.uniqid(), 'transaction_date' => now(), 'total_before_tax' => $total,
        'final_total' => $total, 'tax_amount' => 0, 'discount_amount' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $linha = DB::table('purchase_lines')->insertGetId([
        'transaction_id' => $compra, 'product_id' => $produto->productId,
        'variation_id' => $produto->variations[0]['variation_id'], 'quantity' => $qtd,
        'pp_without_discount' => $preco, 'purchase_price' => $preco, 'purchase_price_inc_tax' => $preco,
        'item_tax' => 0, 'quantity_returned' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return ['compra' => $compra, 'linha' => $linha, 'fornecedor' => $fornecedor];
}

/** Lote recebido num local (estoque inicial ou entrada de transferência). Devolve o id da linha. */
function dc7Lote(int $bizId, int $localId, int $userId, $produto, float $qtd, string $tipo): int
{
    $t = DB::table('transactions')->insertGetId([
        'business_id' => $bizId, 'location_id' => $localId, 'created_by' => $userId, 'type' => $tipo, 'status' => 'received',
        'payment_status' => 'paid', 'ref_no' => 'DC7L-'.uniqid(), 'transaction_date' => now()->subDay(),
        'total_before_tax' => $qtd * 10, 'final_total' => $qtd * 10, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return (int) DB::table('purchase_lines')->insertGetId([
        'transaction_id' => $t, 'product_id' => $produto->productId, 'variation_id' => $produto->variations[0]['variation_id'],
        'quantity' => $qtd, 'pp_without_discount' => 10, 'purchase_price' => 10, 'purchase_price_inc_tax' => 10, 'item_tax' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Saldo dos lotes do produto num local: o que a venda e a transferência enxergam (mapPurchaseSell). */
function dc7Lotes(object $t, int $localId): float
{
    return round((float) DB::table('purchase_lines as pl')->join('transactions as tr', 'tr.id', '=', 'pl.transaction_id')
        ->where('tr.business_id', $t->bizId)->where('tr.location_id', $localId)->where('tr.status', 'received')
        ->whereIn('tr.type', ['purchase', 'purchase_transfer', 'opening_stock'])
        ->where('pl.product_id', $t->p->productId)
        ->sum(DB::raw('pl.quantity - pl.quantity_sold - pl.quantity_adjusted - pl.quantity_returned - pl.mfg_quantity_used')), 4);
}

/** Saldo físico e lotes dos dois locais. */
function dc7Saldos(object $t): array
{
    return [
        'G' => EstoqueFixture::currentStock($t->p, 0, $t->locG), 'G_lotes' => dc7Lotes($t, $t->locG),
        'L' => EstoqueFixture::currentStock($t->p, 0, $t->loc), 'L_lotes' => dc7Lotes($t, $t->loc),
    ];
}

/** Vende `$qtd` no local da compra, casando com os lotes como a venda de verdade (recusa se faltar lote). */
function dc7VenderEmL(object $t, float $qtd): void
{
    $v = EstoqueFixture::saleWithLine($t->p, 0, $t->loc, $qtd);
    app(TransactionUtil::class)->mapPurchaseSell(
        ['id' => $t->bizId, 'accounting_method' => 'fifo', 'location_id' => $t->loc, 'pos_settings' => null],
        \App\TransactionSellLine::where('id', $v['sell_line_id'])->get(),
        'purchase',
        false
    );
    EstoqueFixture::setStock($t->p, 0, $t->loc, EstoqueFixture::currentStock($t->p, 0, $t->loc) - $qtd);
}

/** Põe desconto no total da compra (e imposto), com o total que a tela de compra gravaria. */
function dc7Desconto(object $t, string $tipo, float $desconto, float $total, ?int $impostoId = null): void
{
    DB::table('transactions')->where('id', $t->c['compra'])->update([
        'discount_type' => $tipo, 'discount_amount' => $desconto, 'final_total' => $total, 'tax_id' => $impostoId,
    ]);
}

/** Frete 60, IPI 50 e ST 40 lançados na compra (150 a mais no total). */
function dc7Acrescimos(object $t, float $total): void
{
    DB::table('transactions')->where('id', $t->c['compra'])->update([
        'shipping_charges' => 60, 'additional_expense_key_1' => 'IPI', 'additional_expense_value_1' => 50,
        'additional_expense_key_2' => 'ICMS-ST', 'additional_expense_value_2' => 40, 'final_total' => $total,
    ]);
}

function dc7Chave(string $cnpjFornecedor, int $numero): string
{
    return '42'.'2612'.$cnpjFornecedor.'55'.'001'.str_pad((string) $numero, 9, '0', STR_PAD_LEFT).'1'.'12345678'.'0';
}

/** A parcela a pagar da compra no Financeiro (o que o TituloAutoService grava para a compra a prazo). */
function dc7ParcelaDaCompra(object $t, float $valor): int
{
    return (int) DB::table('fin_titulos')->insertGetId([
        'business_id' => $t->bizId,
        'numero' => 'DC7P-'.substr(uniqid(), -8),
        'tipo' => 'pagar',
        'status' => 'aberto',
        'cliente_id' => $t->c['fornecedor'],
        'valor_total' => $valor,
        'valor_aberto' => $valor,
        'moeda' => 'BRL',
        'emissao' => Carbon::today()->toDateString(),
        'vencimento' => Carbon::today()->addDays(30)->toDateString(),
        'competencia_mes' => Carbon::today()->format('Y-m'),
        'origem' => 'compra',
        'origem_id' => $t->c['compra'],
        'created_by' => $t->usuario->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/** A compra já foi paga no caixa (o fornecedor recebeu os 1.000,00). */
function dc7CompraPaga(object $t): void
{
    DB::table('transactions')->where('id', $t->c['compra'])->update(['payment_status' => 'paid']);
    DB::table('transaction_payments')->insert([
        'business_id' => $t->bizId, 'transaction_id' => $t->c['compra'], 'amount' => 1000, 'method' => 'cash',
        'is_return' => 0, 'paid_on' => now(), 'created_by' => $t->usuario->id, 'payment_for' => $t->c['fornecedor'],
        'payment_ref_no' => 'DC7PG-'.uniqid(), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** O título da devolução no Financeiro (parcela a receber da ocorrência). */
function dc7TituloDaOcorrencia(object $t, int $ocorrenciaId): ?object
{
    return DB::table('fin_titulos')->where('business_id', $t->bizId)->where('origem_chave', 'devolucao_compra:'.$ocorrenciaId)->first();
}

/** O que o fornecedor deve, pelo Financeiro: a pagar em aberto − a receber em aberto (cancelados fora). */
function dc7Financeiro(object $t): float
{
    $soma = fn (string $tipo) => (float) DB::table('fin_titulos')
        ->where('business_id', $t->bizId)->where('cliente_id', $t->c['fornecedor'])->where('tipo', $tipo)
        ->whereNull('deleted_at')->where('status', '!=', 'cancelado')->sum('valor_aberto');

    return round($soma('pagar') - $soma('receber'), 2);
}

/** O que o fornecedor deve, pelo extrato do contato (a conta do core, que já desconta a devolução). */
function dc7Extrato(object $t): float
{
    $r = app(TransactionUtil::class)->getLedgerDetails(
        $t->c['fornecedor'],
        Carbon::today()->subDays(30)->toDateString(),
        Carbon::today()->addDays(30)->toDateString()
    );

    return round((float) $r['all_balance_due'], 2);
}

function dc7Retrato(object $t): array
{
    return [
        'G' => EstoqueFixture::currentStock($t->p, 0, $t->locG),
        'L' => EstoqueFixture::currentStock($t->p, 0, $t->loc),
        'devolvido' => round((float) DB::table('purchase_lines')->where('id', $t->c['linha'])->value('quantity_returned'), 4),
        'saldo_fornecedor' => round((float) DB::table('contacts')->where('id', $t->c['fornecedor'])->value('balance'), 2),
    ];
}

function dc7Vitima(object $t): array
{
    return [
        'estoque' => EstoqueFixture::currentStock($t->r, 0, $t->locOutro),
        'devolvido' => (float) DB::table('purchase_lines')->where('id', $t->cOutro['linha'])->value('quantity_returned'),
        'ocorrencia' => (array) DB::table('devolucao_ocorrencias')->where('id', $t->ocOutro)->first(['estado', 'expedicao', 'expedida_em', 'financeiro_opcao']),
        'titulos' => DB::table('fin_titulos')->where('business_id', $t->outroBizId)->count(),
        'saldo_fornecedor' => (float) DB::table('contacts')->where('id', $t->cOutro['fornecedor'])->value('balance'),
    ];
}

function dc7Ocorrencia(int $id): DevolucaoOcorrencia
{
    return DevolucaoOcorrencia::withoutGlobalScopes()->findOrFail($id);
}

/** Conclui uma devolução de `$qtd` un saindo do local G, com o acerto pedido. */
function dc7Concluir(object $t, float $qtd, ?array $financeiro = null, ?int $local = null): \Illuminate\Testing\TestResponse
{
    $corpo = [
        'itens' => [['purchase_line_id' => $t->c['linha'], 'quantidade' => $qtd]],
        'locais' => [(string) $t->c['linha'] => $local ?? $t->locG],
    ];
    if ($financeiro !== null) {
        $corpo['financeiro'] = $financeiro;
    }

    return $t->withHeaders(dc7Json())->post("/purchase-return/compra/{$t->c['compra']}/concluir", $corpo);
}

function dc7Cancelar(object $t, int $ocorrenciaId): \Illuminate\Testing\TestResponse
{
    return $t->withHeaders(dc7Json())->post("/purchase-return/ocorrencia/{$ocorrenciaId}/cancelar", ['motivo' => 'Teste da onda 7']);
}

function dc7Gaveta(object $t, int $ocorrenciaId): array
{
    return (array) $t->withHeaders(dc7Inertia())->get("/purchase-return?ver={$ocorrenciaId}")->assertOk()->json('props.detalhe');
}

/** NF-e de devolução de compra da ocorrência (o que o emissor gravaria). */
function dc7Nota(object $t, int $ocorrenciaId, string $status, ?int $bizId = null): NfeEmissao
{
    $empresa = $bizId ?? $t->bizId;
    // São 900 números para muitas notas: sorteia de novo quando o número já saiu, em vez de cair na chave única.
    do {
        $numero = random_int(995000, 995899);
    } while (DB::table('nfe_emissoes')->where(['business_id' => $empresa, 'modelo' => '55', 'serie' => '1', 'numero' => $numero])->exists());

    return NfeEmissao::create([
        'business_id' => $empresa, 'modelo' => '55', 'serie' => '1', 'numero' => $numero, 'status' => $status, 'valor_total' => 200,
        'metadata' => ['devolucao' => ['area' => 'compra', 'ocorrencia_id' => $ocorrenciaId, 'compra_id' => $t->c['compra'], 'linhas' => [$t->c['linha'] => 16.0], 'itens' => [1 => 16.0]]],
    ]);
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente — roda na lane MySQL (domain-pest).');
    }
    foreach (['devolucao_ocorrencias', 'devolucao_ocorrencia_itens', 'purchase_lines', 'users', 'nfe_emissoes', 'nfe_dfe_recebidos'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $this->markTestSkipped("Tabela {$tabela} ausente — roda na lane MySQL com as migrations.");
        }
    }
    if (! Schema::hasColumn('devolucao_ocorrencias', 'expedicao') || ! Schema::hasColumn('transactions', 'chave_entrada')) {
        $this->markTestSkipped('Colunas da onda 7 ausentes — roda na lane MySQL com as migrations.');
    }

    config([
        'feature-flags.forced_on' => 'useV2ComprasDevolucoes',
        'nfebrasil.entrada_xml_enabled' => false,
        'compras.devolucao_expedicao' => true,
        'compras.devolucao_expedicao_business_ids' => [],
        // Sem a NF-e de devolução de compra: toda compra vai pelo "sem nota" (sai ao concluir).
        'fiscal.devolucao_compra' => false,
        'fiscal.devolucao_compra_business_ids' => [],
    ]);

    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBizId = (int) $this->seededSupportClientTenant()->id;
    // PRÉ-CONDIÇÃO: duas empresas DISTINTAS (senão o [T0] é tautológico).
    expect($this->outroBizId)->not->toBe($this->bizId);
    DB::table('business')->where('id', $this->bizId)->update(['transaction_edit_days' => null]);

    $this->usuario = dc7Usuario($this->bizId, ['purchase.view', 'purchase.update', 'purchase.delete', 'access_all_locations']);

    // ── tenant 98: local da compra (L, 50) e local "garantia" (G, 20) ──
    $this->loc = EstoqueFixture::locationId($this->bizId, '-DC7');
    $this->locG = EstoqueFixture::locationId($this->bizId, '-DC7-GARANTIA');
    expect($this->locG)->not->toBe($this->loc);
    $this->p = EstoqueFixture::singleProduct($this->bizId);
    EstoqueFixture::setStock($this->p, 0, $this->loc, 50.0);
    EstoqueFixture::setStock($this->p, 0, $this->locG, 20.0);
    // A mercadoria de G tem lote (entrada): sem ele nenhuma saída de estoque do sistema é aceita.
    $this->loteG = dc7Lote($this->bizId, $this->locG, (int) $this->usuario->id, $this->p, 20.0, 'opening_stock');
    $this->c = dc7Compra($this->bizId, $this->loc, (int) $this->usuario->id, $this->p, 80.0, 12.50, DC7_CNPJ_FORNECEDOR);

    // ── tenant 99 (vítima): compra com nota e uma ocorrência "a expedir" pela NF-e ──
    $this->locOutro = EstoqueFixture::locationId($this->outroBizId, '-DC7');
    $this->r = EstoqueFixture::singleProduct($this->outroBizId);
    EstoqueFixture::setStock($this->r, 0, $this->locOutro, 9.0);
    $this->cOutro = dc7Compra($this->outroBizId, $this->locOutro, EstoqueFixture::userId($this->outroBizId), $this->r, 3.0, 40.00, DC7_CNPJ_FORNECEDOR_99);
    DB::table('transactions')->where('id', $this->cOutro['compra'])->update(['chave_entrada' => dc7Chave(DC7_CNPJ_FORNECEDOR_99, random_int(100000, 499999))]);

    dc7Como($this, $this->usuario);
    $this->ocOutro = (int) app(OcorrenciaDevolucaoCompra::class)->salvarRascunho(
        $this->outroBizId,
        $this->cOutro['compra'],
        [['purchase_line_id' => $this->cOutro['linha'], 'quantidade' => 1]],
        ['created_by' => EstoqueFixture::userId($this->outroBizId)]
    )->id;
    // Como se tivesse sido concluída com a nota: conta no acumulado, estoque ainda não saiu.
    DB::table('devolucao_ocorrencias')->where('id', $this->ocOutro)->update([
        'estado' => 'concluida', 'expedicao' => 'nota', 'expedida_em' => null, 'efetivada_em' => now(),
    ]);

    // ANTES — medido, não assumido.
    $this->antes = ['G' => 20.0, 'L' => 50.0, 'devolvido' => 0.0, 'saldo_fornecedor' => 0.0];
    expect(dc7Retrato($this))->toBe($this->antes);
    $this->vitima = dc7Vitima($this);
});

// ── Expedição ─────────────────────────────────────────────────────────────────────────────────

it('UC-DCREG-12 · [V0][E0] compra sem nota: cada item sai do local escolhido ao concluir, e a devolução já nasce expedida', function () {
    // A tela de registro traz os locais e o modo (sem nota).
    $tela = $this->withHeaders(dc7Inertia())->get("/purchase-return/compra/{$this->c['compra']}")->assertOk()->json('props.expedicao');
    expect($tela['modo'])->toBe('conclusao')
        ->and($tela['local_padrao'])->toBe($this->loc)
        ->and(collect($tela['locais'])->pluck('id')->all())->toContain($this->locG);

    $r = dc7Concluir($this, 16)->assertOk();
    $id = (int) $r->json('ocorrencia.id');

    // Conta à mão: G 20 → 4, L 50 → 50, devolvido 16, devolução 200,00.
    expect($r->json('ocorrencia.estado'))->toBe('expedida')
        ->and($r->json('ocorrencia.total'))->toEqual(200)
        ->and(dc7Retrato($this))->toBe(['G' => 4.0, 'L' => 50.0, 'devolvido' => 16.0, 'saldo_fornecedor' => 0.0]);
    $o = dc7Ocorrencia($id);
    expect($o->expedicao)->toBe('conclusao')
        ->and($o->expedida_em)->not->toBeNull()
        ->and((int) DB::table('devolucao_ocorrencia_itens')->where('ocorrencia_id', $id)->value('destino_location_id'))->toBe($this->locG)
        // Sem escolha de acerto: o Financeiro fica como antes.
        ->and($o->financeiro_opcao)->toBeNull();

    // A gaveta diz de onde saiu e quando.
    $g = dc7Gaveta($this, $id);
    expect($g['estado'])->toBe('expedida')
        ->and($g['expedicao']['modo'])->toBe('conclusao')
        ->and($g['expedicao']['saiu'])->toBeTrue()
        ->and($g['expedicao']['locais'])->toBe(['EST-FIX-LOC-DC7-GARANTIA'])
        ->and($g['itens'][0]['local_saida'])->toBe('EST-FIX-LOC-DC7-GARANTIA');

    // Cancelar devolve ao local de onde saiu: volta ao ANTES.
    dc7Cancelar($this, $id)->assertOk();
    expect(dc7Retrato($this))->toBe($this->antes);

    expect(dc7Vitima($this))->toBe($this->vitima);
});

it('UC-DCREG-12 · [T0] local de saída de outra empresa é recusado e nada muda; chave desligada = como na onda 5', function () {
    $r = dc7Concluir($this, 16, null, $this->locOutro)->assertStatus(422);
    expect($r->json('mensagem'))->toBe('O local de saída escolhido não é desta empresa.')
        ->and(dc7Retrato($this))->toBe($this->antes)
        ->and(DevolucaoOcorrencia::withoutGlobalScopes()->where('business_id', $this->bizId)->where('origem_transaction_id', $this->c['compra'])->count())->toBe(0);
    expect(dc7Vitima($this))->toBe($this->vitima);

    // Chave desligada: o local pedido é ignorado e o estoque sai do local da compra ao concluir.
    config(['compras.devolucao_expedicao' => false]);
    expect($this->withHeaders(dc7Inertia())->get("/purchase-return/compra/{$this->c['compra']}")->assertOk()->json('props.expedicao'))->toBeNull();
    $a = dc7Concluir($this, 16, ['opcao' => 'credito'])->assertOk();
    expect($a->json('ocorrencia.estado'))->toBe('concluida')
        ->and(dc7Retrato($this))->toBe(['G' => 20.0, 'L' => 34.0, 'devolvido' => 16.0, 'saldo_fornecedor' => 0.0]);
    $o = dc7Ocorrencia((int) $a->json('ocorrencia.id'));
    expect($o->expedicao)->toBeNull()->and($o->financeiro_opcao)->toBeNull();

    // Ligada só para outra empresa: o 98 continua como na onda 5.
    config(['compras.devolucao_expedicao' => true, 'compras.devolucao_expedicao_business_ids' => [$this->outroBizId]]);
    expect(ExpedicaoDaDevolucaoCompra::ligadaPara($this->bizId))->toBeFalse()
        ->and(ExpedicaoDaDevolucaoCompra::ligadaPara($this->outroBizId))->toBeTrue();
});

it('UC-DEVC-16 · [V0][E0] compra com NF-e: concluir separa, o estoque sai com a nota autorizada e volta com a nota cancelada', function () {
    config(['fiscal.devolucao_compra' => true]);
    DB::table('transactions')->where('id', $this->c['compra'])->update(['chave_entrada' => dc7Chave(DC7_CNPJ_FORNECEDOR, random_int(500000, 899999))]);
    expect($this->withHeaders(dc7Inertia())->get("/purchase-return/compra/{$this->c['compra']}")->assertOk()->json('props.expedicao.modo'))->toBe('nota');

    $r = dc7Concluir($this, 16)->assertOk();
    $id = (int) $r->json('ocorrencia.id');
    $expedir = app(ExpedicaoDaDevolucaoCompra::class);

    // Concluída e a expedir: o saldo da compra já conta (16), o estoque ainda não saiu.
    expect($r->json('ocorrencia.estado'))->toBe('concluida')
        ->and(dc7Retrato($this))->toBe(['G' => 20.0, 'L' => 50.0, 'devolvido' => 16.0, 'saldo_fornecedor' => 0.0])
        ->and(dc7Ocorrencia($id)->expedicao)->toBe('nota')
        ->and(dc7Gaveta($this, $id)['expedicao'])->toMatchArray(['modo' => 'nota', 'saiu' => false]);

    // Nota a caminho (ainda não autorizada): nada sai.
    $nota = dc7Nota($this, $id, 'enviando');
    expect($expedir->sincronizar($this->bizId, $id))->toBeNull()
        ->and(dc7Retrato($this)['G'])->toBe(20.0);

    // Autorizada (o evento da SEFAZ): sai do local G. G 20 → 4.
    $nota->update(['status' => 'autorizada']);
    event(new NFeAutorizada($nota->fresh()));
    $o = dc7Ocorrencia($id);
    expect(dc7Retrato($this))->toBe(['G' => 4.0, 'L' => 50.0, 'devolvido' => 16.0, 'saldo_fornecedor' => 0.0])
        ->and($o->estado)->toBe('expedida')
        ->and($o->expedida_em)->not->toBeNull()
        // Idempotente: de novo não tira de novo.
        ->and($expedir->sincronizar($this->bizId, $id))->toBeNull()
        ->and(dc7Retrato($this)['G'])->toBe(4.0);

    // Cancelada por outro caminho: ao abrir a gaveta o estoque volta e a devolução fica a expedir.
    $nota->update(['status' => 'cancelada']);
    $g = dc7Gaveta($this, $id);
    expect(dc7Retrato($this))->toBe(['G' => 20.0, 'L' => 50.0, 'devolvido' => 16.0, 'saldo_fornecedor' => 0.0])
        ->and($g['estado'])->toBe('concluida')
        ->and($g['expedicao']['saiu'])->toBeFalse()
        ->and(dc7Ocorrencia($id)->expedida_em)->toBeNull();

    // Outra nota autorizada e cancelada: 'saiu' e 'voltou' pela função.
    $nova = dc7Nota($this, $id, 'autorizada');
    expect($expedir->sincronizar($this->bizId, $id))->toBe('saiu')->and(dc7Retrato($this)['G'])->toBe(4.0);
    $nova->update(['status' => 'cancelada']);
    expect($expedir->sincronizar($this->bizId, $id))->toBe('voltou')->and(dc7Retrato($this)['G'])->toBe(20.0);

    // Cancelar a devolução sem nota valendo: o estoque não sai de novo (não tinha saído) e o saldo volta.
    dc7Cancelar($this, $id)->assertOk();
    expect(dc7Retrato($this))->toBe($this->antes);

    expect(dc7Vitima($this))->toBe($this->vitima);
});

it('UC-DEVC-16 · [T0] a nota autorizada não tira estoque de ocorrência de outra empresa', function () {
    config(['fiscal.devolucao_compra' => true]);
    $expedir = app(ExpedicaoDaDevolucaoCompra::class);

    // A ocorrência do 99 (a expedir pela nota) pedida pelo 98: não é achada.
    expect($expedir->sincronizar($this->bizId, $this->ocOutro))->toBeNull();

    // Uma nota do 98 que aponta para a ocorrência do 99: o evento não mexe no 99.
    event(new NFeAutorizada(dc7Nota($this, $this->ocOutro, 'autorizada')));
    // E a gaveta do 98 não abre a ocorrência do 99 (nem acerta o estoque dela).
    expect($this->withHeaders(dc7Inertia())->get("/purchase-return?estado=todas&ver={$this->ocOutro}")->assertOk()->json('props.detalhe'))->toBeNull();

    expect(dc7Vitima($this))->toBe($this->vitima);
});

// ── Acerto no Financeiro ──────────────────────────────────────────────────────────────────────

it('UC-DCREG-13 · [V0] abater: parcela a receber de 200,00 para agrupar com a de 1.000,00; extrato 800 = Financeiro 800', function () {
    if (! \App\Domain\Devolucao\Services\FinanceiroDaDevolucaoCompra::temFinanceiro()) {
        $this->markTestSkipped('Módulo Financeiro ausente — roda na lane MySQL com as migrations.');
    }
    $parcela = dc7ParcelaDaCompra($this, 1000.0);
    // ANTES: o fornecedor recebe 1.000,00 pelos dois lados.
    expect(dc7Extrato($this))->toBe(1000.0)->and(dc7Financeiro($this))->toBe(1000.0);

    // A tela oferece abater (padrão) mostrando a parcela da compra.
    $fin = $this->withHeaders(dc7Inertia())->get("/purchase-return/compra/{$this->c['compra']}")->assertOk()->json('props.expedicao.financeiro');
    expect($fin['padrao'])->toBe('abater')
        ->and((float) $fin['em_aberto'])->toBe(1000.0)
        ->and($fin['parcelas'][0]['titulo_id'])->toBe($parcela);

    $a = dc7Concluir($this, 16, ['opcao' => 'abater'])->assertOk();
    $idA = (int) $a->json('ocorrencia.id');
    $t = dc7TituloDaOcorrencia($this, $idA);

    // Conta à mão: parcela a receber 200,00 hoje, compensação; a parcela da compra continua 1.000,00.
    expect($t->tipo)->toBe('receber')
        ->and((float) $t->valor_total)->toBe(200.0)
        ->and((float) $t->valor_aberto)->toBe(200.0)
        ->and((int) $t->cliente_id)->toBe($this->c['fornecedor'])
        ->and(substr((string) $t->vencimento, 0, 10))->toBe(Carbon::today()->toDateString())
        ->and($t->forma_pagamento)->toBe('compensacao')
        ->and((float) DB::table('fin_titulos')->where('id', $parcela)->value('valor_aberto'))->toBe(1000.0)
        // A devolução não ganha pagamento: a verdade é a parcela.
        ->and(DB::table('transaction_payments as tp')->join('transactions as t', 't.id', '=', 'tp.transaction_id')
            ->where('t.business_id', $this->bizId)->where('t.type', 'purchase_return')->where('t.contact_id', $this->c['fornecedor'])->count())->toBe(0)
        ->and(dc7Retrato($this))->toBe(['G' => 4.0, 'L' => 50.0, 'devolvido' => 16.0, 'saldo_fornecedor' => 0.0]);
    // Uma só verdade: (1.000 − 200) − 0 = 800 = 1.000 − 200.
    expect(dc7Extrato($this))->toBe(800.0)->and(dc7Financeiro($this))->toBe(800.0);

    $g = dc7Gaveta($this, $idA);
    expect($g['financeiro']['opcao'])->toBe('abater')
        ->and($g['financeiro']['titulo']['id'])->toBe((int) $t->id)
        ->and($g['financeiro']['agrupar_com'])->toBe([(string) DB::table('fin_titulos')->where('id', $parcela)->value('numero')]);

    // Cancelar antes de agrupar: a parcela a receber é cancelada e tudo volta ao ANTES.
    dc7Cancelar($this, $idA)->assertOk();
    expect(DB::table('fin_titulos')->where('id', $t->id)->value('status'))->toBe('cancelado')
        ->and(dc7Retrato($this))->toBe($this->antes)
        ->and(dc7Extrato($this))->toBe(1000.0)
        ->and(dc7Financeiro($this))->toBe(1000.0);

    // De novo, agora agrupando no Financeiro: 200 − 1.000 = −800 → uma parcela de 800,00 a pagar.
    if (! \Modules\Financeiro\Services\AgrupamentoDeTitulos::disponivel()) {
        return;
    }
    $idB = (int) dc7Concluir($this, 16, ['opcao' => 'abater'])->assertOk()->json('ocorrencia.id');
    $tb = dc7TituloDaOcorrencia($this, $idB);
    $grupo = app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)->agrupar($this->bizId, [$parcela, (int) $tb->id], (int) $this->usuario->id);
    $novo = DB::table('fin_titulos')->where('id', $grupo['titulo_id'])->first();
    expect((float) $grupo['saldo'])->toBe(-800.0)
        ->and($novo->tipo)->toBe('pagar')
        ->and((float) $novo->valor_aberto)->toBe(800.0)
        ->and(dc7Extrato($this))->toBe(800.0)
        ->and(dc7Financeiro($this))->toBe(800.0)
        ->and(dc7Gaveta($this, $idB)['financeiro']['agrupamento']['numero'])->toBe($grupo['numero']);

    // A devolução tem linha própria no extrato: a parte da compra que ela cobriu não desconta de novo (UC-SH-21). Na
    // linha da compra, que não mostra a devolução, os 200,00 contam.
    $pago = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class);
    $compra = fn () => \App\Transaction::where('transactions.type', 'purchase')->where('transactions.contact_id', $this->c['fornecedor']);
    expect($pago->recebidoSoNoFinanceiro($this->bizId, $compra()))->toBe(0.0)
        ->and($pago->recebidoSoNoFinanceiro($this->bizId, $compra(), true))->toBe(200.0)
        ->and((float) app(TransactionUtil::class)->getContactDue($this->c['fornecedor'], $this->bizId))->toBe(800.0);

    // Agrupada, a devolução não cancela: o Financeiro desfaz o agrupamento antes. Nada muda.
    $antes = [dc7Retrato($this), dc7Extrato($this), dc7Financeiro($this)];
    expect(dc7Cancelar($this, $idB)->assertStatus(422)->json('mensagem'))->toContain('desfaça o agrupamento no Financeiro antes');
    expect([dc7Retrato($this), dc7Extrato($this), dc7Financeiro($this)])->toBe($antes)
        ->and(dc7Ocorrencia($idB)->estado)->toBe('expedida');

    expect(dc7Vitima($this))->toBe($this->vitima);
});

it('UC-DCREG-14 · [V0] receber: compra paga, o fornecedor devolve 200,00 por PIX; extrato −200 = Financeiro −200', function () {
    if (! \App\Domain\Devolucao\Services\FinanceiroDaDevolucaoCompra::temFinanceiro()) {
        $this->markTestSkipped('Módulo Financeiro ausente — roda na lane MySQL com as migrations.');
    }
    dc7CompraPaga($this);
    expect(dc7Extrato($this))->toBe(0.0)->and(dc7Financeiro($this))->toBe(0.0);

    // Sem parcela a pagar em aberto não há o que abater; a conta a receber exige forma e vencimento.
    expect(dc7Concluir($this, 16, ['opcao' => 'abater'])->assertStatus(422)->json('mensagem'))
        ->toBe('A compra não tem parcela a pagar em aberto no Financeiro.');
    expect(dc7Concluir($this, 16, ['opcao' => 'receber', 'vencimento' => Carbon::today()->toDateString()])->assertStatus(422)->json('mensagem'))
        ->toBe('Escolha a forma em que o fornecedor vai devolver o dinheiro.');
    expect(dc7Concluir($this, 16, ['opcao' => 'receber', 'forma' => 'pix', 'vencimento' => Carbon::yesterday()->toDateString()])->assertStatus(422)->json('mensagem'))
        ->toBe('O vencimento da conta a receber tem de ser hoje ou depois.');
    expect(dc7Retrato($this))->toBe($this->antes);

    $venc = Carbon::today()->addDays(5)->toDateString();
    $id = (int) dc7Concluir($this, 16, ['opcao' => 'receber', 'forma' => 'pix', 'vencimento' => $venc])->assertOk()->json('ocorrencia.id');
    $t = dc7TituloDaOcorrencia($this, $id);
    expect($t->tipo)->toBe('receber')
        ->and((float) $t->valor_aberto)->toBe(200.0)
        ->and(substr((string) $t->vencimento, 0, 10))->toBe($venc)
        ->and($t->forma_pagamento)->toBe('pix')
        ->and(dc7Retrato($this))->toBe(['G' => 4.0, 'L' => 50.0, 'devolvido' => 16.0, 'saldo_fornecedor' => 0.0]);
    // Uma só verdade: (1.000 − 200) − 1.000 = −200 = 0 − 200.
    expect(dc7Extrato($this))->toBe(-200.0)->and(dc7Financeiro($this))->toBe(-200.0);
    expect(dc7Gaveta($this, $id)['financeiro'])->toMatchArray(['opcao' => 'receber', 'forma' => 'PIX', 'vencimento' => $venc]);

    // Cancelar: a conta a receber é cancelada e volta ao ANTES.
    dc7Cancelar($this, $id)->assertOk();
    expect(DB::table('fin_titulos')->where('id', $t->id)->value('status'))->toBe('cancelado')
        ->and(dc7Retrato($this))->toBe($this->antes)
        ->and(dc7Extrato($this))->toBe(0.0)
        ->and(dc7Financeiro($this))->toBe(0.0);

    expect(dc7Vitima($this))->toBe($this->vitima);
});

it('UC-DCREG-15 · [V0] crédito: o saldo com o fornecedor vai de 0 a 200,00 e a parcela de 1.000,00 continua; extrato 1.000 = Financeiro 1.000', function () {
    $parcela = Schema::hasTable('fin_titulos') ? dc7ParcelaDaCompra($this, 1000.0) : null;

    $id = (int) dc7Concluir($this, 16, ['opcao' => 'credito'])->assertOk()->json('ocorrencia.id');
    $o = dc7Ocorrencia($id);
    $pagamento = DB::table('transaction_payments')->where('id', $o->financeiro_pagamento_id)->first();

    expect($pagamento->method)->toBe('advance')
        ->and((float) $pagamento->amount)->toBe(200.0)
        ->and($pagamento->transaction_no)->toBe('CF-'.$o->numero)
        ->and((int) $pagamento->payment_for)->toBe($this->c['fornecedor'])
        ->and(DB::table('transactions')->where('id', $pagamento->transaction_id)->value('type'))->toBe('purchase_return')
        ->and(dc7Retrato($this))->toBe(['G' => 4.0, 'L' => 50.0, 'devolvido' => 16.0, 'saldo_fornecedor' => 200.0]);
    // "Terei que pagar, então continua a parcela de 1000": (1.000 − 200) − (0 − 200) = 1.000.
    expect(dc7Extrato($this))->toBe(1000.0);
    if ($parcela !== null) {
        expect((float) DB::table('fin_titulos')->where('id', $parcela)->value('valor_aberto'))->toBe(1000.0)
            ->and(dc7Financeiro($this))->toBe(1000.0)
            ->and(dc7TituloDaOcorrencia($this, $id))->toBeNull();
    }
    expect(dc7Gaveta($this, $id)['financeiro'])->toMatchArray(['opcao' => 'credito', 'valor' => 200.0, 'titulo' => null]);

    // O crédito já foi usado (saldo 50): a devolução não cancela e nada muda.
    DB::table('contacts')->where('id', $this->c['fornecedor'])->update(['balance' => 50]);
    expect(dc7Cancelar($this, $id)->assertStatus(422)->json('mensagem'))->toContain('o crédito que ela deu com o fornecedor já foi usado');
    expect(DB::table('transaction_payments')->where('id', $pagamento->id)->exists())->toBeTrue()
        ->and(dc7Retrato($this))->toBe(['G' => 4.0, 'L' => 50.0, 'devolvido' => 16.0, 'saldo_fornecedor' => 50.0]);

    // Com o crédito inteiro: cancelar tira o crédito e volta ao ANTES.
    DB::table('contacts')->where('id', $this->c['fornecedor'])->update(['balance' => 200]);
    dc7Cancelar($this, $id)->assertOk();
    expect(DB::table('transaction_payments')->where('id', $pagamento->id)->exists())->toBeFalse()
        ->and(dc7Retrato($this))->toBe($this->antes)
        ->and(dc7Extrato($this))->toBe(1000.0);

    expect(dc7Vitima($this))->toBe($this->vitima);
});

it('UC-DEVC-17 · a gaveta mostra o acerto e o cancelamento que desfaz; sem escolha, a devolução segue como antes', function () {
    $id = (int) dc7Concluir($this, 16, ['opcao' => 'credito'])->assertOk()->json('ocorrencia.id');
    $g = dc7Gaveta($this, $id);
    expect($g['financeiro']['rotulo'])->toBe('Crédito com o fornecedor')
        ->and($g['financeiro']['aplicada'])->toBeTrue()
        ->and($g['financeiro']['desfeita'])->toBeFalse()
        ->and($g['financeiro']['valor_texto'])->toContain('200,00');

    dc7Cancelar($this, $id)->assertOk();
    $g = dc7Gaveta($this, $id);
    expect($g['estado'])->toBe('cancelada')
        ->and($g['financeiro']['desfeita'])->toBeTrue()
        ->and($g['expedicao']['cancelada'])->toBeTrue()
        ->and($g['expedicao']['texto'])->toContain('voltou ao estoque');

    // Opção que não existe: recusada pela validação, nada muda.
    dc7Concluir($this, 16, ['opcao' => 'vale'])->assertStatus(422);
    expect(dc7Retrato($this))->toBe($this->antes);

    // Compra com NF-e, cancelada antes de a nota sair: a gaveta não diz que a mercadoria voltou.
    dc7ComNota($this);
    $id = (int) dc7Concluir($this, 16, ['opcao' => 'credito'])->assertOk()->json('ocorrencia.id');
    expect(dc7Gaveta($this, $id)['expedicao'])->toMatchArray(['saiu' => false, 'cancelada' => false]);
    dc7Cancelar($this, $id)->assertOk();
    $g = dc7Gaveta($this, $id);
    expect($g['expedicao'])->toMatchArray(['saiu' => false, 'cancelada' => true, 'pode_registrar_saida' => false])
        ->and($g['expedicao']['texto'])->toContain('o estoque não mudou')
        ->and(dc7Retrato($this))->toBe($this->antes);

    expect(dc7Vitima($this))->toBe($this->vitima);
});

// ── Saída por outro local: saldo físico e lotes ───────────────────────────────────────────────

it('UC-DCREG-16 · [V0][E0] sair de outro local passa por transferência: saldo físico e lotes batem nos dois locais, e dá para vender o que sobrou', function () {
    // Transferência de verdade já feita: comprou 80 em L, mandou 20 para G. L 60 (lote 80 − 20), G 20.
    DB::table('purchase_lines')->where('id', $this->c['linha'])->update(['quantity_sold' => 20]);
    EstoqueFixture::setStock($this->p, 0, $this->loc, 60.0);
    expect(dc7Saldos($this))->toBe(['G' => 20.0, 'G_lotes' => 20.0, 'L' => 60.0, 'L_lotes' => 60.0]);

    $id = (int) dc7Concluir($this, 16)->assertOk()->json('ocorrencia.id');

    // Conta à mão: G 20 − 16 = 4. L: lote da compra 80 − 20 − 16 = 44, mais 16 da transferência = 60.
    expect(dc7Saldos($this))->toBe(['G' => 4.0, 'G_lotes' => 4.0, 'L' => 60.0, 'L_lotes' => 60.0]);
    $movimento = (int) DB::table('devolucao_ocorrencia_itens')->where('ocorrencia_id', $id)->value('movimento_transaction_id');
    $saida = DB::table('transactions')->where('id', $movimento)->first();
    expect($saida->type)->toBe('sell_transfer')
        ->and((int) $saida->business_id)->toBe($this->bizId)
        ->and((int) $saida->location_id)->toBe($this->locG)
        ->and((int) DB::table('transactions')->where('transfer_parent_id', $movimento)->value('location_id'))->toBe($this->loc);

    // Cancelar sem nada usado: a transferência some e tudo volta ao ANTES.
    dc7Cancelar($this, $id)->assertOk();
    expect(dc7Saldos($this))->toBe(['G' => 20.0, 'G_lotes' => 20.0, 'L' => 60.0, 'L_lotes' => 60.0])
        ->and(DB::table('transactions')->where('id', $movimento)->exists())->toBeFalse()
        ->and((float) DB::table('purchase_lines')->where('id', $this->c['linha'])->value('quantity_sold'))->toBe(20.0);

    // De novo, e agora vende as 60 que L mostra: sem a transferência o lote teria 44 e a venda seria recusada.
    $id = (int) dc7Concluir($this, 16)->assertOk()->json('ocorrencia.id');
    dc7VenderEmL($this, 60.0);
    expect(dc7Saldos($this))->toBe(['G' => 4.0, 'G_lotes' => 4.0, 'L' => 0.0, 'L_lotes' => 0.0]);

    // Cancelar com o que entrou em L já vendido: uma transferência de volta devolve as 16 a G.
    dc7Cancelar($this, $id)->assertOk();
    expect(dc7Saldos($this))->toBe(['G' => 20.0, 'G_lotes' => 20.0, 'L' => 0.0, 'L_lotes' => 0.0]);

    expect(dc7Vitima($this))->toBe($this->vitima);
});

it('UC-DCREG-16 · [E0] sem saldo no local escolhido a devolução é recusada e nada muda', function () {
    EstoqueFixture::setStock($this->p, 0, $this->locG, 10.0);
    $antes = [dc7Retrato($this), dc7Saldos($this)];
    expect(dc7Concluir($this, 16)->assertStatus(422)->json('mensagem'))->toContain('tem 10 de')->toContain('a devolução pede 16');
    expect([dc7Retrato($this), dc7Saldos($this)])->toBe($antes)
        ->and(DB::table('transactions')->where('business_id', $this->bizId)->where('type', 'sell_transfer')->where('location_id', $this->locG)->count())->toBe(0);

    expect(dc7Vitima($this))->toBe($this->vitima);
});

it('UC-DEVC-18 · [E0] com a NF-e: o separado não é prometido duas vezes, e a nota autorizada sem saldo avisa e sai depois', function () {
    config(['fiscal.devolucao_compra' => true]);
    DB::table('transactions')->where('id', $this->c['compra'])->update(['chave_entrada' => dc7Chave(DC7_CNPJ_FORNECEDOR, random_int(500000, 899999))]);
    $id = (int) dc7Concluir($this, 16)->assertOk()->json('ocorrencia.id');

    // G tem 20 e 16 já estão separadas: sobram 4.
    expect(dc7Concluir($this, 5)->assertStatus(422)->json('mensagem'))->toContain('tem 4 de');

    // Alguém tirou a mercadoria de G antes da nota: emitir é recusado antes da SEFAZ.
    EstoqueFixture::setStock($this->p, 0, $this->locG, 5.0);
    $expedir = app(ExpedicaoDaDevolucaoCompra::class);
    expect(fn () => $expedir->conferirAntesDaNota($this->bizId, $id))
        ->toThrow(\App\Domain\Devolucao\Exceptions\DevolucaoCompraRecusada::class);

    // Autorizada mesmo assim (recibo consultado em outra tela): nada fica pela metade e a gaveta avisa.
    dc7Nota($this, $id, 'autorizada');
    expect($expedir->sincronizar($this->bizId, $id))->toBe('sem_saldo')
        ->and(dc7Retrato($this)['G'])->toBe(5.0)
        ->and(dc7Ocorrencia($id)->expedida_em)->toBeNull()
        ->and(dc7Gaveta($this, $id)['expedicao']['texto'])->toContain('o estoque não saiu');

    // Saldo acertado: abrir a gaveta conclui a saída. G 20 → 4.
    EstoqueFixture::setStock($this->p, 0, $this->locG, 20.0);
    expect(dc7Gaveta($this, $id)['estado'])->toBe('expedida')
        ->and(dc7Retrato($this)['G'])->toBe(4.0);

    expect(dc7Vitima($this))->toBe($this->vitima);
});

// ── Desconto do total da compra e valor da nota ───────────────────────────────────────────────

it('UC-DCREG-17 · [V0] desconto de 10% no total da compra: devolver 200,00 de itens abate 180,00; extrato 720 = Financeiro 720', function () {
    if (! \App\Domain\Devolucao\Services\FinanceiroDaDevolucaoCompra::temFinanceiro()) {
        $this->markTestSkipped('Módulo Financeiro ausente — roda na lane MySQL com as migrations.');
    }
    // 1.000,00 − 10% = 900,00 a pagar.
    dc7Desconto($this, 'percentage', 10, 900);
    dc7ParcelaDaCompra($this, 900.0);

    // A prévia e o gravado saem da mesma conta: 16 × 12,50 = 200,00 − 20,00 = 180,00.
    $previa = $this->withHeaders(dc7Json())->post("/purchase-return/compra/{$this->c['compra']}/previa", [
        'itens' => [['purchase_line_id' => $this->c['linha'], 'quantidade' => 16]],
    ])->assertOk()->json('totais');
    expect((float) $previa['total_antes_imposto'])->toBe(200.0)
        ->and((float) $previa['desconto_valor'])->toBe(20.0)
        ->and((float) $previa['total'])->toBe(180.0);

    $id = (int) dc7Concluir($this, 16, ['opcao' => 'abater'])->assertOk()->json('ocorrencia.id');
    $devolucao = DB::table('transactions')->where('business_id', $this->bizId)->where('type', 'purchase_return')->where('return_parent_id', $this->c['compra'])->first();
    expect((float) dc7TituloDaOcorrencia($this, $id)->valor_total)->toBe(180.0)
        ->and((float) $devolucao->final_total)->toBe(180.0)
        ->and((float) $devolucao->discount_amount)->toBe(20.0)
        ->and($devolucao->discount_type)->toBe('fixed')
        // 900 − 180 = 720 pelos dois lados.
        ->and(dc7Extrato($this))->toBe(720.0)
        ->and(dc7Financeiro($this))->toBe(720.0)
        ->and(dc7Gaveta($this, $id)['desconto_texto'])->toContain('20,00');

    expect(dc7Vitima($this))->toBe($this->vitima);
});

it('UC-DCREG-17 · [V0] desconto fixo com imposto: devolver tudo em duas vezes dá exatamente o total da compra', function () {
    $imposto = (int) DB::table('tax_rates')->insertGetId([
        'business_id' => $this->bizId, 'name' => 'DC7 5%', 'amount' => 5, 'created_by' => $this->usuario->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    // (1.000 − 50) × 1,05 = 997,50.
    dc7Desconto($this, 'fixed', 50, 997.5, $imposto);
    EstoqueFixture::setStock($this->p, 0, $this->loc, 80.0);

    // 16 un: (200 − 10) × 1,05 = 199,50. As outras 64: (800 − 40) × 1,05 = 798,00. Soma 997,50.
    $a = dc7Concluir($this, 16, null, $this->loc)->assertOk();
    $b = dc7Concluir($this, 64, null, $this->loc)->assertOk();
    expect((float) $a->json('ocorrencia.total'))->toBe(199.5)
        ->and((float) $b->json('ocorrencia.total'))->toBe(798.0)
        ->and((float) DB::table('transactions')->where('type', 'purchase_return')->where('return_parent_id', $this->c['compra'])->value('final_total'))->toBe(997.5)
        ->and(app(OcorrenciaDevolucaoCompra::class)->divergencias($this->bizId, $this->c['compra']))->toBe([]);

    expect(dc7Vitima($this))->toBe($this->vitima);
});

it('UC-DCREG-20 · [V0] frete, IPI e ST lançados na compra: devolver 200,00 de itens abate 230,00; extrato 920 = Financeiro 920', function () {
    if (! \App\Domain\Devolucao\Services\FinanceiroDaDevolucaoCompra::temFinanceiro()) {
        $this->markTestSkipped('Módulo Financeiro ausente — roda na lane MySQL com as migrations.');
    }
    // 1.000,00 + frete 60 + IPI 50 + ST 40 = 1.150,00 a pagar.
    dc7Acrescimos($this, 1150);
    dc7ParcelaDaCompra($this, 1150.0);

    // 16 de 80 = 1/5: 200 + 12 + 10 + 8 = 230.
    $previa = $this->withHeaders(dc7Json())->post("/purchase-return/compra/{$this->c['compra']}/previa", [
        'itens' => [['purchase_line_id' => $this->c['linha'], 'quantidade' => 16]],
    ])->assertOk()->json('totais');
    expect((float) $previa['total_antes_imposto'])->toBe(200.0)
        ->and((float) $previa['acrescimos_valor'])->toBe(30.0)
        ->and((float) $previa['total'])->toBe(230.0);

    $id = (int) dc7Concluir($this, 16, ['opcao' => 'abater'])->assertOk()->json('ocorrencia.id');
    $devolucao = DB::table('transactions')->where('business_id', $this->bizId)->where('type', 'purchase_return')->where('return_parent_id', $this->c['compra'])->first();
    expect((float) dc7TituloDaOcorrencia($this, $id)->valor_total)->toBe(230.0)
        ->and((float) $devolucao->final_total)->toBe(230.0)
        ->and((float) $devolucao->shipping_charges)->toBe(30.0)
        // 1.150 − 230 = 920 pelos dois lados.
        ->and(dc7Extrato($this))->toBe(920.0)
        ->and(dc7Financeiro($this))->toBe(920.0)
        ->and(dc7Gaveta($this, $id)['acrescimos_texto'])->toContain('30,00')
        // A NF-e com os mesmos IPI, ST e frete bate com o acerto; sem eles, avisa.
        ->and(app(\App\Domain\Devolucao\Services\NfeDaDevolucaoCompra::class)->diferencaDoAcerto($this->bizId, $id, 230.0))->toBeNull()
        ->and(app(\App\Domain\Devolucao\Services\NfeDaDevolucaoCompra::class)->diferencaDoAcerto($this->bizId, $id, 200.0))->toContain('30,00');

    dc7Cancelar($this, $id)->assertOk();
    expect(dc7Extrato($this))->toBe(1150.0)->and(dc7Financeiro($this))->toBe(1150.0);

    expect(dc7Vitima($this))->toBe($this->vitima);
});

it('UC-DCREG-20 · [V0] com desconto, imposto e frete, devolver tudo em três vezes dá o total da compra; chave desligada não soma o frete', function () {
    $imposto = (int) DB::table('tax_rates')->insertGetId([
        'business_id' => $this->bizId, 'name' => 'DC7 5%', 'amount' => 5, 'created_by' => $this->usuario->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    // (1.000 − 10%) × 1,05 = 945,00; + 150,00 = 1.095,00.
    dc7Desconto($this, 'percentage', 10, 1095, $imposto);
    dc7Acrescimos($this, 1095);
    EstoqueFixture::setStock($this->p, 0, $this->loc, 80.0);

    // 16 un: 189 + 30 = 219 · 24 un: 283,50 + 45 = 328,50 · 40 un: 472,50 + 75 = 547,50. Soma 1.095,00.
    $totais = array_map(fn (int $q) => (float) dc7Concluir($this, $q, null, $this->loc)->assertOk()->json('ocorrencia.total'), [16, 24, 40]);
    expect($totais)->toBe([219.0, 328.5, 547.5])
        ->and((float) DB::table('transactions')->where('type', 'purchase_return')->where('return_parent_id', $this->c['compra'])->value('final_total'))->toBe(1095.0)
        ->and((float) DB::table('transactions')->where('type', 'purchase_return')->where('return_parent_id', $this->c['compra'])->value('shipping_charges'))->toBe(150.0)
        ->and(app(OcorrenciaDevolucaoCompra::class)->divergencias($this->bizId, $this->c['compra']))->toBe([]);

    // Só a conta (simular não confere a chave da tela): sem a onda 7, 16 un valem 189,00.
    DB::table('purchase_lines')->where('id', $this->c['linha'])->update(['quantity_returned' => 0]);
    config(['compras.devolucao_expedicao' => false]);
    $t = app(OcorrenciaDevolucaoCompra::class)->simular($this->bizId, $this->c['compra'], [['purchase_line_id' => $this->c['linha'], 'quantidade' => 16]]);
    expect((float) $t['total'])->toBe(189.0);

    expect(dc7Vitima($this))->toBe($this->vitima);
});

it('UC-DCREG-21 · [V0] sem o frete, devolver 200,00 de itens vale 218,00; o rascunho guarda a escolha e a gaveta diz', function () {
    // Compra sem frete: nada a perguntar.
    $tela = fn (string $q = '') => $this->withHeaders(dc7Inertia())->get("/purchase-return/compra/{$this->c['compra']}{$q}")->assertOk()->json('props');
    expect($tela()['expedicao']['frete_texto'])->toBeNull();

    dc7Acrescimos($this, 1150);
    expect($tela()['expedicao']['frete_texto'])->toContain('60,00');
    $corpo = [
        'itens' => [['purchase_line_id' => $this->c['linha'], 'quantidade' => 16]],
        'locais' => [(string) $this->c['linha'] => $this->locG],
    ];
    $enviar = fn (string $acao, array $mais = []) => $this->withHeaders(dc7Json())
        ->post("/purchase-return/compra/{$this->c['compra']}/{$acao}", $corpo + $mais)->assertOk();

    // 1/5: 200 + IPI 10 + ST 8 = 218 sem o frete; + 12 de frete = 230.
    expect((float) $enviar('previa', ['frete_volta' => false])->json('totais.total'))->toBe(218.0)
        ->and((float) $enviar('previa', ['frete_volta' => true])->json('totais.total'))->toBe(230.0)
        ->and((float) $enviar('previa')->json('totais.total'))->toBe(230.0);

    $rascunho = $enviar('rascunho', ['frete_volta' => false])->json('ocorrencia');
    expect((float) $rascunho['total'])->toBe(218.0)
        ->and($tela('?rascunho='.$rascunho['id'])['rascunho']['frete_volta'])->toBeFalse();

    $id = (int) $enviar('concluir', ['frete_volta' => false, 'rascunho_id' => $rascunho['id']])->json('ocorrencia.id');
    $g = dc7Gaveta($this, $id);
    expect($id)->toBe((int) $rascunho['id'])
        ->and((float) $g['total'])->toBe(218.0)
        ->and($g['sem_frete'])->toBeTrue()
        ->and($g['acrescimos_texto'])->toContain('18,00')
        // 1.150 − 218 = 932.
        ->and(dc7Extrato($this))->toBe(932.0)
        ->and(app(OcorrenciaDevolucaoCompra::class)->divergencias($this->bizId, $this->c['compra']))->toBe([]);

    dc7Cancelar($this, $id)->assertOk();
    expect(dc7Extrato($this))->toBe(1150.0)->and(dc7Retrato($this))->toBe($this->antes);

    expect(dc7Vitima($this))->toBe($this->vitima);
});

it('UC-DEVC-19 · [V0][T0] a NF-e com valor diferente do acerto é avisada; igual, não; e a ocorrência de outra empresa não é lida', function () {
    $id = (int) dc7Concluir($this, 16)->assertOk()->json('ocorrencia.id');
    $nfe = app(\App\Domain\Devolucao\Services\NfeDaDevolucaoCompra::class);

    expect($nfe->diferencaDoAcerto($this->bizId, $id, 200.0))->toBeNull()
        // 200,00 de produtos + 15,00 de IPI na nota do fornecedor.
        ->and($nfe->diferencaDoAcerto($this->bizId, $id, 215.0))->toContain('215,00')->toContain('200,00')->toContain('15,00')
        ->and($nfe->diferencaDoAcerto($this->bizId, $this->ocOutro, 215.0))->toBeNull();

    expect(dc7Vitima($this))->toBe($this->vitima);
});

it('UC-DCREG-18 · [E0] material já consumido na produção sai do saldo da compra', function () {
    // Conta à mão: 80 − 70 usadas = 10.
    DB::table('purchase_lines')->where('id', $this->c['linha'])->update(['mfg_quantity_used' => 70]);
    expect(dc7Concluir($this, 16, null, $this->loc)->assertStatus(422)->json('mensagem'))->toContain('passa do saldo deste item na compra (10)');
    expect(dc7Retrato($this))->toBe($this->antes);

    dc7Concluir($this, 10, null, $this->loc)->assertOk();
    expect(dc7Retrato($this))->toBe(['G' => 20.0, 'L' => 40.0, 'devolvido' => 10.0, 'saldo_fornecedor' => 0.0]);

    expect(dc7Vitima($this))->toBe($this->vitima);
});

// ── Casos de uso reais: garantia, nota emitida fora e nota rejeitada ──────────────────────────

/** Chave de NF-e com o dígito verificador certo (módulo 11, pesos da esquerda para a direita). */
function dc7ChaveValida(string $cnpj, int $numero): string
{
    $base = substr(dc7Chave($cnpj, $numero), 0, 43);
    $pesos = '4329876543298765432987654329876543298765432';
    $soma = 0;
    foreach (str_split($base) as $i => $d) {
        $soma += (int) $d * (int) $pesos[$i];
    }
    $dv = 11 - ($soma % 11);

    return $base.($dv >= 10 ? '0' : (string) $dv);
}

/** Compra com NF-e e a NF-e de devolução ligada: concluir separa, e a saída espera a nota. Devolve a chave de entrada. */
function dc7ComNota(object $t): string
{
    config(['fiscal.devolucao_compra' => true]);
    $chave = dc7ChaveValida(DC7_CNPJ_FORNECEDOR, random_int(500000, 899999));
    DB::table('transactions')->where('id', $t->c['compra'])->update(['chave_entrada' => $chave]);

    return $chave;
}

function dc7Saida(object $t, int $ocorrenciaId, array $corpo): \Illuminate\Testing\TestResponse
{
    return $t->withHeaders(dc7Json())->post("/purchase-return/ocorrencia/{$ocorrenciaId}/saida", $corpo);
}

/** O que as vendas do produto consumiram: quantidade e custo pelos lotes (a conta do relatório de lucro). */
function dc7CustoVendido(object $t): array
{
    $r = DB::table('transaction_sell_lines_purchase_lines as m')
        ->join('transaction_sell_lines as sl', 'sl.id', '=', 'm.sell_line_id')
        ->join('transactions as tr', 'tr.id', '=', 'sl.transaction_id')
        ->join('purchase_lines as pl', 'pl.id', '=', 'm.purchase_line_id')
        ->where('tr.business_id', $t->bizId)->where('tr.type', 'sell')->where('sl.product_id', $t->p->productId)
        ->selectRaw('SUM(m.quantity - m.qty_returned) as q, SUM((m.quantity - m.qty_returned) * pl.purchase_price_inc_tax) as custo')->first();

    return ['quantidade' => round((float) $r->q, 4), 'custo' => round((float) $r->custo, 2)];
}

function dc7Vendido(object $t): float
{
    return (float) DB::table('purchase_lines')->where('id', $t->c['linha'])->value('quantity_sold');
}

it('UC-DCREG-19 · [V0][E0] compra toda vendida e a peça na garantia: sai de G, os lotes batem e o custo das vendas não muda', function () {
    // L vendeu as 80 da compra; a peça que o cliente devolveu está em G.
    EstoqueFixture::setStock($this->p, 0, $this->loc, 80.0);
    dc7VenderEmL($this, 80.0);
    $antes = ['G' => 20.0, 'G_lotes' => 20.0, 'L' => 0.0, 'L_lotes' => 0.0];
    expect(dc7Saldos($this))->toBe($antes)
        ->and(dc7Vendido($this))->toBe(80.0)
        ->and(dc7CustoVendido($this))->toBe(['quantidade' => 80.0, 'custo' => 1000.0]);

    $linha = $this->withHeaders(dc7Inertia())->get("/purchase-return/compra/{$this->c['compra']}")->assertOk()->json('props.compra');
    expect($linha['tem_saldo'])->toBeTrue()
        ->and((float) $linha['linhas'][0]['saldo'])->toBe(0.0)
        ->and((float) $linha['linhas'][0]['saldo_outro_local'])->toBe(80.0);

    // Saindo do local da compra não há saldo; de G, há 80 no limite da compra (não 81).
    expect(dc7Concluir($this, 16, null, $this->loc)->assertStatus(422)->json('mensagem'))->toContain('escolha esse local em "Sai de"');
    expect(dc7Concluir($this, 81)->assertStatus(422)->json('mensagem'))->toContain('ainda pode devolver (80)');
    expect(dc7Saldos($this))->toBe($antes);

    $previa = $this->withHeaders(dc7Json())->post("/purchase-return/compra/{$this->c['compra']}/previa", [
        'itens' => [['purchase_line_id' => $this->c['linha'], 'quantidade' => 16]], 'locais' => [(string) $this->c['linha'] => $this->locG],
    ])->assertOk()->json('totais');
    expect((float) $previa['total'])->toBe(200.0);

    // Conta à mão: G 20 − 16 = 4. Lote da compra: 80 − 64 vendidas − 16 devolvidas = 0; o que chegou de G: 16 − 16 = 0.
    $id = (int) dc7Concluir($this, 16)->assertOk()->json('ocorrencia.id');
    expect(dc7Saldos($this))->toBe(['G' => 4.0, 'G_lotes' => 4.0, 'L' => 0.0, 'L_lotes' => 0.0])
        ->and(dc7Vendido($this))->toBe(64.0)
        // 64 × 12,50 + 16 × 12,50 = 1.000,00: o lucro das vendas antigas é o mesmo.
        ->and(dc7CustoVendido($this))->toBe(['quantidade' => 80.0, 'custo' => 1000.0]);
    $negativo = DB::table('purchase_lines')->where('product_id', $this->p->productId)
        ->whereRaw('quantity_sold + quantity_adjusted + quantity_returned + mfg_quantity_used > quantity + 0.0001')->count();
    expect($negativo)->toBe(0);

    dc7Cancelar($this, $id)->assertOk();
    expect(dc7Saldos($this))->toBe($antes)
        ->and(dc7Vendido($this))->toBe(80.0)
        ->and(dc7CustoVendido($this))->toBe(['quantidade' => 80.0, 'custo' => 1000.0]);

    expect(dc7Vitima($this))->toBe($this->vitima);
});

it('UC-DCREG-19 · [E0] a mesma peça com NF-e: sai na autorização e volta no cancelamento, lote por lote; chave desligada recusa', function () {
    EstoqueFixture::setStock($this->p, 0, $this->loc, 80.0);
    dc7VenderEmL($this, 80.0);
    dc7ComNota($this);
    $id = (int) dc7Concluir($this, 16)->assertOk()->json('ocorrencia.id');
    expect(dc7Vendido($this))->toBe(80.0);

    $expedir = app(ExpedicaoDaDevolucaoCompra::class);
    $nota = dc7Nota($this, $id, 'autorizada');
    expect($expedir->sincronizar($this->bizId, $id))->toBe('saiu')
        ->and(dc7Saldos($this))->toBe(['G' => 4.0, 'G_lotes' => 4.0, 'L' => 0.0, 'L_lotes' => 0.0]);
    $nota->update(['status' => 'cancelada']);
    expect($expedir->sincronizar($this->bizId, $id))->toBe('voltou')
        ->and(dc7Saldos($this)['G'])->toBe(20.0)
        ->and(dc7Saldos($this)['G_lotes'])->toBe(20.0)
        ->and(dc7Vendido($this))->toBe(80.0);
    dc7Cancelar($this, $id)->assertOk();
    expect(dc7Saldos($this))->toBe(['G' => 20.0, 'G_lotes' => 20.0, 'L' => 0.0, 'L_lotes' => 0.0]);

    config(['compras.devolucao_expedicao' => false]);
    expect(dc7Concluir($this, 16)->assertStatus(422)->json('mensagem'))->toContain('passa do saldo deste item na compra (0)');

    expect(dc7Vitima($this))->toBe($this->vitima);
});

it('UC-DEVC-20 · [V0][E0] nota emitida fora daqui: a saída registrada com a chave tira o estoque e lança o acerto', function () {
    if (! \App\Domain\Devolucao\Services\FinanceiroDaDevolucaoCompra::temFinanceiro()) {
        $this->markTestSkipped('Módulo Financeiro ausente — roda na lane MySQL com as migrations.');
    }
    $entrada = dc7ComNota($this);
    dc7ParcelaDaCompra($this, 1000.0);
    $id = (int) dc7Concluir($this, 16, ['opcao' => 'abater'])->assertOk()->json('ocorrencia.id');
    $g = dc7Gaveta($this, $id);
    expect($g['expedicao'])->toMatchArray(['modo' => 'nota', 'saiu' => false, 'pode_registrar_saida' => true])
        ->and($g['financeiro'])->toMatchArray(['aguardando' => true, 'aplicada' => false, 'titulo' => null]);

    // Recusas: dígito errado, chave da entrada, sem motivo, NF-e daqui a caminho. Nada muda.
    $parado = dc7Retrato($this);
    $chave = dc7ChaveValida(DC7_CNPJ_FORNECEDOR, random_int(900000, 999999));
    $errada = substr($chave, 0, 43).(((int) $chave[43] + 1) % 10);
    expect(dc7Saida($this, $id, ['tipo' => 'nota_externa', 'chave' => $errada])->assertStatus(422)->json('mensagem'))->toContain('não confere');
    expect(dc7Saida($this, $id, ['tipo' => 'nota_externa', 'chave' => $entrada])->assertStatus(422)->json('mensagem'))->toContain('chave da nota de entrada');
    expect(dc7Saida($this, $id, ['tipo' => 'sem_nota'])->assertStatus(422)->json('mensagem'))->toContain('Diga por que');
    $nota = dc7Nota($this, $id, 'enviando');
    expect(dc7Saida($this, $id, ['tipo' => 'nota_externa', 'chave' => $chave])->assertStatus(422)->json('mensagem'))->toContain('já tem a NF-e');
    $nota->update(['status' => 'rejeitada']);
    expect(dc7Retrato($this))->toBe($parado)->and(dc7TituloDaOcorrencia($this, $id))->toBeNull();

    // Conta à mão: G 20 → 4, parcela a receber 200,00, extrato 800 = Financeiro 800.
    dc7Saida($this, $id, ['tipo' => 'nota_externa', 'chave' => $chave])->assertOk();
    $o = dc7Ocorrencia($id);
    expect(dc7Retrato($this)['G'])->toBe(4.0)
        ->and($o->estado)->toBe('expedida')
        ->and($o->expedicao)->toBe('manual')
        ->and($o->saida_manual['chave'])->toBe($chave)
        ->and((float) dc7TituloDaOcorrencia($this, $id)->valor_aberto)->toBe(200.0)
        ->and(dc7Extrato($this))->toBe(800.0)
        ->and(dc7Financeiro($this))->toBe(800.0)
        ->and(dc7Gaveta($this, $id)['expedicao'])->toMatchArray(['modo' => 'manual', 'saiu' => true, 'pode_registrar_saida' => false]);

    // Uma vez só, sem NF-e por aqui, e a mesma chave não serve para outra devolução.
    $expedir = app(ExpedicaoDaDevolucaoCompra::class);
    dc7Saida($this, $id, ['tipo' => 'nota_externa', 'chave' => $chave])->assertStatus(422);
    expect(fn () => $expedir->conferirAntesDaNota($this->bizId, $id))->toThrow(\App\Domain\Devolucao\Exceptions\DevolucaoCompraRecusada::class);
    expect($expedir->sincronizar($this->bizId, $id))->toBeNull()->and(dc7Retrato($this)['G'])->toBe(4.0);
    $outra = (int) dc7Concluir($this, 2)->assertOk()->json('ocorrencia.id');
    expect(dc7Saida($this, $outra, ['tipo' => 'nota_externa', 'chave' => $chave])->assertStatus(422)->json('mensagem'))->toContain('já foi registrada');
    dc7Cancelar($this, $outra)->assertOk();

    dc7Cancelar($this, $id)->assertOk();
    expect(dc7Retrato($this))->toBe($this->antes)
        ->and(dc7TituloDaOcorrencia($this, $id)->status)->toBe('cancelado')
        ->and(dc7Extrato($this))->toBe(1000.0)
        ->and(dc7Financeiro($this))->toBe(1000.0);

    expect(dc7Vitima($this))->toBe($this->vitima);
});

it('UC-DEVC-20 · [T0][E0] recusa na entrega sai sem nota, com o motivo; outra empresa não é achada e a chave desligada não tem a rota', function () {
    dc7ComNota($this);
    $id = (int) dc7Concluir($this, 16, ['opcao' => 'credito'])->assertOk()->json('ocorrencia.id');
    $corpo = ['tipo' => 'sem_nota', 'motivo' => 'Recusada na entrega'];

    dc7Saida($this, $this->ocOutro, $corpo)->assertNotFound();
    config(['compras.devolucao_expedicao' => false]);
    dc7Saida($this, $id, $corpo)->assertNotFound();
    config(['compras.devolucao_expedicao' => true]);
    expect(dc7Retrato($this))->toBe(['G' => 20.0, 'L' => 50.0, 'devolvido' => 16.0, 'saldo_fornecedor' => 0.0]);

    dc7Saida($this, $id, $corpo)->assertOk();
    expect(dc7Retrato($this))->toBe(['G' => 4.0, 'L' => 50.0, 'devolvido' => 16.0, 'saldo_fornecedor' => 200.0])
        ->and(dc7Gaveta($this, $id)['expedicao']['texto'])->toContain('Recusada na entrega');
    dc7Cancelar($this, $id)->assertOk();
    expect(dc7Retrato($this))->toBe($this->antes);

    expect(dc7Vitima($this))->toBe($this->vitima);
});

it('UC-DEVC-21 · [V0] nota rejeitada não deixa parcela; autorizada lança uma vez; cancelada desfaz; outra nota reabre', function () {
    if (! \App\Domain\Devolucao\Services\FinanceiroDaDevolucaoCompra::temFinanceiro()) {
        $this->markTestSkipped('Módulo Financeiro ausente — roda na lane MySQL com as migrations.');
    }
    dc7ComNota($this);
    $parcela = dc7ParcelaDaCompra($this, 1000.0);
    $id = (int) dc7Concluir($this, 16, ['opcao' => 'abater'])->assertOk()->json('ocorrencia.id');
    $expedir = app(ExpedicaoDaDevolucaoCompra::class);

    // Rejeitada: o Financeiro segue com 1.000,00. O extrato do fornecedor já desconta a devolução concluída.
    dc7Nota($this, $id, 'rejeitada');
    expect($expedir->sincronizar($this->bizId, $id))->toBeNull()
        ->and(dc7TituloDaOcorrencia($this, $id))->toBeNull()
        ->and(dc7Financeiro($this))->toBe(1000.0)
        ->and(dc7Extrato($this))->toBe(800.0);

    $nota = dc7Nota($this, $id, 'autorizada');
    expect($expedir->sincronizar($this->bizId, $id))->toBe('saiu');
    $expedir->sincronizar($this->bizId, $id);
    $titulo = dc7TituloDaOcorrencia($this, $id);
    expect((float) $titulo->valor_aberto)->toBe(200.0)
        ->and(DB::table('fin_titulos')->where('business_id', $this->bizId)->where('origem_chave', 'devolucao_compra:'.$id)->count())->toBe(1)
        ->and(dc7Financeiro($this))->toBe(800.0)
        ->and(dc7Extrato($this))->toBe(800.0);

    $nota->update(['status' => 'cancelada']);
    expect($expedir->sincronizar($this->bizId, $id))->toBe('voltou')
        ->and(dc7TituloDaOcorrencia($this, $id)->status)->toBe('cancelado')
        ->and(dc7Financeiro($this))->toBe(1000.0)
        ->and(dc7Gaveta($this, $id)['financeiro'])->toMatchArray(['aguardando' => true, 'aplicada' => false, 'desfeita' => false, 'titulo' => null]);

    $nova = dc7Nota($this, $id, 'autorizada');
    expect($expedir->sincronizar($this->bizId, $id))->toBe('saiu');
    $reaberto = dc7TituloDaOcorrencia($this, $id);
    expect((int) $reaberto->id)->toBe((int) $titulo->id)
        ->and($reaberto->status)->toBe('aberto')
        ->and((float) $reaberto->valor_aberto)->toBe(200.0)
        ->and(dc7Financeiro($this))->toBe(800.0);

    // Agrupada no Financeiro: a nota não é cancelada por aqui; cancelada por fora, o acerto fica e o estoque volta.
    if (\Modules\Financeiro\Services\AgrupamentoDeTitulos::disponivel()) {
        app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)->agrupar($this->bizId, [$parcela, (int) $reaberto->id], (int) $this->usuario->id);
        $financeiro = app(\App\Domain\Devolucao\Services\FinanceiroDaDevolucaoCompra::class);
        expect($financeiro->bloqueioParaDesfazer($this->bizId, dc7Ocorrencia($id)))->toContain('está agrupada em');
        $nova->update(['status' => 'cancelada']);
        expect($expedir->sincronizar($this->bizId, $id))->toBe('voltou')
            ->and(dc7Retrato($this)['G'])->toBe(20.0)
            ->and(dc7Ocorrencia($id)->financeiro_aplicado_em)->not->toBeNull()
            ->and(dc7Financeiro($this))->toBe(800.0);
    }

    expect(dc7Vitima($this))->toBe($this->vitima);
});

it('UC-DEVC-21 · [V0] crédito: o saldo do fornecedor sobe na autorização, desce no cancelamento e sobe de novo', function () {
    dc7ComNota($this);
    $id = (int) dc7Concluir($this, 16, ['opcao' => 'credito'])->assertOk()->json('ocorrencia.id');
    $expedir = app(ExpedicaoDaDevolucaoCompra::class);
    $saldo = fn () => dc7Retrato($this)['saldo_fornecedor'];
    expect($saldo())->toBe(0.0);

    $nota = dc7Nota($this, $id, 'autorizada');
    $expedir->sincronizar($this->bizId, $id);
    expect($saldo())->toBe(200.0)->and(dc7Extrato($this))->toBe(1000.0);
    $nota->update(['status' => 'cancelada']);
    $expedir->sincronizar($this->bizId, $id);
    expect($saldo())->toBe(0.0);
    dc7Nota($this, $id, 'autorizada');
    $expedir->sincronizar($this->bizId, $id);
    expect($saldo())->toBe(200.0);

    // Crédito já usado: cancelar a nota por aqui seria recusado.
    DB::table('contacts')->where('id', $this->c['fornecedor'])->update(['balance' => 50]);
    expect(app(\App\Domain\Devolucao\Services\FinanceiroDaDevolucaoCompra::class)->bloqueioParaDesfazer($this->bizId, dc7Ocorrencia($id)))->toContain('já foi usado');

    expect(dc7Vitima($this))->toBe($this->vitima);
});

it('US-FIN-102 · conserto do filtro por loja', function (string $tipo) {
    if (! \App\Domain\Devolucao\Services\FinanceiroDaDevolucaoCompra::temFinanceiro()) {
        $this->markTestSkipped('Módulo Financeiro ausente — roda na lane MySQL com as migrations.');
    }
    $parcela = dc7ParcelaDaCompra($this, 1000.0);
    $u = Tests\Support\PessoaLimitada::limitar(dc7Usuario($this->bizId, ['purchase.view', 'purchase.update', 'purchase.delete']), $tipo);
    $ve = function (User $quem): array {
        dc7Como($this, $quem);
        $f = $this->withHeaders(dc7Inertia())->get("/purchase-return/compra/{$this->c['compra']}")->assertOk()->json('props.expedicao.financeiro');

        return [array_column($f['parcelas'], 'titulo_id'), (float) $f['em_aberto']];
    };
    expect($ve($this->usuario))->toBe([[$parcela], 1000.0]);
    if ($tipo === 'loja') { // a compra de outra loja nem abre
        dc7Como($this, $u);
        $this->withHeaders(dc7Inertia())->get("/purchase-return/compra/{$this->c['compra']}")->assertForbidden();
    } else {
        expect($ve($u))->toBe([[], 0.0]);
    }
    // A que é dela aparece.
    DB::table('fin_titulos')->where('id', $parcela)->update(['created_by' => $u->id]);
    $tipo === 'loja' && DB::table('transactions')->where('id', $this->c['compra'])->update(['location_id' => $u->permitted_locations($this->bizId)[0]]);
    expect($ve($u))->toBe([[$parcela], 1000.0]);
})->with(Tests\Support\PessoaLimitada::TIPOS);
