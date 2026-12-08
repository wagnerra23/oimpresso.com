<?php

declare(strict_types=1);
// @covers-us US-MED-014
// Cobre UC-MEDP-09..10 (resources/js/Pages/Medicina/Prontuario.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\Consentimento;
use Modules\LinhaCuidado\Entities\Evolucao;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\Medicina\Entities\Acesso;
use Modules\Medicina\Entities\Escore;
use Modules\Medicina\Entities\Medico;
use Modules\Medicina\Services\MedicinaAcesso as M;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * O médico publica no plano da equipe só o que escolher (US-MED-014 · ADR 0461 D4/D5).
 * Isolamento 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite: leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('med_escores') || ! Schema::hasTable('lc_evolucoes') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Medicina, do LinhaCuidado e do Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => in_array($perm, [M::PACOTE, 'linhacuidado_module'], true) && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    $acesso = [M::PERMISSAO, 'linhacuidado.access'];
    $this->medico = $this->usuarioComPermissoes($acesso, $this->seededTenant());
    $this->fisio = $this->usuarioComPermissoes($acesso, $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes(array_merge($acesso, ['linhacuidado.carteira', M::PERMISSAO_LER]), $this->seededSupportClientTenant());

    $pac = F::paciente($this->b98, (int) $this->medico->id);
    $outro = F::paciente($this->b98, (int) $this->medico->id);
    // SUPERADMIN: fixture grava na empresa 98; o alcance é provado nos asserts.
    $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $this->b98, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);
    // SUPERADMIN: idem.
    $this->plano = Plano::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $pac->id,
        'titulo' => 'Plano Fixture', 'situacao' => 'ativo', 'inicio' => now()->subWeeks(2)->toDateString(),
    ]);
    foreach ([[$this->medico, 'medico', 'CRM'], [$this->fisio, 'fisioterapeuta', 'CREFITO']] as [$u, $papel, $cons]) {
        // SUPERADMIN: fixture grava na empresa 98.
        Membro::withoutGlobalScopes()->create([
            'business_id' => $this->b98, 'plano_id' => $this->plano->id, 'tipo' => 'profissional', 'papel' => $papel, 'user_id' => $u->id,
            'conselho' => $cons, 'registro' => (string) random_int(1000, 99999), 'uf' => 'SC', 'entrou_em' => now()->toDateString(),
        ]);
    }
    // SUPERADMIN: idem.
    $perfil = Medico::withoutGlobalScopes()->create(['business_id' => $this->b98, 'user_id' => $this->medico->id, 'crm_numero' => '12345', 'crm_uf' => 'SC', 'especialidade' => 'reumatologia']);
    $escore = fn (int $pacId, int $valor) => Escore::withoutGlobalScopes()->create([ // SUPERADMIN: fixture na empresa 98.
        'business_id' => $this->b98, 'plano_id' => $this->plano->id, 'paciente_id' => $pacId, 'instrumento' => 'phq9', 'respostas' => [],
        'escore' => $valor, 'maximo' => 27, 'atencao' => false, 'aplicado_em' => now()->toDateString(), 'medico_id' => $perfil->id, 'user_id' => $this->medico->id,
    ]);
    $this->escore = $escore((int) $pac->id, 12);
    $this->escoreOutro = $escore((int) $outro->id, 20);
    $this->url = "/medicina/planos/{$this->plano->id}";
});

function medPubComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

it('UC-MEDP-09 · sem consentimento nada se publica; com consentimento o médico publica o resumo e só os escores que marcou', function () {
    medPubComo($this, $this->medico);
    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('publicar.pode', true)->where('publicar.consentido', false));
    $this->from($this->url)->post("{$this->url}/publicacoes", ['titulo' => 'Consulta', 'resumo' => 'Resumo'])->assertSessionHasErrors('resumo');

    // SUPERADMIN: fixture grava o consentimento na empresa 98.
    Consentimento::withoutGlobalScopes()->create(['business_id' => $this->b98, 'plano_id' => $this->plano->id, 'versao' => Consentimento::VERSAO, 'canal' => 'presencial', 'concedido_em' => now()]);
    $this->from($this->url)->post("{$this->url}/publicacoes", [
        'titulo' => 'Consulta de reumatologia', 'resumo' => 'Ajuste combinado com a equipe.', 'escores' => [$this->escore->id],
    ])->assertSessionHasNoErrors();

    $e = Evolucao::query()->where('plano_id', $this->plano->id)->sole();
    expect($e->origem)->toBe('medicina')
        ->and($e->resumo)->toBe('Ajuste combinado com a equipe.')
        ->and(array_values($e->escores))->toBe([12])
        ->and(array_key_first($e->escores))->toStartWith('PHQ9 ');
    expect(Acesso::query()->where('plano_id', $this->plano->id)->where('acao', 'publicado_na_linha')->exists())->toBeTrue();
});

it('UC-MEDP-10 · escore de outro paciente é recusado; fisioterapeuta não publica pela Medicina; a 99 recebe 404', function () {
    // SUPERADMIN: fixture grava o consentimento na empresa 98.
    Consentimento::withoutGlobalScopes()->create(['business_id' => $this->b98, 'plano_id' => $this->plano->id, 'versao' => Consentimento::VERSAO, 'canal' => 'presencial', 'concedido_em' => now()]);
    medPubComo($this, $this->medico);
    $this->from($this->url)->post("{$this->url}/publicacoes", ['titulo' => 'X', 'resumo' => 'Y', 'escores' => [$this->escoreOutro->id]])->assertSessionHasErrors('escores');

    medPubComo($this, $this->fisio);
    $this->post("{$this->url}/publicacoes", ['titulo' => 'X', 'resumo' => 'Y'])->assertForbidden();

    medPubComo($this, $this->u99);
    $this->post("{$this->url}/publicacoes", ['titulo' => 'X', 'resumo' => 'Y'])->assertNotFound();
    // SUPERADMIN: a sessão agora é da 99; conta na 98 sem o escopo para provar que nada foi gravado.
    expect(Evolucao::withoutGlobalScopes()->where('business_id', $this->b98)->where('plano_id', $this->plano->id)->count())->toBe(0);
});
