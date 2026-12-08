<?php

declare(strict_types=1);
// @covers-us US-PSI-005
// Cobre UC-PSIP-08 (resources/js/Pages/Psicologia/Paciente.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Services\Assinatura\Drivers\AssinadorDeTeste;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\Psicologia\Entities\Acesso;
use Modules\Psicologia\Entities\Documento;
use Modules\Psicologia\Services\PsicologiaAcesso as A;
use Modules\Psicologia\Tests\Support\PsicologiaFixtures as P;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Documentos da Res. CFP 06/2019 com ICP-Brasil (US-PSI-005): cada tipo com o seu modelo, a
 * declaração recusa sintoma, diagnóstico e CID, o conteúdo é cifrado, e só o autor abre e assina
 * pela rota única da Linha de cuidado. Isolamento 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('psi_documentos') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Psicologia, LinhaCuidado e Fisio (ADR 0358).');
    }
    config(['linhacuidado.conselho.driver' => 'teste', 'linhacuidado.assinatura.driver' => 'teste']);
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
    P::perfil($this->autora, '12/11111');
    $this->perfilColega = P::perfil($this->colega, '12/22222');
    P::perfil($this->u99, '12/99999');

    $this->plano = P::plano($this->b98, (int) F::paciente($this->b98, (int) $this->autora->id)->id);
    P::membro($this->plano, $this->autora, 'psicologo', 'CRP');
    P::membro($this->plano, $this->colega, 'psicologo', 'CRP');
    $this->url = "/psicologia/planos/{$this->plano->id}";
});

it('UC-PSIP-08 · documentos da Res. CFP 06/2019: declaração sem sintoma nem CID, conteúdo cifrado, só o autor abre e assina com ICP-Brasil', function () {
    P::como($this, $this->autora);
    $hoje = now()->toDateString();
    $doc = fn (string $tipo, string $fin, string $txt) => ['tipo' => $tipo, 'emitido_em' => $hoje, 'finalidade' => $fin, 'texto' => $txt];

    // A declaração recusa sintoma, diagnóstico e CID; tipo fora da resolução (atestado médico) também.
    $this->post("{$this->url}/documentos", $doc('declaracao', 'Apresentar ao empregador', 'Compareceu por sintomas de ansiedade.'))->assertSessionHasErrors('texto');
    $this->post("{$this->url}/documentos", $doc('declaracao', 'Apresentar ao empregador', 'Acompanhamento psicológico, CID F41.1.'))->assertSessionHasErrors('texto');
    $this->post("{$this->url}/documentos", $doc('atestado_medico', 'Afastamento', 'Texto'))->assertSessionHasErrors('tipo');
    expect(DB::table('psi_documentos')->where('plano_id', $this->plano->id)->count())->toBe(0);

    $this->post("{$this->url}/documentos", $doc('declaracao', 'Apresentar ao empregador', 'Declaro que a paciente compareceu ao atendimento psicológico das 14h às 15h.'))->assertSessionHasNoErrors();
    // O atestado psicológico tem o seu modelo e pode citar o estado psicológico.
    $this->post("{$this->url}/documentos", $doc('atestado', 'Justificar ausência', 'Atesto quadro de ansiedade que justifica o afastamento por 3 dias.'))->assertSessionHasNoErrors();
    $declaracao = Documento::query()->where('plano_id', $this->plano->id)->where('tipo', 'declaracao')->firstOrFail();
    expect($declaracao->crp)->toBe('12/11111')
        ->and(DB::table('psi_documentos')->where('id', $declaracao->id)->value('conteudo'))->not->toContain('compareceu');
    expect(Acesso::query()->where('paciente_id', $this->plano->paciente_id)->where('acao', 'documento_emitido')->count())->toBe(2);
    expect(fn () => $declaracao->delete())->toThrow(LogicException::class);
    expect(fn () => DB::table('psi_documentos')->where('id', $declaracao->id)->update(['tipo' => 'x']))->toThrow(\Illuminate\Database\QueryException::class);

    // O documento a assinar segue o modelo do Psicologia (não o atestado médico), com o CRP carimbado.
    $assinar = "/assinaturas/psicologia-documento/{$declaracao->id}";
    $texto = $this->get("{$assinar}/documento")->assertOk()->assertHeader('Cache-Control')->getContent();
    expect($texto)->toContain('"documento":"psicologia.declaracao"')->toContain('Resolução CFP 06/2019')
        ->toContain('"crp":{"registro":"12/11111","uf":"SC"}')->toContain('das 14h às 15h');
    $this->from($this->url)->post($assinar, ['assinatura' => base64_encode(AssinadorDeTeste::assinar($texto))])->assertSessionHasNoErrors();
    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->has('documentos', 2)->where('tipos_documento.declaracao', 'Declaração (comparecimento, horário, acompanhamento)')
        ->where('documentos.1.tipo', 'declaracao')->where('documentos.1.assinatura.situacao', 'valida'));

    // A colega da mesma equipe não vê nem assina o documento da autora.
    P::como($this, $this->colega);
    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->has('documentos', 0));
    $this->get("{$assinar}/documento")->assertNotFound();
    // Administrador (sem perfil CRP) e a 99 também não.
    P::como($this, $this->admin);
    $this->get("{$assinar}/documento")->assertNotFound();
    P::como($this, $this->u99);
    $this->get("{$assinar}/documento")->assertNotFound();
    $this->post("{$this->url}/documentos", $doc('declaracao', 'Empregador', 'Compareceu.'))->assertNotFound();
});
