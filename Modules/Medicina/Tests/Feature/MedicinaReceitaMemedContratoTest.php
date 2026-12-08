<?php

declare(strict_types=1);
// @covers-us US-MED-002
// Cobre UC-MEDP-18..19 (resources/js/Pages/Medicina/Prontuario.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\Medicina\Contracts\PrescricaoEletronica;
use Modules\Medicina\Entities\Acesso;
use Modules\Medicina\Entities\Escore;
use Modules\Medicina\Entities\Medicamento;
use Modules\Medicina\Entities\Medico;
use Modules\Medicina\Services\MedicinaAcesso as M;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Receita pela Memed atrás da flag, com adaptador falso no lugar do parceiro (US-MED-002 · ADR 0461 D6).
 * Nenhum campo de dose entra no oimpresso. Isolamento 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('med_medicamentos') || ! Schema::hasTable('fisio_patients')) {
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
    $this->outroMedico = $this->usuarioComPermissoes($acesso, $this->seededTenant());
    $this->fisio = $this->usuarioComPermissoes($acesso, $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes(array_merge($acesso, ['linhacuidado.carteira', M::PERMISSAO_LER]), $this->seededSupportClientTenant());

    $this->pac = F::paciente($this->b98, (int) $this->medico->id);
    // SUPERADMIN: fixture grava na empresa 98; o alcance é provado nos asserts.
    $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $this->b98, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);
    // SUPERADMIN: idem.
    $this->plano = Plano::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $this->pac->id,
        'titulo' => 'Plano Fixture', 'situacao' => 'ativo', 'inicio' => now()->subWeeks(2)->toDateString(),
    ]);
    foreach ([[$this->medico, 'medico', 'CRM'], [$this->outroMedico, 'medico', 'CRM'], [$this->fisio, 'fisioterapeuta', 'CREFITO']] as [$u, $papel, $cons]) {
        // SUPERADMIN: fixture grava na empresa 98.
        Membro::withoutGlobalScopes()->create([
            'business_id' => $this->b98, 'plano_id' => $this->plano->id, 'tipo' => 'profissional', 'papel' => $papel, 'user_id' => $u->id,
            'conselho' => $cons, 'registro' => (string) random_int(1000, 99999), 'uf' => 'SC', 'entrou_em' => now()->toDateString(),
        ]);
    }
    // SUPERADMIN: idem.
    $perfil = Medico::withoutGlobalScopes()->create(['business_id' => $this->b98, 'user_id' => $this->medico->id, 'crm_numero' => '12345', 'crm_uf' => 'SC', 'especialidade' => 'reumatologia']);
    // SUPERADMIN: idem.
    Medico::withoutGlobalScopes()->create(['business_id' => $this->b98, 'user_id' => $this->outroMedico->id, 'crm_numero' => '54321', 'crm_uf' => 'SC', 'especialidade' => 'clinica']);
    foreach ([[now()->subWeek(), 18], [now(), 9]] as [$quando, $valor]) {
        // SUPERADMIN: idem. Dois PHQ-9: o laudo fotografa o mais recente.
        Escore::withoutGlobalScopes()->create([
            'business_id' => $this->b98, 'plano_id' => $this->plano->id, 'paciente_id' => $this->pac->id, 'instrumento' => 'phq9', 'respostas' => [],
            'escore' => $valor, 'maximo' => 27, 'atencao' => false, 'aplicado_em' => $quando->toDateString(), 'medico_id' => $perfil->id, 'user_id' => $this->medico->id,
        ]);
    }
    $this->url = "/medicina/planos/{$this->plano->id}";
});

function medRxComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

/** Adaptador falso: devolve um item com campo de dose para provar que ele não é gravado. */
function medRxFalso(): object
{
    $falso = new class implements PrescricaoEletronica
    {
        public array $chamadas = [];

        public function iniciar(int $businessId, int $medicoId, int $pacienteId): array
        {
            $this->chamadas[] = ['iniciar', $businessId, $medicoId, $pacienteId];

            return ['token' => 'tok-teste', 'script_url' => 'https://exemplo.invalid/memed.js'];
        }

        public function itensDaPrescricao(int $businessId, string $prescricaoExternaId): array
        {
            $this->chamadas[] = ['itens', $businessId, $prescricaoExternaId];

            return [
                ['nome' => 'Medicamento A', 'posologia' => 'Conforme a receita', 'prescricao_externa_id' => $prescricaoExternaId, 'dose_mg' => 999],
                ['nome' => '  ', 'posologia' => 'x', 'prescricao_externa_id' => $prescricaoExternaId],
            ];
        }
    };
    app()->instance(PrescricaoEletronica::class, $falso);

    return $falso;
}

it('UC-MEDP-18 · sem a flag ou sem adaptador, a receita pela Memed não existe (404) e o prontuário mostra "em breve"', function () {
    medRxComo($this, $this->medico);
    config(['medicina.memed.habilitado' => false]);
    medRxFalso();
    $this->postJson("{$this->url}/receitas/iniciar")->assertNotFound();
    $this->post("{$this->url}/receitas", ['prescricao_externa_id' => 'rx-1'])->assertNotFound();
    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('memed.disponivel', false));

    app()->forgetInstance(PrescricaoEletronica::class);
    app()->offsetUnset(PrescricaoEletronica::class);
    config(['medicina.memed.habilitado' => true]);
    $this->postJson("{$this->url}/receitas/iniciar")->assertNotFound();
    // SUPERADMIN: conta na 98 sem depender da sessão.
    expect(Medicamento::withoutGlobalScopes()->where('business_id', $this->b98)->where('paciente_id', $this->pac->id)->count())->toBe(0);
});

it('UC-MEDP-19 · com a flag e o adaptador, a receita entra nos medicamentos em uso como memed, sem dose e sem duplicar; fisio 403 e 99 404', function () {
    config(['medicina.memed.habilitado' => true]);
    $falso = medRxFalso();
    medRxComo($this, $this->medico);
    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('memed.disponivel', true));
    $this->postJson("{$this->url}/receitas/iniciar")->assertOk()->assertExactJson(['token' => 'tok-teste', 'script_url' => 'https://exemplo.invalid/memed.js']);

    $this->from($this->url)->post("{$this->url}/receitas", ['prescricao_externa_id' => 'rx-1'])->assertSessionHasNoErrors();
    $this->from($this->url)->post("{$this->url}/receitas", ['prescricao_externa_id' => 'rx-1'])->assertSessionHasNoErrors();
    $m = Medicamento::query()->where('paciente_id', $this->pac->id)->sole();
    expect($m->origem)->toBe('memed')->and($m->prescricao_externa_id)->toBe('rx-1')
        ->and($m->nome)->toBe('Medicamento A')->and($m->posologia)->toBe('Conforme a receita')
        ->and((int) $m->business_id)->toBe($this->b98)
        ->and(array_key_exists('dose_mg', $m->getAttributes()))->toBeFalse();
    expect(collect($falso->chamadas)->every(fn ($c) => $c[1] === $this->b98))->toBeTrue();
    expect(Acesso::query()->where('plano_id', $this->plano->id)->where('acao', 'receita_memed_registrada')->count())->toBe(2);

    medRxComo($this, $this->fisio);
    $this->post("{$this->url}/receitas", ['prescricao_externa_id' => 'rx-2'])->assertForbidden();
    medRxComo($this, $this->u99);
    $this->post("{$this->url}/receitas", ['prescricao_externa_id' => 'rx-2'])->assertNotFound();
    // SUPERADMIN: a sessão agora é da 99; conta na 98 sem o escopo.
    expect(Medicamento::withoutGlobalScopes()->where('business_id', $this->b98)->where('paciente_id', $this->pac->id)->count())->toBe(1);
});
