<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Repair\Tests\Support\JobSheetFixtures as Fx;
use Spatie\Permission\Models\Permission;
use Tests\Support\WithSeededTenant;

/**
 * Lote 1.2 da auditoria do Repair (2026-12-22) — modelos de aparelho, impressões,
 * anexo da OS e OS de outro técnico.
 *
 * Antes: `DeviceModelController` só pedia o repair_module; `printLabel`/`printCustomerCopy`
 * só login; apagar anexo pedia permissão de VER e era GET; quem tinha `view_assigned` +
 * `job_sheet.edit` mexia em OS de outro técnico pelo id.
 *
 * Tenant 98 (fictício, ADR 0358). biz=4 proibido. Transação revertida.
 */
uses(Tests\TestCase::class, WithSeededTenant::class, DatabaseTransactions::class);

beforeEach(function () {
    if (($motivo = Fx::motivoDeSkip()) !== null) {
        $this->markTestSkipped($motivo);
    }
});

function rpcUsuario(int $businessId, array $permissoes): \App\User
{
    $user = Fx::usuario($businessId, superadmin: false);
    foreach (array_merge(['access_all_locations'], $permissoes) as $nome) {
        $user->givePermissionTo(Permission::firstOrCreate(['name' => $nome, 'guard_name' => 'web']));
    }
    Fx::sessao($businessId, (int) $user->id);

    return $user;
}

it('modelos de aparelho: sem permissão do Repair não lista nem grava', function () {
    $biz = (int) $this->seededTenant()->id;
    $user = rpcUsuario($biz, []);
    $nome = 'RPC-MODELO-'.uniqid();

    $this->actingAs($user)->get('/repair/device-models')->assertForbidden();
    $this->actingAs($user)->get('/repair/get-device-models?device_id=1')->assertForbidden();
    $this->actingAs($user)->get('/repair/models-repair-checklist?model_id=1')->assertForbidden();
    $this->actingAs($user)->post('/repair/device-models', ['name' => $nome])->assertForbidden();

    expect(DB::table('repair_device_models')->where('name', $nome)->exists())->toBeFalse();
});

it('modelos de aparelho: quem só vê OS lê a lista, mas não grava modelo', function () {
    $biz = (int) $this->seededTenant()->id;
    $user = rpcUsuario($biz, ['job_sheet.view_assigned']);
    $nome = 'RPC-MODELO-'.uniqid();

    $this->actingAs($user)->get('/repair/get-device-models?device_id=1')->assertOk();
    $this->actingAs($user)->post('/repair/device-models', ['name' => $nome])->assertForbidden();

    expect(DB::table('repair_device_models')->where('name', $nome)->exists())->toBeFalse();
});

it('impressões da venda de reparo exigem permissão de ver reparo', function () {
    $biz = (int) $this->seededTenant()->id;
    $user = rpcUsuario($biz, []);

    $this->actingAs($user)->get('/repair/print-label/1')->assertForbidden();
    $this->actingAs($user)
        ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->get('/repair/print-repair/1/customer-copy')
        ->assertForbidden();
});

it('cópia do cliente com repair.view_own só sai da venda que o usuário criou', function () {
    $biz = (int) $this->seededTenant()->id;
    $user = rpcUsuario($biz, ['repair.view_own']);

    // Uma venda que não é dele (aqui: id que não é dele nem existe) → 403 antes de montar o recibo.
    $this->actingAs($user)
        ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->get('/repair/print-repair/999999999/customer-copy')
        ->assertForbidden();
});

it('apagar anexo da OS: GET não existe mais e DELETE exige job_sheet.delete', function () {
    $biz = (int) $this->seededTenant()->id;
    $user = rpcUsuario($biz, ['job_sheet.view_all', 'job_sheet.create']);

    $this->actingAs($user)->get('/repair/job-sheet/delete/1/image')->assertStatus(405);
    $this->actingAs($user)
        ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->delete('/repair/job-sheet/delete/1/image')
        ->assertForbidden();
});

it('quem só vê as OS atribuídas não muda o status de OS de outro técnico', function () {
    $biz = (int) $this->seededTenant()->id;
    $outro = Fx::usuario($biz, superadmin: false);
    $user = rpcUsuario($biz, ['job_sheet.view_assigned', 'job_sheet.edit']);

    $contato = Fx::cliente($biz, (int) $outro->id, 'Cliente RPC');
    $statusAtual = Fx::status($biz, 'RPC-ATUAL');
    $statusNovo = Fx::status($biz, 'RPC-NOVO');

    $alheia = Fx::os($biz, $contato, $statusAtual, (int) $outro->id, ['service_staff' => $outro->id]);
    $minha = Fx::os($biz, $contato, $statusAtual, (int) $outro->id, ['service_staff' => $user->id]);

    foreach ([$alheia, $minha] as $os) {
        $this->actingAs($user)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->put("/repair/job-sheet-update/{$os}/status", ['status_id' => $statusNovo, 'update_note' => '']);
    }

    expect((int) DB::table('repair_job_sheets')->where('id', $alheia)->value('status_id'))->toBe($statusAtual);
    // Controle: a atribuída a ele muda — senão o vermelho acima seria por nada funcionar.
    expect((int) DB::table('repair_job_sheets')->where('id', $minha)->value('status_id'))->toBe($statusNovo);

    $this->actingAs($user)->get("/repair/job-sheet/add-parts/{$alheia}")->assertNotFound();
});

/**
 * `location_id` é opcional na OS (coluna e cadastro). Sem unidade, a tela de ver e as duas
 * impressões liam o endereço de null e respondiam 500 (achado em 2026-12-28, #13196).
 */
it('OS sem unidade abre na tela e nas duas impressões, e com unidade segue mostrando o nome dela', function () {
    $biz = (int) $this->seededTenant()->id;
    $user = rpcUsuario($biz, ['job_sheet.view_all']);
    session(['business.enabled_modules' => []]);

    $unidade = DB::table('business_locations')->where('business_id', $biz)->value('id');
    expect($unidade)->not->toBeNull();
    $nome = 'Unidade RPC '.uniqid();
    DB::table('business_locations')->where('id', $unidade)->update(['name' => $nome]);

    $cliente = Fx::cliente($biz, (int) $user->id);
    $status = Fx::status($biz);
    $sem = Fx::os($biz, $cliente, $status, (int) $user->id, ['location_id' => null, 'parts' => json_encode([])]);
    $com = Fx::os($biz, $cliente, $status, (int) $user->id, ['location_id' => $unidade, 'parts' => json_encode([])]);

    // As impressões saem pelo mPDF direto na saída; aqui se renderiza a view que ele recebe.
    $impressao = fn (string $view, int $os): string => view("repair::job_sheet.{$view}", [
        'job_sheet' => \Modules\Repair\Entities\JobSheet::query()->where('business_id', $biz)->findOrFail($os),
        'repair_settings' => [],
        'parts' => [],
        'jobsheet_settings' => ['show_location_in_label' => 1],
        'consulta_os_link' => null,
    ])->render();

    // `?classico=1` pede o Blade, seja qual for a flag do ambiente: a versão React não lê o endereço.
    $this->actingAs($user)->get("/repair/job-sheet/{$sem}?classico=1")->assertOk()->assertViewIs('repair::job_sheet.show')->assertDontSee($nome);
    $this->actingAs($user)->get("/repair/job-sheet/{$com}?classico=1")->assertOk()->assertSee($nome);
    foreach (['print_pdf', 'print_label'] as $view) {
        $numero = (string) DB::table('repair_job_sheets')->where('id', $sem)->value('job_sheet_no');
        expect($impressao($view, $sem))->toContain($numero)->not->toContain($nome);
        expect($impressao($view, $com))->toContain($nome);
    }
});
