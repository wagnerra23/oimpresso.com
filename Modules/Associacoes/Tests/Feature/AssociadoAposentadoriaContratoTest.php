<?php

declare(strict_types=1);
// @covers-us US-ASSOC-038

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Aposentadoria;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\LinkDoAppDaAssociada;
use Modules\Juridico\Tests\Support\CnisFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * "Minha aposentadoria" na área do associado (US-ASSOC-038 · ADR 0486 D3). Contrato da tela:
 * `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/MinhaAposentadoria.casos.md` (UC-AMAPOS-01..06).
 *
 * O extrato é o CNIS FICTÍCIO do {@see CnisFixture}, transformado em PDF aqui (mPDF) para o caminho ser o
 * mesmo do associado: envia o PDF, o servidor lê o texto e guarda só os vínculos.
 * Entrada pelo link do app do paciente e o PIN dele (ADR 0488; o link antigo da área saiu em 2026-12-05).
 * Tenant 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite: schema UltimatePOS. A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('assoc_aposentadoria') || ! Schema::hasTable('np_pacientes') || ! Schema::hasTable('fisio_portal_tokens')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Associacoes (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    $this->u98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededSupportClientTenant());
    $this->a98 = aposAssociada($this->b98, (int) $this->u98->id);
    $this->servico = app(LinkDoAppDaAssociada::class);
});

function aposAssociada(int $biz, int $userId): Associada
{
    // SUPERADMIN: fixture grava na empresa do teste; o isolamento é provado nos asserts.
    $assoc = (int) Associacao::withoutGlobalScopes()->create(['business_id' => $biz, 'nome' => 'Associação Apos '.uniqid(), 'cidade' => 'Cidade Fixture'])->id;
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Associada Ficticia '.uniqid(),
        'mobile' => '48999990000', 'contact_status' => 'active', 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
    ]);

    // SUPERADMIN: idem.
    return Associada::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associacao_id' => $assoc, 'contact_id' => $contato, 'entrou_em' => now()->subYear()->toDateString(),
    ])->refresh();
}

/** O extrato fictício em PDF, como o Meu INSS baixa (uma relação por linha). */
function aposPdf(?string $texto = null): UploadedFile
{
    $linhas = explode("\n", trim($texto ?? CnisFixture::texto()));
    $mpdf = new \Mpdf\Mpdf(['tempDir' => sys_get_temp_dir(), 'format' => 'A4-L']);
    $mpdf->WriteHTML('<div style="font-family:dejavusans;font-size:8pt">'.implode('<br>', array_map('htmlspecialchars', $linhas)).'</div>');
    $caminho = tempnam(sys_get_temp_dir(), 'cnis').'.pdf';
    $mpdf->Output($caminho, \Mpdf\Output\Destination::FILE);

    return new UploadedFile($caminho, 'extrato.pdf', 'application/pdf', null, true);
}

function aposEntrar($t, array $g): void
{
    $t->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();
}

it('UC-AMAPOS-01 · UC-AMB-23 · sem PIN nada sai: a tela volta para o PIN e as ações dão 403', function () {
    $g = $this->servico->emitir($this->a98);
    $this->get('/associacoes/m/'.$g['token'].'/aposentadoria')->assertRedirect('/associacoes/m/'.$g['token']);
    $this->postJson('/associacoes/m/'.$g['token'].'/aposentadoria/dados', ['sexo' => 'F'])->assertStatus(403);
    $this->post('/associacoes/m/'.$g['token'].'/aposentadoria/extrato', ['pdf' => aposPdf()], ['Accept' => 'application/json'])->assertStatus(403);
    $this->deleteJson('/associacoes/m/'.$g['token'].'/aposentadoria')->assertStatus(403);
    // SUPERADMIN: leitura de conferência.
    expect(Aposentadoria::withoutGlobalScopes()->where('associada_id', $this->a98->id)->exists())->toBeFalse();
});

it('UC-AMAPOS-02 · UC-AMB-23 · sem extrato a tela pede o extrato e os dados', function () {
    $g = $this->servico->emitir($this->a98);
    aposEntrar($this, $g);
    $r = $this->get('/associacoes/m/'.$g['token'].'/aposentadoria', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())]);
    $r->assertOk();
    expect($r->json('component'))->toBe('Associacoes/Public/MinhaAposentadoria')
        ->and($r->json('props.extrato'))->toBeNull()
        ->and($r->json('props.conta'))->toBeNull()
        ->and($r->json('props.falta'))->toBe(['extrato', 'sexo', 'nascimento', 'deficiencia_desde']);
});

it('UC-AMAPOS-03 · envia o PDF do extrato: guarda só os vínculos lidos, não o PDF', function () {
    $g = $this->servico->emitir($this->a98);
    aposEntrar($this, $g);
    $r = $this->post('/associacoes/m/'.$g['token'].'/aposentadoria/extrato', ['pdf' => aposPdf()], ['Accept' => 'application/json']);
    $r->assertOk();
    expect($r->json('extrato.vinculos'))->toBe(4)
        ->and($r->json('extrato.pendencias'))->toBe(1)
        ->and($r->json('falta'))->toBe(['sexo', 'nascimento', 'deficiencia_desde']);

    // SUPERADMIN: leitura de conferência.
    $linha = Aposentadoria::withoutGlobalScopes()->where('associada_id', $this->a98->id)->firstOrFail();
    expect($linha->business_id)->toBe($this->b98)
        ->and(collect($linha->vinculos)->pluck('seq')->all())->toBe([1, 2, 3, 4, 5])
        ->and(array_keys($linha->getAttributes()))->not->toContain('arquivo');

    // PDF que não é o CNIS: recado claro, nada muda.
    $outro = $this->post('/associacoes/m/'.$g['token'].'/aposentadoria/extrato', ['pdf' => aposPdf("Receita de bolo\nfarinha e ovos")], ['Accept' => 'application/json']);
    $outro->assertStatus(422);
    expect((string) $outro->json('errors.pdf.0'))->toContain('extrato do CNIS');
});

it('UC-AMAPOS-04 · com extrato e dados, mostra a conta dos 3 graus e da idade como estimativa', function () {
    $g = $this->servico->emitir($this->a98);
    aposEntrar($this, $g);
    $this->post('/associacoes/m/'.$g['token'].'/aposentadoria/extrato', ['pdf' => aposPdf()], ['Accept' => 'application/json'])->assertOk();
    $r = $this->postJson('/associacoes/m/'.$g['token'].'/aposentadoria/dados', ['sexo' => 'F', 'nascimento' => '1976-05-10', 'deficiencia_desde' => '2014-12']);
    $r->assertOk();
    expect($r->json('falta'))->toBe([])
        ->and($r->json('dados.deficiencia_desde'))->toBe('2014-12-01')
        ->and(array_column((array) $r->json('conta.graus'), 'requisito_anos'))->toBe([20, 24, 28])
        ->and($r->json('conta.idade.idade_minima'))->toBe(55)
        ->and($r->json('conta.com_deficiencia_meses'))->toBeGreaterThan(0)
        ->and($r->json('conta.sem_deficiencia_meses'))->toBeGreaterThan(0);

    // Data da deficiência no futuro ou antes do nascimento: recusa com recado.
    $this->postJson('/associacoes/m/'.$g['token'].'/aposentadoria/dados', ['deficiencia_desde' => now()->addYear()->format('Y-m')])->assertStatus(422);
    $this->postJson('/associacoes/m/'.$g['token'].'/aposentadoria/dados', ['deficiencia_desde' => '1950-01'])->assertStatus(422);
});

it('UC-AMAPOS-05 · o associado apaga tudo o que enviou', function () {
    $g = $this->servico->emitir($this->a98);
    aposEntrar($this, $g);
    $this->postJson('/associacoes/m/'.$g['token'].'/aposentadoria/dados', ['sexo' => 'M'])->assertOk();
    $this->deleteJson('/associacoes/m/'.$g['token'].'/aposentadoria')->assertOk()->assertJsonPath('dados.sexo', null);
    // SUPERADMIN: leitura de conferência.
    expect(Aposentadoria::withoutGlobalScopes()->where('associada_id', $this->a98->id)->exists())->toBeFalse();
});

it('UC-AMAPOS-06 · a conta de um associado não aparece para o de outra empresa (ADR 0093)', function () {
    $a99 = aposAssociada($this->b99, (int) $this->u99->id);
    $g98 = $this->servico->emitir($this->a98);
    aposEntrar($this, $g98);
    $this->postJson('/associacoes/m/'.$g98['token'].'/aposentadoria/dados', ['sexo' => 'F', 'nascimento' => '1976-05-10'])->assertOk();

    $g99 = $this->servico->emitir($a99);
    aposEntrar($this, $g99);
    $r = $this->deleteJson('/associacoes/m/'.$g99['token'].'/aposentadoria')->assertOk();
    expect($r->json('dados.sexo'))->toBeNull();
    // A do 98 continua lá: o apagar do 99 só alcança a linha dele.
    // SUPERADMIN: leitura de conferência.
    expect(Aposentadoria::withoutGlobalScopes()->where('business_id', $this->b98)->where('associada_id', $this->a98->id)->value('sexo'))->toBe('F');
});
