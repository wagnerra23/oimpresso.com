<?php

declare(strict_types=1);

use App\Business;
use App\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Modules\Cms\Entities\CmsSiteDetail;

uses(Tests\TestCase::class);

// @covers-us US-CMS-004

/**
 * Contrato de `/cms/site-details` — thread Cms/01, fase 4a (Blade settings → Inertia).
 *
 * Os UCs vêm do contrato, não do código:
 *   Modules/Cms/Resources/js/Pages/Admin/SiteDetails/Index.casos.md
 *   prototipo-ui/cowork/Wagner/cowork-inbox/cms/SiteDetails.casos.md
 *
 * `cms_site_details` é global (sem business_id). Toda escrita roda dentro de transação revertida:
 * o banco do CT 100 persiste entre runs (§5 2026-09-18). ⚠️ SKIP em SQLite — leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: o painel do CMS requer schema MySQL UltimatePOS.');
    }
    if (! Schema::hasTable('cms_site_details') || ! Schema::hasTable('business')) {
        $this->markTestSkipped('Schema ausente — rode migrations primeiro.');
    }

    config(['constants.administrator_usernames' => 'cmsd_superadmin_test']);
});

const ROTA_CMSD = '/cms/site-details';

function cmsdUsuario(string $username): User
{
    Business::firstOrCreate(['id' => 98], ['name' => 'Tenant fictício cms', 'currency_id' => 1]);

    return User::firstOrCreate(['username' => $username], [
        'email' => $username.'@test.local',
        'password' => bcrypt('secret'),
        'business_id' => 98,
        'first_name' => 'Cmsd',
        'last_name' => 'Teste',
    ]);
}

/** Roda o bloco numa transação e desfaz — nada fica no banco compartilhado. */
function cmsdTransacao(callable $bloco): void
{
    DB::beginTransaction();
    try {
        $bloco();
    } finally {
        DB::rollBack();
    }
}

it('UC-CMSD-01 · abre em Inertia, e a tela anterior segue em ?legado=1', function () {
    $this->actingAs(cmsdUsuario('cmsd_superadmin_test'))
        ->get(ROTA_CMSD)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/SiteDetails/Index'));

    $legado = $this->actingAs(cmsdUsuario('cmsd_superadmin_test'))->get(ROTA_CMSD.'?legado=1');
    $legado->assertOk();
    expect($legado->headers->get('X-Inertia'))->toBeNull();
});

it('UC-CMSD-07 · usuário comum é barrado enquanto o superadmin passa', function () {
    expect($this->actingAs(cmsdUsuario('cmsd_admin_negocio_test'))->get(ROTA_CMSD)->getStatusCode())->toBeIn([302, 403]);

    $this->actingAs(cmsdUsuario('cmsd_superadmin_test'))->get(ROTA_CMSD)->assertOk();
});

it('UC-CMSD-09 · o formato que o formulário sempre mandou (arrays) é aceito e gravado', function () {
    cmsdTransacao(function () {
        test()->actingAs(cmsdUsuario('cmsd_superadmin_test'))->post(ROTA_CMSD, [
            'notifiable_email' => 'contato@exemplo.test',
            'contact_us' => [['label' => 'WhatsApp', 'num' => '4899999999']],
            'mail_us' => [['label' => 'Comercial', 'email' => 'comercial@exemplo.test']],
            'follow_us' => ['instagram' => 'https://instagram.com/exemplo'],
            'statistics' => ['tagline' => 't', 'description' => 'd', 'content' => [['stats' => '10', 'title' => 'x']]],
            'faqs' => [['question' => 'P?', 'answer' => 'R.']],
        ])->assertSessionHasNoErrors();

        expect(CmsSiteDetail::getValue('contact_us')[0]['num'])->toBe('4899999999')
            ->and(CmsSiteDetail::getValue('follow_us')['instagram'])->toBe('https://instagram.com/exemplo')
            ->and(CmsSiteDetail::getValue('faqs')[0]['question'])->toBe('P?');
    });
});

it('UC-CMSD-02 · salvar as seções desta tela não apaga as que ficaram na anterior', function () {
    cmsdTransacao(function () {
        CmsSiteDetail::createOrUpdateSiteDetails(['faqs' => [['question' => 'Fica?', 'answer' => 'Fica.']]]);

        test()->actingAs(cmsdUsuario('cmsd_superadmin_test'))->post(ROTA_CMSD, [
            'notifiable_email' => 'outro@exemplo.test',
            'custom_css' => '.x{}',
        ])->assertSessionHasNoErrors();

        expect(CmsSiteDetail::getValue('faqs')[0]['question'])->toBe('Fica?')
            ->and(CmsSiteDetail::getValue('notifiable_email'))->toBe('outro@exemplo.test');
    });
});

/** PNG de verdade (1x1) com HTML no fim, enviado com o nome dado. `UploadedFile::fake` não serve: deduz o tipo pelo nome. */
function cmsdPng(string $nome): UploadedFile
{
    $caminho = tempnam(sys_get_temp_dir(), 'cmsd');
    file_put_contents($caminho, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==').'<script>1</script>');

    return new UploadedFile($caminho, $nome, null, null, true);
}

it('o logo é gravado com a extensão do conteúdo, não a do nome enviado, e o anterior sai', function () {
    Storage::fake('local');
    config(['filesystems.default' => 'local']);

    cmsdTransacao(function () {
        CmsSiteDetail::createOrUpdateSiteDetails(['logo' => 'logo.jpg']);
        Storage::put('cms/logo.jpg', 'antigo');

        test()->actingAs(cmsdUsuario('cmsd_superadmin_test'))
            ->post(ROTA_CMSD, ['logo' => cmsdPng('logo.html')])->assertSessionHasNoErrors();

        expect(Storage::files('cms'))->toBe(['cms/logo.png'])
            ->and(CmsSiteDetail::getValue('logo'))->toBe('logo.png');

        // Trocar por outro do mesmo tipo não apaga o que acabou de gravar.
        test()->post(ROTA_CMSD, ['logo' => cmsdPng('novo.png')])->assertSessionHasNoErrors();
        expect(Storage::files('cms'))->toBe(['cms/logo.png']);
    });
});

it('salvar sem enviar logo, ou com arquivo que não é imagem, mantém o logo atual', function () {
    Storage::fake('local');
    config(['filesystems.default' => 'local']);

    cmsdTransacao(function () {
        CmsSiteDetail::createOrUpdateSiteDetails(['logo' => 'logo.jpg']);
        Storage::put('cms/logo.jpg', 'atual');
        test()->actingAs(cmsdUsuario('cmsd_superadmin_test'));

        test()->post(ROTA_CMSD, ['custom_css' => '.x{}'])->assertSessionHasNoErrors();
        test()->post(ROTA_CMSD, ['logo' => UploadedFile::fake()->createWithContent('logo.png', '<html></html>')->mimeType('text/html')])
            ->assertSessionHasErrors('logo');

        expect(Storage::files('cms'))->toBe(['cms/logo.jpg'])
            ->and(CmsSiteDetail::getValue('logo'))->toBe('logo.jpg');
    });
});
