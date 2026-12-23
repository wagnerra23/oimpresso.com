<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/**
 * Compartilhamento de documento — `DocumentShareController` (auditoria Essentials 2026-12-22, A4).
 *
 * UC-EDOC-06 `[T0]` — só o dono do documento altera com quem ele é compartilhado, e só com
 * usuários e papéis da própria empresa.
 *
 * Sem a checagem de dono, um colaborador punha o próprio id no share do arquivo de um colega
 * e o `download` passava a liberar o arquivo. Sem o escopo de empresa no `exists`, o share
 * aceitava (e notificava) usuário de outra empresa.
 *
 * Tier 0 (ADR 0093 + ADR 0358): sessão no tenant 98; adversário no 99. NUNCA biz=4.
 * Usuários novos SEM papel `Admin#98`: o admin tem exceção de propósito, e com ele o 403 do
 * não-dono não seria exercitado.
 *
 * `Tests\TestCase` NÃO se declara: `tests/Pest.php` já faz `uses(TestCase::class)->in('Feature')`.
 *
 * @covers-us US-ESS-007
 * @see Modules/Essentials/Http/Controllers/DocumentShareController.php
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema UltimatePOS requer MySQL.');
    }
    foreach (['essentials_documents', 'essentials_document_shares', 'business', 'users', 'roles'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — rode o migrate do módulo Essentials.");
        }
    }

    $biz = $this->seededTenant();
    $this->biz = (int) $biz->id;
    $this->dono = $this->usuarioComPermissoes([], $biz);
    $this->colega = $this->usuarioComPermissoes([], $biz);

    $alheio = $this->seededSupportClientTenant();
    $this->usuarioAlheio = User::factory()->create(['business_id' => $alheio->id]);
    $this->papelAlheio = Role::create([
        'name' => 'EdocAlheio'.uniqid().'#'.$alheio->id,
        'business_id' => $alheio->id,
        'guard_name' => 'web',
    ]);

    $this->docId = DB::table('essentials_documents')->insertGetId([
        'business_id' => $this->biz,
        'user_id' => $this->dono->id,
        'type' => 'memos',
        'name' => 'EDOC06-'.uniqid(),
        'description' => 'corpo',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    Notification::fake();
});

function edoc06Entrar($test, User $user): void
{
    session()->flush(); // SetSessionData reconstrói a sessão a partir do usuário autenticado
    $test->actingAs($user);
}

function edoc06Shares(int $docId): array
{
    return DB::table('essentials_document_shares')->where('document_id', $docId)
        ->orderBy('value_type')->orderBy('value')
        ->get(['value_type', 'value'])
        ->map(fn ($r) => $r->value_type.':'.$r->value)->all();
}

it('UC-EDOC-06 · o dono compartilha com um colega da empresa (controle positivo)', function () {
    edoc06Entrar($this, $this->dono);

    $this->putJson("/essentials/document-share/{$this->docId}", [
        'document_id' => $this->docId,
        'user' => [$this->colega->id],
    ])->assertOk()->assertJsonPath('success', true);

    expect(edoc06Shares($this->docId))->toBe(['user:'.$this->colega->id]);
});

it('UC-EDOC-06 · quem não é dono não se inclui no compartilhamento (403) nem lê a lista', function () {
    edoc06Entrar($this, $this->colega);

    $this->putJson("/essentials/document-share/{$this->docId}", [
        'document_id' => $this->docId,
        'user' => [$this->colega->id],
    ])->assertForbidden();

    $this->getJson("/essentials/document-share/{$this->docId}/edit")->assertForbidden();

    expect(edoc06Shares($this->docId))->toBe([]);
});

it('UC-EDOC-06 · usuário e papel de outra empresa são recusados com a sessão do 98', function () {
    edoc06Entrar($this, $this->dono);

    $this->putJson("/essentials/document-share/{$this->docId}", [
        'document_id' => $this->docId,
        'user' => [$this->usuarioAlheio->id],
    ])->assertStatus(422)->assertJsonValidationErrors(['user.0']);

    $this->putJson("/essentials/document-share/{$this->docId}", [
        'document_id' => $this->docId,
        'role' => [$this->papelAlheio->id],
    ])->assertStatus(422)->assertJsonValidationErrors(['role.0']);

    expect(edoc06Shares($this->docId))->toBe([]);
    Notification::assertNothingSent(); // o usuário da outra empresa não é avisado
});
