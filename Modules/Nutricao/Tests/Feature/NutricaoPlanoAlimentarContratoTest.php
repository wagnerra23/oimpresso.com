<?php

declare(strict_types=1);
// @covers-us US-NUT-003
// Cobre UC-NUTP-08 (resources/js/Pages/Nutricao/Prontuario.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\Nutricao\Entities\PlanoAlimentar;
use Modules\Nutricao\Services\NutricaoAcesso as N;
use Modules\Nutricao\Tests\Support\NutricaoFixtures as X;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Recordatório 24h e plano alimentar por porções (US-NUT-003). Sem TACO embutida enquanto os termos
 * de reuso não forem conferidos: o plano sai por alimento e porção. Só o nutricionista com CRN
 * grava; fisioterapeuta da equipe e a 99, não. Isolamento 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('nut_planos_alimentares') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Nutricao, do LinhaCuidado e do Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    X::pacotes([N::PACOTE, LC::PACOTE], [$this->b98, $this->b99]);
    $this->nutri = $this->usuarioComPermissoes([N::PERMISSAO], $this->seededTenant());
    $this->semCrn = $this->usuarioComPermissoes([N::PERMISSAO], $this->seededTenant());
    $this->fisio = $this->usuarioComPermissoes([N::PERMISSAO, LC::PERMISSAO], $this->seededTenant());
    $this->nutri99 = $this->usuarioComPermissoes([N::PERMISSAO], $this->seededSupportClientTenant());
    $this->plano = X::plano($this->b98, (int) F::paciente($this->b98, (int) $this->nutri->id)->id);
    X::membro($this->plano, $this->nutri, 'nutricionista', 'CRN', '12345', 'SC');
    X::membro($this->plano, $this->semCrn, 'nutricionista', 'CRN', null, null);
    X::membro($this->plano, $this->fisio, 'fisioterapeuta', 'CREFITO', '1234-F', 'SC');
    $this->url = "/nutricao/planos/{$this->plano->id}";
});

it('UC-NUTP-08 · recordatório 24h e plano por porções com CRN; vigente é o mais recente já começado; sem TACO embutida', function () {
    X::como($this, $this->nutri);
    $rec = ['dia' => now()->subDay()->toDateString(), 'itens' => [['refeicao' => 'Café', 'horario' => '07:30', 'alimento' => 'Pão francês', 'quantidade' => '1 unidade']]];
    $plano = fn (string $desde, string $alimento) => ['vigente_desde' => $desde, 'refeicoes' => [
        ['refeicao' => 'Café', 'horario' => '07:30', 'itens' => [['alimento' => $alimento, 'porcao' => '2 fatias'], ['alimento' => 'Mamão', 'porcao' => '1 fatia']]],
    ]];

    // Validação: dia futuro, item sem alimento, refeição sem itens.
    $this->post("{$this->url}/recordatorios", ['dia' => now()->addDay()->toDateString()] + $rec)->assertSessionHasErrors('dia');
    $this->post("{$this->url}/recordatorios", ['dia' => $rec['dia'], 'itens' => [['refeicao' => 'Café', 'quantidade' => '1']]])->assertSessionHasErrors('itens.0.alimento');
    $this->post("{$this->url}/planos-alimentares", ['vigente_desde' => now()->toDateString(), 'refeicoes' => [['refeicao' => 'Café', 'itens' => []]]])->assertSessionHasErrors('refeicoes.0.itens');

    $this->post("{$this->url}/recordatorios", $rec)->assertSessionHasNoErrors();
    $this->post("{$this->url}/planos-alimentares", $plano(now()->subDays(10)->toDateString(), 'Pão integral') + ['orientacao' => 'Fracionar em 5 refeições.'])->assertSessionHasNoErrors();
    $this->post("{$this->url}/planos-alimentares", $plano(now()->toDateString(), 'Tapioca'))->assertSessionHasNoErrors();
    // Um plano que só começa no mês que vem não é o vigente.
    $this->post("{$this->url}/planos-alimentares", $plano(now()->addMonth()->toDateString(), 'Cuscuz'))->assertSessionHasNoErrors();

    $vigente = PlanoAlimentar::vigenteDoPlano((int) $this->plano->id);
    expect($vigente->refeicoes[0]['itens'][0]['alimento'])->toBe('Tapioca')
        ->and($vigente->crn_registro)->toBe('12345')->and($vigente->crn_uf)->toBe('SC');
    expect(fn () => $vigente->delete())->toThrow(LogicException::class);
    expect(fn () => DB::table('nut_planos_alimentares')->where('id', $vigente->id)->update(['orientacao' => 'x']))->toThrow(\Illuminate\Database\QueryException::class);

    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('taco_liberada', false)
        ->where('plano_alimentar.refeicoes.0.itens.0.alimento', 'Tapioca')
        ->where('plano_alimentar.crn', 'CRN 12345/SC')
        ->has('recordatorios', 1)->where('recordatorios.0.itens.0.alimento', 'Pão francês'));

    // Sem CRN: lê e não grava. Fisioterapeuta da equipe e a 99: 404.
    X::como($this, $this->semCrn);
    $this->post("{$this->url}/planos-alimentares", $plano(now()->toDateString(), 'Bolo'))->assertForbidden();
    $this->post("{$this->url}/recordatorios", $rec)->assertForbidden();
    X::como($this, $this->fisio);
    $this->get($this->url)->assertNotFound();
    $this->post("{$this->url}/recordatorios", $rec)->assertNotFound();
    X::como($this, $this->nutri99);
    $this->post("{$this->url}/planos-alimentares", $plano(now()->toDateString(), 'Bolo'))->assertNotFound();
    expect(DB::table('nut_planos_alimentares')->where('plano_id', $this->plano->id)->count())->toBe(3)
        ->and(DB::table('nut_recordatorios')->where('plano_id', $this->plano->id)->count())->toBe(1);
});
