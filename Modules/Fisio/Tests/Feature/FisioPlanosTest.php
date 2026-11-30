<?php

declare(strict_types=1);
// Planos do Fisio (US-FISIO-025) e NFS-e de fisioterapia pronta (preset do NFSe).
// @covers-us US-FISIO-025

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Services\FisioAcesso;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\NFSe\Models\NfseProviderConfig;
use Modules\NFSe\Services\PresetsServico;

uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if ($motivo = F::motivoDeSkip()) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    $this->b98 = $this->seededTenant();
    $this->u98 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->b98);
    F::pacote([(int) $this->b98->id]);
});

/** Liga ou desliga o plano grátis no pacote do tenant, como o Superadmin faz. */
function fplGratis($t, int $biz, bool $gratis): void
{
    $acesso = Mockery::mock(FisioAcesso::class)->makePartial();
    $acesso->shouldReceive('planoGratis')->with($biz)->andReturn($gratis);
    app()->instance(FisioAcesso::class, $acesso);
}

it('US-FISIO-025 · UC-FPI-22 · no plano grátis o 6º paciente ativo é recusado, com o motivo e sem gravar', function () {
    fplGratis($this, (int) $this->b98->id, true);
    F::como($this, $this->u98);
    for ($i = 0; $i < 5; $i++) {
        F::paciente((int) $this->b98->id, $this->u98->id);
    }
    $contato = F::contato((int) $this->b98->id, $this->u98->id, 'Sexto Paciente');

    $this->post('/fisio/pacientes', ['contact_id' => $contato, 'sessions_per_week' => 3, 'main_complaint' => 'x'])
        ->assertSessionHasErrors('plano');
    expect(Patient::query()->where('contact_id', $contato)->exists())->toBeFalse();
});

it('US-FISIO-025 · fora do plano grátis não há limite de pacientes', function () {
    fplGratis($this, (int) $this->b98->id, false);
    F::como($this, $this->u98);
    for ($i = 0; $i < 5; $i++) {
        F::paciente((int) $this->b98->id, $this->u98->id);
    }
    $contato = F::contato((int) $this->b98->id, $this->u98->id, 'Sexto Paciente');

    $this->post('/fisio/pacientes', ['contact_id' => $contato, 'sessions_per_week' => 3, 'main_complaint' => 'x'])
        ->assertSessionHasNoErrors();
    expect(Patient::query()->where('contact_id', $contato)->exists())->toBeTrue();
});

it('US-FISIO-025 · UC-FPI-22 · a lista mostra o uso do plano grátis', function () {
    fplGratis($this, (int) $this->b98->id, true);
    F::paciente((int) $this->b98->id, $this->u98->id);

    $plano = F::props($this, $this->u98, '/fisio/pacientes', 'Fisio/Pacientes/Index', 'plano_gratis');
    expect($plano)->toBe(['limite' => 5, 'ativos' => 1]);
});

it('UC-FFI-07 · NFS-e de fisioterapia · o botão da Fila fiscal grava o preset na configuração de NFS-e da clínica', function () {
    if (! \Illuminate\Support\Facades\Schema::hasColumn('nfse_provider_configs', 'ibscbs_cclasstrib')) {
        $this->markTestSkipped('migration do leiaute RTC do NFSe não rodou');
    }
    F::como($this, $this->u98);
    NfseProviderConfig::withoutGlobalScopes()->create([
        'business_id' => (int) $this->b98->id, 'provider' => 'sn_nfse_federal', 'municipio_codigo_ibge' => '4218707',
        'serie_default' => '1', 'lc116_codigo_default' => '1.05', 'aliquota_iss' => 0.02, 'ambiente' => 'homologacao',
    ]);

    expect(F::props($this, $this->u98, '/fisio/fiscal', 'Fisio/Fiscal/Index', 'nfse_fisioterapia'))->toBe(['estado' => 'pendente']);

    $this->post('/fisio/fiscal/nfse-fisioterapia')->assertRedirect();

    expect(app(PresetsServico::class)->aplicado((int) $this->b98->id, PresetsServico::FISIOTERAPIA))->toBeTrue();
    expect(F::props($this, $this->u98, '/fisio/fiscal', 'Fisio/Fiscal/Index', 'nfse_fisioterapia'))->toBe(['estado' => 'pronta']);
});
