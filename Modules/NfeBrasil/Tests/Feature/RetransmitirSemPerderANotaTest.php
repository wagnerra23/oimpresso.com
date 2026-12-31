<?php

declare(strict_types=1);

// Contrato: resources/js/Pages/Fiscal/Nfe.casos.md (UC-FNFE-152 e 153).

use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\NfeService;
use NFePHP\NFe\Tools;
use Tests\Support\EstoqueFixture;

/** A emissão é a de verdade até o envio; só o certificado e a SEFAZ são dublês. */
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
        'numero' => '1', 'bairro' => 'CENTRO', 'cep' => '88701000', 'numero_serie_nfe' => 78, 'numero_serie_nfce' => 78]);
    DB::table('business_locations')->where('business_id', $biz)->update(['state' => 'SC']);

    $this->cliente = (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'created_by' => EstoqueFixture::userId($biz), 'type' => 'customer', 'name' => 'Cliente de Teste',
        'tax_number' => '529.982.247-25', 'state' => 'SC', 'city' => 'Tubarao', 'city_code' => '4218707', // pii-allowlist (documento fictício)
        'address_line_1' => 'Rua D', 'numero' => '5', 'neighborhood' => 'Centro', 'zip_code' => '88701000', 'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $this->produto = EstoqueFixture::singleProduct($biz, false);
    $this->venda = (int) DB::table('transactions')->insertGetId(['business_id' => $biz, 'location_id' => EstoqueFixture::locationId($biz), 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due',
        'contact_id' => $this->cliente, 'invoice_no' => 'RSP-' . uniqid(), 'transaction_date' => now(), 'total_before_tax' => 100, 'final_total' => 100,
        'created_by' => EstoqueFixture::userId($biz), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('transaction_sell_lines')->insert(['transaction_id' => $this->venda, 'product_id' => $this->produto->productId, 'variation_id' => $this->produto->variationId(), 'quantity' => 1,
        'quantity_returned' => 0, 'unit_price' => 100, 'unit_price_inc_tax' => 100, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);

    $this->antiga = fn (string $modelo = '55', array $mais = []): NfeEmissao => NfeEmissao::create($mais + ['business_id' => $biz, 'transaction_id' => $this->venda, 'modelo' => $modelo,
        'serie' => '78', 'numero' => 501, 'status' => 'rejeitada', 'cstat' => '232', 'valor_total' => 100, 'tp_emis' => 1]);

    // null = sem certificado; data = até quando vale. A SEFAZ autoriza tudo o que chega a ela.
    $this->envios = 0;
    $this->emissor = function (?DateTimeInterface $certificadoAte): NfeService {
        $cert = Mockery::mock(CertificadoService::class);
        $certificadoAte === null
            ? $cert->shouldReceive('carregarParaSefaz')->andThrow(new RuntimeException("Business {$this->biz} não tem certificado A1 ativo."))
            : $cert->shouldReceive('carregarParaSefaz')->andReturn(['pfx_binary' => 'x', 'senha' => 'x', 'valido_ate' => $certificadoAte, 'source' => 'teste']);
        $this->tools = $tools = Mockery::mock(Tools::class);
        $tools->shouldReceive('signNFe')->andReturnUsing(fn (string $xml) => $xml);
        $tools->shouldReceive('sefazEnviaLote')->andReturnUsing(function (array $xmls) {
            $this->envios++;
            preg_match('/Id="NFe(\d{44})"/', $xmls[0], $m);

            return '<retEnviNFe versao="4.00" xmlns="http://www.portalfiscal.inf.br/nfe"><tpAmb>2</tpAmb><cStat>104</cStat><xMotivo>Lote processado</xMotivo><protNFe versao="4.00"><infProt><tpAmb>2</tpAmb>'
                . "<chNFe>{$m[1]}</chNFe><dhRecbto>" . now()->format('Y-m-d\TH:i:sP') . '</dhRecbto><nProt>142260000000001</nProt><digVal>x</digVal><cStat>100</cStat><xMotivo>Autorizado o uso da NF-e</xMotivo></infProt></protNFe></retEnviNFe>';
        });

        return new NfeService($cert, fn () => $tools);
    };
    // A nota antiga continua a da venda, igual ao que era, e nenhum número foi gasto.
    $this->nadaMudou = function (NfeEmissao $antiga): void {
        $agora = NfeEmissao::findOrFail($antiga->id);
        expect($agora->status)->toBe($antiga->status)->and((int) $agora->transaction_id)->toBe($this->venda)
            ->and((array) $agora->metadata)->toBe((array) $antiga->metadata)
            ->and(NfeEmissao::where('business_id', $this->biz)->where('serie', '78')->count())->toBe(1)
            ->and($this->envios)->toBe(0);
    };
});

it('UC-FNFE-152 · quando nada impede, retransmitir troca a nota: a antiga sai da venda e a nova entra', function (string $modelo, array $mais, string $statusDaAntiga) {
    $antiga = ($this->antiga)($modelo, $mais);
    $nova = ($this->emissor)(now()->addYear())->retransmitir($this->biz, $antiga->id);

    expect($nova->status)->toBe('autorizada')->and((int) $nova->transaction_id)->toBe($this->venda)->and((int) $nova->numero)->toBe(502)->and($this->envios)->toBe(1);
    $antiga->refresh();
    expect($antiga->status)->toBe($statusDaAntiga)->and($antiga->transaction_id)->toBeNull()->and($antiga->metadata['original_transaction_id'])->toBe($this->venda);
})->with([
    'NF-e rejeitada' => ['55', [], 'inutilizada'],
    'NFC-e rejeitada' => ['65', [], 'inutilizada'],
    'NF-e denegada' => ['55', ['status' => 'denegada', 'cstat' => '302'], 'denegada'],
    'envio que caiu antes de sair daqui' => ['55', ['status' => 'erro_envio', 'cstat' => null], 'inutilizada'],
]);

it('UC-FNFE-152 · retransmitir que seria recusado deixa a nota antiga na venda', function (Closure $quebrar, string $recusa, array $modelos = ['55', '65'], mixed $certificado = '+1 year') {
    $quebrar($this);
    foreach ($modelos as $modelo) {
        $antiga = ($this->antiga)($modelo)->refresh();
        expect(fn () => ($this->emissor)($certificado === null ? null : now()->modify($certificado))->retransmitir($this->biz, $antiga->id))->toThrow(RuntimeException::class, $recusa);
        ($this->nadaMudou)($antiga);
        DB::table('nfe_emissoes')->where('id', $antiga->id)->delete();
    }
})->with([
    'venda que voltou a orçamento' => [fn ($t) => DB::table('transactions')->where('id', $t->venda)->update(['status' => 'draft']), 'ainda não foi fechada'],
    'venda zerada' => [fn ($t) => DB::table('transactions')->where('id', $t->venda)->update(['final_total' => 0]), 'sem valor positivo'],
    'sem o NCM padrão' => [function ($t) {
        DB::table('nfe_business_configs')->where('business_id', $t->biz)->update(['tributacao_default' => json_encode(['cfop' => '5102', 'csosn' => '102'])]);
        DB::table('business')->where('id', $t->biz)->update(['ncm_padrao' => null]);
    }, 'NCM'],
    'produto que é serviço' => [fn ($t) => DB::table('nfe_naturezas_produto')->insert(['business_id' => $t->biz, 'product_id' => $t->produto->productId, 'natureza' => 'servico', 'fonte' => 'teste', 'created_at' => now(), 'updated_at' => now()]), 'serviço'],
    'cliente sem CPF' => [fn ($t) => DB::table('contacts')->where('id', $t->cliente)->update(['tax_number' => null]), 'sem CPF/CNPJ', ['55']],
    'cliente com o CEP incompleto' => [fn ($t) => DB::table('contacts')->where('id', $t->cliente)->update(['zip_code' => '8870']), 'CEP incompleto', ['55']],
    'cidade do cliente que não é do estado' => [fn ($t) => DB::table('contacts')->where('id', $t->cliente)->update(['state' => 'SP', 'city' => 'Tubarao']), 'não foi encontrada em SP', ['55']],
    'sem certificado' => [fn () => null, 'não tem certificado', ['55', '65'], null],
    'certificado vencido' => [fn () => null, 'Certificado expirado', ['55', '65'], '-2 days'],
    'empresa sem cidade' => [fn ($t) => DB::table('business')->where('id', $t->biz)->update(['cidade_id' => null]), 'Faltam os dados da empresa'],
    'cidade da empresa que não é do estado' => [fn ($t) => DB::table('business_locations')->where('business_id', $t->biz)->update(['state' => 'SP']), 'A cidade da empresa'],
]);

it('UC-FNFE-152 · a nota que a SEFAZ já autorizou é reconhecida antes de qualquer recusa do cadastro de hoje', function () {
    $svc = ($this->emissor)(now()->addYear());
    $xml = $svc->previaDaTransaction(Transaction::findOrFail($this->venda));
    $numero = (int) preg_replace('/^.*<nNF>(\d+)<.*$/s', '$1', $xml);
    $antiga = ($this->antiga)('55', ['numero' => $numero, 'status' => 'erro_envio', 'cstat' => null]);
    Storage::disk('nfe_fiscal')->put("nfe-brasil/{$this->biz}/notas/55-78-{$numero}.xml", $xml);
    $this->tools->shouldReceive('sefazConsultaChave')->once()->andReturnUsing(fn (string $chave) => '<retConsSitNFe versao="4.00" xmlns="http://www.portalfiscal.inf.br/nfe"><tpAmb>2</tpAmb><cStat>100</cStat><xMotivo>Autorizado o uso da NF-e</xMotivo>'
        . "<chNFe>{$chave}</chNFe><protNFe versao=\"4.00\"><infProt><tpAmb>2</tpAmb><chNFe>{$chave}</chNFe><dhRecbto>" . now()->format('Y-m-d\TH:i:sP') . '</dhRecbto><nProt>142260000000009</nProt><digVal>x</digVal><cStat>100</cStat><xMotivo>Autorizado o uso da NF-e</xMotivo></infProt></protNFe></retConsSitNFe>');
    // Depois do envio alguém zerou a venda e apagou o CPF: a nota que já existe não depende disso.
    DB::table('transactions')->where('id', $this->venda)->update(['final_total' => 0]);
    DB::table('contacts')->where('id', $this->cliente)->update(['tax_number' => null]);

    $nota = $svc->retransmitir($this->biz, $antiga->id);
    expect($nota->id)->toBe($antiga->id)->and($nota->status)->toBe('autorizada')->and((int) $nota->transaction_id)->toBe($this->venda)->and($this->envios)->toBe(0);
});

it('UC-FNFE-152 · com outra emissão da mesma venda em andamento, retransmitir espera e não solta a nota', function () {
    $antiga = ($this->antiga)()->refresh();
    $trava = Cache::lock("nfebrasil:emitir:{$this->biz}:{$this->venda}", 60);
    expect($trava->get())->toBeTrue();
    try {
        expect(fn () => ($this->emissor)(now()->addYear())->retransmitir($this->biz, $antiga->id))->toThrow(RuntimeException::class, 'já está em andamento');
    } finally {
        $trava->release();
    }
    ($this->nadaMudou)($antiga);
});

it('UC-FNFE-152 · o botão Emitir numa venda com nota recusada também só solta a antiga quando a nova pode sair', function (Closure $quebrar, string $recusa, ?string $certificado) {
    $quebrar($this);
    $antiga = ($this->antiga)('65')->refresh();
    $emitir = fn () => ($this->emissor)($certificado === null ? null : now()->modify($certificado))->emitirParaTransaction(Transaction::findOrFail($this->venda), '65');
    if ($recusa !== '') {
        expect($emitir)->toThrow(RuntimeException::class, $recusa);
        ($this->nadaMudou)($antiga);

        return;
    }
    expect($emitir()->status)->toBe('autorizada')->and($antiga->refresh()->status)->toBe('inutilizada')->and($antiga->transaction_id)->toBeNull();
})->with([
    'pode sair' => [fn () => null, '', '+1 year'],
    'sem certificado' => [fn () => null, 'não tem certificado', null],
    'cidade da empresa que não é do estado' => [fn ($t) => DB::table('business_locations')->where('business_id', $t->biz)->update(['state' => 'SP']), 'A cidade da empresa', '+1 year'],
]);

it('UC-FNFE-153 · na tela Fiscal, o Retransmitir recusado diz o mesmo motivo e o mesmo botão do Emitir', function (Closure $quebrar, ?string $certificado, string $texto, string $botao) {
    $quebrar($this);
    $antiga = ($this->antiga)()->refresh();
    app()->instance(NfeService::class, ($this->emissor)($certificado === null ? null : now()->modify($certificado)));
    $this->actingAs($this->usuarioComPermissoes(['direct_sell.view', 'sell.view', 'fiscal.access', 'fiscal.nfe.view', 'fiscal.nfe.acoes', 'nfebrasil.emit.manage']))
        ->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);

    $doEmitir = $this->postJson("/nfe-brasil/transactions/{$this->venda}/emitir", ['modelo' => '55'])->assertStatus(422)->json();
    $this->from('/fiscal/nfe')->post("/fiscal/acoes/nfe/{$antiga->id}/retransmitir")->assertRedirect('/fiscal/nfe')->assertSessionMissing('error');
    $recusa = session('recusa_da_nota');
    expect($recusa)->toBe(['message' => $doEmitir['message'], 'acao' => $doEmitir['acao']])
        ->and($recusa['message'])->toContain($texto)->and($recusa['acao']['label'])->toBe($botao);
    ($this->nadaMudou)($antiga);

    // Chega à página uma vez só.
    $ler = fn () => $this->get('/fiscal/nfe')->assertOk()->viewData('page')['props']['flash']['recusa_da_nota'];
    expect($ler())->toBe($recusa)->and($ler())->toBeNull();
})->with([
    'sem o NCM padrão' => [function ($t) {
        DB::table('nfe_business_configs')->where('business_id', $t->biz)->update(['tributacao_default' => json_encode(['cfop' => '5102', 'csosn' => '102'])]);
        DB::table('business')->where('id', $t->biz)->update(['ncm_padrao' => null]);
    }, '+1 year', 'NCM', 'Escolher NCM padrão'],
    'cliente sem CPF' => [fn ($t) => DB::table('contacts')->where('id', $t->cliente)->update(['tax_number' => null]), '+1 year', 'sem CPF ou CNPJ', 'Abrir o cadastro do cliente'],
    'sem certificado' => [fn () => null, null, 'sem certificado digital', 'Enviar o certificado'],
    'venda zerada' => [fn ($t) => DB::table('transactions')->where('id', $t->venda)->update(['final_total' => 0]), '+1 year', 'total zerado', 'Abrir a venda'],
]);

it('UC-FNFE-153 · erro que ninguém previu oferece avisar a equipe, e o texto técnico não vira a frase da tela', function () {
    $antiga = ($this->antiga)();
    $svc = Mockery::mock(NfeService::class);
    $svc->shouldReceive('retransmitir')->andThrow(new RuntimeException('SQLSTATE[HY000] em /var/www/x.php'));
    app()->instance(NfeService::class, $svc);
    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.nfe.view', 'fiscal.nfe.acoes']))->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz])
        ->from('/fiscal/nfe')->post("/fiscal/acoes/nfe/{$antiga->id}/retransmitir")->assertRedirect('/fiscal/nfe');
    expect(session('recusa_da_nota.message'))->not->toContain('SQLSTATE')->and(session('recusa_da_nota.acao.url'))->toBeNull()->and(session('recusa_da_nota.acao.avisar'))->toContain('SQLSTATE');
});
