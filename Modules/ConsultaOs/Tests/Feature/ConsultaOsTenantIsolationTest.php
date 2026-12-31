<?php

declare(strict_types=1);

// @covers-us US-CONSULTA-001

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\ConsultaOs\Services\EmpresaPublica;
use Modules\Repair\Tests\Support\JobSheetFixtures as Fx;

/**
 * Isolamento entre empresas do portal público de OS (ADR 0093), no MySQL de verdade.
 *
 * O contrato inteiro da tela está em `tests/Feature/ConsultaOs/ConsultaOsIndexContratoTest.php`, com um schema sintético em
 * SQLite. Aqui rodam as tabelas reais: as três portas da busca (nº da OS, nº da venda e celular com série), sempre com o
 * controle positivo ao lado. O módulo não tem rota pública que grave, então não há caso de escrita.
 *
 * Tenant 98 contra a adversária 99 (ADR 0358). Lane: verticais-pest (na modules-pest, em SQLite, pula).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (($motivo = Fx::motivoDeSkip()) !== null) {
        $this->markTestSkipped($motivo);
    }
    config(['repair.enable_repair_check_using_mobile_num' => true]);
    $this->marca = substr(uniqid(), -8);
    $this->ids = ['98' => (int) $this->seededTenant()->id, '99' => (int) $this->seededSupportClientTenant()->id];
    foreach ($this->ids as $qual => $biz) {
        $dono = (int) Fx::usuario($biz, false)->id;
        $contato = Fx::cliente($biz, $dono, "Cliente ISO {$qual}");
        DB::table('contacts')->where('id', $contato)->update(['mobile' => '47900'.substr($this->marca, 0, 6)]);
        // O mesmo nº de OS e a mesma série nas duas empresas: só a empresa do link separa uma da outra.
        $this->os[$qual] = Fx::os($biz, $contato, Fx::status($biz, "Status da {$qual}"), $dono, ['job_sheet_no' => "OS-{$this->marca}", 'serial_no' => "SN-{$this->marca}"]);
        $this->contato[$qual] = $contato;
        $this->dono[$qual] = $dono;
    }
    $this->venda = fn (string $empresa, string $osDe, string $numero) => DB::table('transactions')->insert(['business_id' => $this->ids[$empresa], 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due',
        'contact_id' => $this->contato[$empresa], 'invoice_no' => $numero, 'transaction_date' => now(), 'total_before_tax' => 0, 'final_total' => 0, 'created_by' => $this->dono[$empresa],
        'repair_job_sheet_id' => $this->os[$osDe], 'created_at' => now(), 'updated_at' => now()]);
    $this->buscar = fn (string $empresa, array $dados) => $this->getJson('/consulta-os/'.EmpresaPublica::codigoDe($this->ids[$empresa]).'/buscar?'.http_build_query($dados));
    $this->status = fn (string $empresa, array $dados): array => array_column(array_column(($this->buscar)($empresa, $dados)->assertOk()->json('ordens'), 'status'), 'nome');
});

it('UC-COS-09 [T0] MySQL: o mesmo nº de OS nas duas empresas abre só a da empresa do link', function () {
    $dados = ['tipo' => 'job_sheet_no', 'numero' => "OS-{$this->marca}"];

    expect(($this->status)('98', $dados))->toBe(['Status da 98'])
        ->and(($this->status)('99', $dados))->toBe(['Status da 99']);
});

it('UC-COS-09 [T0] MySQL: OS que só a 99 tem dá 404 pelo link da 98, sem dizer que existe', function () {
    $soDa99 = "SO99-{$this->marca}";
    DB::table('repair_job_sheets')->where('id', $this->os['99'])->update(['job_sheet_no' => $soDa99]);

    ($this->buscar)('98', ['tipo' => 'job_sheet_no', 'numero' => $soDa99])->assertNotFound()->assertExactJson(['found' => false]);
    expect(($this->status)('99', ['tipo' => 'job_sheet_no', 'numero' => $soDa99]))->toBe(['Status da 99']);
});

it('UC-COS-09 [T0] MySQL: pelo nº da venda, a venda da 99 ligada por engano à OS da 98 não abre essa OS', function () {
    ($this->venda)('98', '98', "V98-{$this->marca}");
    ($this->venda)('99', '98', "V99-{$this->marca}");

    expect(($this->status)('98', ['tipo' => 'invoice_no', 'numero' => "V98-{$this->marca}"]))->toBe(['Status da 98']);
    foreach (['98', '99'] as $empresa) {
        ($this->buscar)($empresa, ['tipo' => 'invoice_no', 'numero' => "V99-{$this->marca}"])->assertNotFound()->assertExactJson(['found' => false]);
    }
});

it('UC-COS-60 [T0] MySQL: celular e série iguais nas duas empresas abrem só a da empresa do link, e contato da 99 na OS da 98 não abre', function () {
    $dados = ['tipo' => 'mobile_num', 'numero' => '47900'.substr($this->marca, 0, 6), 'serie' => "SN-{$this->marca}"];

    expect(($this->status)('98', $dados))->toBe(['Status da 98'])
        ->and(($this->status)('99', $dados))->toBe(['Status da 99']);

    DB::table('repair_job_sheets')->where('id', $this->os['98'])->update(['contact_id' => $this->contato['99']]);
    ($this->buscar)('98', $dados)->assertNotFound()->assertExactJson(['found' => false]);
    expect(($this->status)('99', $dados))->toBe(['Status da 99']);
});
