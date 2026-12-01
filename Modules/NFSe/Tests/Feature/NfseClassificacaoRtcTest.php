<?php

declare(strict_types=1);

// @covers-us US-NFSE-024 — classificação RTC do serviço padrão editável na tela, com validação de dígitos.
// @covers-us US-NFSE-025 — atendimento domiciliar por emissão (montarPayload), sem trocar o padrão.
// Contrato das telas: resources/js/Pages/Fiscal/Config.casos.md (UC-FCFG-20) · resources/js/Pages/Nfse/Emitir.casos.md (UC-NFSEM-07)

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\NFSe\Services\NfseEmissaoService;

uses(Tests\TestCase::class);

/**
 * POST /nfse/configuracao/classificacao (US-NFSE-024) e o cIndOp por emissão (US-NFSE-025).
 * Tenant 98, vizinho 99 (ADR 0358). Nunca biz=4. MySQL-only (FK e enum em nfse_provider_configs).
 */
function nrtA(): int
{
    return test()->seededTenant()->id;
}

function nrtB(): int
{
    return test()->seededSupportClientTenant()->id;
}

function nrtConfig(int $biz): ?object
{
    return DB::table('nfse_provider_configs')->where('business_id', $biz)->whereNull('deleted_at')->first();
}

function nrtLimpar(): void
{
    DB::table('nfse_provider_configs')->whereIn('business_id', [nrtA(), nrtB()])->delete();
}

function nrtCriar(int $biz): void
{
    DB::table('nfse_provider_configs')->insert([
        'business_id' => $biz, 'ambiente' => 'homologacao', 'municipio_codigo_ibge' => '4218707',
        'serie_default' => '1', 'lc116_codigo_default' => '4.08', 'aliquota_iss' => 0.02,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function nrtComo(\App\User $u, int $biz): void
{
    test()->actingAs($u)->withSession(['business.id' => $biz, 'user.business_id' => $biz]);
}

function nrtFisio(array $extra = []): array
{
    return array_merge([
        'ctrib_nac_default' => '04.08.02', 'nbs_default' => '1.2301.92.00',
        'ibscbs_cst' => '200', 'ibscbs_cclasstrib' => '200029', 'ibscbs_cindop' => '030101',
    ], $extra);
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: nfse_provider_configs tem FK para business e enum de ambiente.');
    }
    if (! Schema::hasTable('nfse_provider_configs') || ! Schema::hasColumn('nfse_provider_configs', 'ibscbs_cindop')) {
        $this->markTestSkipped('Migrations do NFSe (leiaute RTC) não rodaram.');
    }
    nrtLimpar();
});

afterEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite' && Schema::hasTable('nfse_provider_configs')) {
        nrtLimpar();
    }
});

it('UC-FCFG-20 · grava a classificação RTC só com dígitos, na empresa da sessão, com o gate da tela', function () {
    nrtCriar(nrtA());
    nrtCriar(nrtB());
    $semGate = test()->usuarioComPermissoes(['fiscal.access']);
    $editor = test()->usuarioComPermissoes(['fiscal.config.edit']);

    nrtComo($semGate, nrtA());
    $this->post('/nfse/configuracao/classificacao', nrtFisio())->assertForbidden();
    expect(nrtConfig(nrtA())->ibscbs_cst)->toBeNull();

    nrtComo($editor, nrtA());
    $this->post('/nfse/configuracao/classificacao', nrtFisio(['business_id' => nrtB()]))->assertSessionHasNoErrors();

    $a = nrtConfig(nrtA());
    expect($a->ctrib_nac_default)->toBe('040802')->and($a->nbs_default)->toBe('123019200')
        ->and($a->ibscbs_cst)->toBe('200')->and($a->ibscbs_cclasstrib)->toBe('200029')->and($a->ibscbs_cindop)->toBe('030101');
    expect(nrtConfig(nrtB())->ibscbs_cst)->toBeNull();
});

it('UC-FCFG-20 · recusa tamanho errado, grupo IBS/CBS pela metade, cClassTrib de outro CST e cTribNac de outro item', function () {
    nrtCriar(nrtA());
    nrtComo(test()->usuarioComPermissoes(['fiscal.config.edit']), nrtA());

    $this->post('/nfse/configuracao/classificacao', nrtFisio(['nbs_default' => '12301920']))->assertSessionHasErrors('nbs_default');
    $this->post('/nfse/configuracao/classificacao', nrtFisio(['ibscbs_cst' => '20']))->assertSessionHasErrors('ibscbs_cst');
    $this->post('/nfse/configuracao/classificacao', nrtFisio(['ibscbs_cindop' => '']))->assertSessionHasErrors('ibscbs_cindop');
    $this->post('/nfse/configuracao/classificacao', nrtFisio(['ibscbs_cclasstrib' => '000001']))->assertSessionHasErrors('ibscbs_cclasstrib');
    $this->post('/nfse/configuracao/classificacao', nrtFisio(['ctrib_nac_default' => '071002']))->assertSessionHasErrors('ctrib_nac_default');
    expect(nrtConfig(nrtA())->ibscbs_cst)->toBeNull();

    // Limpar tudo é válido: a nota volta a sair sem o grupo IBSCBS.
    $this->post('/nfse/configuracao/classificacao', array_fill_keys(array_keys(nrtFisio()), ''))->assertSessionHasNoErrors();
});

it('UC-FCFG-20 · sem a NFS-e configurada não grava nada', function () {
    nrtComo(test()->usuarioComPermissoes(['fiscal.config.edit']), nrtA());

    $this->post('/nfse/configuracao/classificacao', nrtFisio())->assertSessionHasErrors('ctrib_nac_default');
    expect(nrtConfig(nrtA()))->toBeNull();
});

it('UC-NFSEM-07 · a nota do atendimento domiciliar sai com 030102 e a configuração segue 030101', function () {
    nrtCriar(nrtA());
    DB::table('nfse_provider_configs')->where('business_id', nrtA())->update([
        'ctrib_nac_default' => '040802', 'nbs_default' => '123019200',
        'ibscbs_cst' => '200', 'ibscbs_cclasstrib' => '200029', 'ibscbs_cindop' => '030101',
    ]);
    $dados = [
        'competencia' => '2026-12', 'tomador_nome' => 'Paciente', 'descricao' => 'Sessão de fisioterapia',
        'lc116_codigo' => '4.08', 'valor_servicos' => 150, 'aliquota_iss' => 0.02,
    ];
    $service = app(NfseEmissaoService::class);

    expect($service->montarPayload($dados + ['atendimento_domiciliar' => true], nrtA())->ibsCbsIndOp)->toBe('030102')
        ->and($service->montarPayload($dados, nrtA())->ibsCbsIndOp)->toBe('030101')
        ->and(nrtConfig(nrtA())->ibscbs_cindop)->toBe('030101');
});
