<?php

declare(strict_types=1);

// @covers-us US-NFE-054 — roteiro de notas na homologação da SEFAZ e a trava que impede a nota de verdade.
// Contrato: resources/js/Pages/Fiscal/Config.casos.md — UC-FCFG-25 a 28

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\NfeCartaCorrecaoService;
use Modules\NfeBrasil\Services\NfeInutilizacaoService;
use Modules\NfeBrasil\Services\NfeService;
use Modules\Fiscal\Services\RoteiroDeTeste;
use Modules\NfeBrasil\Services\Nfse\DpsXml;
use Modules\NfeBrasil\Support\AmbienteDoEmitente;
use Modules\NfeBrasil\Support\NotaDeTeste;
use Modules\NFSe\Services\NfseDeTeste;
use NFePHP\NFe\Tools;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Empresa fictícia 98, posta em PRODUÇÃO de propósito: a trava tem de segurar aí. Nada sai da máquina. */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: produtos e configuração fiscal vêm do schema real.');
    }
    Storage::fake('local');
    Storage::fake('nfe_fiscal');
    $this->biz = (int) $this->seededTenant()->id;
    session(['user.business_id' => $this->biz, 'business.id' => $this->biz]);
    $cidade = (int) (DB::table('cities')->value('id') ?? DB::table('cities')->insertGetId(['nome' => 'Tubarao', 'uf' => 'SC']));
    DB::table('cidades')->updateOrInsert(['id' => $cidade], ['descricao' => 'Tubarao', 'uf' => 'SC', 'officeimpresso_codigo' => 4218707, 'business_id' => $this->biz]);
    DB::table('business')->where('id', $this->biz)->update(['cidade_id' => $cidade, 'cnpj' => '11222333000181', 'razao_social' => 'EMPRESA DE TESTE LTDA', 'ie' => '251040852',
        'rua' => 'RUA B', 'numero' => '1', 'bairro' => 'CENTRO', 'cep' => '88701000', 'ambiente' => 1, 'regime' => 1, 'ultimo_numero_nfe' => 500]);
    DB::table('business_locations')->where('business_id', $this->biz)->update(['state' => 'SC']);
    DB::table('nfe_business_configs')->where('business_id', $this->biz)->delete();
    DB::table('nfe_business_configs')->insert(['business_id' => $this->biz, 'regime' => 'simples', 'created_at' => now(), 'updated_at' => now(),
        'tributacao_default' => json_encode(['ncm_default' => '49111090', 'cfop' => '5102', 'csosn' => '102'])]);
    $this->produto = EstoqueFixture::singleProduct($this->biz, false)->productId;
    DB::table('products')->where('business_id', $this->biz)->update(['ncm' => '49111090']);
    FuncoesDoFiscal::definir($this->biz, ['notas_de_teste']);
    ntNfse($this->biz);
    $this->sefaz = ntSefaz();
});

/** Empresa com a NFS-e em PRODUÇÃO, e a Sefin de mentira: só o endereço da produção restrita responde. */
function ntNfse(int $biz): void
{
    DB::table('nfse_provider_configs')->where('business_id', $biz)->delete();
    DB::table('nfse_provider_configs')->insert(['business_id' => $biz, 'provider' => 'sn_nfse', 'municipio_codigo_ibge' => '4218707', 'serie_default' => '1',
        'lc116_codigo_default' => '1.05', 'aliquota_iss' => 0.02, 'aliquota_simples_nacional' => 6, 'ambiente' => 'producao', 'prestador_cnpj' => '11222333000181', 'created_at' => now(), 'updated_at' => now()]); // pii-allowlist (documento fictício)
    Http::preventStrayRequests();
    Http::fake([
        'sefin.producaorestrita.nfse.gov.br/*/eventos' => fn () => Http::response(['eventoXmlGZipB64' => DpsXml::empacotar('<evento><infEvento><pedRegEvento><infPedReg><chNFSe>' . str_repeat('4', 50) . '</chNFSe><e101101><xDesc>Cancelamento de NFS-e</xDesc></e101101></infPedReg></pedRegEvento></infEvento></evento>')], 201),
        'sefin.producaorestrita.nfse.gov.br/*' => fn () => Http::response(['chaveAcesso' => str_repeat('4', 50), 'nfseXmlGZipB64' => DpsXml::empacotar('<NFSe><infNFSe><nNFSe>7</nNFSe></infNFSe></NFSe>')], 201),
    ]);
}

/** SEFAZ de mentira: guarda o ambiente de cada conexão e cada XML, e autoriza tudo. */
function ntSefaz(): object
{
    $s = new class
    {
        /** @var list<array{0:string,1:int,2:string}> */
        public array $chamadas = [];

        public function tools(): Closure
        {
            return function (string $config, array $cert): Tools {
                $amb = (int) json_decode($config, true)['tpAmb'];
                $m = Mockery::mock(Tools::class);
                $m->shouldReceive('model')->andReturn(55);
                $m->shouldReceive('signNFe')->andReturnArg(0);
                $ns = 'xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00"';
                $m->shouldReceive('sefazStatus')->andReturnUsing(function () use ($amb, $ns) {
                    $this->chamadas[] = ['status', $amb, ''];

                    return "<retConsStatServ {$ns}><tpAmb>{$amb}</tpAmb><cStat>107</cStat><xMotivo>Servico em Operacao</xMotivo></retConsStatServ>";
                });
                $m->shouldReceive('sefazEnviaLote')->andReturnUsing(function (array $xmls) use ($amb, $ns) {
                    $this->chamadas[] = ['lote', $amb, $xmls[0]];
                    preg_match('/Id="NFe(\d{44})"/', $xmls[0], $c);

                    return "<retEnviNFe {$ns}><tpAmb>{$amb}</tpAmb><cStat>104</cStat><xMotivo>Lote processado</xMotivo><protNFe versao=\"4.00\"><infProt><cStat>100</cStat>"
                        . "<xMotivo>Autorizado o uso da NF-e</xMotivo><chNFe>{$c[1]}</chNFe><nProt>142260000000001</nProt><dhRecbto>" . now()->toIso8601String() . '</dhRecbto></infProt></protNFe></retEnviNFe>';
                });
                $evento = fn (string $nome) => function () use ($nome, $amb, $ns) {
                    $this->chamadas[] = [$nome, $amb, ''];

                    return "<retEnvEvento {$ns}><cStat>128</cStat><retEvento versao=\"1.00\"><infEvento><tpAmb>{$amb}</tpAmb><cStat>135</cStat><xMotivo>Evento registrado</xMotivo><nProt>1</nProt></infEvento></retEvento></retEnvEvento>";
                };
                $m->shouldReceive('sefazCancela')->andReturnUsing($evento('cancela'));
                $m->shouldReceive('sefazCCe')->andReturnUsing($evento('carta'));
                $m->shouldReceive('sefazInutiliza')->andReturnUsing(function () use ($amb) {
                    $this->chamadas[] = ['inutiliza', $amb, ''];

                    return '<ret><cStat>102</cStat><xMotivo>Inutilizacao de numero homologado</xMotivo></ret>';
                });

                return $m;
            };
        }
    };
    $cert = Mockery::mock(CertificadoService::class);
    $cert->shouldReceive('carregarParaSefaz')->andReturn(['pfx_binary' => 'x', 'senha' => 'x', 'valido_ate' => now()->addYear(), 'source' => 'test']);
    $chave = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkcs12_export(openssl_csr_sign(openssl_csr_new(['commonName' => 'TESTE'], $chave), null, $chave, 365), $pfx, $chave, 'x');
    $cert->shouldReceive('certificadoAtivo')->andReturn(new \Modules\NfeBrasil\Models\NfeCertificado(['valido_ate' => now()->addYear()]));
    $cert->shouldReceive('carregarCertificado')->andReturn(['pfx_binary' => $pfx, 'senha' => 'x']);
    app()->instance(CertificadoService::class, $cert);
    app()->instance(NfeService::class, new NfeService($cert, $s->tools()));
    app()->instance(NfeCartaCorrecaoService::class, new NfeCartaCorrecaoService($cert, $s->tools()));
    app()->instance(NfeInutilizacaoService::class, new NfeInutilizacaoService($cert, $s->tools()));

    return $s;
}

it('UC-FCFG-25 · com a empresa em produção, o roteiro inteiro vai só para a homologação', function () {
    Event::fake([\Modules\NfeBrasil\Events\NFeAutorizada::class, \Modules\NfeBrasil\Events\NFCeAutorizada::class]);
    $estoque = DB::table('variation_location_details')->where('product_id', $this->produto)->sum('qty_available');
    expect(AmbienteDoEmitente::resolver($this->biz))->toBe(1);

    foreach (array_keys(RoteiroDeTeste::PASSOS) as $passo) {
        $r = app(RoteiroDeTeste::class)->rodar($this->biz, $passo);
        expect($r['ok'])->toBeTrue("{$passo}: {$r['resposta']}");
    }

    expect(array_unique(array_column($this->sefaz->chamadas, 1)))->toBe([2])
        ->and(array_count_values(array_column($this->sefaz->chamadas, 0)))->toBe(['status' => 1, 'lote' => 9, 'carta' => 1, 'cancela' => 2, 'inutiliza' => 1]);
    foreach (array_filter(array_column($this->sefaz->chamadas, 2)) as $xml) {
        $n = simplexml_load_string(str_replace(' xmlns="http://www.portalfiscal.inf.br/nfe"', '', $xml))->infNFe;
        expect((string) $n->ide->tpAmb)->toBe('2')->and((string) $n->ide->serie)->toBe('889');
        $dom = new DOMDocument();
        $dom->loadXML($xml);
        libxml_use_internal_errors(true);
        $dom->schemaValidate(base_path('vendor/nfephp-org/sped-nfe/schemes/' . (isset($n->det->imposto->IBSCBS) ? 'PL_010_V1' : 'PL_009_V4') . '/nfe_v4.00.xsd'));
        $erros = array_values(array_filter(array_map(fn ($e) => trim($e->message), libxml_get_errors()), fn ($e) => ! str_contains($e, 'Signature') && ! str_contains($e, 'infNFeSupl')));
        libxml_clear_errors();
        libxml_use_internal_errors(false);
        expect($erros)->toBe([]);
    }

    // Com CBS e IBS em destaque, NF-e e NFC-e: o cliente paga o total da nota, sem os dois.
    $comReforma = array_values(array_filter(array_column($this->sefaz->chamadas, 2), fn ($x) => str_contains($x, '<IBSCBS>')));
    expect($comReforma)->toHaveCount(2);
    foreach ($comReforma as $xml) {
        expect($xml)->toContain('<vNF>20.00</vNF>')->toContain('<vPag>20.00</vPag>');
    }

    // NFS-e: duas chamadas, as duas na produção restrita, com tpAmb 2 e a série de teste; nada gravado.
    $enviados = Http::recorded()->map(fn ($p) => $p[0]);
    expect($enviados)->toHaveCount(2)
        ->and(DpsXml::desempacotar($enviados[0]['dpsXmlGZipB64']))->toContain('<tpAmb>2</tpAmb>')->toContain('<serie>889</serie>')
        ->and(DpsXml::desempacotar($enviados[1]['pedidoRegistroEventoXmlGZipB64']))->toContain('<tpAmb>2</tpAmb>')
        ->and(DB::table('nfse_emissoes')->where('business_id', $this->biz)->where('serie', '889')->count())->toBe(0);

    // O que é de verdade não andou: numeração, estoque, venda e aviso ao cliente.
    expect((int) DB::table('business')->where('id', $this->biz)->value('ultimo_numero_nfe'))->toBe(500)
        ->and((float) DB::table('variation_location_details')->where('product_id', $this->produto)->sum('qty_available'))->toBe((float) $estoque)
        ->and(NfeEmissao::withoutGlobalScope('sem_teste')->where('business_id', $this->biz)->where('serie', NotaDeTeste::SERIE)->whereNotNull('transaction_id')->count())->toBe(0);
    expect(\Modules\NfeBrasil\Models\NfeEvento::where('business_id', $this->biz)->whereIn('emissao_id', NfeEmissao::withoutGlobalScope('sem_teste')->where('serie', NotaDeTeste::SERIE)->select('id'))->count())->toBe(0)
        ->and(\Modules\NfeBrasil\Models\NfeInutilizacao::where('business_id', $this->biz)->where('serie', NotaDeTeste::SERIE)->count())->toBe(0);
    Event::assertNotDispatched(\Modules\NfeBrasil\Events\NFeAutorizada::class);
    Event::assertNotDispatched(\Modules\NfeBrasil\Events\NFCeAutorizada::class);
    expect(RoteiroDeTeste::resultados($this->biz))->toHaveCount(count(RoteiroDeTeste::PASSOS));
});

it('UC-FCFG-26 · a trava recusa antes de enviar se a conexão ou o XML forem de produção', function () {
    $xml = fn (int $amb) => "<NFe><infNFe><ide><tpAmb>{$amb}</tpAmb></ide></infNFe></NFe>";
    NotaDeTeste::conferir('{"tpAmb":2}', $xml(2));

    foreach ([['{"tpAmb":1}', $xml(2)], ['{"tpAmb":2}', $xml(1)], ['{"tpAmb":2}', '<NFe/>'], ['{}', null]] as [$config, $x]) {
        expect(fn () => NotaDeTeste::conferir($config, $x))->toThrow(RuntimeException::class, 'nada foi enviado');
    }

    // Quem chama não escolhe ambiente, série nem número; e nota de teste não sai de venda.
    $d = NotaDeTeste::preparar($this->biz, ['teste' => true, 'serie' => '1', 'numero' => 501, 'emit' => ['ambiente' => 1, 'uf' => 'SC'], 'metadata' => ['teste' => false]]);
    expect($d['emit'])->toBe(['ambiente' => 2, 'uf' => 'SC'])->and($d['serie'])->toBe('889')->and($d)->not->toHaveKey('numero')
        ->and($d['metadata']['teste'])->toBeTrue();
    expect(fn () => app(NfeService::class)->emitir($this->biz, ['teste' => true, 'transaction_id' => 7]))->toThrow(RuntimeException::class, 'não sai de venda');

    // Na NFS-e, o mesmo: outro ambiente, ou o endereço de teste trocado pelo de produção.
    NfseDeTeste::conferir('homologacao');
    expect(fn () => NfseDeTeste::conferir('producao'))->toThrow(RuntimeException::class, 'nada foi enviado');
    config(['nfse.endpoints.homologacao' => config('nfse.endpoints.producao')]);
    expect(fn () => app(NfseDeTeste::class)->emitir($this->biz))->toThrow(RuntimeException::class, 'nada foi enviado');
    Http::assertNothingSent();

    // Empresa que usa a 889 de verdade não pode misturar.
    DB::table('business')->where('id', $this->biz)->update(['numero_serie_nfe' => '889']);
    expect(fn () => NotaDeTeste::preparar($this->biz, []))->toThrow(RuntimeException::class, 'usa a série 889');
    expect($this->sefaz->chamadas)->toBe([]);
});

it('UC-FCFG-27 · nota de teste não aparece em lista, total, SPED, brief nem numeração', function () {
    app(RoteiroDeTeste::class)->rodar($this->biz, 'nfe_estado');
    $doMes = NfeEmissao::withoutGlobalScope('sem_teste')->where('business_id', $this->biz)->where('serie', NotaDeTeste::SERIE);
    expect((clone $doMes)->count())->toBe(1)->and((clone $doMes)->pluck('id'))->each->not->toBeIn(NfeEmissao::where('business_id', $this->biz)->pluck('id')->all());

    // A nota de verdade continua contando, com ou sem metadata.
    foreach ([null, ['nProt' => '1']] as $i => $meta) {
        NfeEmissao::create(['business_id' => $this->biz, 'modelo' => '55', 'serie' => '7', 'numero' => 900 + $i, 'status' => 'autorizada', 'valor_total' => 1, 'emitido_em' => now(), 'metadata' => $meta]);
    }
    expect(NfeEmissao::where('business_id', $this->biz)->where('serie', '7')->count())->toBe(2);
});

it('UC-FCFG-28 · desligada responde 404, e sem a permissão do ambiente 403', function () {
    $u = Mockery::mock(\App\User::find(EstoqueFixture::userId($this->biz)))->makePartial();
    $u->shouldReceive('can')->andReturnUsing(fn ($p) => $p === ($this->permissao ?? 'fiscal.config.ambiente'));
    $ctl = new \Modules\Fiscal\Http\Controllers\NotasDeTesteController();
    $req = \Illuminate\Http\Request::create('/fiscal/acoes/teste/servico', 'POST');
    $req->setLaravelSession(session()->driver());
    $chamar = fn () => $ctl($req, app(RoteiroDeTeste::class), 'servico');
    $status = function () use ($chamar) {
        try {
            return $chamar()->getStatusCode();
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return $e->getStatusCode();
        }
    };
    $this->actingAs($u);
    expect($status())->toBe(200);
    FuncoesDoFiscal::definir($this->biz, []);
    expect($status())->toBe(404)
        ->and(\Modules\Fiscal\Http\Controllers\NotasDeTesteController::payload($this->biz))->toBeNull();
    FuncoesDoFiscal::definir($this->biz, ['notas_de_teste']);
    $this->permissao = 'fiscal.config.edit';
    expect($status())->toBe(403);
});
