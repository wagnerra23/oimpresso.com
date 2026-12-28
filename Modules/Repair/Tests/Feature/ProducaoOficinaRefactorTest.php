<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Repair\Tests\Support\JobSheetFixtures as Fx;
use Tests\Support\WithSeededTenant;
use Tests\TestCase;

uses(TestCase::class, WithSeededTenant::class, DatabaseTransactions::class);

/**
 * US-REPA-002 — Pest snapshot pós-refactor Caminho A (vocabulário shared).
 *
 * Risco principal: mudança de keys (`plate` → `code`, `vehicle` → `item`,
 * `km` → `usage_meter`, `mecanico` → `executor`, `box` → `slot`,
 * `elevador` → `area`, `aprovacao_pendente` → `pending_approval`,
 * `orcamento_*` → `quote_*`) é silenciosa pra TypeScript se sub-componente
 * acessar key legacy. Este snapshot é a rede de proteção.
 *
 * @see memory/decisions/proposals/drafts/repair-shared-refactor/MIGRATION_NOTES.md
 * @see memory/decisions/0121-oimpresso-modular-especializado-por-vertical.md §P8
 *
 * IMPORTANTE Felipe: rode local com `vendor/bin/pest Modules/Repair/Tests/Feature/ProducaoOficinaRefactorTest.php`.
 * Wagner regra 2026-05-09: mudanças tenancy/scope/Controller/Model/migration multi-tenant
 * exigem Pest verde local antes do merge — esta sessão IA NÃO executa Pest.
 */

// Guard SQLite: todos os tests fazem $this->get('/repair/producao-oficina'), que requer o
// schema MySQL UltimatePOS completo.
beforeEach(function () {
    if (($motivo = Fx::motivoDeSkip()) !== null) {
        $this->markTestSkipped($motivo);
    }

    // Empresa fictícia 98 (ADR 0358) — nunca 1 (empresa real) nem 4 (cliente real).
    // Usuário NOVO (superadmin no próprio negócio): o seed do CI cria usuário sem papel.
    $this->biz98 = (int) $this->seededTenant()->id;
    $this->user98 = Fx::usuario($this->biz98);
    $this->actingAs($this->user98);

    // Estes casos medem o quadro de demonstração, que só sai quando a empresa não tem OS. Outros
    // arquivos da lane deixam OS na 98 e a ordem é aleatória: aqui elas saem da 98 até o rollback.
    DB::table('repair_job_sheets')->where('business_id', $this->biz98)
        ->update(['business_id' => (int) $this->seededSupportClientTenant()->id]);
});

it('returns shared-vocabulary keys in mock columns', function () {
    $response = $this->get('/repair/producao-oficina');

    $response->assertInertia(fn ($page) => $page
        ->component('Repair/ProducaoOficina/Index')
        ->has('columns.0.cards.0', fn ($card) => $card
            ->has('code')              // antes: 'plate'
            ->has('item')              // antes: 'vehicle'
            ->has('brand')             // mantido (já genérico no BD)
            ->has('usage_meter')       // antes: 'km'
            ->has('usage_unit')        // novo: complemento de usage_meter
            ->has('executor')          // antes: 'mecanico'
            ->has('executor_initials') // antes: 'mecanico_initials'
            ->etc()
        )
        ->has('slot_config')
        ->has('label_overrides')
    );
});

it('returns pending_approval (renamed from aprovacao_pendente)', function () {
    $response = $this->get('/repair/producao-oficina');

    $response->assertInertia(fn ($page) => $page
        ->where('data_source', 'mock')
        ->where('totals.pending_approval', 3) // antes: 'totals.aguardando_aprovacao'
    );
});

it('exposes default slot_config when business.repair_settings is null', function () {
    $response = $this->get('/repair/producao-oficina');

    $response->assertInertia(fn ($page) => $page
        ->where('slot_config.0.label', 'Box')
        ->where('slot_config.0.options.0', 'B1')
        ->where('slot_config.1.label', 'Elevador')
        ->where('slot_config.1.options.0', 'E1')
    );
});

it('uses configured slot_config when business.repair_settings has slots', function () {
    \App\Business::where('id', $this->biz98)->update([
        'repair_settings' => json_encode([
            'slots' => [
                ['key' => 'slot', 'label' => 'Bancada', 'options' => ['BC1', 'BC2']],
            ],
            'labels' => ['executor' => 'Designer'],
        ]),
    ]);

    $response = $this->get('/repair/producao-oficina');

    $response->assertInertia(fn ($page) => $page
        ->where('slot_config.0.label', 'Bancada')
        ->where('slot_config.0.options.0', 'BC1')
        ->where('label_overrides.executor', 'Designer')
    );

    // Cleanup pro próximo test
    \App\Business::where('id', $this->biz98)->update(['repair_settings' => null]);
});

it('move endpoint preserves business_id scope (multi-tenant Tier 0)', function () {
    // OS da empresa 99 (fictícia) — o /move com sessão da 98 NÃO pode mexer nela
    // (ADR 0093 Tier 0). Antes este caso pulava sempre por falta de JobSheetFactory e,
    // quando rodasse, aceitava 302 como sucesso. Agora a OS vem das fixtures do módulo e
    // o 302 (back() com flash de erro) não conta como recusa.
    $biz99 = (int) $this->seededSupportClientTenant()->id;
    $dono99 = Fx::usuario($biz99, false);
    $status99 = Fx::status($biz99, 'Recebido [pofr]');
    $os99 = Fx::os($biz99, Fx::cliente($biz99, (int) $dono99->id, 'Cliente [pofr]'), $status99, (int) $dono99->id, [
        'job_sheet_no' => 'POFR-99-'.uniqid(),
    ]);

    try {
        $antes = (array) DB::table('repair_job_sheets')->where('id', $os99)->first();

        $response = $this->post("/repair/producao-oficina/{$os99}/move", [
            'column' => 'em-execucao',
        ]);

        expect((array) DB::table('repair_job_sheets')->where('id', $os99)->first())->toBe($antes);
        expect($response->status())->toBeIn([403, 404]);
    } finally {
        DB::table('repair_job_sheets')->where('id', $os99)->delete();
        DB::table('repair_statuses')->where('id', $status99)->delete();
        DB::table('contacts')->where('name', 'Cliente [pofr]')->delete();
    }
});

/**
 * GUARD anti-regressão vocabulário automotivo.
 * Se alguém reintroduzir 'plate'/'vehicle'/'km'/'mecanico' no shape Card,
 * este test falha em CI antes do merge.
 */
it('mock columns NÃO contém vocabulário automotivo legacy', function () {
    $response = $this->get('/repair/producao-oficina');

    $response->assertInertia(fn ($page) => $page
        ->has('columns.0.cards.0', fn ($card) => $card
            ->missing('plate')
            ->missing('vehicle')
            ->missing('km')
            ->missing('mecanico')
            ->missing('mecanico_initials')
            ->missing('aprovacao_pendente')
            ->missing('orcamento_total')
            ->missing('orcamento_pecas')
            ->missing('orcamento_status')
            ->missing('box')
            ->missing('elevador')
            ->etc()
        )
    );
});
