<?php

declare(strict_types=1);

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Repair\Tests\Support\JobSheetFixtures as Fx;
use Spatie\Permission\Models\Permission;
use Tests\Support\WithSeededTenant;

/**
 * Isolamento multi-tenant Tier 0 do módulo Repair (ADR 0093), empresas fictícias 98 e 99
 * (ADR 0358). Nasceu da auditoria RBAC de 2026-11-14 como 3 `->todo()`; virou caso real na
 * auditoria de 2026-12-22 (lote 2.2).
 *
 * Cada caso tem o par: controle positivo (a 98 lê ou grava o que é dela) e controle negativo
 * (a mesma sessão, com id da 99, recebe 403/404 e a linha da 99 segue igual, conferida por
 * SELECT sem global scope). Teste só com o negativo passaria verde se a sessão desse 403 em
 * tudo.
 *
 * Rotas de escrita cobertas: PUT /repair/job-sheet/{id} (editar), POST
 * /repair/job-sheet/save-parts/{id} (gravar peças) e POST /repair/producao-oficina/{id}/move
 * (mover no kanban).
 *
 * Roda em MySQL (lane `verticais-pest`); no sqlite da `modules-pest` o Fx::motivoDeSkip pula.
 *
 * @see Modules/KB/Tests/Feature/CrossTenantIsolationTest.php (modelo)
 */
uses(Tests\TestCase::class, WithSeededTenant::class);

/** Marcador dos registros deste arquivo — o banco do CT 100 PERSISTE entre runs. */
const RTI_TAG = '[rti]';

beforeEach(function () {
    if (($motivo = Fx::motivoDeSkip()) !== null) {
        $this->markTestSkipped($motivo);
    }
});

afterEach(function () {
    if (Fx::motivoDeSkip() !== null) {
        return;
    }
    DB::table('repair_job_sheets')->where('job_sheet_no', 'like', 'RTI-%')->delete();
    DB::table('repair_statuses')->where('name', 'like', '%'.RTI_TAG.'%')->delete();
    DB::table('contacts')->where('name', 'like', '%'.RTI_TAG.'%')->delete();
});

/**
 * Cenário: usuário da 98 (superadmin dentro do próprio negócio, para que nenhum outro gate
 * esconda o resultado), uma OS da 98 e uma OS da 99, cada uma com cliente e status próprios.
 *
 * @return array{user: User, os98: int, os99: int, status98: int, status99: int, contato98: int, contato99: int, biz98: int, biz99: int}
 */
function rtiCenario(): array
{
    $biz98 = (int) test()->seededTenant()->id;
    $biz99 = (int) test()->seededSupportClientTenant()->id;
    expect($biz98)->not->toBe($biz99);

    $user = Fx::usuario($biz98);
    // job_sheet.edit: o /move passa a exigi-la antes de procurar a OS (lote 1.1, #13106).
    foreach (['access_all_locations', 'job_sheet.view_all', 'job_sheet.edit'] as $perm) {
        $user->givePermissionTo(Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']));
    }
    Fx::sessao($biz98, (int) $user->id);
    // A tela de edição passa pelo Util::allModulesEnabled, que lê session('business')['enabled_modules'].
    session(['business.enabled_modules' => []]);

    $dono99 = Fx::usuario($biz99, false);
    $contato98 = Fx::cliente($biz98, (int) $user->id, 'Cliente 98 '.RTI_TAG);
    $contato99 = Fx::cliente($biz99, (int) $dono99->id, 'Cliente 99 '.RTI_TAG);
    $status98 = Fx::status($biz98, 'Recebido '.RTI_TAG);
    $status99 = Fx::status($biz99, 'Recebido '.RTI_TAG);

    $sufixo = uniqid();
    $os98 = Fx::os($biz98, $contato98, $status98, (int) $user->id, [
        'job_sheet_no' => 'RTI-98-'.$sufixo, 'serial_no' => 'SN-98', 'parts' => json_encode([]),
    ]);
    $os99 = Fx::os($biz99, $contato99, $status99, (int) $dono99->id, [
        'job_sheet_no' => 'RTI-99-'.$sufixo, 'serial_no' => 'SN-99', 'parts' => json_encode([]),
    ]);

    return compact('user', 'os98', 'os99', 'status98', 'status99', 'contato98', 'contato99', 'biz98', 'biz99');
}

/** A linha da OS como está no banco, sem global scope. */
function rtiLinha(int $id): array
{
    return (array) DB::table('repair_job_sheets')->where('id', $id)->first();
}

it('Repair · listagem da empresa 98 não traz registro da 99 (com controle positivo)', function () {
    $c = rtiCenario();
    config(['mwart.repair_job_sheet_index.enabled' => true, 'mwart.repair_job_sheet_index.business_ids' => []]);

    $response = $this->actingAs($c['user'])
        ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->get('/repair/job-sheet?draw=1&start=0&length=500');

    $response->assertOk();
    $nos = collect($response->json('data') ?? [])->pluck('job_sheet_no')->all();
    expect($nos)->toContain(rtiLinha($c['os98'])['job_sheet_no']);
    expect($nos)->not->toContain(rtiLinha($c['os99'])['job_sheet_no']);
});

it('Repair · leitura por id de registro da 99 com sessão da 98 dá 404 (com controle positivo)', function () {
    $c = rtiCenario();

    $this->actingAs($c['user'])->get("/repair/job-sheet/{$c['os98']}")->assertOk();
    $this->actingAs($c['user'])->get("/repair/job-sheet/{$c['os99']}")->assertNotFound();
});

it('Repair · editar OS da 99 com sessão da 98 dá 404 e não altera nada (com controle positivo)', function () {
    $c = rtiCenario();
    $antes = rtiLinha($c['os99']);

    // Controle positivo: a tela de edição da própria OS abre.
    $this->actingAs($c['user'])->get("/repair/job-sheet/{$c['os98']}/edit")->assertOk();

    $response = $this->actingAs($c['user'])->put("/repair/job-sheet/{$c['os99']}", [
        // Cliente e status da própria 98: com os da 99 a validação do formulário já responderia
        // 302 e o caso não mediria a busca da OS alheia.
        'contact_id' => $c['contato98'],
        'serial_no' => 'INVADIDO',
        'service_type' => 'carry_in',
        'status_id' => $c['status98'],
    ]);

    // Primeiro o dado (é o que protege a outra empresa), depois a forma da resposta.
    expect(rtiLinha($c['os99']))->toBe($antes);
    $response->assertNotFound();

    // Controle positivo da escrita: o MESMO formulário grava na OS da própria 98.
    $this->actingAs($c['user'])->put("/repair/job-sheet/{$c['os98']}", [
        'contact_id' => $c['contato98'],
        'serial_no' => 'SN-98-EDITADA',
        'service_type' => 'carry_in',
        'status_id' => $c['status98'],
    ]);
    expect(rtiLinha($c['os98'])['serial_no'])->toBe('SN-98-EDITADA');
});

it('Repair · gravar peças na OS da 99 com sessão da 98 dá 403/404 e não altera nada (com controle positivo)', function () {
    $c = rtiCenario();
    $peca = Fx::peca($c['biz98'], (int) $c['user']->id, 'Peca '.RTI_TAG);

    // Controle positivo: na própria OS a peça grava.
    $this->actingAs($c['user'])->post("/repair/job-sheet/save-parts/{$c['os98']}", [
        'parts' => [(string) $peca => ['quantity' => 1]],
    ]);
    expect(json_decode((string) rtiLinha($c['os98'])['parts'], true))->toHaveKey((string) $peca);

    $antes = rtiLinha($c['os99']);
    $response = $this->actingAs($c['user'])->post("/repair/job-sheet/save-parts/{$c['os99']}", [
        'parts' => [(string) $peca => ['quantity' => 1]],
    ]);

    // Primeiro o dado (é o que protege a outra empresa), depois a forma da resposta.
    expect(rtiLinha($c['os99']))->toBe($antes);
    expect($response->status())->toBeIn([403, 404]);
});

it('Repair · mover no kanban a OS da 99 com sessão da 98 dá 403/404 e não altera nada (com controle positivo)', function () {
    $c = rtiCenario();
    // Status "Pronto" da 98, para a coluna `pronto` ter destino na própria empresa.
    DB::table('repair_statuses')->insert([
        'business_id' => $c['biz98'], 'name' => 'Pronto '.RTI_TAG, 'is_completed_status' => 1,
        'sort_order' => 999, 'created_at' => now(), 'updated_at' => now(),
    ]);

    // Controle positivo: a própria OS muda de status.
    $this->actingAs($c['user'])->post("/repair/producao-oficina/{$c['os98']}/move", ['column' => 'pronto']);
    expect((int) rtiLinha($c['os98'])['status_id'])->not->toBe($c['status98']);

    $antes = rtiLinha($c['os99']);
    $response = $this->actingAs($c['user'])->post("/repair/producao-oficina/{$c['os99']}/move", ['column' => 'pronto']);

    // Primeiro o dado (é o que protege a outra empresa), depois a forma da resposta.
    expect(rtiLinha($c['os99']))->toBe($antes);
    expect($response->status())->toBeIn([403, 404]);
});
