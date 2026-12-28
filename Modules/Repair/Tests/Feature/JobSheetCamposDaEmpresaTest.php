<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Repair\Entities\JobSheet;
use Modules\Repair\Tests\Support\JobSheetFixtures as Fx;
use Tests\Support\WithSeededTenant;

/**
 * A OS só aceita cliente, loja, status, técnico, marca, aparelho e modelo da PRÓPRIA empresa.
 *
 * Achado A1 da auditoria do Repair (2026-12-22, eixo 5): `StoreJobSheetRequest` e
 * `UpdateJobSheetRequest` validavam `contact_id`/`status_id`/`location_id` com
 * `exists:<tabela>,id` sem `business_id`, e `service_staff`/`brand_id`/`device_id`/
 * `device_model_id` só como inteiro. `App\Contact` não tem escopo global: a OS da empresa A
 * gravava o cliente da B, mostrava o nome, mandava SMS/e-mail para ele e o Observer gerava
 * uma venda de A com o contato de B (`Services/VendaDaOs.php`).
 *
 * TENANTS: 98 (sessão) × 99 (vizinho), fictícios (ADR 0358). Nunca biz=4.
 *
 * Cada caso de recusa manda UM campo alheio num payload que, sem ele, é aceito — e o caso
 * de aceite prova isso com os ids da própria empresa. Sem o aceite, um 422 por outro motivo
 * passaria por proteção.
 *
 * ONDE RODA: lane MySQL do `verticais-pest.yml` (lista explícita). No sqlite da
 * `modules-pest` o `Fx::motivoDeSkip()` pula — skip não é prova.
 *
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md
 */
uses(Tests\TestCase::class, WithSeededTenant::class);

beforeEach(function () {
    if (($motivo = Fx::motivoDeSkip()) !== null) {
        $this->markTestSkipped($motivo);
    }
    foreach (['brands', 'categories', 'repair_device_models', 'business_locations', 'invoice_schemes', 'invoice_layouts'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $this->markTestSkipped("Schema incompleto — tabela {$tabela} ausente.");
        }
    }
});

/**
 * Um id de cada cadastro que a OS referencia, todos da empresa dada.
 *
 * @return array<string,int>
 */
function jsEmpCampos(int $businessId, int $userId): array
{
    $agora = now();

    $esquema = (int) DB::table('invoice_schemes')->insertGetId([
        'business_id' => $businessId, 'name' => 'Esq '.uniqid(), 'scheme_type' => 'blank',
    ]);
    $layout = (int) DB::table('invoice_layouts')->insertGetId([
        'business_id' => $businessId, 'name' => 'Lay '.uniqid(),
    ]);
    $local = (int) DB::table('business_locations')->insertGetId([
        'business_id' => $businessId, 'name' => 'Loja '.uniqid(), 'country' => 'Brasil', 'state' => 'SC',
        'city' => 'Cidade', 'zip_code' => '88000000', 'invoice_scheme_id' => $esquema,
        'invoice_layout_id' => $layout, 'is_active' => 1,
    ]);
    $marca = (int) DB::table('brands')->insertGetId([
        'business_id' => $businessId, 'name' => 'Marca '.uniqid(), 'created_by' => $userId,
        'created_at' => $agora, 'updated_at' => $agora,
    ]);
    $aparelho = (int) DB::table('categories')->insertGetId([
        'business_id' => $businessId, 'name' => 'Aparelho '.uniqid(), 'parent_id' => 0,
        'category_type' => 'device', 'created_by' => $userId, 'created_at' => $agora, 'updated_at' => $agora,
    ]);
    $modelo = (int) DB::table('repair_device_models')->insertGetId([
        'business_id' => $businessId, 'name' => 'Modelo '.uniqid(), 'brand_id' => $marca,
        'device_id' => $aparelho, 'created_by' => $userId, 'created_at' => $agora, 'updated_at' => $agora,
    ]);

    return [
        'contact_id' => Fx::cliente($businessId, $userId, 'Cliente '.uniqid()),
        'status_id' => Fx::status($businessId),
        'service_staff' => (int) Fx::usuario($businessId, false)->id,
        'brand_id' => $marca,
        'device_id' => $aparelho,
        'device_model_id' => $modelo,
        'location_id' => $local,
    ];
}

function jsEmpPayload(array $ids, array $troca = []): array
{
    return array_merge($ids, ['service_type' => 'carry_in', 'serial_no' => 'SN-EMPRESA'], $troca);
}

// ─────────────────────────────────────────────────────────────────────────────
// Abertura (POST /repair/job-sheet)
// ─────────────────────────────────────────────────────────────────────────────

it('abre a OS com cliente, loja, status, técnico, marca, aparelho e modelo da própria empresa', function () {
    $biz = $this->seededTenant();
    $user = Fx::usuario((int) $biz->id);
    Fx::sessao((int) $biz->id, (int) $user->id);
    $meus = jsEmpCampos((int) $biz->id, (int) $user->id);

    $this->actingAs($user)
        ->post('/repair/job-sheet', jsEmpPayload($meus))
        ->assertSessionHasNoErrors();

    $criada = JobSheet::where('contact_id', $meus['contact_id'])->latest('id')->first();
    expect($criada)->not->toBeNull();
    expect((int) $criada->business_id)->toBe((int) $biz->id);
    expect((int) $criada->device_model_id)->toBe($meus['device_model_id']);
    expect((int) $criada->service_staff)->toBe($meus['service_staff']);
});

it('recusa com 422 a abertura de OS com cadastro de outra empresa', function (string $campo) {
    $biz = $this->seededTenant();
    $vizinho = $this->seededSupportClientTenant();
    $user = Fx::usuario((int) $biz->id);
    Fx::sessao((int) $biz->id, (int) $user->id);

    $meus = jsEmpCampos((int) $biz->id, (int) $user->id);
    $dele = jsEmpCampos((int) $vizinho->id, (int) Fx::usuario((int) $vizinho->id, false)->id);

    $antes = (int) DB::table('repair_job_sheets')->where('business_id', $biz->id)->count();

    $this->actingAs($user)
        ->postJson('/repair/job-sheet', jsEmpPayload($meus, [$campo => $dele[$campo]]))
        ->assertStatus(422)
        ->assertJsonValidationErrors([$campo]);

    expect((int) DB::table('repair_job_sheets')->where('business_id', $biz->id)->count())->toBe($antes);
})->with(['contact_id', 'status_id', 'location_id', 'service_staff', 'brand_id', 'device_id', 'device_model_id']);

// ─────────────────────────────────────────────────────────────────────────────
// Edição (PUT /repair/job-sheet/{id}) — o update não aceita location_id
// ─────────────────────────────────────────────────────────────────────────────

it('salva a edição da OS com cadastros da própria empresa', function () {
    $biz = $this->seededTenant();
    $user = Fx::usuario((int) $biz->id);
    Fx::sessao((int) $biz->id, (int) $user->id);
    $meus = jsEmpCampos((int) $biz->id, (int) $user->id);
    $osId = Fx::os((int) $biz->id, $meus['contact_id'], $meus['status_id'], (int) $user->id);

    unset($meus['location_id']);

    $this->actingAs($user)
        ->put("/repair/job-sheet/{$osId}", jsEmpPayload($meus, ['serial_no' => 'SN-EDITADA']))
        ->assertSessionHasNoErrors();

    expect((string) JobSheet::find($osId)->serial_no)->toBe('SN-EDITADA');
    expect((int) JobSheet::find($osId)->brand_id)->toBe($meus['brand_id']);
});

it('recusa com 422 a edição de OS com cadastro de outra empresa', function (string $campo) {
    $biz = $this->seededTenant();
    $vizinho = $this->seededSupportClientTenant();
    $user = Fx::usuario((int) $biz->id);
    Fx::sessao((int) $biz->id, (int) $user->id);

    $meus = jsEmpCampos((int) $biz->id, (int) $user->id);
    $dele = jsEmpCampos((int) $vizinho->id, (int) Fx::usuario((int) $vizinho->id, false)->id);
    $osId = Fx::os((int) $biz->id, $meus['contact_id'], $meus['status_id'], (int) $user->id);
    unset($meus['location_id']);

    $this->actingAs($user)
        ->putJson("/repair/job-sheet/{$osId}", jsEmpPayload($meus, [$campo => $dele[$campo], 'serial_no' => 'SN-NAO-GRAVA']))
        ->assertStatus(422)
        ->assertJsonValidationErrors([$campo]);

    $os = JobSheet::find($osId);
    expect((int) $os->contact_id)->toBe($meus['contact_id']);
    expect((string) $os->serial_no)->not->toBe('SN-NAO-GRAVA');
})->with(['contact_id', 'status_id', 'service_staff', 'brand_id', 'device_id', 'device_model_id']);
