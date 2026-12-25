<?php

declare(strict_types=1);

// @covers-us US-NFE-010 — a regra oficial que muda e os produtos que ela pega.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\Tributacao\MudancasDeRegra;
use Modules\NfeBrasil\Services\Tributacao\NcmOficial;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: produtos e regras vêm do schema real.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    DB::table('products')->where('business_id', $this->biz)->update(['is_inactive' => 1]);
    DB::table('nfe_fiscal_rules')->where('business_id', $this->biz)->delete();
    $this->regime = function (string $regime): void {
        DB::table('nfe_business_configs')->updateOrInsert(['business_id' => $this->biz], ['regime' => $regime, 'tributacao_default' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    };
    $this->produto = function (string $ncm): int {
        $id = EstoqueFixture::singleProduct($this->biz, false)->productId;
        DB::table('products')->where('id', $id)->update(['ncm' => $ncm, 'is_inactive' => 0]);

        return $id;
    };
    $regra = fn (string $ncm, string $pis, ?string $ibs) => DB::table('nfe_fiscal_rules')->insert(['business_id' => $this->biz, 'ncm' => $ncm, 'uf_origem' => 'SC', 'cfop' => '5102', 'cst' => '00', 'aliquota_icms' => 0.17,
        'aliquota_pis' => 0, 'aliquota_cofins' => 0, 'aliquota_ipi' => 0, 'cst_pis' => $pis, 'cst_cofins' => $pis, 'cst_ibs' => $ibs, 'cst_cbs' => $ibs, 'c_class_trib' => $ibs === null ? null : '000001', 'created_at' => now(), 'updated_at' => now()]);
    $regra('77071027', '01', '000');
    $regra('77071028', '08', null);
    $this->a = ($this->produto)('77071027');
    $this->b = ($this->produto)('77071028');
    $this->c = ($this->produto)('77071029'); // sem regra própria
});

it('UC-NFTR-103 · cada mudança aponta os produtos que ela pega, na data que a emissão obedece e só com 60 dias', function () {
    ($this->regime)('lucro_presumido');
    $veja = fn (string $dia) => (function () use ($dia) {
        $this->travelTo("{$dia} 09:00:00");

        return array_map(fn ($m) => [$m['chave'], $m['dia'], $m['produtos']], MudancasDeRegra::daEmpresa($this->biz));
    })->call($this);

    expect($veja('2026-12-10'))->toBe([['cbs_sem_codigo', '2027-01-01', [$this->b]]])
        ->and($veja('2027-01-15'))->toBe([['fim_pis_cofins', '2027-03-01', [$this->a]]])
        ->and($veja('2027-03-02'))->toBe([['total_com_cbs', '2027-04-26', [$this->a, $this->b, $this->c]]])
        ->and($veja('2027-04-27'))->toBe([]);
    ($this->regime)('simples');
    expect($veja('2027-01-15'))->toBe([['simples_reforma', '2027-03-01', [$this->a, $this->b, $this->c]]]);

    // O NCM que tem data para sair da tabela oficial entra na lista, na data dele.
    NcmOficial::gravar(['Nomenclaturas' => [['Codigo' => '7707.10.27', 'Descricao' => 'x', 'Data_Inicio' => '01/01/2022', 'Data_Fim' => '31/12/9999'],
        ['Codigo' => '7707.10.29', 'Descricao' => 'y', 'Data_Inicio' => '01/01/2022', 'Data_Fim' => '31/05/2027']]], 1);
    expect($veja('2027-05-10'))->toBe([['ncm_2027-06-01', '2027-06-01', [$this->c]]]);
});

it('UC-FCKP-30 · a mudança aparece nos avisos do Fiscal só com a função ligada', function () {
    ($this->regime)('simples');
    $this->travelTo('2027-02-20 09:00:00');
    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.nfe.view']))->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);
    $avisos = fn () => array_values(array_filter($this->get('/fiscal')->assertOk()->viewData('page')['props']['alerts'], fn ($a) => str_starts_with($a['title'], '01/03/2027')));
    FuncoesDoFiscal::definir($this->biz, []);
    expect($avisos())->toBe([]);
    FuncoesDoFiscal::definir($this->biz, ['mudancas_de_regra']);
    expect($avisos())->toHaveCount(1)->and($avisos()[0]['level'])->toBe('warn')->and($avisos()[0]['sub'])->toBe('3 produtos. Fonte: Ato Conjunto RFB/CGIBS 7/2026');
});
