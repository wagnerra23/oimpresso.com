<?php

declare(strict_types=1);
// @covers-us US-MED-001
// @covers-us US-MED-003
// @covers-us US-MED-005
// Cobre UC-MEDP-01..08 (resources/js/Pages/Medicina/Prontuario.casos.md).

use App\Contracts\Prontuario\ForneceAvaliacaoAssinada;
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
use Modules\Medicina\Entities\Acesso;
use Modules\Medicina\Entities\Alergia;
use Modules\Medicina\Entities\Escore;
use Modules\Medicina\Entities\Medicamento;
use Modules\Medicina\Entities\Medico;
use Modules\Medicina\Entities\Registro;
use Modules\Medicina\Services\MedicinaAcesso as M;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Prontuário médico de um paciente da linha de cuidado (US-MED-001/003/005 · ADR 0461 D4/D8).
 * Só o médico da equipe com CRM escreve; nota de psiquiatria só para médico; nada se apaga;
 * escore calculado, nunca diagnóstico; WPI/SSS só da avaliação assinada no DiagnosticoFibro.
 * Isolamento 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite: leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('med_registros') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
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
    // Médico com CRM que vê a carteira mas NÃO está na equipe deste plano como médico.
    $this->medicoFora = $this->usuarioComPermissoes(array_merge($acesso, ['linhacuidado.carteira']), $this->seededTenant());
    // Direção técnica: lê o prontuário (medicina.ler) sem ser médico.
    $this->leitor = $this->usuarioComPermissoes(array_merge($acesso, [M::PERMISSAO_LER, 'linhacuidado.carteira']), $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes(array_merge($acesso, ['linhacuidado.carteira', M::PERMISSAO_LER]), $this->seededSupportClientTenant());

    $this->pac = F::paciente($this->b98, (int) $this->medico->id);
    // SUPERADMIN: fixture grava na empresa 98; o alcance é provado nos asserts.
    $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $this->b98, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);
    // SUPERADMIN: idem.
    $this->plano = Plano::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $this->pac->id,
        'titulo' => 'Plano Fixture', 'situacao' => 'ativo', 'inicio' => now()->subWeeks(2)->toDateString(),
    ]);
    medProMembro($this->b98, $this->plano->id, (int) $this->medico->id, 'medico', 'CRM');
    medProMembro($this->b98, $this->plano->id, (int) $this->fisio->id, 'fisioterapeuta', 'CREFITO');

    $this->perfil = medProPerfil($this->b98, (int) $this->medico->id);
    medProPerfil($this->b98, (int) $this->medicoFora->id, 'psiquiatria');
});

function medProComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

function medProMembro(int $biz, int $planoId, int $userId, string $papel, string $conselho): Membro
{
    // SUPERADMIN: fixture grava na empresa do teste.
    return Membro::withoutGlobalScopes()->create([
        'business_id' => $biz, 'plano_id' => $planoId, 'tipo' => 'profissional', 'papel' => $papel, 'user_id' => $userId,
        'conselho' => $conselho, 'registro' => (string) random_int(1000, 99999), 'uf' => 'SC', 'entrou_em' => now()->toDateString(),
    ]);
}

function medProPerfil(int $biz, int $userId, string $esp = 'reumatologia'): Medico
{
    // SUPERADMIN: fixture grava na empresa do teste.
    return Medico::withoutGlobalScopes()->create([
        'business_id' => $biz, 'user_id' => $userId, 'crm_numero' => (string) random_int(10000, 99999), 'crm_uf' => 'SC', 'especialidade' => $esp,
    ]);
}

function medProUrl(Plano $p, string $resto = ''): string
{
    return "/medicina/planos/{$p->id}{$resto}";
}

/** @return array<string, mixed> props da tela do prontuário */
function medProProps($t, Plano $p): array
{
    $props = null;
    $t->get(medProUrl($p))->assertOk()->assertInertia(function (AssertableInertia $pg) use (&$props) {
        $pg->component('Medicina/Prontuario');
        $props = $pg->toArray()['props'];
    });

    return $props;
}

it('UC-MEDP-01 · o médico da equipe registra a consulta SOAP com CID-10; CID inválido e SOAP vazio são recusados', function () {
    medProComo($this, $this->medico);
    $this->from(medProUrl($this->plano))->post(medProUrl($this->plano, '/registros'), [
        'subjetivo' => 'Dor difusa há 6 meses', 'avaliacao' => 'Quadro compatível, a confirmar', 'conduta' => 'Exercício e sono',
        'cid_principal' => ' m79.7 ', 'cids_secundarios' => ['g47.0'],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $r = Registro::query()->where('paciente_id', $this->pac->id)->firstOrFail();
    expect($r->cid_principal)->toBe('M79.7')
        ->and($r->cids_secundarios)->toBe(['G47.0'])
        ->and((int) $r->business_id)->toBe($this->b98)
        ->and($r->medico_id)->toBe($this->perfil->id)
        ->and($r->guardar_ate->toDateString())->toBe(now()->addYears(20)->toDateString());

    $this->from(medProUrl($this->plano))->post(medProUrl($this->plano, '/registros'), ['avaliacao' => 'X', 'cid_principal' => 'FIBRO'])
        ->assertSessionHasErrors('cid_principal');
    $this->from(medProUrl($this->plano))->post(medProUrl($this->plano, '/registros'), ['cid_principal' => 'M79.7'])
        ->assertSessionHasErrors('subjetivo');
    expect(Registro::query()->where('paciente_id', $this->pac->id)->count())->toBe(1);

    $props = medProProps($this, $this->plano);
    expect($props['registros'][0]['cid_principal'])->toBe('M79.7')
        ->and($props['registros'][0]['cid_rotulo'])->toBe('Fibromialgia')
        ->and($props['cid_favoritos'][0]['codigo'])->toBe('M79.7')
        ->and($props['permissoes']['escrever'])->toBeTrue();
});

it('UC-MEDP-02 · corrigir é adendo: a consulta original não muda e o adendo aparece sob ela', function () {
    medProComo($this, $this->medico);
    $this->post(medProUrl($this->plano, '/registros'), ['avaliacao' => 'Original'])->assertRedirect();
    $r = Registro::query()->where('paciente_id', $this->pac->id)->firstOrFail();
    $this->from(medProUrl($this->plano))->post(medProUrl($this->plano, "/registros/{$r->id}/adendo"), ['adendo' => 'Corrige a dose informada'])
        ->assertSessionHasNoErrors();
    $this->from(medProUrl($this->plano))->post(medProUrl($this->plano, "/registros/{$r->id}/adendo"), ['adendo' => ''])
        ->assertSessionHasErrors('adendo');

    expect($r->fresh()->avaliacao)->toBe('Original');
    $props = medProProps($this, $this->plano);
    expect($props['registros'])->toHaveCount(1)
        ->and($props['registros'][0]['adendos'][0]['texto'])->toBe('Corrige a dose informada');
});

it('UC-MEDP-03 · só o médico da equipe com CRM escreve: fisio, médico fora do papel e a 99 não', function () {
    $soap = ['avaliacao' => 'Tentativa'];
    // Fisioterapeuta da equipe: nem lê o prontuário médico.
    medProComo($this, $this->fisio);
    $this->get(medProUrl($this->plano))->assertForbidden();
    $this->post(medProUrl($this->plano, '/registros'), $soap)->assertForbidden();
    // Médico com CRM que vê a carteira, mas não está na equipe como médico: lê, não escreve.
    medProComo($this, $this->medicoFora);
    expect(medProProps($this, $this->plano)['permissoes']['escrever'])->toBeFalse();
    $this->post(medProUrl($this->plano, '/registros'), $soap)->assertForbidden();
    $this->post(medProUrl($this->plano, '/alergias'), ['substancia' => 'X', 'gravidade' => 'leve'])->assertForbidden();
    // Médico da equipe com o perfil desativado: deixa de escrever.
    $this->perfil->update(['ativo' => false]);
    medProComo($this, $this->medico);
    $this->post(medProUrl($this->plano, '/registros'), $soap)->assertForbidden();
    // Outra empresa: o plano não existe para ela.
    medProComo($this, $this->u99);
    $this->get(medProUrl($this->plano))->assertNotFound();
    $this->post(medProUrl($this->plano, '/registros'), $soap)->assertNotFound();
    expect(Registro::withoutGlobalScopes()->where('paciente_id', $this->pac->id)->count())->toBe(0); // SUPERADMIN: conta tudo.
});

it('UC-MEDP-04 · nota de psiquiatria e o item de atenção do PHQ-9 só aparecem para médico', function () {
    medProComo($this, $this->medico);
    $this->post(medProUrl($this->plano, '/registros'), ['avaliacao' => 'Nota clínica'])->assertRedirect();
    $this->post(medProUrl($this->plano, '/registros'), ['avaliacao' => 'Nota de psiquiatria', 'psiquiatria' => true])->assertRedirect();
    $psi = Registro::query()->where('psiquiatria', true)->firstOrFail();
    $this->post(medProUrl($this->plano, "/registros/{$psi->id}/adendo"), ['adendo' => 'Adendo da psiquiatria'])->assertRedirect();
    $this->post(medProUrl($this->plano, '/escores'), ['instrumento' => 'phq9', 'respostas' => [0, 0, 0, 0, 0, 0, 0, 0, 2]])->assertRedirect();

    $doMedico = medProProps($this, $this->plano);
    expect(collect($doMedico['registros'])->pluck('avaliacao')->all())->toContain('Nota de psiquiatria')
        ->and($doMedico['escores'][0]['atencao'])->toBeTrue();
    // O adendo herda o sigilo.
    expect(Registro::query()->where('tipo', 'adendo')->value('psiquiatria'))->toBeTrue();

    // Outro médico (psiquiatra com CRM) também lê.
    medProComo($this, $this->medicoFora);
    expect(collect(medProProps($this, $this->plano)['registros'])->pluck('avaliacao')->all())->toContain('Nota de psiquiatria');

    // Direção técnica com medicina.ler: vê o prontuário, não a nota de psiquiatria nem o adendo dela.
    medProComo($this, $this->leitor);
    $doLeitor = medProProps($this, $this->plano);
    expect(collect($doLeitor['registros'])->pluck('avaliacao')->all())->toBe(['Nota clínica'])
        ->and($doLeitor['permissoes']['ler_psiquiatria'])->toBeFalse()
        ->and($doLeitor['permissoes']['escrever'])->toBeFalse()
        ->and($doLeitor['escores'][0]['atencao'])->toBeFalse()
        ->and(json_encode($doLeitor))->not->toContain('Adendo da psiquiatria');
});

it('UC-MEDP-05 · alergias e medicamentos em uso: incluir, inativar e suspender; nada se apaga', function () {
    medProComo($this, $this->medico);
    $this->post(medProUrl($this->plano, '/alergias'), ['substancia' => 'Dipirona', 'reacao' => 'urticária', 'gravidade' => 'moderada'])->assertSessionHasNoErrors();
    $this->from(medProUrl($this->plano))->post(medProUrl($this->plano, '/alergias'), ['substancia' => 'dipirona', 'gravidade' => 'leve'])
        ->assertSessionHasErrors('substancia');
    $this->post(medProUrl($this->plano, '/medicamentos'), ['nome' => 'Medicamento Fixture', 'posologia' => '1 vez ao dia'])->assertSessionHasNoErrors();

    $a = Alergia::query()->where('paciente_id', $this->pac->id)->firstOrFail();
    $m = Medicamento::query()->where('paciente_id', $this->pac->id)->firstOrFail();
    expect($m->origem)->toBe('informado')->and($m->situacao)->toBe('em_uso');
    $this->put(medProUrl($this->plano, "/alergias/{$a->id}"), ['situacao' => 'inativa'])->assertSessionHasNoErrors();
    $this->put(medProUrl($this->plano, "/medicamentos/{$m->id}"), ['situacao' => 'suspenso'])->assertSessionHasNoErrors();
    expect($a->fresh()->situacao)->toBe('inativa')->and($a->fresh()->inativada_em)->not->toBeNull()
        ->and($m->fresh()->situacao)->toBe('suspenso');

    $props = medProProps($this, $this->plano);
    expect($props['alergias'])->toHaveCount(1)->and($props['medicamentos'])->toHaveCount(1);
});

it('UC-MEDP-06 · escore calculado pelo servidor; respostas incompletas ou fora da escala recusadas', function () {
    medProComo($this, $this->medico);
    // O front manda a prévia; o servidor recalcula: 1+1+1+1+1+1+1 = 7.
    $this->post(medProUrl($this->plano, '/escores'), ['instrumento' => 'gad7', 'respostas' => [1, 1, 1, 1, 1, 1, 1], 'escore' => 21])
        ->assertSessionHasNoErrors();
    $e = Escore::query()->where('paciente_id', $this->pac->id)->firstOrFail();
    expect($e->escore)->toBe(7)->and($e->maximo)->toBe(21)->and((int) $e->business_id)->toBe($this->b98);

    $this->from(medProUrl($this->plano))->post(medProUrl($this->plano, '/escores'), ['instrumento' => 'isi', 'respostas' => [0, 0]])->assertSessionHasErrors('respostas');
    $this->from(medProUrl($this->plano))->post(medProUrl($this->plano, '/escores'), ['instrumento' => 'gad7', 'respostas' => [9, 0, 0, 0, 0, 0, 0]])->assertSessionHasErrors('respostas');
    $this->from(medProUrl($this->plano))->post(medProUrl($this->plano, '/escores'), ['instrumento' => 'acr2016', 'respostas' => [1]])->assertSessionHasErrors('instrumento');
    expect(Escore::query()->where('paciente_id', $this->pac->id)->count())->toBe(1);

    // A tela diz "escore calculado", nunca "diagnóstico" (RDC 657/2022).
    $tela = (string) file_get_contents(base_path('resources/js/Pages/Medicina/Prontuario.tsx'));
    expect($tela)->toContain('Escore calculado')
        ->and(mb_strtolower(preg_replace('#//.*$#m', '', $tela)))->not->toContain('diagnóstico');
});

it('UC-MEDP-07 · WPI e SSS vêm só da avaliação ASSINADA no DiagnosticoFibro, pelo contrato do núcleo', function () {
    medProComo($this, $this->medico);
    app()->offsetUnset(ForneceAvaliacaoAssinada::class);
    $semContrato = null;
    $this->get(medProUrl($this->plano))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->loadDeferredProps(function (AssertableInertia $r) use (&$semContrato) {
            $semContrato = $r->toArray()['props']['acr'];
        }));
    expect($semContrato)->toBeNull();

    $contato = (int) $this->pac->contact_id;
    $b98 = $this->b98;
    app()->instance(ForneceAvaliacaoAssinada::class, new class($b98, $contato) implements ForneceAvaliacaoAssinada {
        public function __construct(private int $biz, private int $contato) {}

        public function assinadaMaisRecente(int $businessId, int $contactId): ?array
        {
            if ($businessId !== $this->biz || $contactId !== $this->contato) {
                return null;
            }

            return [
                'criterio' => 'acr2016', 'criterio_atendido' => true, 'decisao_medico' => 'confirmado',
                'escores' => ['wpi' => 9, 'sss' => 6], 'versao_nucleo' => '1.0.0', 'assinado_em' => '2026-11-30T10:00:00-03:00',
                'medico' => ['nome' => 'Médica Fixture', 'crm_numero' => '12345', 'crm_uf' => 'SC'],
            ];
        }
    });
    // O serviço, chamado direto, já devolve só os escores (sem critério nem decisão).
    expect(app(\Modules\Medicina\Services\PacienteDoPlano::class)->contatoId((int) $this->pac->id))->toBe($contato);
    $direto = app(\Modules\Medicina\Services\AvaliacaoAcrAssinada::class)->maisRecente($this->b98, (int) $this->pac->id);
    expect($direto)->toBe(['wpi' => 9, 'sss' => 6, 'assinado_em' => '2026-11-30T10:00:00-03:00', 'medico' => 'Médica Fixture · CRM 12345/SC']);

    // A tela pede a avaliação como prop DEFERIDA `acr`: não vem no primeiro carregamento.
    $this->get(medProUrl($this->plano))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('Medicina/Prontuario')->missing('acr'));
    // O critério e a decisão ficam no módulo dono: não saem para o Medicina.
    expect(array_keys($direto))->not->toContain('criterio_atendido')->not->toContain('decisao_medico');
    // Outra empresa ou outro paciente: o contrato não devolve nada.
    expect(app(\Modules\Medicina\Services\AvaliacaoAcrAssinada::class)->maisRecente($this->b99, (int) $this->pac->id))->toBeNull();
});

it('UC-MEDP-08 · abrir e escrever no prontuário ficam no log, sem conteúdo clínico', function () {
    medProComo($this, $this->medico);
    $this->get(medProUrl($this->plano))->assertOk();
    $this->post(medProUrl($this->plano, '/registros'), ['avaliacao' => 'Conteúdo sigiloso'])->assertRedirect();
    medProComo($this, $this->leitor);
    $this->get(medProUrl($this->plano))->assertOk();

    $log = Acesso::query()->where('paciente_id', $this->pac->id)->orderBy('id')->get();
    expect($log->pluck('acao')->all())->toBe(['prontuario_visto', 'registro_criado', 'prontuario_visto'])
        ->and($log->pluck('user_id')->all())->toBe([(int) $this->medico->id, (int) $this->medico->id, (int) $this->leitor->id])
        ->and(json_encode($log->pluck('detalhes')))->not->toContain('Conteúdo sigiloso');
});
