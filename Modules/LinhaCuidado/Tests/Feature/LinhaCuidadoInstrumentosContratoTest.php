<?php

declare(strict_types=1);
// @covers-us US-LC-003
// Cobre UC-LCP-07..09 (resources/js/Pages/LinhaCuidado/Plano.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\Acesso;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Entities\Resposta;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as A;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Instrumentos comuns nos marcos basal, 4, 8 e 12 semanas (US-LC-003 · ADR 0461 D2/D8).
 * Isolamento 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite: leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('lc_respostas') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/LinhaCuidado e do Modules/Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === A::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);
    config(['linhacuidado.instrumentos.fiqr.licenca' => false]);

    $this->medico = $this->usuarioComPermissoes([A::PERMISSAO], $this->seededTenant());
    $this->fora = $this->usuarioComPermissoes([A::PERMISSAO], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([A::PERMISSAO, A::PERMISSAO_EDITAR, A::PERMISSAO_CARTEIRA], $this->seededSupportClientTenant());

    $pac = F::paciente($this->b98, (int) $this->medico->id);
    // SUPERADMIN: fixture grava na empresa 98; o alcance é provado nos asserts.
    $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $this->b98, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);
    // SUPERADMIN: idem. Basal há 5 semanas: o marco de 4 semanas já venceu.
    $this->plano = Plano::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $pac->id,
        'titulo' => 'Plano Fixture', 'situacao' => 'ativo', 'inicio' => now()->subWeeks(5)->toDateString(),
    ]);
    // SUPERADMIN: idem.
    Membro::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'plano_id' => $this->plano->id, 'tipo' => 'profissional', 'papel' => 'medico', 'user_id' => $this->medico->id,
        'conselho' => 'CRM', 'registro' => '12345', 'uf' => 'SC', 'coordenador' => false, 'entrou_em' => now()->toDateString(),
    ]);
    $this->url = "/linha-cuidado/planos/{$this->plano->id}";
});

function lcInstrComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

it('UC-LCP-07 · a equipe registra EVA e PGIC no marco; o escore fica gravado com a regra; repetir o marco é recusado; fora da equipe e a 99 → 404', function () {
    lcInstrComo($this, $this->medico);
    $this->from($this->url)->post("{$this->url}/respostas", ['instrumento' => 'eva', 'marco' => 'basal', 'respostas' => ['valor' => 7]])->assertSessionHasNoErrors();
    $this->from($this->url)->post("{$this->url}/respostas", ['instrumento' => 'pgic', 'marco' => 's4', 'respostas' => ['valor' => 5]])->assertSessionHasNoErrors();
    $r = Resposta::query()->where('plano_id', $this->plano->id)->where('instrumento', 'eva')->firstOrFail();
    expect($r->escore)->toBe(7.0)->and($r->versao_regra)->toBe('eva-item-unico')->and($r->origem)->toBe('equipe')
        ->and((int) $r->business_id)->toBe($this->b98);

    // Repetir o marco, valor fora da faixa e PGIC no basal (não se mede mudança no basal) → recusados.
    $this->from($this->url)->post("{$this->url}/respostas", ['instrumento' => 'eva', 'marco' => 'basal', 'respostas' => ['valor' => 3]])->assertSessionHasErrors('marco');
    $this->from($this->url)->post("{$this->url}/respostas", ['instrumento' => 'eva', 'marco' => 's4', 'respostas' => ['valor' => 11]])->assertSessionHasErrors('respostas');
    $this->from($this->url)->post("{$this->url}/respostas", ['instrumento' => 'pgic', 'marco' => 'basal', 'respostas' => ['valor' => 4]])->assertSessionHasErrors('marco');
    expect(Resposta::query()->where('plano_id', $this->plano->id)->count())->toBe(2)
        ->and(Acesso::query()->where('plano_id', $this->plano->id)->where('acao', 'resposta_registrada')->count())->toBe(2);

    lcInstrComo($this, $this->fora);
    $this->post("{$this->url}/respostas", ['instrumento' => 'eva', 'marco' => 's8', 'respostas' => ['valor' => 2]])->assertNotFound();
    lcInstrComo($this, $this->u99);
    $this->post("{$this->url}/respostas", ['instrumento' => 'eva', 'marco' => 's8', 'respostas' => ['valor' => 2]])->assertNotFound();
    // SUPERADMIN: a sessão agora é da 99; conta na 98 sem o escopo para provar que nada foi gravado.
    expect(Resposta::withoutGlobalScopes()->where('business_id', $this->b98)->where('plano_id', $this->plano->id)->count())->toBe(2);
});

it('UC-LCP-08 · sem licença o FIQR não aparece e é recusado; com licença, 21 itens viram o total de 0 a 100', function () {
    lcInstrComo($this, $this->medico);
    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('LinhaCuidado/Plano')
        ->where('instrumentos.lista', fn ($l) => collect($l)->pluck('codigo')->sort()->values()->all() === ['eva', 'pgic']));
    $itens = array_fill(0, 21, 5);
    $this->from($this->url)->post("{$this->url}/respostas", ['instrumento' => 'fiqr', 'marco' => 'basal', 'respostas' => ['itens' => $itens]])->assertSessionHasErrors('instrumento');

    config(['linhacuidado.instrumentos.fiqr.licenca' => true]);
    $this->from($this->url)->post("{$this->url}/respostas", ['instrumento' => 'fiqr', 'marco' => 'basal', 'respostas' => ['itens' => $itens]])->assertSessionHasNoErrors();
    // Bennett 2009: função 45/3=15 + impacto 10 + sintomas 50/2=25 = 50.
    expect(Resposta::query()->where('plano_id', $this->plano->id)->where('instrumento', 'fiqr')->value('escore'))->toBe(50.0);
    $this->from($this->url)->post("{$this->url}/respostas", ['instrumento' => 'fiqr', 'marco' => 's4', 'respostas' => ['itens' => array_fill(0, 20, 5)]])->assertSessionHasErrors('respostas');
});

it('UC-LCP-09 · marcos basal, 4, 8 e 12 semanas com data prevista e lembrete do marco vencido sem resposta', function () {
    lcInstrComo($this, $this->medico);
    $this->from($this->url)->post("{$this->url}/respostas", ['instrumento' => 'eva', 'marco' => 'basal', 'respostas' => ['valor' => 6]])->assertSessionHasNoErrors();
    $inicio = $this->plano->inicio;
    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('instrumentos.agenda.0.marco', 'basal')
        ->where('instrumentos.agenda.0.lembrete', false)
        ->where('instrumentos.agenda.1.marco', 's4')
        ->where('instrumentos.agenda.1.data', $inicio->copy()->addWeeks(4)->toDateString())
        ->where('instrumentos.agenda.1.lembrete', true)
        ->where('instrumentos.agenda.1.pendentes', ['pgic', 'eva'])
        ->where('instrumentos.agenda.2.lembrete', false)
        ->where('instrumentos.agenda.3.data', $inicio->copy()->addWeeks(12)->toDateString()));
});
