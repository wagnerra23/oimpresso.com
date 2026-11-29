<?php

declare(strict_types=1);
// @covers-us US-DFIB-004

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\DiagnosticoFibro\Entities\ModoTroca;
use Modules\DiagnosticoFibro\Services\DfibModos;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** US-DFIB-004 (ADR 0458 D4): três modos por empresa, recusa automática e histórico só de inclusão. */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('dfib_modo_trocas')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/DiagnosticoFibro (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === DfibModos::PACOTE && (int) $biz === $this->b98);
    app()->instance(ModuleUtil::class, $fake);
    $this->cobrado = false;
    $this->modos = Mockery::mock(DfibModos::class)->makePartial();
    $this->modos->shouldReceive('planoCobrado')->andReturnUsing(fn () => $this->cobrado);
    app()->instance(DfibModos::class, $this->modos);
    $this->u98 = $this->usuarioComPermissoes([DfibModos::PERMISSAO], $this->seededTenant());
    \Modules\DiagnosticoFibro\Tests\Support\DfibCenario::crm($this->b98, $this->u98->id); // rota de uso exige CRM ativo (US-DFIB-005)
    $this->pesquisa = ['cep_parecer' => 'CAAE 0000-FIXTURE', 'protocolo' => 'PROTOCOLO-FIXTURE'];
});

it('US-DFIB-004 · padrão desligado; pesquisa sem parecer ou sem protocolo é recusada em PT-BR', function () {
    expect($this->modos->modoEfetivo($this->b98))->toBe('desligado');
    expect(fn () => $this->modos->trocar($this->b98, 'pesquisa', ['protocolo' => 'P'], $this->u98->id))->toThrow(DomainException::class, 'parecer do CEP');
    expect(fn () => $this->modos->trocar($this->b98, 'pesquisa', ['cep_parecer' => 'C'], $this->u98->id))->toThrow(DomainException::class, 'protocolo');
});

it('US-DFIB-004 · produção sem notificação, ou com versão não liberada, é recusada', function () {
    config(['diagnosticofibro.versoes_liberadas' => []]);
    expect(fn () => $this->modos->trocar($this->b98, 'producao', [], $this->u98->id))->toThrow(DomainException::class, 'notificação');
    expect(fn () => $this->modos->trocar($this->b98, 'producao', ['notificacao_anvisa' => 'N-FIXTURE'], $this->u98->id))->toThrow(DomainException::class, 'não está liberada');

    config(['diagnosticofibro.versoes_liberadas' => [config('diagnosticofibro.versao_algoritmo')]]);
    $this->modos->trocar($this->b98, 'producao', ['notificacao_anvisa' => 'N-FIXTURE'], $this->u98->id);
    expect($this->modos->modoEfetivo($this->b98))->toBe('producao');

    // Recusa automática: a versão deixou de estar liberada → cai para desligado sem nova troca.
    config(['diagnosticofibro.versoes_liberadas' => []]);
    expect($this->modos->modoEfetivo($this->b98))->toBe('desligado');
});

it('US-DFIB-004 · pesquisa em plano cobrado é recusada; fora dele, a rota traz a faixa USO INVESTIGACIONAL', function () {
    $this->cobrado = true;
    expect(fn () => $this->modos->trocar($this->b98, 'pesquisa', $this->pesquisa, $this->u98->id))->toThrow(DomainException::class, 'plano cobrado');

    $this->cobrado = false;
    $this->modos->trocar($this->b98, 'pesquisa', $this->pesquisa, $this->u98->id);
    $this->actingAs($this->u98);
    session(['user.business_id' => $this->b98]);
    $this->get('/diagnostico-fibro')->assertOk()->assertJson(['modo' => 'pesquisa', 'faixa' => 'USO INVESTIGACIONAL']);

    $this->cobrado = true; // virou plano cobrado depois: a rota some.
    $this->get('/diagnostico-fibro')->assertNotFound();
});

it('US-DFIB-004 · cada troca grava quem, versão e condição, e não se altera nem se apaga', function () {
    $troca = $this->modos->trocar($this->b98, 'pesquisa', $this->pesquisa, $this->u98->id);
    expect($troca->only(['business_id', 'modo', 'versao_algoritmo', 'cep_parecer', 'protocolo', 'user_id']))->toBe([
        'business_id' => $this->b98, 'modo' => 'pesquisa', 'versao_algoritmo' => config('diagnosticofibro.versao_algoritmo'),
        'cep_parecer' => 'CAAE 0000-FIXTURE', 'protocolo' => 'PROTOCOLO-FIXTURE', 'user_id' => $this->u98->id,
    ])->and($troca->created_at)->not->toBeNull();

    expect(fn () => $troca->delete())->toThrow(LogicException::class);
    expect(fn () => DB::table('dfib_modo_trocas')->where('id', $troca->id)->update(['modo' => 'producao']))->toThrow(Illuminate\Database\QueryException::class);
    expect(fn () => DB::table('dfib_modo_trocas')->where('id', $troca->id)->delete())->toThrow(Illuminate\Database\QueryException::class);
});
