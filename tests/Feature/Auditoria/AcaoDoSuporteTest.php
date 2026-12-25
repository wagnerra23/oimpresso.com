<?php

declare(strict_types=1);

use App\Contact;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\Auditoria\Services\AuditEntryService;
use Spatie\Activitylog\Models\Activity;

/** O que o suporte faz na conta de um usuário aparece com o nome de quem fez. Empresa 98 (ADR 0358). */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('activity_log', 'business_id')) {
        $this->markTestSkipped('Requer o schema MySQL com activity_log.business_id.');
    }
    $this->seededTenant();
    $this->usuario = User::factory()->create(['business_id' => 98, 'first_name' => 'Carla', 'last_name' => 'Cliente', 'user_type' => 'user', 'status' => 'active', 'allow_login' => 1]);
    $this->suporte = User::factory()->create(['business_id' => 99, 'username' => 'apoio_'.uniqid(), 'user_type' => 'user']);
    Route::middleware('web')->post('/_teste/aud/{id?}', function (?int $id = null) {
        $c = $id === null ? new Contact(['business_id' => 98, 'type' => 'customer', 'mobile' => '1', 'created_by' => auth()->id()]) : Contact::where('business_id', 98)->findOrFail($id);
        $c->name = 'Contato '.uniqid();
        $c->save();

        return $c->id;
    });
    $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
});

function supTrilha(int $contato): array
{
    return collect(app(AuditEntryService::class)->list(98, ['subject_id' => $contato])->items())
        ->filter(fn ($a) => $a->subject_type === Contact::class)->sortBy('id')->pluck('causer_label')->values()->all();
}

it('UC-AUDI-14 a trilha diz quem do suporte fez e na conta de quem; o que o usuário fez segue só dele', function () {
    $this->actingAs($this->usuario);
    $id = (int) $this->post('/_teste/aud')->assertOk()->getContent();
    $this->withSession(['previous_user_id' => $this->suporte->id, 'previous_username' => $this->suporte->username])->post("/_teste/aud/{$id}")->assertOk();

    $trilha = supTrilha($id);
    expect($trilha)->toHaveCount(2)
        ->and($trilha[0])->toBe('Carla Cliente')
        ->and($trilha[1])->toBe("Suporte · {$this->suporte->username}, na conta de Carla Cliente");

    // O registro mudado segue inteiro, e o detalhe traz o nome.
    $linha = Activity::where('subject_type', Contact::class)->where('subject_id', $id)->latest('id')->first();
    expect($linha->properties->get('attributes'))->toHaveKey('name')
        ->and(app(AuditEntryService::class)->find(98, $linha->id)->getAttribute('feito_por'))->toBe($this->suporte->username);
    $planilha = json_encode(iterator_to_array(app(AuditEntryService::class)->linhas(98, ['subject_id' => $id], 50), false), JSON_UNESCAPED_UNICODE);
    expect($planilha)->toContain('na conta de Carla Cliente');
});

it('UC-AUDI-14 a entrada autorizada pela empresa também marca, e quem age na própria conta não', function () {
    $this->actingAs($this->usuario);
    $id = (int) $this->withSession(['acesso_plataforma_por' => $this->suporte->id, 'previous_username' => $this->suporte->username])->post('/_teste/aud')->getContent();
    expect(supTrilha($id)[0])->toStartWith('Suporte · ');
    $this->flushSession();
    $this->actingAs($this->usuario);
    $id = (int) $this->withSession(['previous_user_id' => $this->usuario->id])->post('/_teste/aud')->getContent();
    expect(supTrilha($id))->toBe(['Carla Cliente']);
});
