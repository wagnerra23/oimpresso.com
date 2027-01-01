<?php

declare(strict_types=1);

// @covers-us US-NFE-078 — duas lojas de CNPJs diferentes na mesma empresa: cada uma assina, cancela e recebe com o certificado dela.
// @covers R-NFE-053

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\NFSe\Services\NfseEmissaoService;
use Modules\NfeBrasil\Jobs\BuscarDfesRecebidosJob;
use Modules\NfeBrasil\Models\NfeCertificadoDaLoja;
use Modules\NfeBrasil\Models\NfeDfeRecebido;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeLocalEmissor;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\Manifestacao\DistribuicaoDfeService;
use Modules\NfeBrasil\Services\Manifestacao\ManifestacaoService;
use Modules\NfeBrasil\Services\NfeCartaCorrecaoService;
use Modules\NfeBrasil\Services\NfeInutilizacaoService;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Support\LojaEmissora;
use NFePHP\NFe\Tools;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Empresa fictícia 98: a matriz tem um CNPJ, a loja B outro de outra raiz, a filial C a raiz da matriz. Certificados gerados aqui; nada sai. */
const LJC_EMPRESA = '11222333000181'; // pii-allowlist (fictício)
const LJC_LOJA_B = '99888777000199'; // pii-allowlist (fictício)
const LJC_FILIAL_C = '11222333000262'; // pii-allowlist (fictício)
const LJC_SENHA = 'segredo-de-teste';
const LJC_CHAVE = '42261299888777000199550020000000071123456780'; // pii-allowlist (fictício)

function ljcPfx(string $cnpj): string
{
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $csr = openssl_csr_new(['commonName' => 'EMPRESA TESTE LTDA:' . $cnpj], $key, ['digest_alg' => 'sha256']);
    openssl_pkcs12_export(openssl_csr_sign($csr, null, $key, 365, ['digest_alg' => 'sha256']), $pfx, $key, LJC_SENHA);

    return base64_encode($pfx);
}

function ljcLoja(int $biz, string $nome, string $cnpj, ?string $serie = null, array $emissor = []): int
{
    $base = DB::table('business_locations')->where('business_id', $biz)->orderBy('id')->first();
    DB::statement('SET FOREIGN_KEY_CHECKS=0'); // o layout da loja semeada não existe
    $id = (int) DB::table('business_locations')->insertGetId(['business_id' => $biz, 'name' => $nome, 'country' => 'Brasil', 'state' => 'SC', 'city' => 'Tubarão', 'zip_code' => '8870100',
        'invoice_scheme_id' => $base->invoice_scheme_id ?? 0, 'invoice_layout_id' => $base->invoice_layout_id ?? 0, 'cnpj' => $cnpj, 'razao_social' => "{$nome} LTDA",
        'inscricao_estadual' => '251040852', 'created_at' => now(), 'updated_at' => now()]);
    DB::statement('SET FOREIGN_KEY_CHECKS=1');
    if ($serie !== null) {
        NfeLocalEmissor::withoutGlobalScopes()->create($emissor + ['business_id' => $biz, 'location_id' => $id, 'serie_nfe' => $serie, 'serie_nfce' => $serie, 'logradouro' => 'RUA B', 'numero' => '10',
            'bairro' => 'CENTRO', 'cod_municipio' => '4218707', 'cep' => '88701000']);
    }

    return $id;
}

/** O CNPJ de quem assinaria. @param array{pfx_binary:string, senha:string} $cert */
function ljcTitular(array $cert): string
{
    openssl_pkcs12_read($cert['pfx_binary'], $info, $cert['senha']);

    return substr((string) openssl_x509_parse($info['cert'])['subject']['CN'], -14);
}

/** Conexão falsa que anota com que CNPJ, UF, ambiente e certificado se falou. */
function ljcSefaz(array &$falou, array $respostas): Closure
{
    return function (string $config, array $cert) use (&$falou, $respostas): Tools {
        $c = json_decode($config, true);
        $falou = ['cnpj' => $c['cnpj'], 'uf' => $c['siglaUF'], 'amb' => $c['tpAmb'], 'cert' => ljcTitular($cert)];
        $t = Mockery::mock(Tools::class);
        $t->shouldReceive('model')->andReturn(55);
        $t->shouldReceive('setEnvironment');
        $t->shouldReceive('signNFe')->andReturnUsing(fn (string $x) => $x);
        foreach ($respostas as $metodo => $xml) {
            $t->shouldReceive($metodo)->andReturn($xml);
        }

        return $t;
    };
}

function ljcEvento(string $tipo): string
{
    return "<retEnvEvento xmlns=\"http://www.portalfiscal.inf.br/nfe\" versao=\"1.00\"><cStat>128</cStat><xMotivo>ok</xMotivo><retEvento versao=\"1.00\"><infEvento><cStat>135</cStat><xMotivo>ok</xMotivo><tpEvento>{$tipo}</tpEvento></infEvento></retEvento></retEnvEvento>";
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: lojas, certificados e notas do schema real.');
    }
    Storage::fake('nfe_certs');
    Storage::fake('nfe_fiscal');
    $this->biz = (int) $this->seededTenant()->id;
    foreach (['nfe_certificados', 'nfe_certificados_lojas', 'nfe_locais_emissores', 'nfe_dfe_nsu_state', 'nfe_dfe_nsu_lojas'] as $t) {
        DB::table($t)->where('business_id', $this->biz)->delete();
    }
    DB::table('business')->where('id', $this->biz)->update(['cnpj' => LJC_EMPRESA, 'regime' => 2, 'ambiente' => 1, 'numero_serie_nfe' => '1']);
    DB::table('business_locations')->where('business_id', $this->biz)->update(['state' => 'PR']);
    $this->lojaB = ljcLoja($this->biz, 'LJC B', LJC_LOJA_B, '2', ['crt' => 1, 'ambiente' => 2]);
    $this->filialC = ljcLoja($this->biz, 'LJC C', LJC_FILIAL_C, '3');
    $this->svc = app(CertificadoService::class);
    $this->svc->salvar($this->biz, ljcPfx(LJC_EMPRESA), LJC_SENHA);
});

afterEach(fn () => Mockery::close());

it('R-NFE-053 · a loja de outro CNPJ só assina com o certificado dela; sem ele a nota é recusada', function () {
    expect(fn () => $this->svc->carregarParaSefaz($this->biz, $this->lojaB))->toThrow(RuntimeException::class, 'LJC B não tem certificado');
    // Filial da mesma raiz segue com o da empresa, e a empresa também.
    expect(ljcTitular($this->svc->carregarParaSefaz($this->biz, $this->filialC)))->toBe(LJC_EMPRESA)
        ->and(ljcTitular($this->svc->carregarParaSefaz($this->biz)))->toBe(LJC_EMPRESA);

    // Certificado de outra raiz não entra na loja, e o dela não encosta no da empresa.
    expect(fn () => $this->svc->salvar($this->biz, ljcPfx(LJC_EMPRESA), LJC_SENHA, locationId: $this->lojaB))->toThrow(InvalidArgumentException::class, 'outro CNPJ');
    $this->svc->salvar($this->biz, ljcPfx(LJC_LOJA_B), LJC_SENHA, locationId: $this->lojaB);
    expect(ljcTitular($this->svc->carregarParaSefaz($this->biz, $this->lojaB)))->toBe(LJC_LOJA_B)
        ->and(ljcTitular($this->svc->carregarParaSefaz($this->biz)))->toBe(LJC_EMPRESA)
        ->and(DB::table('nfe_certificados')->where('business_id', $this->biz)->where('ativo', 1)->count())->toBe(1);

    // Trocar o da loja deixa um só ativo.
    $this->svc->salvar($this->biz, ljcPfx(LJC_LOJA_B), LJC_SENHA, locationId: $this->lojaB);
    expect(NfeCertificadoDaLoja::withoutGlobalScopes()->where('location_id', $this->lojaB)->where('ativo', true)->count())->toBe(1);
});

it('R-NFE-053 · Tier 0: a loja de outra empresa não recebe nem empresta certificado', function () {
    $outra = (int) $this->seededSupportClientTenant()->id;
    $this->svc->salvar($this->biz, ljcPfx(LJC_LOJA_B), LJC_SENHA, locationId: $this->lojaB);
    expect(fn () => $this->svc->salvar($outra, ljcPfx(LJC_LOJA_B), LJC_SENHA, locationId: $this->lojaB))->toThrow(InvalidArgumentException::class, 'não encontrada')
        ->and(NfeCertificadoDaLoja::daLoja($outra, $this->lojaB))->toBeNull()
        ->and(LojaEmissora::doCnpj($outra, LJC_LOJA_B))->toBeNull();
});

it('R-NFE-053 · a nota da loja sai com o CNPJ, a série, o regime, o ambiente e o certificado dela', function () {
    $falou = [];
    $nfe = new NfeService($this->svc, ljcSefaz($falou, ['sefazEnviaLote' => '<retEnviNFe xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00"><cStat>225</cStat><xMotivo>recusada no teste</xMotivo></retEnviNFe>']));
    $dados = function (int $loja) use ($nfe): array {
        $e = $nfe->resolverEmitente(DB::table('business')->where('id', $this->biz)->first(), $loja, '55');

        return ['nat_op' => 'Venda', 'emit' => $e['emit'], 'serie' => $e['serie'], 'location_id' => $e['location_id'], 'valor_total' => 100.0,
            'dest' => ['nome' => 'CLIENTE DE TESTE', 'cnpj' => '12345678000195', 'ind_ie_dest' => '9', 'logradouro' => 'Rua', 'numero' => '1', 'bairro' => 'Centro', 'municipio' => 'Tubarão', // pii-allowlist (fictício)
                'cod_municipio' => '4218707', 'uf' => 'SC', 'cep' => '88701000'],
            'dets' => [['cprod' => '1', 'xprod' => 'X', 'ncm' => '49019900', 'cfop' => '5102', 'ucm' => 'UN', 'qcom' => 1.0, 'vuncom' => 100.0, 'vprod' => 100.0, 'utrib' => 'UN', 'qtrib' => 1.0, 'vuntrib' => 100.0,
                'ind_tot' => 1, 'icms' => ['cst_csosn' => '102', 'orig' => 0], 'pis' => ['cst' => '49', 'vbc' => 0, 'ppis' => 0, 'vpis' => 0], 'cofins' => ['cst' => '49', 'vbc' => 0, 'pcofins' => 0, 'vcofins' => 0]]],
            'total' => ['v_prod' => 100.0, 'v_bc_icms' => 0, 'v_icms' => 0, 'v_pis' => 0, 'v_cofins' => 0, 'v_nf' => 100.0, 'v_desc' => 0, 'v_frete' => 0], 'pag' => [['tpag' => '01', 'vpag' => 100.0]]];
    };

    // Sem o certificado dela: recusa com o motivo, sem gastar número e sem falar com a SEFAZ.
    expect(fn () => $nfe->emitir($this->biz, $dados($this->lojaB)))->toThrow(RuntimeException::class, 'não tem certificado')
        ->and($falou)->toBe([])
        ->and(NfeEmissao::withoutGlobalScopes()->where('business_id', $this->biz)->where('serie', '2')->count())->toBe(0);

    $this->svc->salvar($this->biz, ljcPfx(LJC_LOJA_B), LJC_SENHA, locationId: $this->lojaB);
    $nota = $nfe->emitir($this->biz, $dados($this->lojaB));
    expect($falou)->toBe(['cnpj' => LJC_LOJA_B, 'uf' => 'SC', 'amb' => 2, 'cert' => LJC_LOJA_B])
        ->and($nota->serie)->toBe('2')->and((int) $nota->numero)->toBe(1)->and((int) $nota->getAttribute('location_id'))->toBe($this->lojaB);

    // A filial da mesma raiz, sem ambiente próprio, segue como antes: certificado e ambiente da empresa.
    $nfe->emitir($this->biz, $dados($this->filialC));
    expect($falou)->toBe(['cnpj' => LJC_FILIAL_C, 'uf' => 'SC', 'amb' => 1, 'cert' => LJC_EMPRESA]);
});

it('R-NFE-053 · cancelar, corrigir e inutilizar falam pela loja que emitiu', function () {
    $this->svc->salvar($this->biz, ljcPfx(LJC_LOJA_B), LJC_SENHA, locationId: $this->lojaB);
    $nota = fn (int $n, ?int $loja) => NfeEmissao::create(['business_id' => $this->biz, 'modelo' => '55', 'serie' => $loja === null ? '1' : '2', 'numero' => $n, 'status' => 'autorizada', 'cstat' => '100',
        'chave_44' => substr_replace(LJC_CHAVE, str_pad((string) $n, 9, '0', STR_PAD_LEFT), 25, 9), 'valor_total' => 1, 'emitido_em' => now()->subMinutes(5), 'metadata' => ['nProt' => '1'], 'location_id' => $loja]);
    $daLoja = ['cnpj' => LJC_LOJA_B, 'uf' => 'SC', 'amb' => 2, 'cert' => LJC_LOJA_B];
    $daEmpresa = ['cnpj' => LJC_EMPRESA, 'uf' => 'PR', 'amb' => 1, 'cert' => LJC_EMPRESA];

    $falou = [];
    foreach ([[$this->lojaB, $daLoja, 7], [null, $daEmpresa, 8]] as [$loja, $esperado, $n]) {
        (new NfeCartaCorrecaoService($this->svc, ljcSefaz($falou, ['sefazCCe' => ljcEvento('110110')])))->aplicar($this->biz, $nota($n, $loja)->id, 'Correção do endereço de entrega', 1);
        expect($falou)->toBe($esperado);
        $falou = [];
        (new NfeService($this->svc, ljcSefaz($falou, ['sefazCancela' => ljcEvento('110111')])))->cancelar($this->biz, $nota($n + 10, $loja)->id, 'Cancelamento pedido no teste');
        expect($falou)->toBe($esperado);
        $falou = [];
        (new NfeInutilizacaoService($this->svc, ljcSefaz($falou, ['sefazInutiliza' => '<retInutNFe><infInut><cStat>102</cStat><xMotivo>ok</xMotivo></infInut></retInutNFe>'])))
            ->inutilizar($this->biz, '55', $loja === null ? '1' : '2', 900 + $n, 900 + $n, 'Número pulado no teste');
        expect($falou)->toBe($esperado);
        $falou = [];
    }
});

it('R-NFE-053 · as notas recebidas pela loja vêm com o certificado e o contador dela, e a resposta ao fornecedor também', function () {
    $this->svc->salvar($this->biz, ljcPfx(LJC_LOJA_B), LJC_SENHA, locationId: $this->lojaB);
    expect(BuscarDfesRecebidosJob::lojas($this->biz))->toBe([$this->lojaB]);

    $resumo = '<resNFe xmlns="http://www.portalfiscal.inf.br/nfe" versao="1.01"><chNFe>' . LJC_CHAVE . '</chNFe><CNPJ>12345678000195</CNPJ><xNome>FORNECEDOR</xNome><dhEmi>2026-12-01T10:00:00-03:00</dhEmi><vNF>10.00</vNF><nProt>1</nProt></resNFe>'; // pii-allowlist (fictício)
    $lote = '<retDistDFeInt xmlns="http://www.portalfiscal.inf.br/nfe" versao="1.01"><cStat>138</cStat><ultNSU>50</ultNSU><maxNSU>50</maxNSU><loteDistDFeInt><docZip NSU="50" schema="resNFe_v1.01.xsd">' . base64_encode((string) gzencode($resumo)) . '</docZip></loteDistDFeInt></retDistDFeInt>';
    $falou = [];
    (new DistribuicaoDfeService($this->svc, ljcSefaz($falou, ['sefazDistDFe' => $lote])))->puxarLote($this->biz, loja: $this->lojaB);
    $dfe = NfeDfeRecebido::where('business_id', $this->biz)->where('chave_44', LJC_CHAVE)->firstOrFail();
    expect($falou)->toBe(['cnpj' => LJC_LOJA_B, 'uf' => 'SC', 'amb' => 2, 'cert' => LJC_LOJA_B])
        ->and($dfe->cnpj_destinatario)->toBe(LJC_LOJA_B)
        ->and((int) DB::table('nfe_dfe_nsu_lojas')->where('location_id', $this->lojaB)->value('last_nsu'))->toBe(50)
        ->and(DB::table('nfe_dfe_nsu_state')->where('business_id', $this->biz)->exists())->toBeFalse();

    $falou = [];
    (new ManifestacaoService($this->svc, ljcSefaz($falou, ['sefazManifesta' => ljcEvento('210210')])))->cienciar($dfe);
    expect($falou['cert'])->toBe(LJC_LOJA_B)->and($falou['cnpj'])->toBe(LJC_LOJA_B);

    // A busca da empresa continua dela, com o contador de sempre.
    (new DistribuicaoDfeService($this->svc, ljcSefaz($falou, ['sefazDistDFe' => str_replace('>50<', '>9<', $lote)])))->puxarLote($this->biz);
    expect($falou['cert'])->toBe(LJC_EMPRESA)->and((int) DB::table('nfe_dfe_nsu_state')->where('business_id', $this->biz)->value('last_nsu'))->toBe(9);
});

it('R-NFE-053 · loja de outro CNPJ sem cadastro de emissora só é recusada onde já há certificado por loja', function () {
    $solta = ljcLoja($this->biz, 'LJC SOLTA', '55666777000107'); // pii-allowlist (fictício)
    $nfe = app(NfeService::class);
    $empresa = DB::table('business')->where('id', $this->biz)->first();
    expect($nfe->resolverEmitente($empresa, $solta, '55'))->toBe(['uf' => 'PR', 'emit' => [], 'serie' => null, 'location_id' => null, 'crt' => null]); // como antes

    $this->svc->salvar($this->biz, ljcPfx(LJC_LOJA_B), LJC_SENHA, locationId: $this->lojaB);
    expect(fn () => $nfe->resolverEmitente($empresa, $solta, '55'))->toThrow(RuntimeException::class, 'não está cadastrado como emissor');
});

it('R-NFE-053 · a nota de serviço da venda da loja de outro CNPJ é recusada, porque sairia no nome da empresa', function () {
    $venda = (int) DB::table('transactions')->insertGetId(['business_id' => $this->biz, 'location_id' => $this->lojaB, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'transaction_date' => now(),
        'total_before_tax' => 1, 'final_total' => 1, 'created_by' => Tests\Support\EstoqueFixture::userId($this->biz), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    expect(fn () => app(NfseEmissaoService::class)->montarPayload(['transaction_id' => $venda], $this->biz))->toThrow(Modules\NFSe\Exceptions\NfseException::class, 'outro CNPJ');
});

it('R-NFE-053 · o comando cadastra a loja emissora só com --gravar, e recusa a série da empresa', function () {
    $nova = ljcLoja($this->biz, 'LJC NOVA', LJC_LOJA_B);
    $opcoes = ['business' => $this->biz, 'loja' => $nova, '--serie-nfe' => '4', '--crt' => '1', '--rua' => 'RUA N', '--numero' => '5', '--bairro' => 'CENTRO', '--cep' => '88701-000'];
    expect(Artisan::call('nfe:loja-emissora', ['--serie-nfe' => '1'] + $opcoes))->toBe(1)->and(Artisan::output())->toContain('série padrão');
    expect(Artisan::call('nfe:loja-emissora', $opcoes))->toBe(0)->and(Artisan::output())->toContain('nada gravado')->toContain('Falta o certificado');
    expect(NfeLocalEmissor::withoutGlobalScopes()->where('location_id', $nova)->exists())->toBeFalse();

    expect(Artisan::call('nfe:loja-emissora', $opcoes + ['--gravar' => true]))->toBe(0);
    $e = app(NfeService::class)->resolverEmitente(DB::table('business')->where('id', $this->biz)->first(), $nova, '55');
    expect($e['serie'])->toBe('4')->and($e['crt'])->toBe(1)->and($e['emit']['ambiente'])->toBe(2)->and($e['emit']['cod_municipio'])->toBe('4218707');
    expect(Artisan::call('nfe:loja-emissora', ['loja' => 999999] + $opcoes))->toBe(1);
});

it('R-NFE-053 · repetir o cadastro da loja muda só o que foi informado, e nota sem resposta segura o ambiente', function () {
    $loja = ljcLoja($this->biz, 'LJC REPETE', LJC_LOJA_B, '7', ['crt' => 2, 'ambiente' => 1, 'cod_municipio' => '4205407']);
    $base = ['business' => $this->biz, 'loja' => $loja, '--gravar' => true];
    $campos = ['serie_nfe', 'serie_nfce', 'crt', 'logradouro', 'numero', 'bairro', 'cep', 'cod_municipio', 'ambiente'];
    $linha = fn (): array => NfeLocalEmissor::withoutGlobalScopes()->where('location_id', $loja)->first()->only($campos);
    $antes = $linha();

    // Antes, repetir sem --ambiente passava a loja de produção para homologação.
    expect(Artisan::call('nfe:loja-emissora', $base))->toBe(0)->and(Artisan::output())->toContain('PRODUÇÃO')->and($linha())->toBe($antes);
    expect(Artisan::call('nfe:loja-emissora', $base + ['--bairro' => 'OUTRO']))->toBe(0)->and($linha())->toBe(array_replace($antes, ['bairro' => 'OUTRO']));
    expect(Artisan::call('nfe:loja-emissora', $base + ['--cidade' => true]))->toBe(0)->and($linha()['cod_municipio'])->toBe('4218707');

    // Loja sem ambiente próprio segue o da empresa, e repetir não a prende em nenhum.
    NfeLocalEmissor::withoutGlobalScopes()->where('location_id', $loja)->update(['ambiente' => null]);
    expect(Artisan::call('nfe:loja-emissora', $base))->toBe(0)->and($linha()['ambiente'])->toBeNull();
    NfeLocalEmissor::withoutGlobalScopes()->where('location_id', $loja)->update(['ambiente' => 1]);

    $nota = DB::table('nfe_emissoes')->insertGetId(['business_id' => $this->biz, 'location_id' => $loja, 'modelo' => '55', 'serie' => '7', 'numero' => 990001, 'status' => 'pendente',
        'valor_total' => 1, 'created_at' => now(), 'updated_at' => now()]);
    foreach (['pendente', 'enviando', 'erro_envio', 'contingencia'] as $status) {
        DB::table('nfe_emissoes')->where('id', $nota)->update(['status' => $status]);
        expect(Artisan::call('nfe:loja-emissora', $base + ['--ambiente' => '2', '--bairro' => 'NAO GRAVA']))->toBe(1)->and(Artisan::output())->toContain('1 nota(s) sem resposta')
            ->and($linha()['ambiente'])->toBe(1)->and($linha()['bairro'])->toBe('OUTRO');
    }
    // Pedir o ambiente em que ela já está não é troca; com a nota resolvida, a troca passa.
    expect(Artisan::call('nfe:loja-emissora', $base + ['--ambiente' => '1']))->toBe(0);
    DB::table('nfe_emissoes')->where('id', $nota)->update(['status' => 'autorizada']);
    expect(Artisan::call('nfe:loja-emissora', $base + ['--ambiente' => '2']))->toBe(0)->and($linha()['ambiente'])->toBe(2);
});

it('R-NFE-053 · o certificado do Delphi entra na loja só se for do CNPJ dela', function () {
    $receber = function (string $pfx, array $opcoes): array {
        $comando = new class((string) json_encode(['pfx_base64' => $pfx, 'senha' => LJC_SENHA])) extends Modules\NfeBrasil\Console\Commands\ReceberCertificadoDoDelphiCommand
        {
            public function __construct(private readonly string $entrada)
            {
                parent::__construct();
            }

            protected function lerEntrada(): string
            {
                return $this->entrada;
            }
        };
        app(Illuminate\Contracts\Console\Kernel::class)->registerCommand($comando);

        return [Artisan::call('nfe:receber-certificado', $opcoes + ['business' => $this->biz]), Artisan::output()];
    };
    [$codigo, $saida] = $receber(ljcPfx(LJC_EMPRESA), ['--loja' => $this->lojaB, '--gravar' => true]);
    expect($codigo)->toBe(1)->and($saida)->toContain('outro CNPJ')->and(NfeCertificadoDaLoja::daLoja($this->biz, $this->lojaB))->toBeNull();

    $daLoja = ljcPfx(LJC_LOJA_B);
    expect($receber($daLoja, ['--loja' => $this->lojaB])[1])->toContain('nada gravado')->and(NfeCertificadoDaLoja::daLoja($this->biz, $this->lojaB))->toBeNull();
    [$codigo, $saida] = $receber($daLoja, ['--loja' => $this->lojaB, '--gravar' => true]);
    expect($codigo)->toBe(0)->and($saida)->not->toContain(LJC_SENHA)->and(ljcTitular($this->svc->carregarParaSefaz($this->biz, $this->lojaB)))->toBe(LJC_LOJA_B)
        ->and(ljcTitular($this->svc->carregarParaSefaz($this->biz)))->toBe(LJC_EMPRESA);
    expect($receber($daLoja, ['--loja' => 999999])[0])->toBe(1);
});

it('R-NFE-053 · o arquivo da nota do fornecedor para a loja é aceito, e fica marcado como dela', function () {
    config(['nfebrasil.entrada_xml_enabled' => true]);
    $xml = fn (string $dest): string => '<?xml version="1.0"?><nfeProc xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00"><NFe><infNFe Id="NFe' . LJC_CHAVE . '" versao="4.00"><ide><mod>55</mod><serie>2</serie><nNF>7</nNF><dhEmi>2026-12-01T10:00:00-03:00</dhEmi></ide>'
        . '<emit><CNPJ>12345678000195</CNPJ><xNome>FORNECEDOR</xNome></emit><dest><CNPJ>' . $dest . '</CNPJ></dest><det nItem="1"><prod><cProd>1</cProd><cEAN>SEM GTIN</cEAN><xProd>LONA</xProd><NCM>39219019</NCM><CFOP>5102</CFOP><uCom>UN</uCom>' // pii-allowlist (fictício)
        . '<qCom>1</qCom><vUnCom>10</vUnCom><vProd>10.00</vProd></prod></det><total><ICMSTot><vNF>10.00</vNF></ICMSTot></total></infNFe></NFe><protNFe><infProt><cStat>100</cStat><nProt>1</nProt></infProt></protNFe></nfeProc>';
    $entrada = app(Modules\NfeBrasil\Services\Entrada\ImportarXmlEntradaService::class);
    expect(fn () => $entrada->importar($this->biz, $xml('55666777000107')))->toThrow(Exception::class, 'outro CNPJ') // pii-allowlist (fictício)
        ->and($entrada->importar($this->biz, $xml(LJC_LOJA_B))->cnpj_destinatario)->toBe(LJC_LOJA_B);
});

it('UC-FCFG-39 · a empresa cadastra a loja que emite pela tela: nasce em teste, e produção pede a confirmação escrita', function () {
    $nova = ljcLoja($this->biz, 'LJC TELA', LJC_LOJA_B);
    $rota = "/nfe-brasil/configuracao/lojas/{$nova}";
    $sessao = ['business.id' => $this->biz, 'user.business_id' => $this->biz];
    $linha = fn (): ?NfeLocalEmissor => NfeLocalEmissor::withoutGlobalScopes()->where('location_id', $nova)->first();
    $dados = ['serie_nfe' => '9', 'crt' => '2', 'ambiente' => 2, 'logradouro' => 'RUA T', 'numero' => 'S/N', 'bairro' => 'CENTRO', 'cep' => '88701-000'];

    $this->actingAs($this->usuarioComPermissoes(['fiscal.config.edit']))->withSession($sessao)->postJson($rota, $dados)->assertForbidden();
    $this->actingAs($this->usuarioComPermissoes(['fiscal.config.ambiente', 'nfe.configuracao.manage']))->withSession($sessao);

    $this->postJson($rota, ['serie_nfe' => '1'] + $dados)->assertStatus(422)->assertJsonPath('errors.loja.0', fn (string $m): bool => str_contains($m, 'A loja LJC TELA') && str_contains($m, 'Nada foi gravado'));
    $this->postJson($rota, ['cep' => '887'] + $dados)->assertStatus(422)->assertJsonValidationErrors(['cep' => 'O CEP tem 8 números.']);
    expect($linha())->toBeNull();

    $this->post($rota, $dados)->assertRedirect()->assertSessionHasNoErrors();
    expect($linha()->only(['serie_nfe', 'crt', 'ambiente', 'cep', 'cod_municipio']))->toBe(['serie_nfe' => '9', 'crt' => 2, 'ambiente' => 2, 'cep' => '88701000', 'cod_municipio' => '4218707']);

    $this->postJson($rota, ['ambiente' => 1] + $dados)->assertStatus(422)->assertJsonValidationErrors(['motivo', 'confirmacao']);
    $this->postJson($rota, ['ambiente' => 1, 'motivo' => 'Fim dos testes desta loja.', 'confirmacao' => 'sim'] + $dados)->assertStatus(422);
    expect($linha()->ambiente)->toBe(2);
    $this->post($rota, ['ambiente' => 1, 'motivo' => 'Fim dos testes desta loja.', 'confirmacao' => 'producao'] + $dados)->assertSessionHasNoErrors();
    expect($linha()->ambiente)->toBe(1);

    // Escolher "o mesmo da empresa" apaga o regime próprio, em vez de ficar o antigo.
    $this->post($rota, ['crt' => null, 'ambiente' => 1] + $dados)->assertSessionHasNoErrors();
    expect($linha()->crt)->toBeNull()->and($linha()->ambiente)->toBe(1);

    // Loja de outra empresa não entra.
    $alheia = (int) DB::table('business_locations')->where('business_id', '!=', $this->biz)->value('id');
    $this->postJson("/nfe-brasil/configuracao/lojas/{$alheia}", $dados)->assertStatus(422);
    expect(NfeLocalEmissor::withoutGlobalScopes()->where('location_id', $alheia)->exists())->toBeFalse();
});

it('UC-FCFG-39 · o certificado da loja entra pela tela só se for do CNPJ dela, e a tela diz o que falta', function () {
    $nova = ljcLoja($this->biz, 'LJC CERT', LJC_LOJA_B, '9', ['crt' => 1, 'ambiente' => 2]);
    $this->actingAs($this->usuarioComPermissoes(['fiscal.config.ambiente', 'nfe.configuracao.manage']))->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);
    $arquivo = fn (string $cnpj) => Illuminate\Http\UploadedFile::fake()->createWithContent('loja.pfx', base64_decode(ljcPfx($cnpj)));
    $daTela = fn (): array => collect(app(Modules\NfeBrasil\Services\CadastroDaLojaEmissora::class)->listar($this->biz)['lojas'])->firstWhere('id', $nova);
    expect($daTela())->toMatchArray(['outroTitular' => true, 'certificado' => null, 'faltaNoCadastro' => []]);

    $this->postJson("/nfe-brasil/configuracao/lojas/{$nova}/certificado", ['certificado' => $arquivo(LJC_EMPRESA), 'senha' => LJC_SENHA])->assertStatus(422)->assertJsonValidationErrors(['certificado' => 'outro CNPJ']);
    expect(NfeCertificadoDaLoja::daLoja($this->biz, $nova))->toBeNull();
    // A senha colada com espaço também abre.
    $this->post("/nfe-brasil/configuracao/lojas/{$nova}/certificado", ['certificado' => $arquivo(LJC_LOJA_B), 'senha' => LJC_SENHA . ' '])->assertSessionHasNoErrors();
    expect($daTela()['certificado']['vencido'])->toBeFalse()->and($this->svc->certificadoAtivo($this->biz)->cnpj_titular)->toBe(LJC_EMPRESA);

    DB::table('business_locations')->where('id', $nova)->update(['inscricao_estadual' => null]);
    expect($daTela()['faltaNoCadastro'])->toBe(['inscrição estadual'])->and($daTela()['emissora']['incompleta'])->toContain('LJC CERT');
    expect(app(Modules\NfeBrasil\Services\CadastroDaLojaEmissora::class)->listar($this->biz)['serieSugerida'])->not->toBeIn(['1', '2', '3', '9', '']);
});
