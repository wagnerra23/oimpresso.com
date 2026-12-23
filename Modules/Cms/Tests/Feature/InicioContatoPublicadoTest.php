<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Modules\Cms\Entities\CmsPage;
use Modules\Cms\Entities\CmsSiteDetail;

uses(Tests\TestCase::class);

// @covers-us US-CMS-001

/**
 * UC-SHOME-05 — o texto do início (`layout=home`) e do contato (`layout=contact`) só sai no site
 * quando a página está publicada. Despublicada, a página abre com 200 e sem o texto; nunca 404.
 *
 * `cms_pages` é global (sem business_id); a escrita fica em transação revertida.
 * SKIP em SQLite: leia assertions (LC-13).
 */
const INICIO_CONTATO_TITULO = 'Titulo pubtexto contrato';
const INICIO_CONTATO_CORPO = 'Corpo pubtexto contrato';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('cms_pages')) {
        $this->markTestSkipped('Schema MySQL do CMS ausente.');
    }
    DB::beginTransaction();
    // Um visitante por teste: o limite de envios é por IP e o cache pode persistir entre testes (CT 100).
    $this->withServerVariables(['REMOTE_ADDR' => long2ip(random_int(ip2long('10.0.0.1'), ip2long('10.255.255.254')))]);
});

afterEach(fn () => DB::rollBack());

/** Deixa uma única página do layout, publicada ou não. */
function inicioContatoPagina(string $layout, bool $publicada): void
{
    CmsPage::where('layout', $layout)->delete();
    CmsPage::create([
        'type' => 'page', 'layout' => $layout, 'title' => INICIO_CONTATO_TITULO,
        'content' => '<p>'.INICIO_CONTATO_CORPO.'</p>', 'is_enabled' => $publicada ? 1 : 0,
    ]);
}

/** A prop `page` da home, pedida como o navegador pede a parte diferida. */
function inicioPropPage(): mixed
{
    $versao = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = test()->withHeaders([
        'X-Inertia' => 'true', 'X-Inertia-Version' => $versao, 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'Site/Home', 'X-Inertia-Partial-Data' => 'page',
    ])->get('/');
    $r->assertOk();
    expect($r->json('component'))->toBe('Site/Home');
    expect(array_key_exists('page', (array) $r->json('props')))->toBeTrue();

    return $r->json('props.page');
}

it('UC-SHOME-05 · início: publicado entrega o texto, despublicado entrega page nula', function () {
    inicioContatoPagina('home', true);
    expect(inicioPropPage()['title'] ?? null)->toBe(INICIO_CONTATO_TITULO);

    inicioContatoPagina('home', false);
    expect(inicioPropPage())->toBeNull();
});

it('UC-SHOME-05 · início antigo: publicado mostra o texto, despublicado abre sem ele', function () {
    inicioContatoPagina('home', true);
    $this->get('/old')->assertOk()->assertSee(INICIO_CONTATO_TITULO)->assertSee(INICIO_CONTATO_CORPO);

    inicioContatoPagina('home', false);
    $html = $this->get('/old')->assertOk()->getContent();
    expect(str_contains($html, INICIO_CONTATO_TITULO))->toBeFalse('título despublicado apareceu');
    expect(str_contains($html, INICIO_CONTATO_CORPO))->toBeFalse('texto despublicado apareceu');
    expect(str_contains($html, 'hero__title'))->toBeFalse('título vazio no topo');
    expect(str_contains($html, 'hero__btn '))->toBeTrue('o botão do topo sumiu');
});

it('UC-SHOME-05 · contato: publicado mostra o texto, despublicado mostra o padrão com o formulário', function () {
    inicioContatoPagina('contact', true);
    $this->get('/c/contact-us')->assertOk()->assertSee(INICIO_CONTATO_TITULO)->assertSee(INICIO_CONTATO_CORPO);

    inicioContatoPagina('contact', false);
    $html = $this->get('/c/contact-us')->assertOk()->getContent();
    expect(str_contains($html, INICIO_CONTATO_TITULO))->toBeFalse('título despublicado apareceu');
    expect(str_contains($html, INICIO_CONTATO_CORPO))->toBeFalse('texto despublicado apareceu');
    expect($html)->toMatch('/<h1[^>]*>Fale conosco<\/h1>/');
    expect($html)->toContain('Conte o que você vende para marcarmos uma demonstração.');
    expect($html)->toContain('id="contact_form"');
    expect($html)->toContain(route('cms.submit.contact.form'));
});

it('UC-SHOME-05 · contato: com o texto despublicado, o formulário envia a mensagem', function () {
    inicioContatoPagina('contact', false);
    CmsSiteDetail::createOrUpdateSiteDetails(['notifiable_email' => 'destino@exemplo.test']);
    config(['mail.default' => 'array', 'mail.from' => ['address' => 'site@exemplo.test', 'name' => 'Site']]);

    $this->postJson('/c/submit-contact-form', [
        'name' => 'Visitante Teste', 'email' => 'visitante@exemplo.test', 'mobile' => '',
        'message' => 'Quero conhecer o sistema',
    ], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertJson(['success' => true]);

    $enviadas = Mail::mailer('array')->getSymfonyTransport()->messages();
    expect($enviadas)->toHaveCount(1);
    expect($enviadas->first()->getEnvelope()->getRecipients()[0]->getAddress())->toBe('destino@exemplo.test');
});
