<?php

declare(strict_types=1);
// @covers-us US-EF-004
// Cobre UC-EFA-07 (resources/js/Pages/EducacaoFisica/Acompanhamento.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\EducacaoFisica\Entities\Bateria;
use Modules\EducacaoFisica\Services\EducacaoFisicaAcesso as EF;
use Modules\EducacaoFisica\Tests\Support\EducacaoFisicaFixtures as X;
use Modules\Fisio\Entities\Checkin;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Bateria de testes com reavaliação (US-EF-004): TC6, sentar-levantar 30 s, TUG, Borg e dor antes e
 * depois, dor de 24 h lida do check-in do app (Model do Fisio), aviso de reavaliação em 6 e 12
 * semanas. Isolamento 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('ef_baterias') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do EducacaoFisica, do LinhaCuidado e do Fisio (ADR 0358).');
    }
    Carbon::setTestNow('2026-12-01 09:00:00');
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    X::pacotes([EF::PACOTE, LC::PACOTE], [$this->b98, $this->b99]);
    $this->edf = $this->usuarioComPermissoes([EF::PERMISSAO], $this->seededTenant());
    $this->semCref = $this->usuarioComPermissoes([EF::PERMISSAO], $this->seededTenant());
    $this->nutri = $this->usuarioComPermissoes([EF::PERMISSAO], $this->seededTenant());
    $this->edf99 = $this->usuarioComPermissoes([EF::PERMISSAO], $this->seededSupportClientTenant());
    $this->pac = F::paciente($this->b98, (int) $this->edf->id);
    $this->plano = X::plano($this->b98, (int) $this->pac->id);
    X::membro($this->plano, $this->edf, 'educador_fisico', 'CREF', '012345-G', 'SC');
    X::membro($this->plano, $this->semCref, 'educador_fisico', 'CREF', null, null);
    X::membro($this->plano, $this->nutri, 'nutricionista', 'CRN', '12345', 'SC');
    $this->url = "/educacao-fisica/planos/{$this->plano->id}";
});

afterEach(fn () => Carbon::setTestNow());

it('UC-EFA-07 · bateria com dor de 24 h do app, gráfico por teste e aviso de reavaliação em 6 e 12 semanas', function () {
    X::como($this, $this->edf);
    $base = ['borg' => 5, 'dor_antes' => 4, 'dor_depois' => 5];

    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('reavaliacao', 'sem_bateria')->has('baterias', 0));
    // Sem nenhum teste físico, data futura e TUG fora da faixa: recusados.
    $this->post("{$this->url}/baterias", $base + ['aplicada_em' => '2026-11-30'])->assertSessionHasErrors('tc6_m');
    $this->post("{$this->url}/baterias", $base + ['aplicada_em' => '2026-12-02', 'tc6_m' => 400])->assertSessionHasErrors('aplicada_em');
    $this->post("{$this->url}/baterias", $base + ['aplicada_em' => '2026-11-30', 'tug_s' => 500])->assertSessionHasErrors('tug_s');

    $this->post("{$this->url}/baterias", $base + ['aplicada_em' => '2026-09-01', 'tc6_m' => 380, 'sentar_levantar_30s' => 9, 'tug_s' => 9.4])->assertSessionHasNoErrors();
    $this->post("{$this->url}/baterias", $base + ['aplicada_em' => '2026-10-10', 'tc6_m' => 420, 'tug_s' => 8.1])->assertSessionHasNoErrors();
    // Dor de 24 h: check-in do app no dia seguinte à segunda bateria.
    Checkin::withoutGlobalScopes()->create(['business_id' => $this->b98, 'patient_id' => $this->pac->id, 'date' => '2026-10-11', 'pain' => 3]);

    // Última bateria em 10/10: 7 semanas até 01/12 → alerta.
    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('reavaliacao', 'alerta')->has('baterias', 2)
        ->where('baterias.0.tc6_m', 380)->where('baterias.0.dor_24h', null)
        ->where('baterias.1.tc6_m', 420)->where('baterias.1.dor_24h', 3)->where('baterias.1.tug_s', 8.1));
    expect(Bateria::reavaliacao(Carbon::parse('2026-11-20')))->toBe('em_dia')
        ->and(Bateria::reavaliacao(Carbon::parse('2026-08-01')))->toBe('vencida');

    $b = Bateria::query()->where('plano_id', $this->plano->id)->firstOrFail();
    expect(fn () => $b->delete())->toThrow(LogicException::class);
    expect(fn () => DB::table('ef_baterias')->where('id', $b->id)->update(['borg' => 0]))->toThrow(\Illuminate\Database\QueryException::class);

    // Sem CREF: lê e não grava. Nutricionista da equipe e a 99: 404.
    X::como($this, $this->semCref);
    $this->get($this->url)->assertOk();
    $this->post("{$this->url}/baterias", $base + ['aplicada_em' => '2026-11-30', 'tc6_m' => 400])->assertForbidden();
    X::como($this, $this->nutri);
    $this->post("{$this->url}/baterias", $base + ['aplicada_em' => '2026-11-30', 'tc6_m' => 400])->assertNotFound();
    X::como($this, $this->edf99);
    $this->get($this->url)->assertNotFound();
    expect(DB::table('ef_baterias')->where('plano_id', $this->plano->id)->count())->toBe(2);
});
