<?php

declare(strict_types=1);

// @covers-us US-NFSE-006 — trocar uma NFS-e errada por outra (grupo `subst` da DPS).
// Contrato: resources/js/Pages/Nfse/Show.casos.md — UC-NFSD-10 e 11. Nada sai da máquina (Http::fake).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\NfeBrasil\Models\NfeCertificado;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\Nfse\DpsXml;
use Modules\NFSe\Contracts\NfseProviderInterface;
use Modules\NFSe\Jobs\EmitirNfseJob;
use Modules\NFSe\Models\NfseEmissao;

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: a nota e a configuração vêm do schema real.');
    }
    Http::preventStrayRequests();
    $this->biz = (int) $this->seededTenant()->id;
    DB::table('nfe_business_configs')->where('business_id', $this->biz)->delete();
    DB::table('nfe_business_configs')->insert(['business_id' => $this->biz, 'regime' => 'simples', 'tributacao_default' => '[]', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('nfse_provider_configs')->where('business_id', $this->biz)->delete();
    DB::table('nfse_provider_configs')->insert(['business_id' => $this->biz, 'provider' => 'sn_nfse', 'municipio_codigo_ibge' => '4218707', 'serie_default' => '1', 'lc116_codigo_default' => '1.05',
        'aliquota_iss' => 0.02, 'aliquota_simples_nacional' => 6, 'ambiente' => 'homologacao', 'prestador_cnpj' => '11222333000181', 'created_at' => now(), 'updated_at' => now()]); // pii-allowlist (documento fictício)
    $chave = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkcs12_export(openssl_csr_sign(openssl_csr_new(['commonName' => 'TESTE'], $chave), null, $chave, 365), $pfx, $chave, 'x');
    $cert = Mockery::mock(CertificadoService::class);
    $cert->shouldReceive('certificadoAtivo')->andReturn(new NfeCertificado(['valido_ate' => now()->addYear()]));
    $cert->shouldReceive('carregarCertificado')->andReturn(['pfx_binary' => $pfx, 'senha' => 'x']);
    app()->instance(CertificadoService::class, $cert);
    FuncoesDoFiscal::definir($this->biz, ['substituir_nfse']);

    $this->antiga = NfseEmissao::withoutGlobalScopes()->create(['business_id' => $this->biz, 'numero' => '7', 'serie' => '1', 'rps_numero' => '70', 'competencia' => '2026-12-01', 'tomador_nome' => 'Tomador de Teste',
        'tomador_cpf' => '11144477735', 'lc116_codigo' => '1.05', 'descricao' => 'Serviço de teste', 'valor_servicos' => 100, 'aliquota_iss' => 0.02, 'valor_iss' => 2, 'status' => 'emitida', // pii-allowlist (documento fictício)
        'provider_protocolo' => str_repeat('7', 50), 'idempotency_key' => 'subst-teste-' . uniqid(),
        'xml_retorno' => '<NFSe xmlns="http://www.sped.fazenda.gov.br/nfse"><infNFSe><DPS><infDPS><serv><locPrest><cLocPrestacao>4205407</cLocPrestacao></locPrest></serv></infDPS></DPS></infNFSe></NFSe>']);
    $this->entrar = fn (array $p) => $this->actingAs($this->usuarioComPermissoes($p))->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);
    $this->pedido = ['descricao' => 'Serviço de teste, valor corrigido', 'valor_servicos' => 80, 'motivo' => 'Valor digitado errado na primeira nota'];
});

/** Manda o pedido pela tela e roda o job que foi para a fila. */
function substEnviar(object $t): void
{
    Bus::fake([EmitirNfseJob::class]);
    ($t->entrar)(['nfse.view', 'nfse.emit', 'nfse.cancel']);
    $t->post("/nfse/{$t->antiga->id}/substituir", $t->pedido)->assertRedirect(route('nfse.index'));
    Bus::assertDispatched(EmitirNfseJob::class, function ($job) {
        try {
            $job->handle(app(NfseProviderInterface::class));
        } catch (Throwable) {
            // recusa da Sefin: o teste confere a linha
        }

        return true;
    });
}

it('UC-NFSD-10 · a nota nova cita a antiga, no leiaute oficial, e a antiga só é cancelada com a nova autorizada', function () {
    Http::fake(['sefin.producaorestrita.nfse.gov.br/*' => fn () => Http::response(['chaveAcesso' => str_repeat('8', 50), 'nfseXmlGZipB64' => DpsXml::empacotar('<NFSe><infNFSe><nNFSe>8</nNFSe></infNFSe></NFSe>')], 201)]);

    substEnviar($this);

    $xml = DpsXml::desempacotar(Http::recorded()->first()[0]['dpsXmlGZipB64']);
    expect($xml)->toContain('<subst><chSubstda>' . str_repeat('7', 50) . '</chSubstda><cMotivo>99</cMotivo><xMotivo>Valor digitado errado na primeira nota</xMotivo></subst>')
        ->toContain('<vServ>80.00</vServ>')->toContain('<cLocPrestacao>4205407</cLocPrestacao>');
    $dom = new DOMDocument();
    $dom->loadXML($xml);
    $v = $dom->documentElement->getAttribute('versao');
    libxml_use_internal_errors(true);
    $dom->schemaValidate(base_path("Modules/NfeBrasil/Resources/schemas/nfse/v{$v}/DPS_v{$v}.xsd"));
    $erros = array_map(fn ($e) => trim($e->message), libxml_get_errors());
    libxml_clear_errors();
    libxml_use_internal_errors(false);
    expect($erros)->toBe([]);

    $nova = NfseEmissao::withoutGlobalScopes()->where('substitui_id', $this->antiga->id)->first();
    expect($nova->status)->toBe('emitida')->and($nova->numero)->toBe('8')->and((float) $nova->valor_servicos)->toBe(80.0)
        ->and($this->antiga->fresh()->status)->toBe('cancelada');

    // De novo, não sai outra.
    $this->post("/nfse/{$this->antiga->id}/substituir", $this->pedido);
    expect(NfseEmissao::withoutGlobalScopes()->where('substitui_id', $this->antiga->id)->count())->toBe(1);
});

it('UC-NFSD-11 · recusada a nova, a antiga continua valendo; e a troca exige função, permissão e valor que caiba na venda', function () {
    Http::fake(['sefin.producaorestrita.nfse.gov.br/*' => fn () => Http::response(['erros' => [['Codigo' => 'E0999', 'Descricao' => 'Recusa de teste']]], 400)]);
    substEnviar($this);
    expect($this->antiga->fresh()->status)->toBe('emitida')
        ->and(NfseEmissao::withoutGlobalScopes()->where('substitui_id', $this->antiga->id)->value('status'))->toBe('erro');

    $url = "/nfse/{$this->antiga->id}/substituir";
    $this->post($url, ['motivo' => 'curto'] + $this->pedido)->assertSessionHasErrors('motivo');
    ($this->entrar)(['nfse.view', 'nfse.emit']);
    $this->post($url, $this->pedido)->assertForbidden();
    ($this->entrar)(['nfse.view', 'nfse.emit', 'nfse.cancel']);

    $venda = DB::table('transactions')->insertGetId(['business_id' => $this->biz, 'location_id' => DB::table('business_locations')->where('business_id', $this->biz)->value('id'), 'type' => 'sell', 'status' => 'final',
        'payment_status' => 'due', 'transaction_date' => now(), 'final_total' => 70, 'created_by' => auth()->id(), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $this->antiga->update(['transaction_id' => $venda]);
    $antes = NfseEmissao::withoutGlobalScopes()->where('business_id', $this->biz)->count();
    $this->post($url, $this->pedido)->assertSessionHas('status', fn ($s) => str_contains($s['msg'], 'passa do total da venda'));

    FuncoesDoFiscal::definir($this->biz, []);
    $this->post($url, $this->pedido)->assertNotFound();
    expect(NfseEmissao::withoutGlobalScopes()->where('business_id', $this->biz)->count())->toBe($antes);
});
