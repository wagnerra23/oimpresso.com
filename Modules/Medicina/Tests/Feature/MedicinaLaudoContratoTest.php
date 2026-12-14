<?php

declare(strict_types=1);
// @covers-us US-MED-004
// Cobre UC-MEDP-11..13 (resources/js/Pages/Medicina/Prontuario.casos.md).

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
use Modules\Medicina\Services\SecaoMedicaDoLaudo;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Laudo médico da Lei 15.176 assinado com ICP-Brasil e lido pelo laudo conjunto (US-MED-004 ·
 * ADR 0461 D7 · ADR 0472). Isolamento 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite: leia assertions (LC-13).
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

function medLaudoComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

function medLaudoDados(array $extra = []): array
{
    return array_merge(['cid_principal' => 'M79.7', 'criterios' => 'Critérios clínicos descritos pelo médico.', 'limitacoes' => 'Limitação para esforço repetitivo.'], $extra);
}

it('UC-MEDP-11 · o médico da equipe emite o laudo com CID, critérios, foto dos escores e limitações; não se altera; fisio 403 e 99 404', function () {
    medLaudoComo($this, $this->medico);
    $this->from($this->url)->post("{$this->url}/documentos/laudo", medLaudoDados(['cid_principal' => 'XYZ']))->assertSessionHasErrors('cid_principal');
    $this->from($this->url)->post("{$this->url}/documentos/laudo", medLaudoDados(['limitacoes' => '']))->assertSessionHasErrors('limitacoes');
    $this->from($this->url)->post("{$this->url}/documentos/laudo", medLaudoDados())->assertSessionHasNoErrors();

    $d = Documento::query()->where('paciente_id', $this->pac->id)->sole();
    expect($d->tipo)->toBe('laudo')->and((int) $d->business_id)->toBe($this->b98)
        ->and($d->conteudo['cid_principal'])->toBe('M79.7')
        ->and(medLdChaves($d->conteudo['escores']))->toBe(medLdChaves([['instrumento' => 'PHQ9', 'escore' => 9, 'maximo' => 27, 'aplicado_em' => now()->toDateString()]]))
        ->and(strlen($d->codigo_verificacao))->toBe(32);
    expect(fn () => $d->update(['tipo' => 'atestado']))->toThrow(LogicException::class);
    expect(fn () => DB::table('med_documentos')->where('id', $d->id)->delete())->toThrow(Illuminate\Database\QueryException::class);
    expect(Acesso::query()->where('plano_id', $this->plano->id)->where('acao', 'documento_emitido')->exists())->toBeTrue();

    medLaudoComo($this, $this->fisio);
    $this->post("{$this->url}/documentos/laudo", medLaudoDados())->assertForbidden();
    medLaudoComo($this, $this->u99);
    $this->post("{$this->url}/documentos/laudo", medLaudoDados())->assertNotFound();
    $this->get("/assinaturas/medicina-documento/{$d->id}")->assertNotFound();
    // SUPERADMIN: a sessão agora é da 99; conta na 98 sem o escopo para provar que nada foi gravado.
    expect(Documento::withoutGlobalScopes()->where('business_id', $this->b98)->where('paciente_id', $this->pac->id)->count())->toBe(1);
});

it('UC-MEDP-12 · só o médico que emitiu assina com ICP-Brasil; o prontuário mostra o laudo assinado', function () {
    medLaudoComo($this, $this->medico);
    $this->from($this->url)->post("{$this->url}/documentos/laudo", medLaudoDados())->assertSessionHasNoErrors();
    $d = Documento::query()->where('paciente_id', $this->pac->id)->sole();
    $url = "/assinaturas/medicina-documento/{$d->id}";
    $texto = $this->get("{$url}/documento")->assertOk()->getContent();
    expect($texto)->toContain('"documento":"medicina.laudo"')->toContain($d->codigo_verificacao);

    medLaudoComo($this, $this->outroMedico);
    $this->postJson($url, ['assinatura' => AssinadorDeTeste::assinar($texto)])->assertForbidden();

    medLaudoComo($this, $this->medico);
    $this->postJson($url, ['assinatura' => AssinadorDeTeste::assinar($texto)])->assertCreated();
    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('documentos.0.tipo', 'laudo')
        ->where('documentos.0.assinatura', 'valida')
        ->where('documentos.0.meu', true));
});

it('UC-MEDP-13 · a seção do médico no laudo conjunto lê o laudo mais recente pelo contrato, sem conteúdo de outra empresa', function () {
    $secao = app(SecaoMedicaDoLaudo::class);
    expect($secao->resumo($this->b98, (int) $this->pac->id))->toBeNull();

    medLaudoComo($this, $this->medico);
    $this->from($this->url)->post("{$this->url}/documentos/laudo", medLaudoDados())->assertSessionHasNoErrors();
    $r = $secao->resumo($this->b98, (int) $this->pac->id);
    $itens = collect($r['itens'])->pluck('valor', 'rotulo');
    expect($r['titulo'])->toBe('Laudo médico')
        ->and($itens['CID-10'])->toBe('M79.7')
        ->and($itens['Escores calculados'])->toBe('PHQ9 9/27')
        ->and($itens['Limitações funcionais'])->toBe('Limitação para esforço repetitivo.');
    expect($secao->resumo($this->b99, (int) $this->pac->id))->toBeNull();
});

/**
 * A coluna `conteudo` é JSON no MySQL, que regrava as chaves em ordem própria (tamanho, depois
 * binário). A ordem das chaves não é contrato; o conteúdo e o tipo de cada valor são: ordena as
 * chaves dos dois lados (recursivo) e segue comparando com toBe.
 */
function medLdChaves(mixed $v): mixed
{
    if (! is_array($v)) {
        return $v;
    }
    if (! array_is_list($v)) {
        ksort($v);
    }

    return array_map('medLdChaves', $v);
}
