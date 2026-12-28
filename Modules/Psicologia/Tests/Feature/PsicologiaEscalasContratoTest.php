<?php

declare(strict_types=1);
// @covers-us US-PSI-004
// Cobre UC-PSIP-07 (resources/js/Pages/Psicologia/Paciente.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\Psicologia\Entities\Acesso;
use Modules\Psicologia\Entities\Escala;
use Modules\Psicologia\Services\PsicologiaAcesso as A;
use Modules\Psicologia\Tests\Support\PsicologiaFixtures as P;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Escalas com gráfico e alerta restrito (US-PSI-004). O escore é do servidor; o item 9 do PHQ-9
 * positivo avisa só o autor; o HADS fica fora sem a licença. Isolamento 98 × 99 (ADR 0358).
 * ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('psi_escalas') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Psicologia, LinhaCuidado e Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => in_array($perm, [A::PACOTE, LC::PACOTE], true) && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    $this->autora = $this->usuarioComPermissoes([A::PERMISSAO], $this->seededTenant());
    $this->colega = $this->usuarioComPermissoes([A::PERMISSAO], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([A::PERMISSAO], $this->seededSupportClientTenant());
    $this->admin = \App\User::factory()->create(['business_id' => $this->b98]);
    $this->admin->assignRole(Role::query()->firstOrCreate(['name' => 'Admin#'.$this->b98, 'guard_name' => 'web'], ['business_id' => $this->b98]));
    $this->perfilAutora = P::perfil($this->autora, '12/11111');
    $this->perfilColega = P::perfil($this->colega, '12/22222');
    P::perfil($this->u99, '12/99999');

    $this->plano = P::plano($this->b98, (int) F::paciente($this->b98, (int) $this->autora->id)->id);
    P::membro($this->plano, $this->autora, 'psicologo', 'CRP');
    $this->url = "/psicologia/planos/{$this->plano->id}";
});

it('UC-PSIP-07 · escore do servidor, respostas cifradas, gráfico; item 9 do PHQ-9 avisa só o autor; HADS fora sem licença', function () {
    P::como($this, $this->autora);
    $hoje = now()->toDateString();

    // Validação: itens a mais, ponto acima do máximo, escala desconhecida, HADS sem licença.
    $this->post("{$this->url}/escalas", ['escala' => 'phq9', 'aplicada_em' => $hoje, 'pontos' => array_fill(0, 8, 1)])->assertSessionHasErrors('pontos');
    $this->post("{$this->url}/escalas", ['escala' => 'gad7', 'aplicada_em' => $hoje, 'pontos' => array_fill(0, 7, 4)])->assertSessionHasErrors('pontos.0');
    $this->post("{$this->url}/escalas", ['escala' => 'bdi', 'aplicada_em' => $hoje, 'pontos' => [1]])->assertSessionHasErrors('escala');
    $this->post("{$this->url}/escalas", ['escala' => 'hads', 'aplicada_em' => $hoje, 'pontos' => array_fill(0, 14, 1)])->assertSessionHasErrors('escala');
    expect(DB::table('psi_escalas')->where('plano_id', $this->plano->id)->count())->toBe(0);

    // PHQ-9 sem risco: escore somado no servidor, o "escore" do formulário é ignorado.
    $this->post("{$this->url}/escalas", ['escala' => 'phq9', 'aplicada_em' => '2026-11-01', 'pontos' => [1, 2, 0, 1, 0, 0, 1, 0, 0], 'escore' => 27])->assertSessionHasNoErrors();
    // PHQ-9 com item 9 positivo.
    $this->post("{$this->url}/escalas", ['escala' => 'phq9', 'aplicada_em' => '2026-11-15', 'pontos' => [2, 2, 1, 1, 1, 0, 1, 0, 1]])->assertSessionHasNoErrors();
    // A mensagem de gravado não conta o item 9: ela flutua na tela, e o paciente pode estar ao lado.
    expect(session('success'))->toBe('Escala gravada.')->and(session('warning'))->toBeNull();
    $this->post("{$this->url}/escalas", ['escala' => 'pcs', 'aplicada_em' => '2026-11-15', 'pontos' => array_fill(0, 13, 2)])->assertSessionHasNoErrors();
    [$primeira, $risco, $pcs] = Escala::query()->where('plano_id', $this->plano->id)->orderBy('id')->get()->all();
    expect($primeira->escore)->toBe(5)->and($primeira->alerta)->toBeFalse()
        ->and($risco->escore)->toBe(9)->and($risco->alerta)->toBeTrue()
        ->and($pcs->escore)->toBe(26)->and($pcs->alerta)->toBeFalse();
    expect(DB::table('psi_escalas')->where('id', $risco->id)->value('respostas'))->not->toContain('[2,2,1');
    expect(Acesso::query()->where('paciente_id', $this->plano->paciente_id)->where('acao', 'alerta_risco')->count())->toBe(1)
        ->and(Acesso::query()->where('paciente_id', $this->plano->paciente_id)->where('acao', 'escala_aplicada')->count())->toBe(3);
    expect(fn () => $risco->delete())->toThrow(LogicException::class);
    expect(fn () => DB::table('psi_escalas')->where('id', $risco->id)->update(['escore' => 0]))->toThrow(\Illuminate\Database\QueryException::class);

    // O autor vê o gráfico e o alerta.
    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->has('escalas', 3)->missing('escalas_disponiveis.hads')
        ->where('escalas.1.escore', 9)->where('escalas.1.alerta', true)->where('escalas.0.alerta', false));

    // Colega autorizada: vê os escores, nunca o alerta.
    $this->post("{$this->url}/autorizacoes", ['psicologo_id' => $this->perfilColega->id])->assertSessionHasNoErrors();
    P::como($this, $this->colega);
    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->has('escalas', 3)->where('escalas.1.escore', 9)->where('escalas.1.alerta', false));
    // ...e não aplica escala (não está na equipe).
    $this->post("{$this->url}/escalas", ['escala' => 'gad7', 'aplicada_em' => $hoje, 'pontos' => array_fill(0, 7, 1)])->assertForbidden();

    // Dono da empresa e a 99: 404.
    P::como($this, $this->admin);
    $this->get($this->url)->assertNotFound();
    P::como($this, $this->u99);
    $this->get($this->url)->assertNotFound();
    $this->post("{$this->url}/escalas", ['escala' => 'gad7', 'aplicada_em' => $hoje, 'pontos' => array_fill(0, 7, 1)])->assertNotFound();
    expect(DB::table('psi_escalas')->where('plano_id', $this->plano->id)->count())->toBe(3);
});
