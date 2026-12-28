<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Essentials\Entities\ToDo;

/**
 * Upload do Essentials fora do webroot (auditoria Essentials 2026-12-22, A5).
 *
 * UC-EDOC-08 `[T0]` — arquivo novo de Documentos grava no disco `essentials_privado`, não em
 *   `public/uploads`, e só sai pelo `download` (autor ou compartilhado). O arquivo antigo, que
 *   ficou no disco `local`, continua baixando (fallback).
 * UC-ETDS-06 `[T0]` — anexo novo de tarefa idem: disco privado, e só sai por
 *   `/essentials/todo/anexo/{id}` para quem enxerga a tarefa.
 *
 * Os dois discos são `Storage::fake` — o teste prova ONDE o arquivo cai, sem tocar disco real.
 * Tier 0 (ADR 0093 + ADR 0358): sessão no tenant 98, adversário no 99. NUNCA biz=4.
 *
 * `Tests\TestCase` NÃO se declara: `tests/Pest.php` já faz `uses(TestCase::class)->in('Feature')`.
 *
 * @see Modules/Essentials/Services/ArquivoPrivadoService.php
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema UltimatePOS requer MySQL.');
    }
    foreach (['essentials_documents', 'essentials_to_dos', 'media'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — rode o migrate do módulo Essentials.");
        }
    }

    Storage::fake('essentials_privado');
    Storage::fake('local');
    Notification::fake();

    $biz = $this->seededTenant();
    $this->biz = (int) $biz->id;
    $this->autor = $this->usuarioComPermissoes([], $biz);
    $this->terceiro = $this->usuarioComPermissoes([], $biz);
    $this->alheio = $this->seededSupportClientTenant();
});

function upvEntrar($test, User $user): void
{
    session()->flush(); // SetSessionData reconstrói a sessão a partir do usuário autenticado
    $test->actingAs($user);
}

function upvTarefa(int $biz, int $createdBy): int
{
    return (int) DB::table('essentials_to_dos')->insertGetId([
        'business_id' => $biz,
        'task' => 'UPV tarefa '.uniqid(),
        'task_id' => 'UPV-'.substr(md5(uniqid('', true)), 0, 10),
        'date' => now(),
        'status' => 'new',
        'priority' => 'medium',
        'created_by' => $createdBy,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('UC-EDOC-08 · documento novo cai no disco privado e só o autor baixa', function () {
    upvEntrar($this, $this->autor);

    $this->post('/essentials/document', [
        'name' => UploadedFile::fake()->createWithContent('contrato.txt', 'conteudo-do-contrato'),
    ])->assertRedirect();

    $nome = DB::table('essentials_documents')->where('business_id', $this->biz)
        ->where('user_id', $this->autor->id)->where('type', 'document')->latest('id')->value('name');
    expect($nome)->not->toBeNull()->toEndWith('_contrato.txt');

    Storage::disk('essentials_privado')->assertExists('documents/'.$nome);
    Storage::disk('local')->assertMissing('documents/'.$nome); // nada em public/uploads

    $id = DB::table('essentials_documents')->where('name', $nome)->value('id');
    $this->get("/essentials/document/download/{$id}")->assertOk();

    upvEntrar($this, $this->terceiro);
    $this->get("/essentials/document/download/{$id}")->assertForbidden();
});

it('UC-EDOC-08 · documento antigo (no disco local) continua baixando — fallback', function () {
    $nome = time().'_antigo.pdf';
    Storage::disk('local')->put('documents/'.$nome, 'arquivo-de-antes');
    $id = DB::table('essentials_documents')->insertGetId([
        'business_id' => $this->biz, 'user_id' => $this->autor->id, 'type' => 'document',
        'name' => $nome, 'created_at' => now(), 'updated_at' => now(),
    ]);

    upvEntrar($this, $this->autor);
    $resp = $this->get("/essentials/document/download/{$id}");
    $resp->assertOk();
    expect($resp->streamedContent())->toBe('arquivo-de-antes');
});

it('UC-ETDS-06 · anexo novo de tarefa cai no disco privado e sai só pela rota que confere o acesso', function () {
    $tarefa = upvTarefa($this->biz, $this->autor->id);
    upvEntrar($this, $this->autor);

    $this->post('/essentials/todo/upload-document', [
        'task_id' => $tarefa,
        'documents' => [UploadedFile::fake()->createWithContent('planta.txt', 'conteudo-da-planta')],
    ])->assertRedirect();

    $media = DB::table('media')->where('model_type', ToDo::class)->where('model_id', $tarefa)->first();
    expect($media)->not->toBeNull();
    expect((int) $media->business_id)->toBe($this->biz);

    Storage::disk('essentials_privado')->assertExists('media/'.$media->file_name);
    Storage::disk('local')->assertMissing('media/'.$media->file_name);

    $resp = $this->get("/essentials/todo/anexo/{$media->id}");
    $resp->assertOk();
    expect($resp->streamedContent())->toBe('conteudo-da-planta');

    upvEntrar($this, $this->terceiro); // nem criador nem atribuído
    $this->get("/essentials/todo/anexo/{$media->id}")->assertNotFound();
});

it('UC-ETDS-06 · anexo de tarefa de outra empresa é 404 mesmo para quem a criou', function () {
    $tarefaAlheia = upvTarefa((int) $this->alheio->id, $this->autor->id);
    $nome = time().'_alheio.pdf';
    Storage::disk('essentials_privado')->put('media/'.$nome, 'x');
    $mediaId = DB::table('media')->insertGetId([
        'business_id' => $this->alheio->id, 'file_name' => $nome, 'uploaded_by' => $this->autor->id,
        'model_type' => ToDo::class, 'model_id' => $tarefaAlheia, 'created_at' => now(), 'updated_at' => now(),
    ]);

    upvEntrar($this, $this->autor);
    $this->get("/essentials/todo/anexo/{$mediaId}")->assertNotFound();
});
