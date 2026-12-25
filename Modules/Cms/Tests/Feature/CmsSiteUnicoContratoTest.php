<?php

declare(strict_types=1);

use App\Business;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Cms\Entities\CmsPage;
use Modules\Cms\Entities\CmsSiteDetail;
use Spatie\Activitylog\Models\Activity;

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

/** Linhas da trilha de um registro, na ordem em que foram gravadas. */
function cmsUnicoTrilha(\Illuminate\Database\Eloquent\Model $registro): \Illuminate\Support\Collection
{
    return Activity::where('subject_type', $registro::class)->where('subject_id', $registro->getKey())->orderBy('id')->get();
}

it('criar, editar e excluir página deixam na auditoria quem fez e o que mudou, sem o texto', function () {
    $dono = cmsUnicoSuperadmin();
    $this->actingAs($dono);
    $dados = ['type' => 'testimonial', 'title' => 'Fulana Auditada', 'content' => 'fone (48) 99999-1234'];

    $this->post('/cms/cms-page', $dados + ['is_enabled' => 1])->assertSessionHasNoErrors();
    $pagina = CmsPage::where('title', 'Fulana Auditada')->firstOrFail();

    // Salvar sem mudar nada não vira registro; mudar o texto e despublicar vira um só.
    $this->put('/cms/cms-page/'.$pagina->id, $dados + ['is_enabled' => 1])->assertSessionHasNoErrors();
    $this->put('/cms/cms-page/'.$pagina->id, ['content' => 'texto novo, a@exemplo.test'] + $dados)->assertSessionHasNoErrors();
    $this->delete('/cms/cms-page/'.$pagina->id.'?type=testimonial', [], ['X-Requested-With' => 'XMLHttpRequest'])->assertJson(['success' => true]);

    $trilha = cmsUnicoTrilha($pagina);
    expect($trilha->pluck('event')->all())->toBe(['created', 'updated', 'deleted']);
    expect($trilha->pluck('causer_id')->unique()->all())->toBe([$dono->id]);

    $edicao = $trilha[1]->properties;
    expect($edicao['campos'])->toContain('content', 'is_enabled')->not->toContain('title', 'type');
    expect((int) $edicao['old']['is_enabled'])->toBe(1);
    expect((int) $edicao['attributes']['is_enabled'])->toBe(0);
    expect($trilha[2]->properties['registro']['type'])->toBe('testimonial');

    foreach (['Fulana', '99999-1234', 'a@exemplo.test'] as $pessoal) {
        expect(str_contains($trilha->toJson(JSON_UNESCAPED_UNICODE), $pessoal))->toBeFalse("dado pessoal na auditoria: {$pessoal}");
    }
});

it('mudar uma configuração do site deixa na auditoria a chave e quem mudou, sem o valor', function () {
    $dono = cmsUnicoSuperadmin();
    CmsSiteDetail::createOrUpdateSiteDetails(['notifiable_email' => 'antes@exemplo.test']);
    $config = CmsSiteDetail::where('site_key', 'notifiable_email')->firstOrFail();
    $antes = cmsUnicoTrilha($config)->count();

    $this->actingAs($dono)->post('/cms/site-details', ['notifiable_email' => 'depois@exemplo.test'])->assertSessionHasNoErrors();
    expect(CmsSiteDetail::getValue('notifiable_email'))->toBe('depois@exemplo.test');

    $novas = cmsUnicoTrilha($config)->slice($antes)->values();
    expect($novas)->toHaveCount(1);
    expect($novas[0]->event)->toBe('updated');
    expect($novas[0]->causer_id)->toBe($dono->id);
    expect($novas[0]->properties['campos'])->toBe(['site_value']);
    expect($novas[0]->properties['registro'])->toBe(['site_key' => 'notifiable_email']);
    expect(str_contains($novas->toJson(), 'exemplo.test'))->toBeFalse('e-mail na auditoria');
});
