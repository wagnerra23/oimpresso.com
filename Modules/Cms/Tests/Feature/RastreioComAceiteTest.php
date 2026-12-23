<?php

declare(strict_types=1);

use App\Business;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Modules\Cms\Entities\CmsPage;
use Modules\Cms\Entities\CmsSiteDetail;

uses(Tests\TestCase::class);

// @covers-us US-CMS-001

/**
 * UC-SHOME-06 — Analytics, Pixel e JavaScript livre só saem com aceite de cookies, e só no site público.
 *
 * Lê o HTML que o navegador recebe (sem cabeçalho X-Inertia): é nele que o código entra ou não.
 * `cms_site_details` e `cms_pages` são globais; toda escrita em transação revertida.
 * SKIP em SQLite: leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('cms_site_details') || ! Schema::hasTable('cms_pages')) {
        $this->markTestSkipped('Schema MySQL do CMS ausente.');
    }
    DB::beginTransaction();
    $this->withServerVariables(['REMOTE_ADDR' => long2ip(random_int(ip2long('10.0.0.1'), ip2long('10.255.255.254')))]);
    CmsPage::create(['type' => 'page', 'title' => 'Rastreio aceite teste', 'content' => '<p>x</p>', 'is_enabled' => 1]);
    $post = CmsPage::create(['type' => 'blog', 'title' => 'Rastreio aceite post', 'content' => '<p>x</p>', 'is_enabled' => 1]);
    $this->enderecos = [
        'home' => '/', 'página' => '/c/page/Rastreio-aceite-teste', 'blog' => '/c/blogs',
        'post' => '/c/blog/rastreio-aceite-post-'.$post->id,
        'contato' => '/c/contact-us', // mesmo layout Blade das versões /old
    ];
});

afterEach(fn () => DB::rollBack());

const RASTREIO_MARCAS = ['google_analytics' => 'GA-TESTE-ACEITE', 'fb_pixel' => 'PIXEL-TESTE-ACEITE', 'custom_js' => 'LIVRE-TESTE-ACEITE'];

function rastreioConfigurar(bool $ligado): void
{
    CmsSiteDetail::createOrUpdateSiteDetails(collect(RASTREIO_MARCAS)
        ->map(fn ($m) => $ligado ? "<script>window.__r='{$m}'</script>" : null)->all());
}

/** @param array{analytics: bool, marketing: bool}|string|null $aceite */
function rastreioAbrir(string $url, array|string|null $aceite): TestResponse
{
    $cookies = $aceite === null ? [] : [
        (string) config('services.consent.cookie_name') => is_array($aceite) ? json_encode($aceite) : $aceite,
    ];

    return test()->call('GET', $url, [], $cookies)->assertOk();
}

/** @return list<string> as chaves cujo código veio no HTML, como script e não como texto escapado */
function rastreioSaiu(TestResponse $r): array
{
    $html = (string) $r->getContent();

    return array_keys(array_filter(RASTREIO_MARCAS, fn ($m) => str_contains($html, "<script>window.__r='{$m}'</script>")));
}

it('UC-SHOME-06 · cada código sai só com a categoria aceita', function (string $tela, array|string|null $aceite, array $esperado) {
    rastreioConfigurar(true);

    expect(rastreioSaiu(rastreioAbrir($this->enderecos[$tela], $aceite)))->toBe($esperado);
})->with(['home', 'página', 'blog', 'post', 'contato'])->with([
    'sem resposta' => [null, []],
    'recusou' => [['analytics' => false, 'marketing' => false], []],
    'só análise' => [['analytics' => true, 'marketing' => false], ['google_analytics']],
    'só marketing' => [['analytics' => false, 'marketing' => true], ['fb_pixel']],
    'aceitou tudo' => [['analytics' => true, 'marketing' => true], ['google_analytics', 'fb_pixel', 'custom_js']],
    'cookie corrompido' => ['{nao-e-json', []],
]);

it('UC-SHOME-06 · sem nada configurado não há código nem aviso, mesmo com aceite', function (string $tela) {
    rastreioConfigurar(false);

    $r = rastreioAbrir($this->enderecos[$tela], ['analytics' => true, 'marketing' => true]);
    expect(rastreioSaiu($r))->toBe([]);
    $html = (string) rastreioAbrir($this->enderecos[$tela], null)->getContent();
    expect(str_contains($html, 'oi-consent-banner'))->toBeFalse();
    expect(preg_match('/(?:"|&quot;)rastreio(?:"|&quot;):true/', $html))->toBe(0);
})->with(['home', 'página', 'blog', 'post', 'contato']);

it('UC-SHOME-06 · com rastreio configurado o visitante é perguntado, inclusive no contato', function () {
    rastreioConfigurar(true);

    expect(preg_match('/(?:"|&quot;)rastreio(?:"|&quot;):true/', (string) rastreioAbrir('/', null)->getContent()))->toBe(1);
    expect(str_contains((string) rastreioAbrir('/c/contact-us', null)->getContent(), 'id="oi-consent-banner"'))->toBeTrue();
    $aceitou = (string) rastreioAbrir('/c/contact-us', ['analytics' => true, 'marketing' => true])->getContent();
    expect(str_contains($aceitou, 'id="oi-consent-banner"'))->toBeFalse();
});

it('UC-SHOME-06 · login e tela do ERP nunca recebem o código, mesmo com tudo aceito', function () {
    rastreioConfigurar(true);
    $tudo = ['analytics' => true, 'marketing' => true];

    expect(rastreioSaiu(rastreioAbrir('/login', $tudo)))->toBe([]);

    config(['constants.administrator_usernames' => 'rastreio_superadmin_test']);
    Business::firstOrCreate(['id' => 98], ['name' => 'Tenant fictício cms', 'currency_id' => 1]);
    $this->actingAs(User::firstOrCreate(['username' => 'rastreio_superadmin_test'], [
        'email' => 'rastreio_superadmin_test@test.local', 'password' => bcrypt('secret'),
        'business_id' => 98, 'first_name' => 'Rastreio', 'last_name' => 'Teste',
    ]));
    $erp = rastreioAbrir('/cms/site-details', $tudo);
    $erp->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/SiteDetails/Index')->missing('rastreio'));
    expect(rastreioSaiu($erp))->toBe([]);
});

it('UC-SHOME-06 · no endereço da associação nada vai a terceiros', function () {
    rastreioConfigurar(true);
    config(['uniafibro.apps' => ['app.associacao.test' => 'vivafibro']]);

    expect(rastreioSaiu(rastreioAbrir('http://app.associacao.test/c/blogs', ['analytics' => true, 'marketing' => true])))->toBe([]);
});
