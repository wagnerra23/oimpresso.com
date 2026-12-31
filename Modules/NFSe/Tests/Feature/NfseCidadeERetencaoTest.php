<?php

declare(strict_types=1);

// Contrato da tela: resources/js/Pages/Nfse/Emitir.casos.md — UC-NFSEM-09 e UC-NFSEM-10

use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\NFSe\Adapters\SnNfseAdapter;
use Modules\NFSe\DTO\NfseEmissaoPayload;
use Modules\NFSe\Http\Requests\StoreNfseRequest;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Dados fictícios; a DPS é montada e nunca enviada. */
function ncrDps(array $mudar): array
{
    $dps = (new SnNfseAdapter())->buildDps(new NfseEmissaoPayload(...($mudar + [
        'businessId' => 98, 'rpsNumero' => '9', 'competencia' => Carbon::create(2026, 12, 1), 'tomadorNome' => 'Tomador Teste',
        'tomadorCnpj' => '11222333000181', 'tomadorCpf' => null, 'tomadorEmail' => null, 'descricao' => 'Instalação de letreiro', // pii-allowlist (CNPJ sintético de fixture)
        'lc116Codigo' => '14.06', 'valorServicos' => 1000.0, 'aliquotaIss' => 0.0279, 'municipioIbge' => '4218707',
        'prestadorCnpj' => '11222333000181', 'regimePrestador' => 'simples', 'cTribNac' => '140601', 'aliquotaSimplesNacional' => '6.00', // pii-allowlist (CNPJ sintético de fixture)
    ])));

    return $dps['infDPS'] ?? $dps;
}

it('UC-NFSEM-09 · serviço feito em outra cidade leva a cidade do serviço, e a emissora continua a da empresa', function () {
    $fora = ncrDps(['municipioPrestacao' => '4205407']);
    expect($fora['serv']['locPrest']['cLocPrestacao'])->toBe('4205407')
        ->and((string) $fora['cLocEmi'])->toBe('4218707');
    expect(ncrDps([])['serv']['locPrest']['cLocPrestacao'])->toBe('4218707');
});

it('UC-NFSEM-09 · a cidade escrita pelo nome vira o código do IBGE, e a que não existe é recusada com o jeito certo', function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: a tabela de cidades vem do schema real.');
    }
    DB::table('cidades')->insert(['descricao' => 'Cidade de Teste', 'uf' => 'SC', 'officeimpresso_codigo' => 4299996, 'business_id' => $this->seededTenant()->id]);
    $confere = function (string $texto): array {
        $r = StoreNfseRequest::create('/nfse', 'POST', ['municipio_prestacao' => $texto]);
        (new ReflectionMethod($r, 'prepareForValidation'))->invoke($r);
        $v = Validator::make($r->all(), ['municipio_prestacao' => $r->rules()['municipio_prestacao']], $r->messages());

        return [$r->input('municipio_prestacao'), $v->errors()->first('municipio_prestacao')];
    };
    expect($confere('Cidade de Teste/SC'))->toBe(['4299996', ''])
        ->and($confere('4205407'))->toBe(['4205407', ''])
        ->and($confere('Cidade Inventada/SC')[1])->toContain('Cidade do serviço não encontrada');
});

it('UC-NFSEM-10 · ISS retido de empresa do Simples leva a alíquota dela na nota; nos outros casos quem diz é o município', function () {
    $mun = fn (array $m) => ncrDps($m)['valores']['trib']['tribMun'];
    // Resolução CGSN 140/2018, art. 27: 2,79% informados; sem a informação o cliente reteria 5%.
    expect($mun(['issRetido' => true]))->toMatchArray(['tpRetISSQN' => '2', 'pAliq' => '2.79']);
    expect($mun([])['pAliq'] ?? null)->toBeNull()
        ->and($mun(['issRetido' => true, 'regimePrestador' => 'lucro_presumido'])['pAliq'] ?? null)->toBeNull();
});

it('UC-NFSEM-11 · a NFS-e do Simples leva a classificação do IBS e da CBS a partir da data de cada serviço', function () {
    $classe = ['cNbs' => '123019200', 'ibsCbsCst' => '000', 'ibsCbsClassTrib' => '000001', 'ibsCbsIndOp' => '100301'];
    $leva = fn (string $mes, string $lc = '14.06', string $regime = 'simples', array $mudar = []) => (ncrDps($mudar + $classe + ['competencia' => Carbon::parse($mes),
        'lc116Codigo' => $lc, 'cTribNac' => str_replace('.', '', str_pad($lc, 5, '0', STR_PAD_LEFT)) . '01', 'regimePrestador' => $regime])['IBSCBS'] ?? null) !== null;
    expect($leva('2026-12-01'))->toBeFalse()
        ->and($leva('2027-01-01'))->toBeFalse()
        ->and($leva('2027-02-01', '1.05'))->toBeFalse()
        ->and($leva('2027-03-01'))->toBeTrue()
        ->and($leva('2027-03-01', '1.05'))->toBeTrue()
        ->and($leva('2027-03-01', regime: 'mei'))->toBeFalse()
        ->and($leva('2026-12-01', regime: 'lucro_presumido'))->toBeTrue()
        // Sem classificação cadastrada a nota sai como antes.
        ->and($leva('2027-03-01', mudar: ['ibsCbsCst' => null, 'ibsCbsClassTrib' => null, 'ibsCbsIndOp' => null]))->toBeFalse();
});

it('UC-NFSEM-11 · quem optou por pagar o IBS e a CBS por fora leva a classificação já em janeiro; os outros do Simples esperam março', function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: a opção fica nos ajustes da empresa.');
    }
    $biz = (int) $this->seededTenant()->id;
    $leva = fn (string $mes, int $empresa, string $regime = 'simples') => (ncrDps(['businessId' => $empresa, 'competencia' => Carbon::parse($mes), 'regimePrestador' => $regime,
        'cNbs' => '123019200', 'ibsCbsCst' => '000', 'ibsCbsClassTrib' => '000001', 'ibsCbsIndOp' => '100301'])['IBSCBS'] ?? null) !== null;
    expect($leva('2027-01-01', $biz))->toBeFalse()->and($leva('2027-03-01', $biz))->toBeTrue();

    DB::table('business')->where('id', $biz)->update(['common_settings' => json_encode([FuncoesDoFiscal::CHAVE => ['ligadas' => ['nfse_por_fora'], 'ajustes' => []]])]);
    expect($leva('2026-12-01', $biz))->toBeFalse()
        ->and($leva('2027-01-01', $biz))->toBeTrue()
        ->and($leva('2027-03-01', $biz))->toBeTrue()
        ->and($leva('2027-01-01', $biz, 'mei'))->toBeFalse()
        // A opção é de cada empresa: a vizinha segue esperando março.
        ->and($leva('2027-01-01', $biz + 1))->toBeFalse();
});
