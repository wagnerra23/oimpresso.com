<?php

declare(strict_types=1);

use App\Business;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Cms\Entities\CmsPage;

uses(Tests\TestCase::class, DatabaseTransactions::class);

// @covers-us US-CMS-004

/**
 * O que os testes estruturais do Cms (Wave 16 a 28) guardavam de comportamento, agora provado rodando.
 * Precisa do schema MySQL do Cms; a escrita fica em transação revertida, no tenant fictício 98.
 */
const BIZ_CMS_UNICO = 98;

function cmsUnicoSuperadmin(): User
{
    config(['constants.administrator_usernames' => 'cms_unico_test']);
    Business::firstOrCreate(['id' => BIZ_CMS_UNICO], ['name' => 'Tenant fictício cms', 'currency_id' => 1]);

    return User::firstOrCreate(['username' => 'cms_unico_test'], [
        'email' => 'cms_unico_test@test.local', 'password' => bcrypt('secret'),
        'business_id' => BIZ_CMS_UNICO, 'first_name' => 'Cms', 'last_name' => 'Teste',
    ]);
}

// Decisão [W] 2026-12-22: "Sim, site único". O Cms é o site institucional, igual para todos; uma
// coluna de empresa nestas tabelas muda essa decisão e precisa voltar ao Wagner.
it('o Cms é um site só: nenhuma tabela dele separa conteúdo por empresa', function (string $tabela) {
    expect(Schema::hasTable($tabela))->toBeTrue();
    expect(Schema::hasColumn($tabela, 'business_id'))->toBeFalse();
})->with(['cms_pages', 'cms_page_metas', 'cms_site_details']);

it('criar e editar página pelo painel registra no log quem, qual página e a situação', function () {
    Log::spy();
    $dono = cmsUnicoSuperadmin();
    $this->actingAs($dono);

    $this->post('/cms/cms-page', ['type' => 'blog', 'title' => 'Site unico criada', 'content' => 'x', 'is_enabled' => 1])
        ->assertSessionHasNoErrors();
    $pagina = CmsPage::where('title', 'Site unico criada')->firstOrFail();

    Log::shouldHaveReceived('info')->withArgs(fn ($msg, $ctx = []) => $msg === 'cms.page.created'
        && $ctx == ['biz' => BIZ_CMS_UNICO, 'page_id' => $pagina->id, 'type' => 'blog', 'created_by' => $dono->id])->once();

    $this->put('/cms/cms-page/'.$pagina->id, ['type' => 'blog', 'title' => 'Site unico criada', 'content' => 'x'])
        ->assertSessionHasNoErrors();

    Log::shouldHaveReceived('info')->withArgs(fn ($msg, $ctx = []) => $msg === 'cms.page.updated'
        && $ctx == ['biz' => BIZ_CMS_UNICO, 'page_id' => $pagina->id, 'is_enabled' => false])->once();
});

it('a página chega ao site com o endereço e a imagem de destaque prontos', function () {
    CmsPage::where('type', 'blog')->delete();
    CmsPage::create(['type' => 'blog', 'title' => 'Site Unico Post', 'content' => 'x', 'is_enabled' => 1, 'feature_image' => 'foto da capa.png']);

    $this->get('/c/blogs')->assertOk()->assertInertia(fn ($p) => $p
        ->where('posts.0.slug', 'site-unico-post')
        ->where('posts.0.feature_image_url', asset('/uploads/cms/foto%20da%20capa.png')));
});

// Decisão [W] (proibicoes.md §5 2026-07-27): num ERP não se elimina PII por prazo. O módulo não
// pode anunciar uma eliminação que não existe e não deve existir.
it('o Cms não anuncia eliminação automática por prazo', function () {
    expect(file_exists(base_path('Modules/Cms/Config/retention.php')))->toBeFalse();

    $manifesto = json_decode(file_get_contents(base_path('Modules/Cms/module.json')), true, 512, JSON_THROW_ON_ERROR);
    expect($manifesto['name'])->toBe('Cms')
        ->and(array_keys($manifesto))->not->toContain('retention_days')
        ->and(array_keys($manifesto))->not->toContain('retention_config');
});
