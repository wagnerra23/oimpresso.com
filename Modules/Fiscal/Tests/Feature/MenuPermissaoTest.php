<?php

declare(strict_types=1);

use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Facades\Menu;
use Modules\Fiscal\Http\Controllers\DataController;

uses(Tests\TestCase::class);

/**
 * Menu × permissão da rota (auditoria Fiscal 2026-11-05, lote 1.2).
 *
 * ÂNCORA (regra escrita, não o código): R-FISCAL-003 · memory/requisitos/Fiscal/SPEC.md —
 * gate POR SUB-FEATURE; sem `fiscal.nfe.view` o GET /fiscal/nfe é 403. Um item de menu
 * que aparece para quem a rota recusa é a mesma regra escrita duas vezes e discordando.
 *
 * Monta o menu DE VERDADE (App\Services\Menu, o mesmo builder do AdminSidebarMenu) e lê
 * as URLs publicadas — não procura texto no arquivo do DataController.
 *
 * Tenant 98 (fictício, ADR 0358). Nunca biz=4.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: usuário/papel Spatie exigem schema MySQL UltimatePOS (ADR 0358)');
    }
    if (! Schema::hasTable('roles')) {
        $this->markTestSkipped('roles ausente — schema UltimatePOS não migrado');
    }

    // Pacote ativo: este teste é sobre PERMISSÃO, o pacote tem teste próprio.
    $util = \Mockery::mock(ModuleUtil::class)->makePartial();
    $util->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    app()->instance(ModuleUtil::class, $util);

    $this->b98 = $this->seededTenant();
});

/**
 * Abas (ghosts) da entrada "Fiscal" que o DataController publica para este usuário.
 * Desde [W] 2026-12-21 o Fiscal é UMA entrada → /fiscal com as sub-telas como abas; o item
 * solto deu lugar à aba, e a regra de não mostrar link que dá 403 vale para cada aba.
 * Também confere que não sobra item solto: toda URL fiscal publicada é a entrada /fiscal.
 */
function fiscalMenuUrls(\App\User $user, int $businessId): array
{
    test()->actingAs($user);
    session(['business.id' => $businessId, 'user.business_id' => $businessId]);

    Menu::destroy();
    Menu::create('admin-sidebar-menu', fn () => null);
    (new DataController())->modifyAdminMenu();

    $itens = collect(Menu::instance('admin-sidebar-menu')->getItems())
        ->filter(fn ($item) => str_starts_with((string) parse_url($item->getUrl(), PHP_URL_PATH), '/fiscal')
            || str_starts_with((string) parse_url($item->getUrl(), PHP_URL_PATH), '/nfe-brasil'))
        ->values();

    if ($itens->isEmpty()) {
        return [];
    }

    expect($itens)->toHaveCount(1)
        ->and(parse_url($itens[0]->getUrl(), PHP_URL_PATH))->toBe('/fiscal');

    return collect(data_get($itens[0]->getProperties(), 'attributes.ghosts', []))
        ->pluck('href')
        ->values()
        ->all();
}

it('cada permissão de tela mostra só a aba da sua rota', function (string $permissao, array $rotas) {
    $u = $this->usuarioComPermissoes(['fiscal.access', $permissao], $this->b98);

    expect(fiscalMenuUrls($u, (int) $this->b98->id))->toBe($rotas);
})->with([
    // fiscal.nfe.view abre as notas e os eventos (EventosController usa a mesma permissão).
    'NF-e · NFC-e e Eventos' => ['fiscal.nfe.view', ['/fiscal/nfe', '/fiscal/eventos']],
    // Onda E (UC-FNFSE-18): a lista de NFS-e ganhou entrada no menu, com o gate da rota.
    'NFS-e' => ['fiscal.nfse.view', ['/fiscal/nfse']],
    'Manifesto DF-e' => ['fiscal.dfe.manage', ['/fiscal/dfe']],
    'Certificado' => ['fiscal.config.edit', ['/fiscal/config']],
    'Tributação' => ['nfe.tributacao.manage', ['/nfe-brasil/tributacao']],
    'SPED e livros' => ['fiscal.sped.export', ['/fiscal/sped']],
]);

it('só fiscal.access, sem permissão de tela nenhuma, não ganha entrada nem aba que daria 403', function () {
    $u = $this->usuarioComPermissoes(['fiscal.access'], $this->b98);

    expect(fiscalMenuUrls($u, (int) $this->b98->id))->toBe([]);
});

it('controle: com todas as permissões de tela aparecem todas as abas, na ordem do protótipo', function () {
    $u = $this->usuarioComPermissoes(
        ['fiscal.access', 'fiscal.nfe.view', 'fiscal.nfse.view', 'fiscal.dfe.manage', 'fiscal.config.edit', 'nfe.tributacao.manage', 'fiscal.sped.export'],
        $this->b98
    );

    expect(fiscalMenuUrls($u, (int) $this->b98->id))
        ->toBe(['/fiscal/nfe', '/fiscal/nfse', '/fiscal/eventos', '/fiscal/dfe', '/fiscal/config', '/nfe-brasil/tributacao', '/fiscal/sped']);
});

it('MDF-e · CT-e: com a flag da empresa ligada, fiscal.access basta e a aba vem depois da NFS-e; desligada, some', function () {
    $u = $this->usuarioComPermissoes(['fiscal.access', 'fiscal.nfse.view'], $this->b98);

    config(['feature-flags.forced_on' => 'useV2FiscalTransporte']);
    expect(fiscalMenuUrls($u, (int) $this->b98->id))->toBe(['/fiscal/nfse', '/fiscal/transporte']);

    config(['feature-flags.forced_on' => '']);
    expect(fiscalMenuUrls($u, (int) $this->b98->id))->toBe(['/fiscal/nfse']);
});

it('DAS: com a flag da empresa ligada, fiscal.access basta para ver a aba; desligada, some (a rota dá 404)', function () {
    $u = $this->usuarioComPermissoes(['fiscal.access'], $this->b98);

    config(['feature-flags.forced_on' => 'useV2FiscalDas']);
    expect(fiscalMenuUrls($u, (int) $this->b98->id))->toBe(['/fiscal/das']);

    config(['feature-flags.forced_on' => '']);
    expect(fiscalMenuUrls($u, (int) $this->b98->id))->toBe([]);
});
