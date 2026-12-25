<?php

declare(strict_types=1);

// @covers-us US-FISCAL-029 — transmitir, encerrar e cancelar pela tela, DAMDFE e DACTE, e a busca do frete.
// Contrato: resources/js/Pages/Fiscal/Transporte.casos.md — UC-FTX-29..31.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\NfeBrasil\Jobs\BuscarDfesRecebidosJob;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\Manifestacao\DistribuicaoDfeService;
use Modules\NfeBrasil\Services\Transporte\CteDoFrete;
use Modules\NfeBrasil\Services\Transporte\TransporteRascunhoService;
use Modules\NfeBrasil\Tests\Support\SefazDoTransporte;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Tenant 98, 99 como vizinho. SEFAZ simulada; nenhuma flag do GrowthBook ligada. */
beforeEach(function () {
    if (DB::getDriverName() !== 'mysql' || ! Schema::hasTable('nfe_cte_recebidos') || ! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('MySQL-only: usuário com papel Spatie e tabelas de transporte.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->viz = (int) $this->seededSupportClientTenant()->id;
    config(['feature-flags.forced_on' => '']);
    SefazDoTransporte::cidade($this->biz, 'Tubarão', 'SC', 4218707);
    SefazDoTransporte::cidade($this->biz, 'Curitiba', 'PR', 4106902);
    $this->sefaz = new SefazDoTransporte();
    $this->entrar = fn (array $permissoes, ?int $biz = null) => $this->actingAs($this->usuarioComPermissoes($permissoes))
        ->withSession(['business.id' => $biz ?? $this->biz, 'user.business_id' => $biz ?? $this->biz]);
    $this->mdfe = fn () => (new TransporteRascunhoService())->criarMdfe($this->biz, ['uf_carregamento' => 'SC', 'municipio_carregamento' => 'Tubarão', 'uf_descarregamento' => 'PR', 'placa' => 'ABC1D23',
        'tara_kg' => 3100, 'condutor_nome' => 'Condutor', 'condutor_cpf' => '52998224725', 'peso_bruto_kg' => 10], [SefazDoTransporte::nota($this->biz, 'Curitiba', 'PR', 4106902, '10.00')->id])->id;
});

it('UC-FTX-29 · a transmissão nasce desligada, e ligada só quem tem permissão transmite, encerra e cancela', function () {
    $id = ($this->mdfe)();
    ($this->entrar)(['fiscal.access', 'fiscal.nfe.acoes']);
    $this->post("/fiscal/transporte/mdfe/{$id}/transmitir")->assertNotFound();
    $this->get('/fiscal/transporte')->assertNotFound();
    config(['feature-flags.forced_on' => 'useV2FiscalTransporte']); // só o rascunho: a tela abre, a transmissão não
    $this->post("/fiscal/transporte/mdfe/{$id}/transmitir")->assertNotFound();
    config(['feature-flags.forced_on' => '']);

    FuncoesDoFiscal::definir($this->biz, ['mdfe']);
    ($this->entrar)(['fiscal.access']);
    $this->post("/fiscal/transporte/mdfe/{$id}/transmitir")->assertForbidden();
    expect($this->sefaz->enviados)->toBe([]);

    ($this->entrar)(['fiscal.access', 'fiscal.nfe.acoes']);
    $this->post("/fiscal/transporte/cte/{$id}/transmitir")->assertNotFound(); // a do CT-e é outra função
    $this->post("/fiscal/transporte/mdfe/{$id}/transmitir")->assertRedirect()->assertSessionHas('status', fn ($s) => $s['success'] === 1 && str_contains($s['msg'], 'homologação'));
    $this->post("/fiscal/transporte/mdfe/{$id}/condutor", ['nome' => 'Maria', 'cpf' => '529'])->assertSessionHasErrors('cpf');
    $this->post("/fiscal/transporte/mdfe/{$id}/cancelar", ['justificativa' => 'curto'])->assertSessionHasErrors('justificativa');
    $this->post("/fiscal/transporte/mdfe/{$id}/encerrar")->assertSessionHas('status', fn ($s) => $s['success'] === 1);
    expect(DB::table('nfe_mdfes')->where('id', $id)->value('status'))->toBe('encerrado');

    // Erro da SEFAZ volta escrito, sem página de erro.
    $outro = ($this->mdfe)();
    $this->sefaz->respostas = [SefazDoTransporte::protocolo('MDFe', str_repeat('1', 44), '611', 'Existe MDF-e nao encerrado')];
    $this->post("/fiscal/transporte/mdfe/{$outro}/transmitir")->assertSessionHas('status', fn ($s) => $s['success'] === 0 && str_contains($s['msg'], 'nao encerrado (611)'));
});

it('UC-FTX-30 · DAMDFE e XML do documento autorizado, só da própria empresa', function () {
    FuncoesDoFiscal::definir($this->biz, ['mdfe']);
    FuncoesDoFiscal::definir($this->viz, ['mdfe']);
    $id = ($this->mdfe)();
    ($this->entrar)(['fiscal.access', 'fiscal.nfe.acoes']);
    $this->post("/fiscal/transporte/mdfe/{$id}/transmitir")->assertRedirect();
    expect($this->get("/fiscal/transporte/mdfe/{$id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent())->toStartWith('%PDF');
    expect($this->get("/fiscal/transporte/mdfe/{$id}/xml")->assertOk()->getContent())->toContain('<mdfeProc');

    ($this->entrar)(['fiscal.access', 'fiscal.nfe.acoes'], $this->viz);
    $this->get("/fiscal/transporte/mdfe/{$id}/pdf")->assertNotFound();
    $this->post("/fiscal/transporte/mdfe/{$id}/encerrar")->assertSessionHas('status', fn ($s) => $s['success'] === 0);
    expect(DB::table('nfe_mdfes')->where('id', $id)->value('status'))->toBe('autorizado');
});

it('UC-FTX-31 · o frete contratado vem junto com as notas recebidas só na empresa que ligou, e a falha dele não derruba a busca das notas', function () {
    $notas = Mockery::mock(DistribuicaoDfeService::class);
    $notas->shouldReceive('puxarLote')->times(3)->andReturn(['processados' => 0, 'last_nsu' => 0]);
    $frete = Mockery::mock(CteDoFrete::class);
    $frete->shouldReceive('buscar')->once()->with($this->biz)->ordered()->andReturn(['novos' => 1, 'espera' => false]);
    $frete->shouldReceive('buscar')->once()->with($this->biz)->ordered()->andThrow(new RuntimeException('SEFAZ fora'));
    app()->instance(CteDoFrete::class, $frete);

    (new BuscarDfesRecebidosJob($this->biz))->handle($notas);
    ($this->entrar)(['fiscal.access', 'fiscal.nfe.acoes']);
    $this->post('/fiscal/transporte/frete/buscar')->assertNotFound();
    FuncoesDoFiscal::definir($this->biz, ['cte_do_frete']);
    (new BuscarDfesRecebidosJob($this->biz))->handle($notas);
    (new BuscarDfesRecebidosJob($this->biz))->handle($notas);
});
