<?php

declare(strict_types=1);

// @covers-us US-NFE-002 — conferir antes de emitir e antes de mandar ao contador.
// Contrato: resources/js/Pages/Fiscal/Nfe.casos.md (UC-FNFE-121 e 122) e resources/js/Pages/Sells/Show.casos.md (UC-VSHOW-41)

use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Fiscal\Services\ConferenciaDoMesService;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeInutilizacao;
use Modules\NfeBrasil\Services\Venda\AvisosAntesDeEmitir;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: notas, vendas e produtos vêm do schema real.');
    }
    Storage::fake('local');
    Storage::fake('nfe_fiscal');
    $this->biz = (int) $this->seededTenant()->id;
    $this->outra = (int) $this->seededSupportClientTenant()->id;
    $this->comp = now()->subMonthNoOverflow()->format('Y-m');
});

/** @param array<string,mixed> $campos */
function cdnNota(int $biz, int $numero, string $quando, array $campos = []): NfeEmissao
{
    $n = NfeEmissao::create($campos + ['business_id' => $biz, 'modelo' => '55', 'serie' => '88', 'numero' => $numero, 'status' => 'autorizada', 'valor_total' => 100, 'emitido_em' => $quando]);
    DB::table('nfe_emissoes')->where('id', $n->id)->update(['created_at' => $quando]);

    return $n;
}

/** @param array<string,mixed> $campos */
function cdnVenda(object $t, float $preco, array $campos = []): Transaction
{
    $p = EstoqueFixture::singleProduct($t->biz, false);
    DB::table('variations')->where('id', $p->variationId())->update(['default_sell_price' => 100]);
    DB::table('products')->where('id', $p->productId)->update(['name' => 'Banner de Teste']);
    $id = (int) DB::table('transactions')->insertGetId($campos + ['business_id' => $t->biz, 'location_id' => DB::table('business_locations')->where('business_id', $t->biz)->value('id'),
        'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'invoice_no' => 'CDN-1', 'transaction_date' => now(), 'total_before_tax' => $preco, 'final_total' => $preco,
        'created_by' => EstoqueFixture::userId($t->biz), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('transaction_sell_lines')->insert(['transaction_id' => $id, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => 1, 'quantity_returned' => 0,
        'unit_price' => $preco, 'unit_price_inc_tax' => $preco, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);

    return Transaction::findOrFail($id);
}

it('UC-FNFE-121 · o sistema acha sozinho os números que pularam, sem contar o que já foi inutilizado', function () {
    $mes = $this->comp . '-10 10:00:00';
    cdnNota($this->biz, 10, now()->subMonthsNoOverflow(3)->format('Y-m-d H:i:s')); // antes do mês
    foreach ([13, 14, 20] as $n) {
        cdnNota($this->biz, $n, $mes);
    }
    cdnNota($this->biz, 16, $mes, ['status' => 'rejeitada']); // recusada tem número: não é número pulado
    cdnNota($this->outra, 12, $mes); // a vizinha não tampa buraco daqui
    NfeInutilizacao::create(['business_id' => $this->biz, 'modelo' => '55', 'serie' => '88', 'numero_de' => 17, 'numero_ate' => 18, 'justificativa' => 'Faixa de teste sem nota', 'status' => 'autorizado']);

    $achados = array_values(array_filter(app(ConferenciaDoMesService::class)->numerosPulados($this->biz, $this->comp), fn ($p) => $p['serie'] === '88'));
    expect(array_map(fn ($p) => "{$p['de']}-{$p['ate']}", $achados))->toBe(['11-12', '15-15', '19-19']);

    // E aparece na conferência do pacote do contador, com o atalho para inutilizar.
    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.nfe.view']))->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);
    $v = collect($this->getJson('/fiscal/contabilidade/resumo?competencia=' . $this->comp)->assertOk()->json('validacoes'))->firstWhere('goto', '/fiscal/nfe?inutilizar=55-88-11-12');
    expect($v['label'])->toStartWith('Números 11 a 12 pulados na série 88 de NF-e');
});

it('UC-FSPED-18 · confere as notas do mês contra o SPED e diz a nota e o campo que não batem', function () {
    $mes = $this->comp . '-15 10:00:00';
    [$ano, $m] = array_map('intval', explode('-', $this->comp));
    DB::table('nfe_emissoes')->where('business_id', $this->biz)->whereBetween('emitido_em', [$this->comp . '-01', now()->startOfMonth()])->delete();
    $xml = fn (string $icms) => '<nfeProc><NFe><infNFe><ide><tpAmb>1</tpAmb></ide><total><ICMSTot><vBC>100.00</vBC><vICMS>' . $icms . '</vICMS><vNF>100.00</vNF></ICMSTot></total></infNFe></NFe></nfeProc>';
    Storage::disk('nfe_fiscal')->put('teste/igual.xml', $xml('0.00'));
    Storage::disk('nfe_fiscal')->put('teste/icms.xml', $xml('17.00'));
    DB::table('business')->where('id', $this->biz)->update(['cnpj' => '11222333000181', 'ie' => '251040852']); // pii-allowlist (documento fictício)
    $chave = fn (int $n) => str_pad((string) $n, 44, '9', STR_PAD_LEFT);
    cdnNota($this->biz, 51, $mes, ['xml_path' => 'teste/igual.xml', 'chave_44' => $chave(51)]);
    cdnNota($this->biz, 52, $mes, ['xml_path' => 'teste/icms.xml', 'chave_44' => $chave(52)]);
    cdnNota($this->biz, 53, $mes, ['xml_path' => 'teste/igual.xml', 'chave_44' => $chave(53), 'status' => 'cancelada']);
    cdnNota($this->outra, 54, $mes, ['xml_path' => 'teste/icms.xml', 'chave_44' => $chave(54)]);

    $sessao = ['business.id' => $this->biz, 'user.business_id' => $this->biz];
    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.sped.export']))->withSession($sessao);
    $r = $this->getJson("/fiscal/sped/conferir/{$ano}/{$m}")->assertOk()->json();

    expect($r['notas'])->toBe(3)->and($r['no_sped'])->toBe(2)
        ->and(array_map(fn ($d) => $d['nota'] . ' | ' . $d['problema'], $r['diferencas']))->toBe([
            'NF-e 52, série 88 | Valor diferente',
            'NF-e 53, série 88 | Nota cancelada que não está no SPED',
        ])
        ->and($r['diferencas'][0]['campos'])->toEqual([['campo' => 'ICMS', 'nota' => 17, 'sped' => 0]]);

    $this->actingAs($this->usuarioComPermissoes(['fiscal.access']))->withSession($sessao);
    $this->getJson("/fiscal/sped/conferir/{$ano}/{$m}")->assertForbidden();
});

it('UC-FNFE-122 · o relatório do mês traz o imposto de cada nota, só da empresa, e não vira fórmula na planilha', function () {
    $xml = '<nfeProc><NFe><infNFe><dest><xNome>=SOMA(1)</xNome></dest><det><prod><CFOP>5102</CFOP></prod></det><total><ICMSTot><vBC>100.00</vBC><vICMS>17.00</vICMS><vST>0.00</vST>'
        . '<vIPI>5.00</vIPI><vPIS>0.65</vPIS><vCOFINS>3.00</vCOFINS><vNF>105.00</vNF></ICMSTot><IBSCBSTot><gIBS><vIBS>0.08</vIBS></gIBS><gCBS><vCBS>8.25</vCBS></gCBS></IBSCBSTot></total></infNFe></NFe></nfeProc>';
    Storage::disk('local')->put('teste/cdn.xml', $xml);
    $mes = $this->comp . '-10 10:00:00';
    cdnNota($this->biz, 31, $mes, ['xml_path' => 'teste/cdn.xml', 'valor_total' => 105]);
    cdnNota($this->biz, 32, $mes, ['xml_path' => 'teste/cdn.xml', 'valor_total' => 105, 'status' => 'cancelada']);
    cdnNota($this->outra, 33, $mes, ['xml_path' => 'teste/cdn.xml']);
    Storage::disk('local')->put('teste/homologacao.xml', str_replace('<infNFe>', '<infNFe><ide><tpAmb>2</tpAmb></ide>', $xml));
    cdnNota($this->biz, 34, $mes, ['xml_path' => 'teste/homologacao.xml']); // nota de teste fica fora

    $sessao = ['business.id' => $this->biz, 'user.business_id' => $this->biz];
    $url = '/fiscal/contabilidade/relatorio?competencia=' . $this->comp;
    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.nfe.view']))->withSession($sessao)->get($url)->assertStatus(403);
    $csv = $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.nfe.view', 'fiscal.nfe.acoes']))->withSession($sessao)->get($url)->assertOk()->getContent();
    $linhas = array_values(array_filter(explode("\r\n", $csv), fn ($l) => str_contains($l, '"88"')));
    expect($linhas)->toHaveCount(2)
        ->and($linhas[0])->toBe("\"NF-e\";\"88\";\"31\";\"10/" . substr($this->comp, 5) . '/' . substr($this->comp, 0, 4)
            . "\";\"Autorizada\";\"'=SOMA(1)\";\"5102\";105,00;100,00;17,00;0,00;5,00;0,65;3,00;0,08;8,25;\"\"")
        ->and($linhas[1])->toContain('"Cancelada"');
    // A cancelada aparece, mas não soma no total.
    $soma = fn (string $c) => array_sum(array_map(fn ($n) => $n['Situação'] === 'Autorizada' ? $n[$c] : 0, app(ConferenciaDoMesService::class)->notas($this->biz, $this->comp)));
    expect($csv)->toContain('"Total autorizadas";"";"";' . number_format($soma('Valor'), 2, ',', '') . ';');
});

it('UC-VSHOW-41 · antes de emitir, a prévia é o XML de verdade e avisa nota repetida e preço fora do comum', function () {
    $contato = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'created_by' => EstoqueFixture::userId($this->biz), 'type' => 'customer', 'name' => 'Cliente de Teste',
        'tax_number' => '529.982.247-25', 'state' => 'SC', 'city' => 'Tubarao', 'city_code' => '4218707', // pii-allowlist (documento fictício)
        'address_line_1' => 'Rua D', 'neighborhood' => 'Centro', 'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $antiga = cdnVenda($this, 100, ['contact_id' => $contato]);
    $nova = cdnVenda($this, 100, ['contact_id' => $contato, 'invoice_no' => 'CDN-2']);
    expect(AvisosAntesDeEmitir::de($nova))->toBe([]);

    $nota = cdnNota($this->biz, 41, now()->subDay()->format('Y-m-d H:i:s'), ['transaction_id' => $antiga->id]);
    expect(AvisosAntesDeEmitir::de($nova))->toHaveCount(1)->and(AvisosAntesDeEmitir::de($nova)[0])->toContain('já tem a nota 41 do mesmo valor')
        ->and(AvisosAntesDeEmitir::de($antiga)[0])->toBe('Esta venda já tem a nota 41 autorizada.');
    DB::table('contacts')->where('id', $contato)->update(['is_default' => 1]); // cliente do balcão
    expect(AvisosAntesDeEmitir::de($nova))->toBe([]);
    $nota->forceFill(['emitido_em' => now()->subDays(20)])->save();
    DB::table('contacts')->where('id', $contato)->update(['is_default' => 0]);
    expect(AvisosAntesDeEmitir::de($nova))->toBe([]);

    expect(AvisosAntesDeEmitir::de(cdnVenda($this, 1000)))->toBe(['Banner de Teste: o preço está mais de 5 vezes acima do preço do cadastro.'])
        ->and(AvisosAntesDeEmitir::de(cdnVenda($this, 10)))->toBe(['Banner de Teste: o preço está menos de um quinto do preço do cadastro.']);

    // A rota: XML montado pela emissão, sem gravar nota; venda de outra empresa não existe aqui.
    DB::table('nfe_business_configs')->where('business_id', $this->biz)->delete();
    DB::table('nfe_business_configs')->insert(['business_id' => $this->biz, 'regime' => 'simples', 'created_at' => now(), 'updated_at' => now(),
        'tributacao_default' => json_encode(['ncm_default' => '49111090', 'cfop' => '5102', 'csosn' => '102'])]);
    $cidade = (int) (DB::table('cities')->value('id') ?? DB::table('cities')->insertGetId(['nome' => 'Tubarao', 'uf' => 'SC']));
    DB::table('cidades')->updateOrInsert(['id' => $cidade], ['descricao' => 'Tubarao', 'uf' => 'SC', 'officeimpresso_codigo' => 4218707, 'business_id' => $this->biz]);
    DB::table('business')->where('id', $this->biz)->update(['cidade_id' => $cidade, 'cnpj' => '11222333000181', 'razao_social' => 'EMPRESA DE TESTE LTDA', 'ie' => '251040852', 'rua' => 'RUA B',
        'numero' => '1', 'bairro' => 'CENTRO', 'cep' => '88701000']);
    DB::table('business_locations')->where('business_id', $this->biz)->update(['state' => 'SC']);
    $antes = NfeEmissao::where('business_id', $this->biz)->count();
    $this->actingAs($this->usuarioComPermissoes(['sell.view', 'fiscal.access', 'nfebrasil.emit.manage', 'fiscal.nfe.view']))->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);
    $r = $this->getJson("/nfe-brasil/api/transactions/{$nova->id}/previa")->assertOk()->json();
    expect($r['xml'])->toContain('<xProd>Banner de Teste</xProd>')->toContain('<CSOSN>102</CSOSN>')->toContain('<vNF>100.00</vNF>')
        ->and(NfeEmissao::where('business_id', $this->biz)->count())->toBe($antes);
    DB::table('transactions')->where('id', $nova->id)->update(['business_id' => $this->outra]);
    $this->getJson("/nfe-brasil/api/transactions/{$nova->id}/previa")->assertNotFound();
});

it('UC-VSHOW-46 · a prévia vem em palavras, com o que foi recebido no Financeiro, na NF-e e na NFC-e, sem gravar nota', function () {
    DB::table('nfe_business_configs')->where('business_id', $this->biz)->delete();
    DB::table('nfe_business_configs')->insert(['business_id' => $this->biz, 'regime' => 'simples', 'created_at' => now(), 'updated_at' => now(),
        'tributacao_default' => json_encode(['ncm_default' => '49111090', 'cfop' => '5102', 'csosn' => '102'])]);
    $cidade = (int) (DB::table('cities')->value('id') ?? DB::table('cities')->insertGetId(['nome' => 'Tubarao', 'uf' => 'SC']));
    DB::table('cidades')->updateOrInsert(['id' => $cidade], ['descricao' => 'Tubarao', 'uf' => 'SC', 'officeimpresso_codigo' => 4218707, 'business_id' => $this->biz]);
    DB::table('business')->where('id', $this->biz)->update(['cidade_id' => $cidade, 'cnpj' => '11222333000181', 'razao_social' => 'EMPRESA DE TESTE LTDA', 'ie' => '251040852', 'rua' => 'RUA B',
        'numero' => '1', 'bairro' => 'CENTRO', 'cep' => '88701000']);
    DB::table('business_locations')->where('business_id', $this->biz)->update(['state' => 'SC']);
    $semCpf = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'created_by' => EstoqueFixture::userId($this->biz), 'type' => 'customer', 'name' => 'Cliente sem CPF',
        'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $venda = cdnVenda($this, 100, ['contact_id' => $semCpf]);
    $titulo = (int) DB::table('fin_titulos')->insertGetId(['business_id' => $this->biz, 'numero' => 'CDN-46', 'tipo' => 'receber', 'status' => 'parcial', 'valor_total' => 100, 'valor_aberto' => 70,
        'moeda' => 'BRL', 'emissao' => now(), 'vencimento' => now()->addDays(20), 'competencia_mes' => now()->format('Y-m'), 'origem' => 'venda', 'origem_id' => $venda->id,
        'created_by' => EstoqueFixture::userId($this->biz), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('transaction_payments')->where('transaction_id', $venda->id)->delete();
    DB::table('fin_titulo_baixas')->insert(['business_id' => $this->biz, 'titulo_id' => $titulo, 'valor_baixa' => 30, 'data_baixa' => now(), 'meio_pagamento' => 'pix',
        'idempotency_key' => (string) \Illuminate\Support\Str::uuid(), 'created_by' => EstoqueFixture::userId($this->biz)]);

    $antes = NfeEmissao::where('business_id', $this->biz)->count();
    $this->actingAs($this->usuarioComPermissoes(['sell.view', 'fiscal.access', 'nfebrasil.emit.manage', 'fiscal.nfe.view']))->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);
    $r = $this->getJson("/nfe-brasil/api/transactions/{$venda->id}/previa?modelo=65")->assertOk()->json();
    expect($r['resumo'])->toMatchArray(['total' => 100, 'pagamentos' => [['nome' => 'Pix', 'valor' => 30], ['nome' => 'A prazo', 'valor' => 70]]])
        ->and($r['xml'])->toContain('<mod>65</mod>')
        ->and(implode(' ', $r['avisos']))->not->toContain('NF-e não sai sem ele')
        // A empresa do teste não tem certificado: a prévia aparece e já diz o que falta, com o botão do Emitir.
        ->and($r['error'])->toBe('certificado_indisponivel')->and($r['acao'])->toBe(['label' => 'Enviar o certificado', 'url' => '/fiscal/config?tab=cert']);
    $emitir = $this->postJson("/nfe-brasil/transactions/{$venda->id}/emitir", ['modelo' => '65'])->assertStatus(422)->json();
    expect(array_intersect_key($r, $emitir))->toBe($emitir);
    cdnCertificado(now()->subDay());
    expect($this->getJson("/nfe-brasil/api/transactions/{$venda->id}/previa?modelo=65")->assertOk()->json('message'))->toContain('venceu');
    cdnCertificado(now()->addYear());
    expect($this->getJson("/nfe-brasil/api/transactions/{$venda->id}/previa?modelo=65")->assertOk()->json())->not->toHaveKey('message');

    DB::table('contacts')->where('id', $semCpf)->update(['tax_number' => '529.982.247-25', 'state' => 'SC', 'city' => 'Tubarao', 'city_code' => '4218707', // pii-allowlist (documento fictício)
        'address_line_1' => 'Rua D', 'numero' => '5', 'neighborhood' => 'Centro', 'zip_code' => '88701000']);
    $r = $this->getJson("/nfe-brasil/api/transactions/{$venda->id}/previa")->assertOk()->json();
    expect($r['resumo'])->toMatchArray(['teste' => true, 'cliente' => 'Cliente sem CPF', 'total' => 100, 'pagamentos' => [['nome' => 'Pix', 'valor' => 30], ['nome' => 'A prazo', 'valor' => 70]]])
        ->and($r['xml'])->toContain('<mod>55</mod>')
        ->and(NfeEmissao::where('business_id', $this->biz)->count())->toBe($antes);
});

/** Troca só a leitura do certificado: nada é assinado nem enviado. */
function cdnCertificado(DateTimeInterface $ate): void
{
    test()->mock(Modules\NfeBrasil\Services\CertificadoService::class)->shouldReceive('carregarParaSefaz')->andReturn(['pfx_binary' => '', 'senha' => '', 'valido_ate' => $ate, 'source' => 'teste']);
}

it('UC-VSHOW-46 · quando a nota não pode sair, a prévia dá a mesma frase e o mesmo botão do Emitir', function (Closure $quebrar, string $modelo, string $erro, string $texto, string $botao) {
    DB::table('nfe_business_configs')->where('business_id', $this->biz)->delete();
    DB::table('nfe_business_configs')->insert(['business_id' => $this->biz, 'regime' => 'simples', 'created_at' => now(), 'updated_at' => now(),
        'tributacao_default' => json_encode(['ncm_default' => '49111090', 'cfop' => '5102', 'csosn' => '102'])]);
    $cidade = (int) (DB::table('cities')->value('id') ?? DB::table('cities')->insertGetId(['nome' => 'Tubarao', 'uf' => 'SC']));
    DB::table('cidades')->updateOrInsert(['id' => $cidade], ['descricao' => 'Tubarao', 'uf' => 'SC', 'officeimpresso_codigo' => 4218707, 'business_id' => $this->biz]);
    DB::table('business')->where('id', $this->biz)->update(['cidade_id' => $cidade, 'cnpj' => '11222333000181', 'razao_social' => 'EMPRESA DE TESTE LTDA', 'ie' => '251040852', 'rua' => 'RUA B',
        'numero' => '1', 'bairro' => 'CENTRO', 'cep' => '88701000']);
    DB::table('business_locations')->where('business_id', $this->biz)->update(['state' => 'SC']);
    $cliente = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'created_by' => EstoqueFixture::userId($this->biz), 'type' => 'customer', 'name' => 'Cliente de Teste',
        'tax_number' => '529.982.247-25', 'state' => 'SC', 'city' => 'Tubarao', 'city_code' => '4218707', // pii-allowlist (documento fictício)
        'address_line_1' => 'Rua D', 'numero' => '5', 'neighborhood' => 'Centro', 'zip_code' => '88701000', 'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $venda = cdnVenda($this, 100, ['contact_id' => $cliente]);
    $quebrar($venda, $cliente, $this->biz);

    $antes = NfeEmissao::where('business_id', $this->biz)->count();
    $this->actingAs($this->usuarioComPermissoes(['sell.view', 'fiscal.access', 'nfebrasil.emit.manage', 'fiscal.nfe.view']))->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);
    $previa = $this->getJson("/nfe-brasil/api/transactions/{$venda->id}/previa?modelo={$modelo}")->assertStatus(422)->json();
    expect($previa['error'])->toBe($erro)->and($previa['message'])->toContain($texto)->not->toMatch('/Transaction|Business|Exception/')
        ->and($previa['acao']['label'])->toBe($botao)->and($previa['acao']['url'])->not->toBeEmpty()->and($previa['xml'])->toBeNull();

    $emitir = $this->postJson("/nfe-brasil/transactions/{$venda->id}/emitir", ['modelo' => $modelo])->assertStatus(422)->json();
    expect(array_intersect_key($previa, $emitir))->toBe($emitir)
        ->and(NfeEmissao::where('business_id', $this->biz)->whereIn('status', ['autorizada', 'pendente'])->count())->toBe($antes);
})->with([
    'venda zerada' => [fn ($v) => DB::table('transactions')->where('id', $v->id)->update(['final_total' => 0]), '65', 'venda_sem_valor', 'total zerado', 'Abrir a venda'],
    'orçamento' => [fn ($v) => DB::table('transactions')->where('id', $v->id)->update(['status' => 'draft']), '55', Modules\NfeBrasil\Exceptions\VendaNaoFechadaException::ERRO, '', 'Abrir a venda'],
    'sem NCM padrão' => [function ($v, $c, $biz) {
        DB::table('nfe_business_configs')->where('business_id', $biz)->update(['tributacao_default' => json_encode(['cfop' => '5102', 'csosn' => '102'])]);
        DB::table('products')->whereIn('id', DB::table('transaction_sell_lines')->where('transaction_id', $v->id)->pluck('product_id'))->update(['ncm' => null]);
    }, '55', 'ncm_padrao_ausente', 'Escolha o NCM padrão', 'Escolher NCM padrão'],
    'cidade que não é do estado' => [function ($v, $c) {
        cdnCertificado(now()->addYear()); // o Emitir confere o certificado antes da cidade
        DB::table('contacts')->where('id', $c)->update(['state' => 'SP', 'city' => 'Cidade Inventada', 'city_code' => null]);
    }, '55', 'cidade_do_cliente', 'cidade', 'Abrir o cadastro do cliente'],
]);

it('UC-VSHOW-46 · erro que ninguém previu na prévia vira chamado, e compra não tem prévia', function () {
    $venda = cdnVenda($this, 100);
    $this->mock(Modules\NfeBrasil\Services\NfeService::class)->shouldReceive('previaDaTransaction')->andThrow(new TypeError('Undefined array key "vbc"'));
    $this->actingAs($this->usuarioComPermissoes(['sell.view', 'fiscal.access', 'nfebrasil.emit.manage', 'fiscal.nfe.view']))->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);
    $r = $this->getJson("/nfe-brasil/api/transactions/{$venda->id}/previa")->assertStatus(500)->json();
    expect($r['error'])->toBe('emissao_falhou')->and($r['message'])->not->toContain('array key')->and($r['acao']['label'])->toBe('Avisar a equipe')->and($r['xml'])->toBeNull();
    DB::table('transactions')->where('id', $venda->id)->update(['type' => 'purchase']);
    $this->getJson("/nfe-brasil/api/transactions/{$venda->id}/previa")->assertNotFound();
});

// Contrato: resources/js/Pages/Sells/Index.casos.md (UC-SH-35). A emissão é a de verdade; só o arquivo do certificado é dublê.
it('UC-SH-35 · a lista "Pronto para faturar" e os botões Emitir dizem a mesma coisa', function (Closure $mudar, bool $certificado, bool $nfe, bool $nfce, string $resumo) {
    DB::table('nfe_business_configs')->where('business_id', $this->biz)->delete();
    DB::table('nfe_business_configs')->insert(['business_id' => $this->biz, 'regime' => 'simples', 'created_at' => now(), 'updated_at' => now(),
        'tributacao_default' => json_encode(['ncm_default' => '49111090', 'cfop' => '5102', 'csosn' => '102'])]);
    $cidade = (int) (DB::table('cities')->value('id') ?? DB::table('cities')->insertGetId(['nome' => 'Tubarao', 'uf' => 'SC']));
    DB::table('cidades')->updateOrInsert(['id' => $cidade], ['descricao' => 'Tubarao', 'uf' => 'SC', 'officeimpresso_codigo' => 4218707, 'business_id' => $this->biz]);
    DB::table('business')->where('id', $this->biz)->update(['cidade_id' => $cidade, 'cnpj' => '11222333000181', 'razao_social' => 'EMPRESA DE TESTE LTDA', 'ie' => '251040852', 'rua' => 'RUA B',
        'numero' => '1', 'bairro' => 'CENTRO', 'cep' => '88701000']);
    DB::table('business_locations')->where('business_id', $this->biz)->update(['state' => 'SC']);
    DB::table('nfe_certificados')->where('business_id', $this->biz)->update(['ativo' => 0]);
    $cliente = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'created_by' => EstoqueFixture::userId($this->biz), 'type' => 'customer', 'name' => 'Cliente de Teste',
        'tax_number' => '529.982.247-25', 'state' => 'SC', 'city' => 'Tubarao', 'city_code' => '4218707', // pii-allowlist (documento fictício)
        'address_line_1' => 'Rua D', 'numero' => '5', 'neighborhood' => 'Centro', 'zip_code' => '88701000', 'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $venda = cdnVenda($this, 100, ['contact_id' => $cliente]);
    if ($certificado) {
        cdnCertificado(now()->addYear());
    }
    $mudar($venda, $cliente, $this->biz);

    $antes = NfeEmissao::where('business_id', $this->biz)->count();
    $this->actingAs($this->usuarioComPermissoes(['direct_sell.view', 'sell.view', 'fiscal.access', 'nfebrasil.emit.manage', 'fiscal.nfe.view']))->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);
    $previa = fn (string $m) => $this->getJson("/nfe-brasil/api/transactions/{$venda->id}/previa?modelo={$m}")->json();
    [$p55, $p65] = [$previa('55'), $previa('65')];
    expect([isset($p55['message']), isset($p65['message'])])->toBe([! $nfe, ! $nfce]); // o que os botões fazem hoje

    $lista = app(App\Services\Sells\ProntidaoDaVendaParaFaturar::class)->daVenda($this->biz, (int) $venda->id);
    $faltas = array_filter($lista['itens'], fn ($i) => ! $i['ok'] && ! $i['informativo']);
    expect($lista['resumo'])->toBe($resumo . ' O que está como aviso não impede a nota.')->and($lista['faltam'])->toBe(count($faltas))
        ->and($lista['pronto'])->toBe($nfe && $nfce);
    // Aviso nunca diz que falta alguma coisa.
    expect(implode(' ', array_column(array_filter($lista['itens'], fn ($i) => $i['informativo']), 'texto')))->not->toMatch('/\bfalta/i');
    // Ver a lista não grava nota nem gasta número.
    expect(NfeEmissao::where('business_id', $this->biz)->count())->toBe($antes);
})->with([
    'venda não entregue e produto sem natureza dita' => [fn () => null, true, true, true, 'Tudo certo para emitir a nota.'],
    'sem certificado' => [fn () => null, false, false, false, 'Falta 1 item para emitir a nota.'],
    'cliente sem CPF' => [fn ($v, $c) => DB::table('contacts')->where('id', $c)->update(['tax_number' => null]), true, false, true, 'Tudo certo para a NFC-e. Para a NF-e, falta 1 item.'],
    'cliente sem a rua: a NF-e não sai (UC-FNFE-154)' => [fn ($v, $c) => DB::table('contacts')->where('id', $c)->update(['address_line_1' => null]), true, false, true, 'Tudo certo para a NFC-e. Para a NF-e, falta 1 item.'],
    'venda no nome do consumidor' => [fn ($v, $c) => DB::table('contacts')->where('id', $c)->update(['tax_number' => null, 'is_default' => 1]), true, false, true, 'Tudo certo para a NFC-e. Para a NF-e, falta 1 item.'],
    'sem NCM padrão e sem certificado: as duas de uma vez' => [function ($v, $c, $biz) {
        DB::table('nfe_business_configs')->where('business_id', $biz)->update(['tributacao_default' => json_encode(['cfop' => '5102', 'csosn' => '102'])]);
    }, false, false, false, 'Faltam 2 itens para emitir a nota.'],
    'venda zerada' => [fn ($v) => DB::table('transactions')->where('id', $v->id)->update(['final_total' => 0]), true, false, false, 'Falta 1 item para emitir a nota.'],
    'orçamento' => [fn ($v) => DB::table('transactions')->where('id', $v->id)->update(['status' => 'draft']), true, false, false, 'Falta 1 item para emitir a nota.'],
]);
