<?php

declare(strict_types=1);
// @covers-us US-MED-007
// Cobre UC-MEDP-16..17 (resources/js/Pages/Medicina/Prontuario.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\Assinatura\Drivers\AssinadorDeTeste;
use Modules\Medicina\Entities\Documento;
use Modules\Medicina\Entities\Escore;
use Modules\Medicina\Entities\Medico;
use Modules\Medicina\Services\MedicinaAcesso as M;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Atestado com CID só autorizado e verificação pública pelo código do QR (US-MED-007 · ADR 0461 ·
 * ADR 0472). Isolamento 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite: leia assertions (LC-13).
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

function medAtComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

it('UC-MEDP-16 · o atestado só leva CID com a autorização do paciente; comparecimento sem dias; fisio 403 e 99 404', function () {
    medAtComo($this, $this->medico);
    $base = ['finalidade' => 'afastamento', 'inicio' => now()->toDateString(), 'dias' => 3];
    $this->from($this->url)->post("{$this->url}/documentos/atestado", $base + ['cid_principal' => 'M79.7'])->assertSessionHasErrors('cid_autorizado');
    $this->from($this->url)->post("{$this->url}/documentos/atestado", ['finalidade' => 'afastamento', 'inicio' => now()->toDateString()])->assertSessionHasErrors('dias');
    $this->from($this->url)->post("{$this->url}/documentos/atestado", $base + ['cid_principal' => 'XYZ', 'cid_autorizado' => true])->assertSessionHasErrors('cid_principal');
    expect(Documento::query()->where('paciente_id', $this->pac->id)->count())->toBe(0);

    $this->from($this->url)->post("{$this->url}/documentos/atestado", $base + ['cid_principal' => 'm79.7', 'cid_autorizado' => true])->assertSessionHasNoErrors();
    $this->from($this->url)->post("{$this->url}/documentos/atestado", ['finalidade' => 'comparecimento', 'inicio' => now()->toDateString(), 'dias' => 9])->assertSessionHasNoErrors();
    [$af, $comp] = Documento::query()->where('paciente_id', $this->pac->id)->orderBy('id')->get()->all();
    expect($af->tipo)->toBe('atestado')
        ->and(medAtChaves($af->conteudo))->toBe(medAtChaves(['finalidade' => 'afastamento', 'inicio' => now()->toDateString(), 'dias' => 3, 'cid_principal' => 'M79.7']))
        ->and($comp->conteudo['dias'])->toBeNull()
        ->and($comp->conteudo['cid_principal'])->toBeNull();

    medAtComo($this, $this->fisio);
    $this->post("{$this->url}/documentos/atestado", $base)->assertForbidden();
    medAtComo($this, $this->u99);
    $this->post("{$this->url}/documentos/atestado", $base)->assertNotFound();
    // SUPERADMIN: a sessão agora é da 99; conta na 98 sem o escopo para provar que nada foi gravado.
    expect(Documento::withoutGlobalScopes()->where('business_id', $this->b98)->where('paciente_id', $this->pac->id)->count())->toBe(2);
});

it('UC-MEDP-17 · o QR leva à verificação pública: tipo, data, CRM e assinatura, sem nada clínico', function () {
    medAtComo($this, $this->medico);
    $this->from($this->url)->post("{$this->url}/documentos/atestado", ['finalidade' => 'afastamento', 'inicio' => now()->toDateString(), 'dias' => 2, 'cid_principal' => 'M79.7', 'cid_autorizado' => true])->assertSessionHasNoErrors();
    $d = Documento::query()->where('paciente_id', $this->pac->id)->sole();
    $verificar = "/medicina/verificar/{$d->codigo_verificacao}";
    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('documentos.0.verificacao_url', url($verificar)));
    $texto = $this->get("/assinaturas/medicina-documento/{$d->id}/documento")->assertOk()->getContent();
    $this->postJson("/assinaturas/medicina-documento/{$d->id}", ['assinatura' => AssinadorDeTeste::assinar($texto)])->assertCreated();

    Auth::logout();
    $this->assertGuest();
    $r = $this->getJson($verificar)->assertOk()->assertExactJson([
        'encontrado' => true,
        'documento' => 'Atestado médico',
        'emitido_em' => now()->toDateString(),
        'medico' => 'CRM 12345/SC',
        'assinatura' => 'valida',
        'aviso' => 'Confirma a existência e a assinatura do documento. O conteúdo clínico não é exibido.',
    ]);
    expect($r->getContent())->not->toContain('M79.7');
    $this->getJson('/medicina/verificar/'.str_repeat('0', 32))->assertNotFound()->assertExactJson(['encontrado' => false]);
    $this->get('/medicina/verificar/curto')->assertNotFound();
});

/**
 * A coluna `conteudo` é JSON no MySQL, que regrava as chaves em ordem própria (tamanho, depois
 * binário). A ordem das chaves não é contrato; o conteúdo e o tipo de cada valor são: ordena as
 * chaves dos dois lados (recursivo) e segue comparando com toBe.
 */
function medAtChaves(mixed $v): mixed
{
    if (! is_array($v)) {
        return $v;
    }
    if (! array_is_list($v)) {
        ksort($v);
    }

    return array_map('medAtChaves', $v);
}
