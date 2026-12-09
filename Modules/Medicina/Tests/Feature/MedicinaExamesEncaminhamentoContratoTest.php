<?php

declare(strict_types=1);
// @covers-us US-MED-006
// Cobre UC-MEDP-14..15 (resources/js/Pages/Medicina/Prontuario.casos.md).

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
use Modules\LinhaCuidado\Services\Assinatura\Drivers\AssinadorDeTeste;
use Modules\Medicina\Entities\Acesso;
use Modules\Medicina\Entities\Documento;
use Modules\Medicina\Entities\Escore;
use Modules\Medicina\Entities\Medico;
use Modules\Medicina\Services\MedicinaAcesso as M;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Pedido do kit de exames e encaminhamento interno, assinados com ICP-Brasil pelo mesmo alvo do laudo
 * (US-MED-006 · ADR 0461 · ADR 0472). Isolamento 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite: leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('med_documentos') || ! Schema::hasTable('lc_assinaturas') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Medicina, do LinhaCuidado e do Fisio (ADR 0358).');
    }
    config(['linhacuidado.assinatura.driver' => 'teste']);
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
    $this->membros = [];
    foreach ([[$this->medico, 'medico', 'CRM'], [$this->outroMedico, 'medico', 'CRM'], [$this->fisio, 'fisioterapeuta', 'CREFITO']] as [$u, $papel, $cons]) {
        // SUPERADMIN: fixture grava na empresa 98.
        $this->membros[$papel.$u->id] = Membro::withoutGlobalScopes()->create([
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
    $this->membroFisio = $this->membros['fisioterapeuta'.$this->fisio->id];
    $this->url = "/medicina/planos/{$this->plano->id}";
});

function medDocComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

it('UC-MEDP-14 · o médico da equipe pede exames só do kit; o pedido se assina com ICP-Brasil e não se altera; fisio 403 e 99 404', function () {
    medDocComo($this, $this->medico);
    $this->from($this->url)->post("{$this->url}/documentos/exames", ['exames' => []])->assertSessionHasErrors('exames');
    $this->from($this->url)->post("{$this->url}/documentos/exames", ['exames' => ['tomografia']])->assertSessionHasErrors('exames.0');
    $this->from($this->url)->post("{$this->url}/documentos/exames", ['exames' => ['tsh', 'vitamina_d'], 'indicacao' => 'Diagnóstico diferencial.'])->assertSessionHasNoErrors();

    $d = Documento::query()->where('paciente_id', $this->pac->id)->sole();
    expect($d->tipo)->toBe('exames')->and((int) $d->business_id)->toBe($this->b98)
        ->and(medDocChaves($d->conteudo['exames']))->toBe(medDocChaves([['codigo' => 'tsh', 'nome' => 'TSH'], ['codigo' => 'vitamina_d', 'nome' => '25-OH vitamina D']]))
        ->and($d->conteudo['indicacao'])->toBe('Diagnóstico diferencial.');
    expect(fn () => $d->update(['tipo' => 'laudo']))->toThrow(LogicException::class);

    $url = "/assinaturas/medicina-documento/{$d->id}";
    $texto = $this->get("{$url}/documento")->assertOk()->getContent();
    expect($texto)->toContain('"documento":"medicina.exames"');
    $this->postJson($url, ['assinatura' => AssinadorDeTeste::assinar($texto)])->assertCreated();
    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('documentos.0.tipo', 'exames')
        ->where('documentos.0.assinatura', 'valida')
        ->where('opcoes_documento.kit_exames.0.codigo', 'hemograma'));

    medDocComo($this, $this->fisio);
    $this->post("{$this->url}/documentos/exames", ['exames' => ['tsh']])->assertForbidden();
    medDocComo($this, $this->u99);
    $this->post("{$this->url}/documentos/exames", ['exames' => ['tsh']])->assertNotFound();
    // SUPERADMIN: a sessão agora é da 99; conta na 98 sem o escopo para provar que nada foi gravado.
    expect(Documento::withoutGlobalScopes()->where('business_id', $this->b98)->where('paciente_id', $this->pac->id)->count())->toBe(1);
});

it('UC-MEDP-15 · o encaminhamento interno só vai a profissional ativo da equipe deste plano', function () {
    // SUPERADMIN: um profissional de outra empresa, num plano da 99 — não pode ser destino.
    $linha99 = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $this->b99, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);
    // SUPERADMIN: idem.
    $plano99 = Plano::withoutGlobalScopes()->create([
        'business_id' => $this->b99, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha99->id, 'paciente_id' => $this->pac->id,
        'titulo' => 'Plano 99', 'situacao' => 'ativo', 'inicio' => now()->toDateString(),
    ]);
    // SUPERADMIN: idem.
    $alheio = Membro::withoutGlobalScopes()->create([
        'business_id' => $this->b99, 'plano_id' => $plano99->id, 'tipo' => 'profissional', 'papel' => 'psicologo', 'user_id' => $this->u99->id,
        'conselho' => 'CRP', 'registro' => '777', 'uf' => 'SC', 'entrou_em' => now()->toDateString(),
    ]);

    medDocComo($this, $this->medico);
    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->has('opcoes_documento.profissionais', 3));
    $this->from($this->url)->post("{$this->url}/documentos/encaminhamento", ['membro_id' => $alheio->id, 'motivo' => 'Dor crônica.'])->assertSessionHasErrors('membro_id');
    $this->from($this->url)->post("{$this->url}/documentos/encaminhamento", ['membro_id' => $this->membroFisio->id, 'motivo' => ''])->assertSessionHasErrors('motivo');
    expect(Documento::query()->where('paciente_id', $this->pac->id)->count())->toBe(0);

    $this->from($this->url)->post("{$this->url}/documentos/encaminhamento", ['membro_id' => $this->membroFisio->id, 'motivo' => 'Programa de exercício graduado.'])->assertSessionHasNoErrors();
    $d = Documento::query()->where('paciente_id', $this->pac->id)->sole();
    expect($d->tipo)->toBe('encaminhamento')
        ->and(medDocChaves($d->conteudo['para']))->toBe(medDocChaves(['membro_id' => (int) $this->membroFisio->id, 'papel' => 'fisioterapeuta', 'conselho' => 'CREFITO']))
        ->and($d->conteudo['motivo'])->toBe('Programa de exercício graduado.');
    expect(Acesso::query()->where('plano_id', $this->plano->id)->where('acao', 'documento_emitido')->count())->toBe(1);

    medDocComo($this, $this->u99);
    $this->post("{$this->url}/documentos/encaminhamento", ['membro_id' => $this->membroFisio->id, 'motivo' => 'x'])->assertNotFound();
});

/**
 * A coluna `conteudo` é JSON no MySQL, que regrava as chaves em ordem própria (tamanho, depois
 * binário). A ordem das chaves não é contrato; o conteúdo e o tipo de cada valor são: ordena as
 * chaves dos dois lados (recursivo) e segue comparando com toBe.
 */
function medDocChaves(mixed $v): mixed
{
    if (! is_array($v)) {
        return $v;
    }
    if (! array_is_list($v)) {
        ksort($v);
    }

    return array_map('medDocChaves', $v);
}
