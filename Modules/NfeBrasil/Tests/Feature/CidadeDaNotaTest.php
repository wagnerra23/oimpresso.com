<?php

declare(strict_types=1);

use App\Support\BR\CodigoDaCidade;
use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\Venda\AvisosAntesDeEmitir;
use Modules\NfeBrasil\Services\Venda\CidadesDaNota;
use Modules\NfeBrasil\Support\ArquivoFiscal;

uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: a tabela de cidades e a empresa vêm do schema real.');
    }
});

/** Linha digitada à mão: o programa deu o número seguinte ao de Brasília, 5300108. */
function linhaDeCidade(int $empresa, string $nome, string $uf, int $codigo): int
{
    return DB::table('cidades')->insertGetId(['descricao' => $nome, 'uf' => $uf, 'officeimpresso_codigo' => $codigo, 'business_id' => $empresa, 'created_at' => now(), 'updated_at' => now()]);
}

function empresaDaCidade(int $id): int
{
    if (DB::table('business')->where('id', $id)->doesntExist()) {
        test()->markTestSkipped("Sem a empresa de teste {$id}.");
    }

    return $id;
}

/** @return array<string,mixed> */
function notaPara(string $cidade, string $uf, string $codigo = '9999999'): array
{
    return [
        'modelo' => '55', 'nat_op' => 'VENDA',
        'emit' => ['uf' => 'SC', 'cod_municipio' => '5300109', 'municipio' => 'TUBARAO', 'cnpj' => '11222333000181', 'razao_social' => 'EMPRESA FICTICIA', // pii-allowlist (documento fictício)
            'nome_fantasia' => 'FICTICIA', 'ie' => '251040852', 'crt' => 1, 'logradouro' => 'RUA A', 'numero_end' => '1', 'bairro' => 'CENTRO', 'cep' => '88701000'],
        'dest' => ['nome' => 'CLIENTE FICTICIO', 'cpf' => '52998224725', 'ind_ie_dest' => '9', 'logradouro' => 'RUA B', 'numero' => '2', 'bairro' => 'CENTRO', // pii-allowlist (documento fictício)
            'municipio' => $cidade, 'cod_municipio' => $codigo, 'uf' => $uf, 'cep' => '88701000'],
        'dets' => [['cprod' => '1', 'xprod' => 'LONA', 'ncm' => '49111090', 'cfop' => '5102', 'ucm' => 'UN', 'qcom' => 1, 'vuncom' => 10, 'vprod' => 10, 'utrib' => 'UN', 'qtrib' => 1, 'vuntrib' => 10, 'ind_tot' => 1,
            'icms' => ['cst_csosn' => '102', 'orig' => 0], 'pis' => ['cst' => '07', 'vbc' => 0, 'ppis' => 0, 'vpis' => 0], 'cofins' => ['cst' => '07', 'vbc' => 0, 'pcofins' => 0, 'vcofins' => 0]]],
        'total' => ['v_prod' => 10, 'v_nf' => 10, 'v_desc' => 0, 'v_frete' => 0, 'v_bc_icms' => 0, 'v_icms' => 0, 'v_pis' => 0, 'v_cofins' => 0],
        'pag' => [['tpag' => '01', 'vpag' => 10]],
    ];
}

it('UC-FNFE-141 · no XML, a empresa e o cliente saem com o código do estado', function () {
    linhaDeCidade(empresaDaCidade(99), 'TUBARÃO', 'SC', 5300109);
    empresaDaCidade(98);
    $xml = (new NfeService(Mockery::mock(CertificadoService::class)))->previaXml(98, notaPara('Tubarão', 'SC'));

    preg_match_all('#<cMun(?:FG)?>(\d+)</cMun#', $xml, $codigos);
    expect($codigos[1])->toBe(['4218707', '4218707', '4218707'])->and($xml)->not->toContain('5300109');
});

it('UC-FNFE-142 · a recusa vem antes do número: nenhuma nota é criada', function () {
    empresaDaCidade(98);
    $certificado = Mockery::mock(CertificadoService::class);
    $certificado->shouldReceive('carregarParaSefaz')->andReturn([]);
    $antes = NfeEmissao::withoutGlobalScopes()->withTrashed()->count();

    expect(fn () => (new NfeService($certificado))->emitir(98, notaPara('Curitiba', 'SP')))->toThrow(RuntimeException::class, 'A cidade Curitiba não foi encontrada em SP')
        ->and(NfeEmissao::withoutGlobalScopes()->withTrashed()->count())->toBe($antes);
});

it('UC-FNFE-141 · a linha errada da tabela não vai para a nota: vale o código do estado', function () {
    linhaDeCidade(empresaDaCidade(99), 'TUBARÃO', 'SC', 5300109);

    expect(CodigoDaCidade::achar('SC', 'Tubarão'))->toBe('4218707')
        ->and(CidadesDaNota::doCliente(['municipio' => 'Tubarão', 'uf' => 'SC', 'cod_municipio' => '9999999'], 'SC', '4205407'))->toBe('4218707')
        ->and(CidadesDaNota::doCliente(['municipio' => 'Tubarão', 'uf' => 'SC', 'cod_municipio' => '5300109'], 'SC', '4205407'))->toBe('4218707')
        ->and(CidadesDaNota::daEmpresa('SC', '5300109', 'TUBARÃO'))->toBe('4218707');
});

it('UC-FNFE-141 · cidade que só a tabela tem vale quando o código é do estado', function () {
    linhaDeCidade(empresaDaCidade(99), 'Vila Nova Fictícia', 'SC', 5300109);
    expect(CodigoDaCidade::achar('SC', 'Vila Nova Fictícia'))->toBeNull();

    linhaDeCidade(99, 'Vila Nova Fictícia', 'SC', 4299996);
    expect(CodigoDaCidade::doEstado(4299996, 'SC'))->toBeTrue()->and(CodigoDaCidade::achar('SC', 'vila nova ficticia'))->toBe('4299996');
});

it('UC-FNFE-141 · a lista tem os 5.571 municípios, cada código no seu estado', function () {
    $lista = require resource_path('dados/municipios-ibge.php');
    $codigos = array_merge(...array_map(fn ($l) => array_values(array_unique($l)), array_values($lista)));
    expect($lista)->toHaveCount(27)->and($codigos)->toHaveCount(5571)->and(array_unique($codigos))->toHaveCount(5571);
    foreach ($lista as $uf => $cidades) {
        foreach ($cidades as $codigo) {
            expect(CodigoDaCidade::doEstado($codigo, $uf))->toBeTrue();
        }
    }

    // A mesma lista do projeto, conferida cidade por cidade.
    preg_match_all("/'nome' => \"([^\"]*)\", 'uf' => \"(..)\", 'officeimpresso_codigo' => (\d+)/", (string) file_get_contents(database_path('seeds/CidadesSeeder.php')), $linhas, PREG_SET_ORDER);
    expect(count($linhas))->toBeGreaterThan(5500);
    foreach ($linhas as [, $nome, $uf, $codigo]) {
        expect(CodigoDaCidade::achar($uf, $nome))->toBe($codigo);
    }
});

it('UC-FNFE-141 · outra grafia acha a cidade, e nome que serve para duas não escolhe', function (string $uf, string $nome, ?string $codigo) {
    expect(CodigoDaCidade::achar($uf, $nome))->toBe($codigo);
})->with([
    ['SP', 'Mogi Mirim', '3530805'], ['RJ', 'Parati', '3303807'], ['SP', 'São Luiz do Paraitinga', '3550001'], ['RO', "Alta Floresta D'Oeste", '1100015'],
    ['RO', 'Alta Floresta DOeste', '1100015'], ['sc', ' florianopolis ', '4205407'],
    ['SC', 'Santa Rosa', null], ['SC', 'Curitiba', null], // e não Curitibanos
    ['XX', 'Tubarão', null], ['SC', '', null],
]);

it('UC-FNFE-142 · cliente de outro estado com cidade que não é de lá para antes de ir à SEFAZ', function () {
    $dest = ['municipio' => 'Curitiba', 'uf' => 'SP', 'cod_municipio' => '9999999'];
    expect(fn () => CidadesDaNota::doCliente($dest, 'SC', '4218707'))->toThrow(RuntimeException::class, 'A cidade Curitiba não foi encontrada em SP')
        ->and(fn () => CidadesDaNota::doCliente(['uf' => 'SP', 'municipio' => 'NAO INFORMADO'], 'SC', '4218707'))->toThrow(RuntimeException::class, 'Falta a cidade do cliente')
        ->and(fn () => CidadesDaNota::daEmpresa('SP', '4218707', 'TUBARAO'))->toThrow(RuntimeException::class, 'A cidade da empresa, TUBARAO')
        // Do mesmo estado sai com a cidade da empresa, como hoje. Exterior mantém 9999999.
        ->and(CidadesDaNota::doCliente(['municipio' => 'NAO INFORMADO', 'uf' => 'SC', 'cod_municipio' => '9999999'], 'SC', '4218707'))->toBe('4218707')
        ->and(CidadesDaNota::doCliente(['pais' => ['codigo' => '2496'], 'uf' => 'EX', 'cod_municipio' => '9999999'], 'SC', '4218707'))->toBe('9999999');
});

it('UC-FNFE-142 · a prévia avisa quando a cidade do cliente não foi encontrada', function () {
    empresaDaCidade(98);
    $cliente = fn (?string $cidade, string $uf, ?string $codigo = null) => (object) ['city' => $cidade, 'state' => $uf, 'city_code' => $codigo];

    expect(CidadesDaNota::aviso($cliente('Tubarão', 'SC'), 'SC'))->toBeNull()
        ->and(CidadesDaNota::aviso($cliente('Qualquer', 'SC', '4218707'), 'SC'))->toBeNull()
        ->and(CidadesDaNota::aviso($cliente('Curitiba', 'SC'), 'SC'))->toContain('Não achei a cidade Curitiba em SC')->toContain('sai com a cidade da empresa')
        ->and(CidadesDaNota::aviso($cliente(null, 'PR'), 'SC'))->toContain('sem cidade')->toContain('não sai');

    $local = DB::table('business_locations')->where('business_id', 98)->first();
    $usuario = DB::table('users')->where('business_id', 98)->value('id') ?? DB::table('users')->value('id');
    DB::table('business_locations')->where('id', $local->id)->update(['state' => 'SC']);
    $id = DB::table('contacts')->insertGetId(['business_id' => 98, 'type' => 'customer', 'name' => 'CLIENTE FICTICIO', 'mobile' => '0', 'created_by' => $usuario,
        'tax_number' => '52998224725', 'city' => 'Curitiba', 'state' => 'SC', 'created_at' => now(), 'updated_at' => now()]); // pii-allowlist (documento fictício)
    $venda = new Transaction(['business_id' => 98, 'location_id' => $local->id, 'contact_id' => $id, 'final_total' => 10]);

    expect(implode(' ', AvisosAntesDeEmitir::de($venda)))->toContain('Não achei a cidade Curitiba em SC');
});

it('UC-FNFE-143 · o comando conta por empresa, sem nome, e só grava com --gravar e o sim', function () {
    empresaDaCidade(98);
    $linha = linhaDeCidade(empresaDaCidade(99), 'TUBARÃO', 'SC', 5300109);
    $semCerto = linhaDeCidade(99, 'Lugar Nenhum', 'SC', 5300110);
    $xml = fn (int $codigo) => "<NFe><enderDest><cMun>{$codigo}</cMun><xMun>TUBARAO</xMun><UF>SC</UF></enderDest></NFe>";
    foreach ([[98, 990001, 4218707, 'autorizada'], [98, 990002, 5300109, 'rejeitada'], [99, 990003, 5300109, 'rejeitada']] as [$biz, $numero, $codigo, $situacao]) {
        ArquivoFiscal::gravar("teste/cidade-{$numero}.xml", $xml($codigo));
        DB::table('nfe_emissoes')->insert(['business_id' => $biz, 'modelo' => '55', 'serie' => '9', 'numero' => $numero, 'status' => $situacao, 'valor_total' => 1,
            'xml_path' => "teste/cidade-{$numero}.xml", 'created_at' => now(), 'updated_at' => now()]);
    }

    $this->artisan('fiscal:conferir-cidades')->expectsOutputToContain('2 linha(s) da tabela')->expectsOutputToContain('Notas com cidade que não é do estado: 2.')->assertExitCode(0);
    expect(DB::table('cidades')->where('id', $linha)->value('officeimpresso_codigo'))->toBe(5300109);

    $this->artisan('fiscal:conferir-cidades', ['--gravar' => true])->expectsConfirmation('Gravar o código certo em 1 linha(s)?', 'no')->assertExitCode(0);
    expect(DB::table('cidades')->where('id', $linha)->value('officeimpresso_codigo'))->toBe(5300109);

    $this->artisan('fiscal:conferir-cidades', ['--gravar' => true])->expectsConfirmation('Gravar o código certo em 1 linha(s)?', 'yes')->assertExitCode(0);
    expect(DB::table('cidades')->where('id', $linha)->value('officeimpresso_codigo'))->toBe(4218707)
        ->and(DB::table('cidades')->where('id', $semCerto)->value('officeimpresso_codigo'))->toBe(5300110);
});
