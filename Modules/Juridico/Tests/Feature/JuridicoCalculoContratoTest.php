<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-009

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\Juridico\Entities\Acesso;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Cnis;
use Modules\Juridico\Services\Autorizacoes;
use Modules\Juridico\Services\JuridicoAcesso as JUR;
use Modules\Juridico\Tests\Support\CalculoFixture;
use Modules\Juridico\Tests\Support\JuridicoFixtures as J;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Rota do cálculo previdenciário próprio (US-JURIDICO-009): GET /juridico/casos/{id}/calculo, atrás da flag
 * juridico.calculo.ligado e do gate do caso. Tenant 98, isolamento 99 (ADR 0358). CNIS fictício.
 * ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('jr_casos') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Juridico, do LinhaCuidado e do Fisio (ADR 0358).');
    }
    $this->travelTo(now()->setDate(2026, 11, 30)->setTime(10, 0));
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    J::pacotes([$this->b98, $this->b99], [JUR::PACOTE, LC::PACOTE]);
    $this->adv = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededTenant());
    $this->equipe = $this->usuarioComPermissoes([JUR::PERMISSAO_AUTORIZAR, LC::PERMISSAO], $this->seededTenant());
    $this->perfil = J::advogado($this->adv, '40009');
    $this->pac = F::paciente($this->b98, (int) $this->equipe->id);
    $this->plano = J::plano($this->b98, (int) $this->pac->id);
    J::membro($this->plano, $this->equipe);
});

function jrCalcCaso($t, array $escopo, ?Plano $outro = null): Caso
{
    J::como($t, $t->equipe);
    $a = app(Autorizacoes::class)->conceder(Plano::query()->findOrFail(($outro ?? $t->plano)->id), $t->perfil, $escopo, 'termo_assinado', 'aposentadoria_pcd', $t->equipe);
    J::como($t, $t->adv);

    return Caso::query()->where('autorizacao_id', $a->id)->firstOrFail();
}

it('CALC-API-01 · com a flag desligada a rota não existe (404)', function () {
    config(['juridico.calculo.ligado' => false]);
    $caso = jrCalcCaso($this, ['cnis']);
    $this->getJson("/juridico/casos/{$caso->id}/calculo?sexo=F&nascimento=1965-03-10")->assertNotFound();
});

it('CALC-API-02 · ligada: lê as remunerações do CNIS, devolve regras, RMI e memória e registra o acesso', function () {
    config(['juridico.calculo.ligado' => true]);
    $caso = jrCalcCaso($this, ['cnis']);
    $this->getJson("/juridico/casos/{$caso->id}/calculo?sexo=F&nascimento=1965-03-10")->assertStatus(422)->assertJsonValidationErrors('cnis');

    $this->post("/juridico/casos/{$caso->id}/cnis", ['texto' => CalculoFixture::texto()])->assertSessionHasNoErrors();
    $leitura = Cnis::query()->where('caso_id', $caso->id)->firstOrFail();
    expect($leitura->resumo['remuneracoes'])->toHaveCount(260);

    $r = $this->getJson("/juridico/casos/{$caso->id}/calculo?sexo=F&nascimento=1965-03-10&referencia=2026-11-30")->assertOk()->json();
    expect($r['tempo']['dias'])->toBe(11748)
        ->and($r['regras'])->toHaveKeys(['da_tempo', 'da_8696', 'da_idade', 'art15', 'art16', 'art17', 'art18', 'art19', 'art20'])
        ->and($r['valores']['salario_de_beneficio']['memoria']['competencias'])->toBe(260)
        ->and($r['cnis']['tem_remuneracoes'])->toBeTrue()
        ->and($r['aviso'])->toContain('confere e assina')
        ->and(Acesso::query()->where('caso_id', $caso->id)->where('acao', 'calculo_feito')->count())->toBe(1);

    $this->getJson("/juridico/casos/{$caso->id}/calculo?sexo=X&nascimento=1965-03-10")->assertStatus(422)->assertJsonValidationErrors('sexo');
});

it('CALC-API-03 · sem a parte cnis liberada, 403; caso de outra empresa (99), 404', function () {
    config(['juridico.calculo.ligado' => true]);
    $outro = J::plano($this->b98, (int) F::paciente($this->b98, (int) $this->equipe->id)->id);
    J::membro($outro, $this->equipe);
    $semCnis = jrCalcCaso($this, ['dossie'], $outro);
    $this->getJson("/juridico/casos/{$semCnis->id}/calculo?sexo=M&nascimento=1960-01-01")->assertForbidden();

    $comCnis = jrCalcCaso($this, ['cnis']);
    $adv99 = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededSupportClientTenant());
    J::advogado($adv99, '99009');
    J::como($this, $adv99);
    $this->getJson("/juridico/casos/{$comCnis->id}/calculo?sexo=M&nascimento=1960-01-01")->assertNotFound();
    expect(Acesso::withoutGlobalScopes()->where('caso_id', $comCnis->id)->where('acao', 'calculo_feito')->count())->toBe(0); // SUPERADMIN: prova de que nada gravou.
});
