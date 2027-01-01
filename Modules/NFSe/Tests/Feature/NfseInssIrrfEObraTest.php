<?php

declare(strict_types=1);

// Contrato da tela: resources/js/Pages/Nfse/Emitir.casos.md — UC-NFSEM-12, 13 e 14

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Financeiro\Services\RetencaoNfseTituloService;
use Modules\NFSe\Adapters\SnNfseAdapter;
use Modules\NFSe\Jobs\EmitirNfseJob;
use Modules\NFSe\Models\NfseEmissao;
use Modules\NFSe\Services\DadosDaObra;
use Modules\NFSe\Services\NfseEmissaoService;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\RetencoesNfseService;
use Tests\Support\CertificadoDeTeste;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** REGRA MESTRE DE VALOR: a conta à mão está ao lado. Empresa fictícia 98; a nota é montada e nunca enviada. */
function nioEmpresa($teste, string $regime = 'lucro_presumido', array $funcoes = ['nfse_inss_irrf', 'nfse_obra']): int
{
    if (DB::connection()->getDriverName() === 'sqlite') {
        $teste->markTestSkipped('MySQL-only: configuração e notas vêm do schema real.');
    }
    Queue::fake();
    $biz = (int) $teste->seededTenant()->id;
    DB::table('nfe_business_configs')->updateOrInsert(['business_id' => $biz], ['regime' => $regime, 'tributacao_default' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('nfse_provider_configs')->where('business_id', $biz)->delete();
    DB::table('nfse_provider_configs')->insert(['business_id' => $biz, 'municipio_codigo_ibge' => '4218707', 'ambiente' => 'homologacao', 'prestador_cnpj' => '11222333000181', 'created_at' => now(), 'updated_at' => now()]); // pii-allowlist (CNPJ sintético)
    FuncoesDoFiscal::definir($biz, $funcoes, []);
    $teste->actingAs($teste->usuarioComPermissoes(['nfse.emit', 'nfse.view']))->withSession(['business.id' => $biz, 'user.business_id' => $biz]);

    return $biz;
}

function nioForm(array $mudar = []): array
{
    return $mudar + ['competencia' => '2026-12', 'tomador_nome' => 'CLIENTE DE TESTE', 'tomador_cnpj' => '99888777000199', 'descricao' => 'Fachada', // pii-allowlist (CNPJ sintético)
        'lc116_codigo' => '7.02', 'ctrib_nac' => '070201', 'valor_servicos' => 10000, 'aliquota_iss' => 0.03];
}

it('UC-NFSEM-12 · INSS e imposto de renda: a conta da lei, o material fora da base e as dispensas', function () {
    $r = fn (int $valor, int $material, string $inss, string $irrf, bool $pj = true, string $regime = 'lucro_presumido') => app(RetencoesNfseService::class)->inssEIrrf($valor, $material, $inss, $irrf, $pj, $regime);

    // 10.000 menos 2.000 de material = 8.000 × 11% = 880,00; imposto de renda sobre os 10.000 × 1,5% = 150,00.
    expect($r(1000000, 200000, '11', '1.5'))->toMatchArray(['inss' => 88000, 'irrf' => 15000, 'avisos' => []]);
    // 10.000 × 3,5% = 350,00; 10.000 × 1% = 100,00.
    expect($r(1000000, 0, '3.5', '1'))->toMatchArray(['inss' => 35000, 'irrf' => 10000]);
    // Dispensa: INSS abaixo de 10,00 (90,90 × 11% = 10,00 retém; 90,00 × 11% = 9,90 não); renda até 10,00 (1.000 × 1% = 10,00 não).
    expect($r(9090, 0, '11', '')['inss'])->toBe(1000)->and($r(9000, 0, '11', '')['inss'])->toBe(0);
    expect($r(100000, 0, '', '1')['irrf'])->toBe(0)->and($r(100100, 0, '', '1')['irrf'])->toBe(1001);
    // Pessoa física não retém; no Simples o imposto de renda não é retido e o INSS segue o que quem emite marcou (Anexo IV).
    expect($r(1000000, 0, '11', '1.5', false))->toMatchArray(['inss' => 0, 'irrf' => 0]);
    expect($r(1000000, 0, '11', '1.5', true, 'simples'))->toMatchArray(['inss' => 110000, 'irrf' => 0]);
});

it('UC-NFSEM-13 · a nota leva o INSS, o imposto de renda, a obra e o material fora da base do ISS', function () {
    $biz = nioEmpresa($this);
    $obra = ['cep' => '88701-000', 'endereco' => 'Rua A', 'numero' => '10', 'bairro' => 'Centro'];
    $p = app(NfseEmissaoService::class)->montarPayload(nioForm(['inss' => '11', 'irrf' => '1.5', 'material_inss' => 2000, 'material_iss' => 3000, 'obra' => $obra]), $biz);
    $dps = (new SnNfseAdapter())->buildDps($p->comNumeroDps('9')->comCertificado('x', 'x'))['infDPS'];

    expect($dps['valores']['trib']['tribFed'])->toMatchArray(['piscofins' => null, 'vRetCP' => '880.00', 'vRetIRRF' => '150.00', 'vRetCSLL' => null])
        // Homologação usa o leiaute 1.02, e a produção o 1.01.
        ->and($dps['valores']['vAjusteBC'])->toBe(['vAjusteBCISSQN' => '3000.00'])->and($dps['valores']['vDedRed'])->toBeNull()
        ->and($dps['serv']['obra'])->toBe(['end' => ['CEP' => '88701000', 'xLgr' => 'Rua A', 'nro' => '10', 'xBairro' => 'Centro']]);
    // ISS: (10.000 - 3.000) × 3% = 210,00.
    expect($p->valorIss())->toBe(210.0);

    // Com o número no CNO, o endereço não vai. Função desligada: a nota sai como antes, com a mesma chave.
    $antes = app(NfseEmissaoService::class)->montarPayload(nioForm(), $biz);
    $cno = app(NfseEmissaoService::class)->montarPayload(nioForm(['obra' => ['cno' => '12.345.67890/12'] + $obra]), $biz);
    expect((new SnNfseAdapter())->buildDps($cno->comNumeroDps('9'))['infDPS']['serv']['obra'])->toBe(['cObra' => '12.345.67890/12']);
    FuncoesDoFiscal::definir($biz, [], []);
    $semFuncao = app(NfseEmissaoService::class)->montarPayload(nioForm(['inss' => '11', 'irrf' => '1.5', 'material_iss' => 3000, 'obra' => $obra]), $biz);
    $dps = (new SnNfseAdapter())->buildDps($semFuncao->comNumeroDps('9'))['infDPS'];
    expect($dps['valores']['trib']['tribFed'])->toBeNull()->and($dps['serv']['obra'])->toBeNull()->and($dps['valores']['vAjusteBC'])->toBeNull()
        ->and($semFuncao->valorIss())->toBe(300.0)->and($semFuncao->idempotencyKey())->toBe($antes->idempotencyKey())->not->toBe($p->idempotencyKey());
});

it('UC-NFSEM-13 · a tela pede a obra só no serviço de obra, e o material só em 7.02 e 7.05', function () {
    nioEmpresa($this);
    CertificadoDeTeste::usar();
    $manda = fn (array $m) => $this->from('/nfse/emitir')->post('/nfse/emitir', nioForm($m));

    $manda([])->assertSessionHasErrors('obra.cno');
    $manda(['obra' => ['cep' => '88701000']])->assertSessionHasErrors(['obra.endereco', 'obra.numero', 'obra.bairro']);
    $manda(['lc116_codigo' => '1.05', 'ctrib_nac' => '010501', 'obra' => ['cno' => '1']])->assertSessionHasErrors('obra.cno');
    $manda(['lc116_codigo' => '7.17', 'ctrib_nac' => '071701', 'obra' => ['cno' => '1'], 'material_iss' => 10])->assertSessionHasErrors('material_iss');
    $manda(['obra' => ['cno' => '1'], 'material_iss' => 10000])->assertSessionHasErrors('material_iss');
    Queue::assertNothingPushed();

    $manda(['obra' => ['cno' => '1'], 'material_iss' => 3000, 'inss' => '11'])->assertSessionHasNoErrors();
    Queue::assertPushed(EmitirNfseJob::class, 1);
    expect(DadosDaObra::problemas('010501', []))->toBe([]);
});

it('UC-NFSEM-14 · a nota guarda o que foi retido, e o Financeiro soma o INSS e o imposto de renda no que o cliente segurou', function () {
    $biz = nioEmpresa($this);
    $nota = NfseEmissao::create(['business_id' => $biz, 'competencia' => '2026-12-01', 'tomador_nome' => 'CLIENTE DE TESTE', 'descricao' => 'x', 'lc116_codigo' => '7.02', 'valor_servicos' => 10000, 'aliquota_iss' => 0.03,
        'iss_retido' => true, 'valor_iss_retido' => 210, 'valor_ret_inss' => 880, 'valor_ret_irrf' => 150, 'declarado' => ['inss' => '11', 'material_iss' => 3000], 'status' => 'emitida', 'idempotency_key' => 'nio-1']);

    // 210,00 + 880,00 + 150,00 = 1.240,00.
    expect(app(RetencaoNfseTituloService::class)->retencoes($nota->fresh()))->toMatchArray(['iss' => 21000, 'inss' => 88000, 'irrf' => 15000, 'total' => 124000]);
    expect($nota->fresh()->declarado)->toBe(['inss' => '11', 'material_iss' => 3000]);
});
