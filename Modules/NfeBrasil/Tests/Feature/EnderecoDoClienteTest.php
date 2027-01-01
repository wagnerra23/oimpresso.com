<?php

declare(strict_types=1);

// Contrato: resources/js/Pages/Fiscal/Nfe.casos.md (UC-FNFE-154).

use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\NfeService;
use Modules\RecurringBilling\Models\Invoice;
use NFePHP\NFe\Tools;
use Tests\Support\EstoqueFixture;

/** A emissão é a de verdade até o envio; só o certificado e a SEFAZ são dublês. Empresa e cliente fictícios. */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: vendas e notas vêm do schema real.');
    }
    Storage::fake('nfe_fiscal');
    $this->biz = $biz = (int) $this->seededTenant()->id;
    session(['business.id' => $biz, 'user.business_id' => $biz]);
    DB::table('nfe_business_configs')->where('business_id', $biz)->delete();
    DB::table('nfe_business_configs')->insert(['business_id' => $biz, 'regime' => 'simples', 'created_at' => now(), 'updated_at' => now(),
        'tributacao_default' => json_encode(['ncm_default' => '49111090', 'cfop' => '5102', 'csosn' => '102'])]);
    $cidade = (int) (DB::table('cities')->value('id') ?? DB::table('cities')->insertGetId(['nome' => 'Tubarao', 'uf' => 'SC']));
    DB::table('cidades')->updateOrInsert(['id' => $cidade], ['descricao' => 'Tubarao', 'uf' => 'SC', 'officeimpresso_codigo' => 4218707, 'business_id' => $biz]);
    DB::table('business')->where('id', $biz)->update(['cidade_id' => $cidade, 'cnpj' => '11222333000181', 'razao_social' => 'EMPRESA DE TESTE LTDA', 'ie' => '251040852', 'rua' => 'RUA B', // pii-allowlist (documento fictício)
        'numero' => '1', 'bairro' => 'BAIRRO DA EMPRESA', 'cep' => '88701000', 'numero_serie_nfe' => 78, 'numero_serie_nfce' => 78]);
    DB::table('business_locations')->where('business_id', $biz)->update(['state' => 'SC']);

    $this->cliente = (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'created_by' => EstoqueFixture::userId($biz), 'type' => 'customer', 'name' => 'Cliente de Teste',
        'tax_number' => '529.982.247-25', 'state' => 'SC', 'city' => 'Tubarao', 'city_code' => '4218707', // pii-allowlist (documento fictício)
        'address_line_1' => 'Rua D', 'numero' => '5', 'neighborhood' => 'Vila Nova', 'zip_code' => '88701000', 'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $this->mudar = fn (array $c) => DB::table('contacts')->where('id', $this->cliente)->update($c);
    $produto = EstoqueFixture::singleProduct($biz, false);
    $this->venda = (int) DB::table('transactions')->insertGetId(['business_id' => $biz, 'location_id' => EstoqueFixture::locationId($biz), 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due',
        'contact_id' => $this->cliente, 'invoice_no' => 'END-' . uniqid(), 'transaction_date' => now(), 'total_before_tax' => 100, 'final_total' => 100,
        'created_by' => EstoqueFixture::userId($biz), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('transaction_sell_lines')->insert(['transaction_id' => $this->venda, 'product_id' => $produto->productId, 'variation_id' => $produto->variationId(), 'quantity' => 1,
        'quantity_returned' => 0, 'unit_price' => 100, 'unit_price_inc_tax' => 100, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);

    $this->enviados = [];
    $cert = Mockery::mock(CertificadoService::class);
    $cert->shouldReceive('carregarParaSefaz')->andReturn(['pfx_binary' => 'x', 'senha' => 'x', 'valido_ate' => now()->addYear(), 'source' => 'teste']);
    $tools = Mockery::mock(Tools::class);
    $tools->shouldReceive('signNFe')->andReturnUsing(fn (string $xml) => $xml);
    $tools->shouldReceive('sefazEnviaLote')->andReturnUsing(function (array $xmls) {
        $this->enviados[] = $xmls[0];
        preg_match('/Id="NFe(\d{44})"/', $xmls[0], $m);

        return '<retEnviNFe versao="4.00" xmlns="http://www.portalfiscal.inf.br/nfe"><tpAmb>2</tpAmb><cStat>104</cStat><xMotivo>Lote processado</xMotivo><protNFe versao="4.00"><infProt><tpAmb>2</tpAmb>'
            . "<chNFe>{$m[1]}</chNFe><dhRecbto>" . now()->format('Y-m-d\TH:i:sP') . '</dhRecbto><nProt>142260000000001</nProt><digVal>x</digVal><cStat>100</cStat><xMotivo>Autorizado o uso da NF-e</xMotivo></infProt></protNFe></retEnviNFe>';
    });
    $this->svc = new NfeService($cert, fn () => $tools);
    app()->instance(NfeService::class, $this->svc);
    $this->notas = fn (): int => NfeEmissao::where('business_id', $this->biz)->where('serie', '78')->count();
    $this->entrar = fn () => $this->actingAs($this->usuarioComPermissoes(['direct_sell.view', 'sell.view', 'fiscal.access', 'fiscal.nfe.view', 'nfebrasil.emit.manage', 'access_all_locations']))
        ->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);
});

dataset('sem endereço', [
    'sem rua' => [['address_line_1' => null], 'Falta a rua no cadastro do cliente.', 'endereco'],
    'sem bairro' => [['neighborhood' => null], 'Falta o bairro no cadastro do cliente.', 'bairro'],
    'sem cidade' => [['city' => '', 'city_code' => null], 'Falta a cidade no cadastro do cliente.', 'cidade'],
    'sem estado' => [['state' => null], 'Falta a sigla do estado no cadastro do cliente.', 'uf'],
    'estado que não existe' => [['state' => 'Santa Cat.'], 'Falta a sigla do estado no cadastro do cliente.', 'uf'],
    'duas letras que não são estado' => [['state' => 'XX'], 'Falta a sigla do estado no cadastro do cliente.', 'uf'],
    'sem rua nem bairro, e o CEP pela metade' => [['address_line_1' => ' ', 'neighborhood' => '', 'zip_code' => '8870'], 'Falta a rua, o bairro e o CEP completo no cadastro do cliente.', 'endereco'],
]);

it('UC-FNFE-154 · o Emitir e a prévia recusam o cliente sem endereço, com o botão que abre o cadastro no campo que falta, e nenhum número é gasto', function (array $cadastro, string $frase, string $campo) {
    ($this->mudar)($cadastro);
    ($this->entrar)();
    foreach ([$this->postJson("/nfe-brasil/transactions/{$this->venda}/emitir", ['modelo' => '55']), $this->getJson("/nfe-brasil/api/transactions/{$this->venda}/previa?modelo=55")] as $r) {
        expect($r->status())->toBe(422)->and($r->json('message'))->toStartWith($frase)
            ->and($r->json('acao'))->toMatchArray(['label' => 'Abrir o cadastro do cliente', 'url' => "/contacts/{$this->cliente}?tab=endereco&campo={$campo}"]);
    }
    expect(($this->notas)())->toBe(0)->and($this->enviados)->toBe([]);
})->with('sem endereço');

it('UC-FNFE-154 · o Retransmitir também recusa e não gasta número', function (array $cadastro) {
    NfeEmissao::create(['business_id' => $this->biz, 'transaction_id' => $this->venda, 'modelo' => '55', 'serie' => '78', 'numero' => 501, 'status' => 'rejeitada', 'cstat' => '232', 'valor_total' => 100, 'tp_emis' => 1]);
    $antiga = (int) NfeEmissao::where('transaction_id', $this->venda)->value('id');
    ($this->mudar)($cadastro);
    expect(fn () => $this->svc->retransmitir($this->biz, $antiga))->toThrow(RuntimeException::class, 'Cliente sem o endereço da NF-e');
    expect(($this->notas)())->toBe(1)->and(NfeEmissao::find($antiga)->status)->toBe('rejeitada')->and((int) NfeEmissao::find($antiga)->transaction_id)->toBe($this->venda)->and($this->enviados)->toBe([]);
})->with('sem endereço');

// A carga do Delphi grava em outras colunas: rua, bairro, cep e cpf_cnpj, com o número à parte.
dataset('carga do Delphi', [[['address_line_1' => null, 'neighborhood' => null, 'zip_code' => null, 'tax_number' => null, 'rua' => 'Rua do Cadastro Antigo', 'numero' => '77', 'bairro' => 'Oficinas', 'cep' => '88701-000', 'cpf_cnpj' => '529.982.247-25']]]); // pii-allowlist (documento fictício)

it('UC-FNFE-154 · o cliente que veio do Delphi emite com o endereço das colunas dele, e o cadastro não muda', function (array $cadastro) {
    ($this->mudar)($cadastro);
    $antes = (array) DB::table('contacts')->find($this->cliente);
    ($this->entrar)();
    $this->getJson("/nfe-brasil/api/transactions/{$this->venda}/previa?modelo=55")->assertOk();
    $item = collect(app(\App\Services\Sells\ProntidaoDaVendaParaFaturar::class)->daVenda($this->biz, $this->venda)['itens'])->firstWhere('chave', 'cliente_fiscal');
    expect($item['texto'])->toStartWith('Dados fiscais do cliente completos');

    expect($this->svc->emitirParaTransaction(Transaction::findOrFail($this->venda), '55')->status)->toBe('autorizada')
        ->and($this->enviados[0])->toContain('<xLgr>Rua do Cadastro Antigo</xLgr><nro>77</nro><xBairro>Oficinas</xBairro><cMun>4218707</cMun>')->toContain('<CEP>88701000</CEP>')
        ->and((array) DB::table('contacts')->find($this->cliente))->toBe($antes);
})->with('carga do Delphi');

it('UC-FNFE-154 · a devolução, a fatura recorrente e quem monta o destinatário leem o mesmo endereço do Delphi', function (array $cadastro) {
    ($this->mudar)($cadastro);
    $dest = (new ReflectionMethod(\Modules\NfeBrasil\Services\DevolucaoService::class, 'destinatarioDaVenda'))->invoke(app(\Modules\NfeBrasil\Services\DevolucaoService::class), $this->biz, $this->venda, 'SC');
    expect($dest)->toMatchArray(['logradouro' => 'Rua do Cadastro Antigo', 'numero' => '77', 'bairro' => 'Oficinas', 'cep' => '88701000'])->not->toHaveKey('falta_no_endereco');
    $fatura = Invoice::create(['business_id' => $this->biz, 'contact_id' => $this->cliente, 'numero_documento' => 'FAT-' . uniqid(), 'valor' => 100, 'vencimento' => now()->toDateString(), 'status' => 'paid']);
    expect($this->svc->emitirParaInvoice($fatura->fresh())->status)->toBe('autorizada')
        ->and($this->enviados[0])->toContain('<xLgr>Rua do Cadastro Antigo</xLgr><nro>77</nro><xBairro>Oficinas</xBairro>');
})->with('carga do Delphi');

// Os dois formatos preenchidos, com ruas diferentes: o de hoje em Criciúma, o da carga em Tubarão.
dataset('dois endereços', [[['address_line_1' => 'Av. Nova, 500', 'city' => 'Criciuma', 'city_code' => '4204608', 'neighborhood' => null, 'zip_code' => null,
    'rua' => 'Rua Velha', 'numero' => '77', 'bairro' => 'Oficinas', 'cep' => '88701-000']]]);

it('UC-FNFE-154 · com ruas diferentes nos dois formatos a nota não mistura: recusa e pede o que falta', function (array $cadastro) {
    ($this->mudar)($cadastro);
    ($this->entrar)();
    foreach ([$this->postJson("/nfe-brasil/transactions/{$this->venda}/emitir", ['modelo' => '55']), $this->getJson("/nfe-brasil/api/transactions/{$this->venda}/previa?modelo=55")] as $r) {
        expect($r->status())->toBe(422)->and($r->json('message'))->toStartWith('Falta o número (ou S/N) e o bairro no cadastro do cliente.')
            ->and($r->json('acao.url'))->toBe("/contacts/{$this->cliente}?tab=endereco&campo=numero");
    }
    expect(($this->notas)())->toBe(0)->and($this->enviados)->toBe([]);
    $item = collect(app(\App\Services\Sells\ProntidaoDaVendaParaFaturar::class)->daVenda($this->biz, $this->venda)['itens'])->firstWhere('chave', 'cliente_fiscal');
    expect($item['texto'])->toBe('Faltam dados fiscais do cliente: número, bairro, CEP.');

    // Completo no formato de hoje, e sem o número solto: sai só o de hoje, sem nada da Rua Velha.
    ($this->mudar)(['neighborhood' => 'Centro Novo', 'zip_code' => '88801-000', 'numero' => null]);
    expect($this->svc->emitirParaTransaction(Transaction::findOrFail($this->venda), '55')->status)->toBe('autorizada')
        ->and($this->enviados[0])->toContain('<xLgr>Av. Nova, 500</xLgr><nro>SN</nro><xBairro>Centro Novo</xBairro><cMun>4204608</cMun>')->toContain('<CEP>88801000</CEP>');
    expect((string) preg_replace('~^.*<enderDest>(.*)</enderDest>.*$~s', '$1', $this->enviados[0]))->not->toContain('Oficinas')->not->toContain('88701000')->not->toContain('77');
})->with('dois endereços');

it('UC-FNFE-154 · com a mesma rua escrita de outro jeito a carga completa o que falta', function (array $cadastro, string $escrita) {
    ($this->mudar)(['address_line_1' => $escrita, 'rua' => 'Rua São João'] + $cadastro);
    $d = $this->svc->destinatarioDoContato((object) DB::table('contacts')->find($this->cliente), 'SC');
    expect($d)->toMatchArray(['logradouro' => $escrita, 'numero' => '77', 'bairro' => 'Oficinas', 'cep' => '88701000'])->not->toHaveKey('falta_no_endereco');
})->with('dois endereços')->with(['RUA SAO JOAO', 'rua são joão.', 'Rua  São-João', 'Rua Sao Joao, 77']);

it('UC-FNFE-154 · sem a rua de hoje vale a carga inteira, e sem rua nenhuma recusa', function (array $cadastro) {
    ($this->mudar)(['address_line_1' => null, 'neighborhood' => 'Centro Novo', 'zip_code' => '88801-000'] + $cadastro);
    expect($this->svc->destinatarioDoContato((object) DB::table('contacts')->find($this->cliente), 'SC'))
        ->toMatchArray(['logradouro' => 'Rua Velha', 'numero' => '77', 'bairro' => 'Oficinas', 'cep' => '88701000']);
    ($this->mudar)(['rua' => null, 'bairro' => null, 'neighborhood' => null]);
    expect(fn () => $this->svc->emitirParaTransaction(Transaction::findOrFail($this->venda), '55'))->toThrow(RuntimeException::class, 'falta a rua e o bairro');
})->with('dois endereços');

it('UC-FNFE-154 · o estado por extenso vira a sigla na nota, e o cadastro fica como está', function (string $escrito) {
    ($this->mudar)(['state' => $escrito]);
    expect($this->svc->emitirParaTransaction(Transaction::findOrFail($this->venda), '55')->status)->toBe('autorizada')
        ->and($this->enviados[0])->toMatch('~<enderDest>.*<UF>SC</UF>.*</enderDest>~s')
        ->and(DB::table('contacts')->where('id', $this->cliente)->value('state'))->toBe($escrito);
})->with(['Santa Catarina', 'SANTA CATARINA', ' sc']);

it('UC-FNFE-154 · o estado de fora por extenso não vira o estado da empresa', function () {
    ($this->mudar)(['state' => 'São Paulo', 'city' => 'São Paulo', 'city_code' => '3550308', 'zip_code' => '01001000']);
    $r = ($this->entrar)()->getJson("/nfe-brasil/api/transactions/{$this->venda}/previa?modelo=55");
    expect($r->json('message') ?? '')->not->toContain('sigla do estado')->and(json_encode($r->json()))->not->toContain('troque por');
    expect($this->svc->destinatarioDoContato((object) DB::table('contacts')->find($this->cliente), 'SC')['uf'])->toBe('SP');
});

it('UC-FNFE-154 · o bairro escrito no complemento não é adivinhado: recusa e diz onde escrever', function () {
    ($this->mudar)(['neighborhood' => null, 'address_line_2' => 'Vila Moema']);
    ($this->entrar)();
    $r = $this->postJson("/nfe-brasil/transactions/{$this->venda}/emitir", ['modelo' => '55']);
    expect($r->status())->toBe(422)->and($r->json('message'))->toStartWith('Falta o bairro no cadastro do cliente.')
        ->toContain('O complemento diz "Vila Moema": se for o bairro, escreva no campo Bairro.');
    expect(($this->notas)())->toBe(0)->and($this->enviados)->toBe([]);
});

it('UC-FNFE-154 · a NFC-e não leva endereço e sai do mesmo jeito', function () {
    ($this->mudar)(['address_line_1' => null, 'neighborhood' => null, 'city' => null, 'state' => null]);
    expect($this->svc->emitirParaTransaction(Transaction::findOrFail($this->venda), '65')->status)->toBe('autorizada')
        ->and($this->enviados[0])->not->toContain('enderDest');
});

it('UC-FNFE-154 · com o endereço completo a nota leva o que está no cadastro, e sem número vai SN', function () {
    ($this->mudar)(['numero' => null]);
    expect($this->svc->emitirParaTransaction(Transaction::findOrFail($this->venda), '55')->status)->toBe('autorizada');
    $ender = (string) preg_replace('~^.*<enderDest>(.*)</enderDest>.*$~s', '$1', $this->enviados[0]);
    expect($ender)->toContain('<xLgr>Rua D</xLgr><nro>SN</nro><xBairro>Vila Nova</xBairro><cMun>4218707</cMun>')->toContain('<CEP>88701000</CEP>');
});

it('UC-FNFE-154 · o destinatário que vem do marketplace também não ganha endereço inventado', function () {
    $fora = ['tax_number' => '529.982.247-25', 'name' => 'Comprador', 'address_line_1' => 'Rua E', 'numero' => '9', 'neighborhood' => null, 'city' => 'Tubarao', 'city_code' => '4218707', 'state' => 'SC', 'zip_code' => '88701000']; // pii-allowlist (documento fictício)
    $emitir = fn (array $d) => $this->svc->emitirParaTransaction(Transaction::findOrFail($this->venda), '55', false, $d);
    expect(fn () => $emitir($fora))->toThrow(RuntimeException::class, 'falta o bairro');
    expect(($this->notas)())->toBe(0);
    expect($emitir(['neighborhood' => 'Oficinas'] + $fora)->status)->toBe('autorizada')->and($this->enviados[0])->toContain('<xBairro>Oficinas</xBairro>');
});

it('UC-FNFE-154 · a fatura recorrente recusa sem endereço, e com ele leva a rua, o número e o bairro do cadastro', function () {
    $fatura = Invoice::create(['business_id' => $this->biz, 'contact_id' => $this->cliente, 'numero_documento' => 'FAT-' . uniqid(), 'valor' => 100, 'vencimento' => now()->toDateString(), 'status' => 'paid']);
    ($this->mudar)(['neighborhood' => null, 'address_line_2' => 'Sala 2']);
    expect(fn () => $this->svc->emitirParaInvoice($fatura->fresh()))->toThrow(RuntimeException::class, 'falta o bairro');
    expect(($this->notas)())->toBe(0);
    ($this->mudar)(['neighborhood' => 'Vila Nova']);
    expect($this->svc->emitirParaInvoice($fatura->fresh())->status)->toBe('autorizada')
        ->and($this->enviados[0])->toContain('<xLgr>Rua D</xLgr><nro>5</nro><xBairro>Vila Nova</xBairro><cMun>4218707</cMun>');
});
