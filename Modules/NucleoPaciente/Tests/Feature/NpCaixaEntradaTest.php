<?php

declare(strict_types=1);
// @covers-us US-NP-008

use App\Utils\ModuleUtil;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\NucleoPaciente\Entities\Auditoria;
use Modules\NucleoPaciente\Entities\Envio;
use Modules\NucleoPaciente\Entities\Recebimento;
use Modules\NucleoPaciente\Entities\RecursoFhir;
use Modules\NucleoPaciente\Http\Controllers\DataController as Nucleo;
use Modules\NucleoPaciente\Support\Convites;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-NP-008 (ADR 0459 D2/D9/D10 PR 8): caixa de entrada do destino. Origem 98 (paciente P no Fisio),
 * destino 99. O pacote da 99 nasce pelo caminho real (portal → job, fila sync); o da 98 e o adulterado
 * são gravados direto. Cada negativo tem âncora positiva ao lado. UC-NPR-01..07 em
 * Recebimentos/Index.casos.md. ⚠️ SKIP em SQLite (trigger e FK exigem MySQL — LC-13: leia as assertions).
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['np_auditoria', 'np_convites', 'np_consentimentos', 'np_envios', 'np_recebimentos', 'np_recursos_fhir', 'fisio_patient_social'])) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    Carbon::setTestNow(Carbon::parse('2026-11-30T12:00:00Z'));
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $pacotes = [F::PACOTE, Nucleo::PACOTE];
    $GLOBALS['np_cx_pacotes'] = [$this->b98 => $pacotes, $this->b99 => $pacotes];
    $util = Mockery::mock(ModuleUtil::class)->makePartial();
    $util->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => in_array($perm, $GLOBALS['np_cx_pacotes'][(int) $biz] ?? [], true));
    app()->instance(ModuleUtil::class, $util);
    $this->u98 = $this->usuarioComPermissoes([F::PERM_ACESSO, Nucleo::PERM_RECEBIMENTO], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([Nucleo::PERM_RECEBIMENTO], $this->seededSupportClientTenant());
    $this->c99 = F::contato($this->b99, (int) $this->u99->id, 'Destino Caixa');
    $this->c98 = F::contato($this->b98, (int) $this->u98->id, 'Destino Caixa');

    // O pacote da 99, pelo caminho real: a 99 convida, P autoriza no portal da 98, o job envia.
    $p = F::paciente($this->b98, $this->u98->id);
    F::checkin($p, null, '2026-11-25', [], 4);
    [, $codigo] = app(Convites::class)->gerar($this->b99, (int) $this->u99->id);
    $this->postJson('/fisio/p/'.F::portalPronto($this, $p).'/envio', ['codigo' => $codigo, 'finalidade' => 'cuidado',
        'tipos' => ['Observation'], 'validade' => 'uma_vez', 'aceito' => true])->assertCreated();
    // SUPERADMIN: verificação sem sessão — o recebimento que o job gravou na 99.
    $this->r99 = Recebimento::withoutGlobalScopes()->where('business_id', $this->b99)->sole();
    $this->r98 = npCxDireto($this->b98, $this->b99, (int) $this->u98->id, false);
});

afterEach(fn () => Carbon::setTestNow());

/** Recebimento gravado direto no destino; `$adulterado` = sha256 de outro texto. */
function npCxDireto(int $destino, int $origem, int $userId, bool $adulterado): Recebimento
{
    [$convite] = app(Convites::class)->gerar($destino, $userId);
    $pacote = (string) json_encode(['resourceType' => 'Bundle', 'type' => 'collection', 'entry' => [
        ['resource' => ['resourceType' => 'Patient', 'id' => 'p-'.uniqid(), 'name' => [['text' => 'Pessoa Direta']]]]]]);

    // SUPERADMIN: fixture de teste gravando no destino sem sessão.
    return Recebimento::withoutGlobalScopes()->create(['business_id' => $destino, 'envio_uuid' => (string) Str::uuid(),
        'business_origem_id' => $origem, 'convite_id' => $convite->id, 'pacote' => $pacote,
        'sha256' => hash('sha256', $adulterado ? $pacote.' ' : $pacote), 'tipos' => ['Patient']]);
}

function npCxComo($t, $user, int $biz)
{
    return $t->actingAs($user)->withSession(['user.business_id' => $biz]);
}

/** Linhas de np_recursos_fhir de uma empresa (sem sessão). */
function npCxRecursos(int $biz): int
{
    return DB::table('np_recursos_fhir')->where('business_id', $biz)->count();
}

it('US-NP-008 · UC-NPR-01: sem login 302, pacote desligado 404, sem permissão 403; com tudo, abre a caixa', function () {
    $this->get('/nucleo-paciente/recebimentos')->assertRedirect('/login');

    $sem = $this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededSupportClientTenant());
    npCxComo($this, $sem, $this->b99)->get('/nucleo-paciente/recebimentos')->assertForbidden();
    npCxComo($this, $sem, $this->b99)->post("/nucleo-paciente/recebimentos/{$this->r99->id}/recusar")->assertForbidden();

    npCxComo($this, $this->u99, $this->b99)->get('/nucleo-paciente/recebimentos')->assertOk(); // âncora
    $GLOBALS['np_cx_pacotes'][$this->b99] = [F::PACOTE];
    npCxComo($this, $this->u99, $this->b99)->get('/nucleo-paciente/recebimentos')->assertNotFound();
    npCxComo($this, $this->u99, $this->b99)->post("/nucleo-paciente/recebimentos/{$this->r99->id}/aceitar", ['paciente_id' => $this->c99])->assertNotFound();
    expect($this->r99->refresh()->situacao)->toBe('pendente');
});

it('US-NP-008 · UC-NPR-02: a caixa lista só os pendentes da própria empresa, com a origem e sem o pacote', function () {
    $lista = F::props($this, $this->u99, '/nucleo-paciente/recebimentos', 'NucleoPaciente/Recebimentos/Index', 'recebimentos');

    expect($lista)->toHaveCount(1)
        ->and($lista[0]['id'])->toBe((int) $this->r99->id)
        ->and($lista[0]['origem'])->toBe((string) DB::table('business')->where('id', $this->b98)->value('name'))
        ->and($lista[0]['tipos'])->toEqual(['Patient', 'Observation'])
        ->and($lista[0])->not->toHaveKey('pacote')
        ->and(collect($lista)->pluck('id')->all())->not->toContain((int) $this->r98->id);

    $lista98 = F::props($this, $this->u98, '/nucleo-paciente/recebimentos', 'NucleoPaciente/Recebimentos/Index', 'recebimentos');
    expect(collect($lista98)->pluck('id')->all())->toEqual([(int) $this->r98->id]); // âncora: a 98 vê o seu
});

it('US-NP-008 · UC-NPR-03: a 99 não aceita nem recusa o pacote da 98 (404) e aceita o seu', function () {
    npCxComo($this, $this->u99, $this->b99)->post("/nucleo-paciente/recebimentos/{$this->r98->id}/aceitar", ['paciente_id' => $this->c99])->assertNotFound();
    npCxComo($this, $this->u99, $this->b99)->post("/nucleo-paciente/recebimentos/{$this->r98->id}/recusar")->assertNotFound();
    expect($this->r98->refresh()->situacao)->toBe('pendente')->and(npCxRecursos($this->b98))->toBe(0)->and(npCxRecursos($this->b99))->toBe(0);

    npCxComo($this, $this->u99, $this->b99)->post("/nucleo-paciente/recebimentos/{$this->r99->id}/aceitar", ['paciente_id' => $this->c99])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($this->r99->refresh()->situacao)->toBe('aceito')->and(npCxRecursos($this->b99))->toBeGreaterThan(0);
});

it('US-NP-008 · UC-NPR-04: paciente local de outra empresa = 404 e nada muda; a busca só traz contatos da própria empresa', function () {
    npCxComo($this, $this->u99, $this->b99)->post("/nucleo-paciente/recebimentos/{$this->r99->id}/aceitar", ['paciente_id' => $this->c98])->assertNotFound();
    expect($this->r99->refresh()->situacao)->toBe('pendente')->and(npCxRecursos($this->b99))->toBe(0);

    $achados = npCxComo($this, $this->u99, $this->b99)->getJson('/nucleo-paciente/recebimentos/pacientes?q=Destino Caixa')->assertOk()->json('pacientes');
    expect(array_column($achados, 'id'))->toEqual([$this->c99])->and(array_keys($achados[0]))->toEqual(['id', 'nome']);
});

it('US-NP-008 · UC-NPR-05: aceito materializa cada recurso + Provenance, com o sha256 igual ao do envio', function () {
    npCxComo($this, $this->u99, $this->b99)->post("/nucleo-paciente/recebimentos/{$this->r99->id}/aceitar", ['paciente_id' => $this->c99])->assertRedirect();

    // SUPERADMIN: verificação das duas pontas sem sessão.
    $envio = Envio::withoutGlobalScopes()->where('business_id', $this->b98)->sole();
    $recursos = RecursoFhir::withoutGlobalScopes()->where('business_id', $this->b99)->orderBy('id')->get();
    $r = $this->r99->refresh();
    expect($r->situacao)->toBe('aceito')->and((int) $r->paciente_id)->toBe($this->c99)->and((int) $r->decidido_por)->toBe((int) $this->u99->id)
        ->and($recursos->pluck('resource_type')->all())->toEqual(['Patient', 'Observation', 'Provenance'])
        ->and($recursos->pluck('pacote_sha256')->unique()->all())->toEqual([$envio->sha256])
        ->and($r->sha256)->toBe($envio->sha256)
        ->and($recursos->pluck('paciente_id')->map(fn ($v) => (int) $v)->unique()->all())->toEqual([$this->c99])
        ->and($recursos->pluck('origem_envio_uuid')->unique()->all())->toEqual([$envio->envio_uuid]);

    $prov = json_decode($recursos->last()->recurso, true);
    expect($prov['target'])->toHaveCount(2)
        ->and($prov['entity'][0]['what']['identifier']['value'])->toBe($envio->envio_uuid)
        ->and($prov['entity'][0]['what']['display'])->toBe('sha256:'.$envio->sha256);
    // SUPERADMIN: auditoria do destino sem sessão.
    expect(Auditoria::withoutGlobalScopes()->where('business_id', $this->b99)->where('evento', 'aceite')->sole()->paciente_id)->toEqual($this->c99);

    npCxComo($this, $this->u99, $this->b99)->post("/nucleo-paciente/recebimentos/{$this->r99->id}/aceitar", ['paciente_id' => $this->c99])->assertStatus(409);
    $um = $recursos->first();
    expect(fn () => $um->forceFill(['recurso' => '{}'])->save())->toThrow(LogicException::class)
        ->and(fn () => DB::table('np_recursos_fhir')->where('id', $um->id)->update(['recurso' => '{}']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('np_recursos_fhir')->where('id', $um->id)->delete())->toThrow(QueryException::class);
});

it('US-NP-008 · UC-NPR-06: recusado não materializa nada e não aceita depois', function () {
    npCxComo($this, $this->u99, $this->b99)->post("/nucleo-paciente/recebimentos/{$this->r99->id}/recusar")->assertRedirect();

    expect($this->r99->refresh()->situacao)->toBe('recusado')->and($this->r99->paciente_id)->toBeNull()->and(npCxRecursos($this->b99))->toBe(0);
    // SUPERADMIN: auditoria do destino sem sessão.
    expect(Auditoria::withoutGlobalScopes()->where('business_id', $this->b99)->where('evento', 'recusa')->sole()->detalhes['motivo'])->toBe('usuario');
    npCxComo($this, $this->u99, $this->b99)->post("/nucleo-paciente/recebimentos/{$this->r99->id}/aceitar", ['paciente_id' => $this->c99])->assertStatus(409);
    expect(npCxRecursos($this->b99))->toBe(0);
});

it('US-NP-008 · UC-NPR-07: pacote adulterado é recusado com auditoria e não materializa', function () {
    $ruim = npCxDireto($this->b99, $this->b98, (int) $this->u99->id, true);

    npCxComo($this, $this->u99, $this->b99)->post("/nucleo-paciente/recebimentos/{$ruim->id}/aceitar", ['paciente_id' => $this->c99])
        ->assertRedirect()->assertSessionHasErrors('pacote');
    expect($ruim->refresh()->situacao)->toBe('recusado')->and(npCxRecursos($this->b99))->toBe(0);
    // SUPERADMIN: auditoria do destino sem sessão.
    $aud = Auditoria::withoutGlobalScopes()->where('business_id', $this->b99)->where('evento', 'recusa')->sole();
    expect($aud->detalhes['motivo'])->toBe('pacote_adulterado')->and((int) $aud->referencia_id)->toBe((int) $ruim->id);

    npCxComo($this, $this->u99, $this->b99)->post("/nucleo-paciente/recebimentos/{$this->r99->id}/aceitar", ['paciente_id' => $this->c99])
        ->assertSessionHasNoErrors(); // âncora: o íntegro passa
    expect($this->r99->refresh()->situacao)->toBe('aceito');
});

it('UC-NPR-08 · "Históricos recebidos" está no menu da SAÚDE só com o pacote e a permissão', function () {
    $hrefs = function (): array {
        \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
        (new Nucleo())->modifyAdminMenu();

        return collect((new \App\Services\LegacyMenuAdapter())->build())
            ->mapWithKeys(fn ($i) => [(string) ($i['label'] ?? '') => [(string) parse_url((string) ($i['href'] ?? ''), PHP_URL_PATH), $i['group'] ?? null]])
            ->all();
    };

    $this->actingAs($this->u99);
    session(['user.business_id' => $this->b99]);
    expect($hrefs()['Históricos recebidos'] ?? null)->toBe(['/nucleo-paciente/recebimentos', 'saude']);

    $GLOBALS['np_cx_pacotes'][$this->b99] = [];
    expect($hrefs())->not->toHaveKey('Históricos recebidos');

    $GLOBALS['np_cx_pacotes'][$this->b99] = [Nucleo::PACOTE];
    $this->actingAs($this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededSupportClientTenant()));
    expect($hrefs())->not->toHaveKey('Históricos recebidos');
});
