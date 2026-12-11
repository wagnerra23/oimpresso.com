<?php

// @covers-us US-COM-003

declare(strict_types=1);

use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Services\OcorrenciaDevolucaoCompra;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Onda 5 do roteiro "Devolução V3.2 em produção" — Compras: achar a nota do fornecedor.
 * ADR 0465 item 11: a devolução de compra também vira ocorrência (DC-0001…), várias parciais por
 * compra, com o acumulado em `purchase_lines.quantity_returned` + o `purchase_return` da compra.
 *
 *   GET    /purchase-return                              → PurchaseReturn/Index (UC-DEVC-09..11)
 *   GET    /purchase-return/nova · /compra/{compra}      → PurchaseReturn/Registrar (UC-DCREG-*)
 *   POST   /purchase-return/compra/{compra}/rascunho|concluir|previa|nota
 *   GET    /purchase-return/notas?q= · POST /purchase-return/notas/xml
 *   POST   /purchase-return/ocorrencia/{id}/cancelar · DELETE /purchase-return/ocorrencia/{id}
 *
 * Tenants: 98 (dono) × 99 (vítima). Nunca biz=4.
 *
 * REGRA MESTRE — CONTA À MÃO (independente do código), compra sem imposto:
 *
 *   tenant 98 · produto P · local L · estoque 50
 *   compra C recebida: 10 un × 12,50 = 125,00 (linha com preço com imposto 12,50)
 *
 *   concluir 3 un (UC-DCREG-04):  total 3 × 12,50 = 37,50 · estoque 50 − 3 = 47 · devolvido 3 ·
 *                                 purchase_return 37,50
 *   concluir mais 2 un:           total 2 × 12,50 = 25,00 · estoque 47 − 2 = 45 · devolvido 5 ·
 *                                 purchase_return 37,50 + 25,00 = 62,50 · duas ocorrências DC
 *   pedir 11 un (saldo 10) → 422; depois das 3, pedir 8 (saldo 7) → 422; nada muda (UC-DCREG-05)
 *   rascunho de 4 un: total 50,00, estoque 50, devolvido 0; salvar de novo com 1 un: o MESMO
 *     número, total 12,50, um item; concluir o rascunho: mesmo número, estoque 49 (UC-DCREG-06)
 *   cancelar a de 3 un (UC-DEVC-10): estoque 47 + 3 = 50 · devolvido 0 · sem purchase_return = o ANTES
 *   devolução antiga de 2 un (tela de antes): purchase_return 25,00, estoque 48, devolvido 2; depois
 *     um rascunho e a conclusão de 3 un pela tela nova: ocorrência "legado" de 25,00 com 2 un +
 *     a nova de 37,50 → purchase_return 62,50 · devolvido 5 · estoque 45 (UC-DCREG-07)
 *
 *   tenant 99 · compra W de 3 un × 40,00, estoque 9, um rascunho DC · nada do 98 toca o 99
 *
 * Depois de cada gravação, C2 e C3 conferem sem divergência (OcorrenciaDevolucaoCompra::divergencias).
 *
 * Não roda local (proibicoes.md: Pest só no CI). Lane: domain-pest.yml (MySQL, descobre a pasta).
 * Prefixo `dc5` nas funções (o escopo global do Pest é compartilhado).
 */
uses(DatabaseTransactions::class);

const DC5_CNPJ_FORNECEDOR = '11222333000181';

function dc5Versao(): string
{
    $manifest = public_path('build-inertia/manifest.json');

    return file_exists($manifest) ? md5_file($manifest) : '1';
}

function dc5Inertia(array $extra = []): array
{
    return array_merge([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => dc5Versao(),
        'X-Requested-With' => 'XMLHttpRequest',
    ], $extra);
}

function dc5Json(): array
{
    return ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
}

function dc5Usuario(int $bizId, array $permissoes): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => 'DC5 Devolucao Compra',
        'username' => 'dc5_'.uniqid(),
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

function dc5Como(object $test, User $user): void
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
            'ref_no_prefixes' => ['purchase_return' => 'DC5'],
        ],
        'currency' => ['id' => 1, 'thousand_separator' => '.', 'decimal_separator' => ',', 'symbol' => 'R$', 'code' => 'BRL'],
    ]);
}

/** Compra recebida com 1 linha. @return array{compra:int, linha:int, fornecedor:int} */
function dc5Compra(int $bizId, int $localId, int $userId, $produto, float $qtd, float $preco, string $cnpj = DC5_CNPJ_FORNECEDOR): array
{
    // contacts tem UNIQUE (business_id, tax_number): a segunda compra do mesmo fornecedor reusa o cadastro.
    $fornecedor = DB::table('contacts')->where('business_id', $bizId)->where('tax_number', $cnpj)->value('id')
        ?? DB::table('contacts')->insertGetId([
            'business_id' => $bizId, 'type' => 'supplier', 'name' => 'Fornecedor DC5', 'mobile' => '',
            'tax_number' => $cnpj, 'contact_id' => 'DC5-'.uniqid(), 'created_by' => $userId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    $total = round($qtd * $preco, 2);
    $compra = DB::table('transactions')->insertGetId([
        'business_id' => $bizId, 'location_id' => $localId, 'created_by' => $userId, 'contact_id' => $fornecedor,
        'type' => 'purchase', 'status' => 'received', 'payment_status' => 'due',
        'ref_no' => 'DC5C-'.uniqid(), 'transaction_date' => now(), 'total_before_tax' => $total,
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

/** Chave de 44 dígitos: cUF 42 · AAMM 2612 · CNPJ · modelo 55 · série 001 · nNF · tpEmis 1 · cNF · DV. */
function dc5Chave(string $cnpj, int $numero): string
{
    return '42'.'2612'.$cnpj.'55'.'001'.str_pad((string) $numero, 9, '0', STR_PAD_LEFT).'1'.'12345678'.'0';
}

function dc5Xml(string $chave, string $cnpjEmitente, string $cnpjDestinatario, string $valor = '125.00'): string
{
    return '<?xml version="1.0" encoding="UTF-8"?>'
        .'<nfeProc xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00"><NFe><infNFe Id="NFe'.$chave.'" versao="4.00">'
        .'<ide><dhEmi>2026-12-01T10:00:00-03:00</dhEmi></ide>'
        .'<emit><CNPJ>'.$cnpjEmitente.'</CNPJ><xNome>Fornecedor DC5 XML</xNome></emit>'
        .'<dest><CNPJ>'.$cnpjDestinatario.'</CNPJ></dest>'
        .'<det nItem="1"><prod><cProd>A1</cProd><cEAN>SEM GTIN</cEAN><xProd>Item</xProd><NCM>49111090</NCM><CFOP>5102</CFOP>'
        .'<uCom>UN</uCom><qCom>10</qCom><vUnCom>12.50</vUnCom><vProd>125.00</vProd></prod></det>'
        .'<total><ICMSTot><vNF>'.$valor.'</vNF></ICMSTot></total>'
        .'</infNFe></NFe></nfeProc>';
}

/** O que a REGRA MESTRE vigia na compra do 98. */
function dc5Retrato(object $t): array
{
    $pr = DB::table('transactions')->where('business_id', $t->bizId)->where('type', 'purchase_return')
        ->where('return_parent_id', $t->c['compra'])->value('final_total');

    return [
        'estoque' => EstoqueFixture::currentStock($t->p, 0, $t->loc),
        'devolvido' => round((float) DB::table('purchase_lines')->where('id', $t->c['linha'])->value('quantity_returned'), 4),
        'purchase_return_total' => $pr === null ? null : round((float) $pr, 2),
    ];
}

function dc5RetratoVitima(object $t): array
{
    return [
        'estoque' => EstoqueFixture::currentStock($t->r, 0, $t->locOutro),
        'devolvido' => (float) DB::table('purchase_lines')->where('id', $t->cOutro['linha'])->value('quantity_returned'),
        'ocorrencias' => DB::table('devolucao_ocorrencias')->where('business_id', $t->outroBizId)->where('area', 'compra')->count(),
        'chave' => (string) DB::table('transactions')->where('id', $t->cOutro['compra'])->value('chave_entrada'),
    ];
}

function dc5SemDivergencia(object $t): void
{
    expect(app(OcorrenciaDevolucaoCompra::class)->divergencias($t->bizId, $t->c['compra']))->toBe([]);
}

function dc5Pedido(object $t, float $qtd, array $extra = []): array
{
    return array_merge(['itens' => [['purchase_line_id' => $t->c['linha'], 'quantidade' => $qtd]]], $extra);
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente — roda na lane MySQL (domain-pest).');
    }
    foreach (['devolucao_ocorrencias', 'devolucao_ocorrencia_itens', 'purchase_lines', 'users', 'nfe_dfe_recebidos'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $this->markTestSkipped("Tabela {$tabela} ausente — roda na lane MySQL com as migrations.");
        }
    }
    if (! Schema::hasColumn('transactions', 'chave_entrada') || ! Schema::hasColumn('nfe_dfe_recebidos', 'transaction_id')) {
        $this->markTestSkipped('Colunas da nota de entrada ausentes — roda na lane MySQL com as migrations.');
    }

    config(['feature-flags.forced_on' => 'useV2ComprasDevolucoes', 'nfebrasil.entrada_xml_enabled' => false]);

    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBizId = (int) $this->seededSupportClientTenant()->id;
    // PRÉ-CONDIÇÃO: duas empresas DISTINTAS (senão o [T0] é tautológico).
    expect($this->outroBizId)->not->toBe($this->bizId);

    $this->usuario = dc5Usuario($this->bizId, ['purchase.view', 'purchase.update', 'purchase.delete', 'access_all_locations']);

    // ── tenant 98 ──
    $this->loc = EstoqueFixture::locationId($this->bizId, '-DC5');
    $this->p = EstoqueFixture::singleProduct($this->bizId);
    EstoqueFixture::setStock($this->p, 0, $this->loc, 50.0);
    $this->c = dc5Compra($this->bizId, $this->loc, (int) $this->usuario->id, $this->p, 10.0, 12.50);

    // ── tenant 99 (vítima) ──
    $this->locOutro = EstoqueFixture::locationId($this->outroBizId, '-DC5');
    $this->r = EstoqueFixture::singleProduct($this->outroBizId);
    EstoqueFixture::setStock($this->r, 0, $this->locOutro, 9.0);
    $this->cOutro = dc5Compra($this->outroBizId, $this->locOutro, EstoqueFixture::userId($this->outroBizId), $this->r, 3.0, 40.00, '99888777000166');
    $this->chaveOutro = dc5Chave('99888777000166', random_int(100000, 499999));
    DB::table('transactions')->where('id', $this->cOutro['compra'])->update(['chave_entrada' => $this->chaveOutro]);
    $this->ocorrenciaOutro = app(OcorrenciaDevolucaoCompra::class)->salvarRascunho(
        $this->outroBizId,
        $this->cOutro['compra'],
        [['purchase_line_id' => $this->cOutro['linha'], 'quantidade' => 1]],
        ['created_by' => EstoqueFixture::userId($this->outroBizId)]
    );

    dc5Como($this, $this->usuario);

    // ANTES — medido, não assumido.
    $this->antes = ['estoque' => 50.0, 'devolvido' => 0.0, 'purchase_return_total' => null];
    expect(dc5Retrato($this))->toBe($this->antes);
    $this->vitima = dc5RetratoVitima($this);
    expect($this->vitima['ocorrencias'])->toBe(1);
});

// ── Registro: estoque e valor ───────────────────────────────────────────────────────────────

it('UC-DCREG-04 [V0][E0] duas devoluções parciais da mesma compra: estoque 50 → 47 → 45, devolvido 5, purchase_return 62,50', function () {
    $url = "/purchase-return/compra/{$this->c['compra']}/concluir";

    // Conta à mão: 3 × 12,50 = 37,50.
    expect(round(3 * 12.50, 2))->toBe(37.5);
    $a = $this->withHeaders(dc5Json())->post($url, dc5Pedido($this, 3, ['motivo_geral' => 'avaria']))->assertOk()->json('ocorrencia');
    expect($a['estado'])->toBe('concluida')
        ->and($a['numero'])->toStartWith('DC-')
        ->and((float) $a['total'])->toBe(37.5);
    expect(dc5Retrato($this))->toBe(['estoque' => 47.0, 'devolvido' => 3.0, 'purchase_return_total' => 37.5]);
    dc5SemDivergencia($this);

    // Conta à mão: 2 × 12,50 = 25,00; acumulado 37,50 + 25,00 = 62,50.
    expect(round(37.50 + 2 * 12.50, 2))->toBe(62.5);
    $b = $this->withHeaders(dc5Json())->post($url, dc5Pedido($this, 2))->assertOk()->json('ocorrencia');
    expect($b['numero'])->not->toBe($a['numero'])->and((float) $b['total'])->toBe(25.0);
    expect(dc5Retrato($this))->toBe(['estoque' => 45.0, 'devolvido' => 5.0, 'purchase_return_total' => 62.5]);
    dc5SemDivergencia($this);

    // As duas apontam para o MESMO purchase_return (o acumulado único da compra).
    $acumuladores = DB::table('devolucao_ocorrencias')->whereIn('id', [$a['id'], $b['id']])->pluck('acumulador_transaction_id')->unique()->values()->all();
    $pr = DB::table('transactions')->where('business_id', $this->bizId)->where('type', 'purchase_return')->where('return_parent_id', $this->c['compra'])->get();
    expect($pr)->toHaveCount(1)->and($acumuladores)->toBe([(int) $pr[0]->id]);
    expect((int) $pr[0]->location_id)->toBe($this->loc);

    // A tela de registro mostra o saldo e em qual DC cada parte voltou.
    $page = $this->withHeaders(dc5Inertia())->get("/purchase-return/compra/{$this->c['compra']}")->assertOk()->json();
    expect($page['component'])->toBe('PurchaseReturn/Registrar');
    $linha = $page['props']['compra']['linhas'][0];
    expect((float) $linha['saldo'])->toBe(5.0)
        ->and((float) $linha['devolvido'])->toBe(5.0)
        ->and(collect($linha['ja_voltou'])->pluck('numero')->all())->toBe([$a['numero'], $b['numero']]);

    expect(dc5RetratoVitima($this))->toBe($this->vitima);
});

it('UC-DCREG-05 [E0] acima do saldo o servidor recusa com 422 e nada muda', function () {
    $url = "/purchase-return/compra/{$this->c['compra']}/concluir";

    $this->withHeaders(dc5Json())->post($url, dc5Pedido($this, 11))->assertStatus(422)->assertJsonStructure(['mensagem']);
    expect(dc5Retrato($this))->toBe($this->antes);

    $this->withHeaders(dc5Json())->post($url, dc5Pedido($this, 3))->assertOk();
    $depois = dc5Retrato($this);
    // Saldo agora 10 − 3 = 7: pedir 8 é recusado, nada muda.
    $this->withHeaders(dc5Json())->post($url, dc5Pedido($this, 8))->assertStatus(422);
    $this->withHeaders(dc5Json())->post("/purchase-return/compra/{$this->c['compra']}/previa", dc5Pedido($this, 8))->assertStatus(422);
    expect(dc5Retrato($this))->toBe($depois);
    expect(DB::table('devolucao_ocorrencias')->where('business_id', $this->bizId)->where('origem_transaction_id', $this->c['compra'])->count())->toBe(1);
});

it('UC-DCREG-06 [V0][E0] rascunho não mexe em estoque nem valor e guarda o mesmo número até concluir', function () {
    $base = "/purchase-return/compra/{$this->c['compra']}";

    // Prévia: 4 × 12,50 = 50,00, pela conta do servidor.
    $previa = $this->withHeaders(dc5Json())->post("{$base}/previa", dc5Pedido($this, 4))->assertOk()->json('totais');
    expect((float) $previa['total'])->toBe(50.0)->and((float) $previa['imposto'])->toBe(0.0);

    $r = $this->withHeaders(dc5Json())->post("{$base}/rascunho", dc5Pedido($this, 4))->assertOk()->json('ocorrencia');
    expect($r['estado'])->toBe('rascunho')->and((float) $r['total'])->toBe(50.0);
    expect(dc5Retrato($this))->toBe($this->antes);

    $r2 = $this->withHeaders(dc5Json())->post("{$base}/rascunho", dc5Pedido($this, 1, ['rascunho_id' => $r['id']]))->assertOk()->json('ocorrencia');
    expect($r2['id'])->toBe($r['id'])->and($r2['numero'])->toBe($r['numero'])->and((float) $r2['total'])->toBe(12.5);
    expect(DB::table('devolucao_ocorrencia_itens')->where('ocorrencia_id', $r['id'])->count())->toBe(1);
    expect(dc5Retrato($this))->toBe($this->antes);

    // Retomar pela URL traz o rascunho; concluir mantém o número.
    $page = $this->withHeaders(dc5Inertia())->get("{$base}?rascunho={$r['id']}")->assertOk()->json();
    expect($page['props']['rascunho']['numero'])->toBe($r['numero'])
        ->and((float) $page['props']['rascunho']['itens'][0]['quantidade'])->toBe(1.0);

    $c = $this->withHeaders(dc5Json())->post("{$base}/concluir", dc5Pedido($this, 1, ['rascunho_id' => $r['id']]))->assertOk()->json('ocorrencia');
    expect($c['id'])->toBe($r['id'])->and($c['numero'])->toBe($r['numero'])->and($c['estado'])->toBe('concluida');
    expect(dc5Retrato($this))->toBe(['estoque' => 49.0, 'devolvido' => 1.0, 'purchase_return_total' => 12.5]);
    dc5SemDivergencia($this);
});

it('UC-DCREG-07 [V0][E0] a devolução da tela antiga vira ocorrência "legado" na primeira conclusão, mesmo com rascunho antes', function () {
    // Tela antiga: 2 un → 25,00, estoque 48.
    $this->post('/purchase-return', ['transaction_id' => $this->c['compra'], 'returns' => [$this->c['linha'] => '2']])->assertRedirect();
    expect(dc5Retrato($this))->toBe(['estoque' => 48.0, 'devolvido' => 2.0, 'purchase_return_total' => 25.0]);
    expect(DB::table('devolucao_ocorrencias')->where('business_id', $this->bizId)->where('origem_transaction_id', $this->c['compra'])->count())->toBe(0);

    $base = "/purchase-return/compra/{$this->c['compra']}";
    $r = $this->withHeaders(dc5Json())->post("{$base}/rascunho", dc5Pedido($this, 3))->assertOk()->json('ocorrencia');
    expect(dc5Retrato($this))->toBe(['estoque' => 48.0, 'devolvido' => 2.0, 'purchase_return_total' => 25.0]);

    // Conta à mão: 25,00 (antiga, copiada) + 3 × 12,50 = 62,50; estoque 48 − 3 = 45; devolvido 5.
    expect(round(25.00 + 3 * 12.50, 2))->toBe(62.5);
    $this->withHeaders(dc5Json())->post("{$base}/concluir", dc5Pedido($this, 3, ['rascunho_id' => $r['id']]))->assertOk();
    expect(dc5Retrato($this))->toBe(['estoque' => 45.0, 'devolvido' => 5.0, 'purchase_return_total' => 62.5]);

    $legado = DB::table('devolucao_ocorrencias')->where('business_id', $this->bizId)->where('origem_transaction_id', $this->c['compra'])
        ->where('canal', DevolucaoOcorrencia::CANAL_LEGADO)->first();
    expect($legado)->not->toBeNull()
        ->and((float) $legado->total)->toBe(25.0)
        ->and((float) DB::table('devolucao_ocorrencia_itens')->where('ocorrencia_id', $legado->id)->sum('quantidade'))->toBe(2.0);
    dc5SemDivergencia($this);
});

it('UC-DCREG-08 com a flag desligada as telas novas voltam para as antigas e a gravação é recusada', function () {
    app()->instance(\App\Services\FeatureFlagService::class, new class extends \App\Services\FeatureFlagService
    {
        public function isOn(string $flag, array $attrs = []): bool
        {
            return $flag === 'useV2ComprasDevolucoes' ? false : parent::isOn($flag, $attrs);
        }
    });

    $this->get('/purchase-return/nova')->assertRedirect('/purchase-return');
    $this->get("/purchase-return/compra/{$this->c['compra']}")->assertRedirect("/purchase-return/add/{$this->c['compra']}");
    $this->withHeaders(dc5Json())->post("/purchase-return/compra/{$this->c['compra']}/concluir", dc5Pedido($this, 1))->assertForbidden();
    $this->get("/purchase-return/add/{$this->c['compra']}")->assertOk()->assertViewIs('purchase_return.add');
    expect(dc5Retrato($this))->toBe($this->antes);
});

it('UC-DCREG-08 com a flag ligada o "Devolver" antigo leva à tela nova, e ?legacy=1 ainda abre a antiga', function () {
    $this->get("/purchase-return/add/{$this->c['compra']}")->assertRedirect("/purchase-return/compra/{$this->c['compra']}");
    $this->get("/purchase-return/add/{$this->c['compra']}?legacy=1")->assertOk()->assertViewIs('purchase_return.add');
});

it('UC-DCREG-08 [T0] compra de outra empresa: registro, gravação e prévia são 404 e nada do 99 muda', function () {
    $alheia = $this->cOutro['compra'];
    $this->withHeaders(dc5Inertia())->get("/purchase-return/compra/{$alheia}")->assertNotFound();
    $pedido = ['itens' => [['purchase_line_id' => $this->cOutro['linha'], 'quantidade' => 1]]];
    $this->withHeaders(dc5Json())->post("/purchase-return/compra/{$alheia}/concluir", $pedido)->assertNotFound();
    $this->withHeaders(dc5Json())->post("/purchase-return/compra/{$alheia}/rascunho", $pedido)->assertNotFound();
    $this->withHeaders(dc5Json())->post("/purchase-return/compra/{$alheia}/previa", $pedido)->assertNotFound();
    // Linha alheia dentro da MINHA compra também não entra.
    $this->withHeaders(dc5Json())->post("/purchase-return/compra/{$this->c['compra']}/concluir", $pedido)->assertStatus(422);

    expect(dc5RetratoVitima($this))->toBe($this->vitima);
    expect(dc5Retrato($this))->toBe($this->antes);
});

// ── Nota do fornecedor ──────────────────────────────────────────────────────────────────────

it('UC-DCREG-01 [T0] acha a nota pela chave e pelo número; a nota de outra empresa não aparece', function () {
    $numero = random_int(500000, 899999);
    $chave = dc5Chave(DC5_CNPJ_FORNECEDOR, $numero);
    DB::table('transactions')->where('id', $this->c['compra'])->update(['chave_entrada' => $chave]);

    $porChave = $this->withHeaders(dc5Json())->get('/purchase-return/notas?q='.$chave)->assertOk()->json();
    expect(collect($porChave['notas'])->pluck('chave')->all())->toBe([$chave])
        ->and($porChave['notas'][0]['compra']['id'])->toBe($this->c['compra'])
        ->and($porChave['notas'][0]['numero'])->toBe((string) $numero);

    $porNumero = $this->withHeaders(dc5Json())->get('/purchase-return/notas?q='.$numero)->assertOk()->json();
    expect(collect($porNumero['notas'])->pluck('chave')->all())->toContain($chave);

    // [T0]: a chave e o número do 99 não acham nada no 98.
    expect($this->withHeaders(dc5Json())->get('/purchase-return/notas?q='.$this->chaveOutro)->assertOk()->json('notas'))->toBe([]);
    $numeroOutro = (int) substr($this->chaveOutro, 25, 9);
    expect(collect($this->withHeaders(dc5Json())->get('/purchase-return/notas?q='.$numeroOutro)->assertOk()->json('notas'))->pluck('chave')->all())
        ->not->toContain($this->chaveOutro);

    // O registro mostra a nota da compra.
    $page = $this->withHeaders(dc5Inertia())->get("/purchase-return/compra/{$this->c['compra']}")->assertOk()->json();
    expect($page['props']['nota']['chave'])->toBe($chave);
});

it('UC-DCREG-02 [T0] liga a nota à compra lançada à mão só com o CNPJ do fornecedor, e uma vez só', function () {
    $base = "/purchase-return/compra/{$this->c['compra']}/nota";

    // CNPJ de outro fornecedor: recusa, nada gravado.
    $this->withHeaders(dc5Json())->post($base, ['chave' => dc5Chave('44555666000177', 123)])->assertStatus(422);
    expect((string) DB::table('transactions')->where('id', $this->c['compra'])->value('chave_entrada'))->toBe('');

    $chave = dc5Chave(DC5_CNPJ_FORNECEDOR, random_int(900000, 999999));
    $this->withHeaders(dc5Json())->post($base, ['chave' => $chave])->assertOk()->assertJsonPath('nota.compra.id', $this->c['compra']);
    expect((string) DB::table('transactions')->where('id', $this->c['compra'])->value('chave_entrada'))->toBe($chave);

    // A mesma nota não vai para outra compra.
    $outra = dc5Compra($this->bizId, $this->loc, (int) $this->usuario->id, $this->p, 1.0, 5.0);
    $this->withHeaders(dc5Json())->post("/purchase-return/compra/{$outra['compra']}/nota", ['chave' => $chave])->assertStatus(422);
    expect((string) DB::table('transactions')->where('id', $outra['compra'])->value('chave_entrada'))->toBe('');

    // [T0]: a compra do 99 não recebe nota pelo 98.
    $this->withHeaders(dc5Json())->post("/purchase-return/compra/{$this->cOutro['compra']}/nota", ['chave' => dc5Chave('99888777000166', 1)])->assertNotFound();
    expect(dc5RetratoVitima($this))->toBe($this->vitima);
});

it('UC-DCREG-03 lê o XML da nota da empresa e mostra a compra candidata; XML de outro destinatário é recusado', function () {
    $cnpjEmpresa = \Modules\NfeBrasil\Support\CnpjDoEmitente::resolver($this->bizId);
    if ($cnpjEmpresa === null) {
        DB::table('business')->where('id', $this->bizId)->update(['tax_number_1' => '12345678000195']);
        $cnpjEmpresa = \Modules\NfeBrasil\Support\CnpjDoEmitente::resolver($this->bizId);
    }
    expect($cnpjEmpresa)->toHaveLength(14);
    $chave = dc5Chave(DC5_CNPJ_FORNECEDOR, random_int(100000, 999999));

    $arquivo = UploadedFile::fake()->createWithContent('nota.xml', dc5Xml($chave, DC5_CNPJ_FORNECEDOR, $cnpjEmpresa));
    $lido = $this->withHeaders(dc5Json())->post('/purchase-return/notas/xml', ['xml' => $arquivo])->assertOk()->json();
    expect($lido['nota']['chave'])->toBe($chave)
        ->and($lido['guardada'])->toBeFalse()
        ->and($lido['aviso'])->not->toBeNull()
        ->and(collect($lido['nota']['candidatas'])->pluck('id')->all())->toContain($this->c['compra']);
    // Com a entrada por XML desligada, nada é guardado.
    expect(DB::table('nfe_dfe_recebidos')->where('chave_44', $chave)->count())->toBe(0);

    $alheio = UploadedFile::fake()->createWithContent('outra.xml', dc5Xml($chave, DC5_CNPJ_FORNECEDOR, '00111222000133'));
    $this->withHeaders(dc5Json())->post('/purchase-return/notas/xml', ['xml' => $alheio])->assertStatus(422);
});

// ── Lista e gaveta ──────────────────────────────────────────────────────────────────────────

it('UC-DEVC-09 [T0] a lista traz as ocorrências DC por estado e a gaveta; a do 99 não aparece nem aceita ação', function () {
    $antes = collect($this->withHeaders(dc5Inertia())->get('/purchase-return?estado=todas')->assertOk()->json('props.abas'))->keyBy('estado');
    $a = $this->withHeaders(dc5Json())->post("/purchase-return/compra/{$this->c['compra']}/concluir", dc5Pedido($this, 3))->assertOk()->json('ocorrencia');

    $page = $this->withHeaders(dc5Inertia())->get('/purchase-return?ver='.$a['id'])->assertOk()->json();
    expect($page['component'])->toBe('PurchaseReturn/Index');
    $abas = collect($page['props']['abas'])->keyBy('estado');
    expect($abas['concluida']['n'])->toBe($antes['concluida']['n'] + 1)->and($abas['rascunho']['n'])->toBe($antes['rascunho']['n']);
    $linha = collect($page['props']['ocorrencias']['linhas'])->firstWhere('id', $a['id']);
    expect($linha)->not->toBeNull()
        ->and((float) $linha['total'])->toBe(37.5)
        ->and($linha['numero'])->toBe($a['numero'])
        ->and($linha['compra_id'])->toBe($this->c['compra']);
    $detalhe = $page['props']['detalhe'];
    expect($detalhe['numero'])->toBe($a['numero'])
        ->and((float) $detalhe['itens'][0]['quantidade'])->toBe(3.0)
        ->and($detalhe['compra']['id'])->toBe($this->c['compra'])
        ->and($detalhe['devolucao_compra'])->not->toBeNull()
        ->and($detalhe['acoes'])->toBe(['continuar' => false, 'excluir' => false, 'cancelar' => true]);

    // [T0] a ocorrência do 99.
    $idAlheio = (int) $this->ocorrenciaOutro->id;
    $alheia = $this->withHeaders(dc5Inertia())->get('/purchase-return?estado=todas&ver='.$idAlheio)->assertOk()->json();
    expect($alheia['props']['detalhe'])->toBeNull()
        ->and(collect($alheia['props']['ocorrencias']['linhas'])->pluck('id')->all())->not->toContain($idAlheio);
    $this->withHeaders(dc5Json())->post("/purchase-return/ocorrencia/{$idAlheio}/cancelar", ['motivo' => 'teste alheio'])->assertNotFound();
    $this->withHeaders(dc5Json())->delete("/purchase-return/ocorrencia/{$idAlheio}")->assertNotFound();
    expect(dc5RetratoVitima($this))->toBe($this->vitima);
});

it('UC-DEVC-09 empresa só com devoluções de antes abre na aba "Por compra"', function () {
    // PRÉ-CONDIÇÃO: o 98 não tem nenhuma ocorrência de compra (senão a aba padrão seria "Todas").
    expect(DB::table('devolucao_ocorrencias')->where('business_id', $this->bizId)->where('area', 'compra')->count())->toBe(0);
    $page = $this->withHeaders(dc5Inertia())->get('/purchase-return')->assertOk()->json();
    expect($page['props']['filtros']['estado'])->toBe('por_compra')
        ->and($page['props']['ocorrencias'])->toBeNull();

    $todas = $this->withHeaders(dc5Inertia())->get('/purchase-return?estado=todas')->assertOk()->json();
    expect($todas['props']['filtros']['estado'])->toBe('');
});

it('UC-DEVC-10 [V0][E0] cancelar na gaveta devolve ao estoque e desfaz o valor: volta ao ANTES', function () {
    $a = $this->withHeaders(dc5Json())->post("/purchase-return/compra/{$this->c['compra']}/concluir", dc5Pedido($this, 3))->assertOk()->json('ocorrencia');
    expect(dc5Retrato($this))->toBe(['estoque' => 47.0, 'devolvido' => 3.0, 'purchase_return_total' => 37.5]);

    $this->withHeaders(dc5Json())->post("/purchase-return/ocorrencia/{$a['id']}/cancelar", [])->assertStatus(422);
    $this->withHeaders(dc5Json())->post("/purchase-return/ocorrencia/{$a['id']}/cancelar", ['motivo' => 'fornecedor recusou'])
        ->assertOk()->assertJsonPath('ocorrencia.estado', 'cancelada');

    // Conta à mão: 47 + 3 = 50; devolvido 3 − 3 = 0; nenhuma devolução efetiva → sem purchase_return.
    expect(dc5Retrato($this))->toBe($this->antes);
    dc5SemDivergencia($this);
    $this->withHeaders(dc5Json())->post("/purchase-return/ocorrencia/{$a['id']}/cancelar", ['motivo' => 'de novo'])->assertStatus(422);
    expect(dc5Retrato($this))->toBe($this->antes);
});

it('UC-DEVC-11 [E0] a tela antiga não regrava nem exclui a devolução de uma compra com ocorrências', function () {
    $this->withHeaders(dc5Json())->post("/purchase-return/compra/{$this->c['compra']}/concluir", dc5Pedido($this, 3))->assertOk();
    $depois = dc5Retrato($this);

    $this->post('/purchase-return', ['transaction_id' => $this->c['compra'], 'returns' => [$this->c['linha'] => '5']])->assertRedirect();
    expect(dc5Retrato($this))->toBe($depois);

    $pr = (int) DB::table('transactions')->where('business_id', $this->bizId)->where('type', 'purchase_return')->where('return_parent_id', $this->c['compra'])->value('id');
    $this->withHeaders(dc5Json())->delete("/purchase-return/{$pr}")->assertOk()->assertJsonPath('success', false);
    expect(dc5Retrato($this))->toBe($depois);
    dc5SemDivergencia($this);
});

it('UC-DCREG-09 o menu "Devolver ao fornecedor" só aparece com permissão, compra recebida e saldo', function () {
    $linhaDaLista = function () {
        $r = $this->withHeaders(dc5Inertia())->get('/purchases')->assertOk()->json();
        $rows = $r['props']['rows'] ?? [];

        return collect($rows)->firstWhere('id', $this->c['compra']);
    };

    $row = $linhaDaLista();
    if ($row === null) {
        $this->markTestSkipped('A lista /purchases não trouxe a compra do fixture (fora das 200 mais recentes).');
    }
    expect($row['pode_devolver'])->toBeTrue();

    $this->withHeaders(dc5Json())->post("/purchase-return/compra/{$this->c['compra']}/concluir", dc5Pedido($this, 10))->assertOk();
    expect($linhaDaLista()['pode_devolver'])->toBeFalse();
});
