<?php

declare(strict_types=1);
// @covers-us US-LC-001
// @covers-us US-LC-005
// Cobre UC-DOS-01..05 (resources/js/Pages/LinhaCuidado/Dossie.casos.md) · lote N3 da ADR 0466.

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Entities\DocumentoPaciente;
use Modules\Fisio\Entities\MedicamentoPaciente;
use Modules\Fisio\Entities\TranscricaoDocumento;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\Acesso;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as A;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Dossiê do paciente (ADR 0466 lote N3 · ADR 0467 D1). Isolamento 98 × 99 (ADR 0358) e dentro da
 * empresa (fora da equipe e sem a carteira = 404). Os documentos, remédios e transcrições são
 * gravados pelos Models do Fisio (estado inicial); o que o teste mede — categorias, grupos e
 * pendências — sai do código sob teste. ⚠️ SKIP em SQLite: leia assertions (LC-13).
 */
beforeEach(function () {
    $tabelas = ['lc_planos', 'fisio_patients', 'fisio_patient_documents', 'fisio_patient_medications', 'fisio_document_transcriptions'];
    if (DB::connection()->getDriverName() === 'sqlite' || collect($tabelas)->contains(fn ($t) => ! Schema::hasTable($t))) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/LinhaCuidado e do Modules/Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === A::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    $this->gestor = $this->usuarioComPermissoes([A::PERMISSAO, A::PERMISSAO_EDITAR, A::PERMISSAO_CARTEIRA], $this->seededTenant());
    $this->prof = $this->usuarioComPermissoes([A::PERMISSAO], $this->seededTenant());
    $this->fora = $this->usuarioComPermissoes([A::PERMISSAO], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([A::PERMISSAO, A::PERMISSAO_EDITAR, A::PERMISSAO_CARTEIRA], $this->seededSupportClientTenant());

    $this->pac = F::paciente($this->b98, (int) $this->gestor->id, ['condition_flags' => ['osteoporose']]);
    $this->pac99 = F::paciente($this->b99, (int) $this->u99->id);
    // SUPERADMIN: fixture grava nas empresas do teste; o alcance é provado nos asserts.
    $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $this->b98, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);
    // SUPERADMIN: idem.
    $this->plano = Plano::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $this->pac->id,
        'titulo' => 'Plano Fixture', 'situacao' => 'ativo', 'inicio' => now()->subMonths(2)->toDateString(),
    ]);
    // SUPERADMIN: idem — o profissional entra só na equipe deste plano.
    Membro::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'plano_id' => $this->plano->id, 'tipo' => 'profissional', 'papel' => 'fisioterapeuta',
        'user_id' => $this->prof->id, 'conselho' => 'CREFITO', 'registro' => '1234-F', 'uf' => 'SC', 'entrou_em' => now()->toDateString(),
    ]);
});

function dosComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

/** @return array<string, mixed> props da página */
function dosProps($t, int $pacienteId): array
{
    $props = null;
    $t->get("/linha-cuidado/pacientes/{$pacienteId}")->assertOk()->assertInertia(function (AssertableInertia $p) use (&$props) {
        $p->component('LinhaCuidado/Dossie');
        $props = $p->toArray()['props'];
    });
    expect($props)->toBeArray();

    return $props;
}

function dosDocumento(int $biz, int $pacienteId, int $autor, string $tipo, string $data, array $extra = []): DocumentoPaciente
{
    // SUPERADMIN: fixture grava o documento na empresa do paciente.
    return DocumentoPaciente::withoutGlobalScopes()->create(array_merge([
        'business_id' => $biz, 'patient_id' => $pacienteId, 'kind' => $tipo, 'document_date' => $data,
        'origin' => 'clinica', 'status' => 'prontuario', 'created_by' => $autor,
    ], $extra));
}

function dosRemedio(int $biz, int $pacienteId, int $autor, string $nome, array $extra = []): MedicamentoPaciente
{
    // SUPERADMIN: fixture grava o remédio na empresa do paciente.
    return MedicamentoPaciente::withoutGlobalScopes()->create(array_merge([
        'business_id' => $biz, 'patient_id' => $pacienteId, 'name' => $nome, 'source' => 'manual', 'created_by' => $autor,
    ], $extra));
}

it('UC-DOS-01 · abre com 200, as props do desenho e a IA desligada; abrir fica no log do plano', function () {
    dosComo($this, $this->gestor);
    $p = dosProps($this, (int) $this->pac->id);

    expect($p['paciente']['id'])->toBe((int) $this->pac->id)
        ->and($p['paciente']['alertas'])->toBe(['osteoporose'])
        ->and($p['plano']['id'])->toBe((int) $this->plano->id)
        ->and($p['plano']['inicio'])->toBe($this->plano->inicio->toDateString())
        ->and(array_column($p['plano']['equipe'], 'papel'))->toBe(['Fisioterapeuta'])
        ->and($p['ia'])->toBe(['liberada' => false, 'motivo' => 'Disponível no modo pesquisa (ADR 0467)'])
        ->and(array_column($p['categorias'], 'chave'))->toBe(['imagem', 'laboratorio', 'laudos', 'receitas', 'outros'])
        ->and(array_keys($p['remedios']))->toBe(['em_uso', 'suspensos', 'historico'])
        ->and($p['direitos'])->toBeNull();

    expect(Acesso::query()->where('plano_id', $this->plano->id)->pluck('acao')->all())->toContain('dossie_visto');
});

it('UC-DOS-02 · outra empresa e fora da equipe dão 404; sem a permissão, 403', function () {
    dosComo($this, $this->u99);
    $this->get("/linha-cuidado/pacientes/{$this->pac->id}")->assertNotFound();
    // Controle: a 99 abre o paciente dela (sem plano → plano nulo).
    expect(dosProps($this, (int) $this->pac99->id)['plano'])->toBeNull();

    dosComo($this, $this->fora);
    $this->get("/linha-cuidado/pacientes/{$this->pac->id}")->assertNotFound();

    dosComo($this, $this->prof);
    expect(dosProps($this, (int) $this->pac->id)['paciente']['id'])->toBe((int) $this->pac->id);

    dosComo($this, $this->usuarioComPermissoes([], $this->seededTenant()));
    $this->get("/linha-cuidado/pacientes/{$this->pac->id}")->assertForbidden();
});

it('UC-DOS-03 · o que fazer agora conta as transcrições pendentes e o CPF faltando', function () {
    $autor = (int) $this->gestor->id;
    $receita = dosDocumento($this->b98, (int) $this->pac->id, $autor, 'receita', now()->subDays(3)->toDateString());
    $exame = dosDocumento($this->b98, (int) $this->pac->id, $autor, 'exame_laboratorial', now()->subDays(2)->toDateString());
    foreach ([[$receita, 'pendente'], [$exame, 'pendente'], [$exame, 'conferida']] as [$doc, $status]) {
        // SUPERADMIN: fixture grava a transcrição na empresa do documento.
        TranscricaoDocumento::withoutGlobalScopes()->create([
            'business_id' => $this->b98, 'document_id' => $doc->id, 'status' => $status, 'suggested' => ['nome' => 'X'], 'requested_by' => $autor,
        ]);
    }
    // Transcrição pendente de paciente da 99 não conta.
    $doc99 = dosDocumento($this->b99, (int) $this->pac99->id, (int) $this->u99->id, 'receita', now()->toDateString());
    // SUPERADMIN: idem, na 99.
    TranscricaoDocumento::withoutGlobalScopes()->create([
        'business_id' => $this->b99, 'document_id' => $doc99->id, 'status' => 'pendente', 'suggested' => ['nome' => 'Y'], 'requested_by' => (int) $this->u99->id,
    ]);

    dosComo($this, $this->gestor);
    $agora = collect(dosProps($this, (int) $this->pac->id)['agora'])->keyBy('chave');

    expect($agora->get('transcricoes')['total'])->toBe(2)
        ->and($agora->get('transcricoes')['titulo'])->toBe('2 receitas para conferir')
        ->and($agora->get('transcricoes')['href'])->toBe("/fisio/pacientes/{$this->pac->id}/documentos")
        ->and($agora->has('cpf'))->toBeTrue();
});

it('UC-DOS-04 · documentos separados por categoria, como manual e com o link do Fisio', function () {
    $autor = (int) $this->gestor->id;
    $pid = (int) $this->pac->id;
    dosDocumento($this->b98, $pid, $autor, 'exame_laboratorial', '2023-12-04');
    dosDocumento($this->b98, $pid, $autor, 'exame_laboratorial', '2023-12-05');
    dosDocumento($this->b98, $pid, $autor, 'laudo_medico', '2024-01-10');
    dosDocumento($this->b98, $pid, $autor, 'atestado', '2024-02-01');
    dosDocumento($this->b98, $pid, $autor, 'receita', '2024-03-01');
    dosDocumento($this->b98, $pid, $autor, 'exame_imagem', '2024-03-02', ['removed_at' => now(), 'removed_by' => $autor, 'removed_reason' => 'duplicado']);

    dosComo($this, $this->gestor);
    $p = dosProps($this, $pid);
    $cat = collect($p['categorias'])->pluck('total', 'chave')->all();

    expect($cat)->toBe(['imagem' => 0, 'laboratorio' => 2, 'laudos' => 2, 'receitas' => 1, 'outros' => 0])
        ->and(count($p['documentos']))->toBe(5)
        ->and(collect($p['documentos'])->pluck('origem')->unique()->values()->all())->toBe(['manual'])
        ->and(collect($p['documentos'])->every(fn ($d) => $d['url'] === "/fisio/documentos/{$d['id']}/arquivo"))->toBeTrue()
        ->and(collect($p['documentos'])->where('categoria', 'laboratorio')->pluck('mes')->unique()->values()->all())->toBe(['2023-12']);
});

it('UC-DOS-05 · remédio tirado da lista vai para Histórico; suspenso ou encerrado, para Suspensos', function () {
    $autor = (int) $this->gestor->id;
    $pid = (int) $this->pac->id;
    dosRemedio($this->b98, $pid, $autor, 'Pregabalina', ['dose' => '75 mg', 'confirmed_by' => $autor, 'confirmed_at' => now()]);
    dosRemedio($this->b98, $pid, $autor, 'Amitriptilina', ['frequency' => 'SUSPENSO pelo médico']);
    dosRemedio($this->b98, $pid, $autor, 'Ciclobenzaprina', ['started_on' => now()->subMonths(3)->toDateString(), 'ended_on' => now()->subMonth()->toDateString()]);
    dosRemedio($this->b98, $pid, $autor, 'Dipirona', ['removed_at' => now(), 'removed_by' => $autor, 'removed_reason' => 'lançado no paciente errado']);

    dosComo($this, $this->gestor);
    $r = dosProps($this, $pid)['remedios'];

    expect(array_column($r['em_uso'], 'nome'))->toBe(['Pregabalina'])
        ->and($r['em_uso'][0]['origem'])->toBe('equipe')
        ->and(array_column($r['suspensos'], 'nome'))->toEqualCanonicalizing(['Amitriptilina', 'Ciclobenzaprina'])
        ->and(array_column($r['historico'], 'nome'))->toBe(['Dipirona'])
        ->and($r['historico'][0]['motivo'])->toBe('lançado no paciente errado');
});
