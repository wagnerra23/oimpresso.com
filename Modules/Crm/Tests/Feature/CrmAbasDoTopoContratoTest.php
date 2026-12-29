<?php

declare(strict_types=1);

use App\Services\FeatureFlagService;
use App\User;
use Modules\Crm\Http\Controllers\DataController;

uses(Tests\TestCase::class);

/**
 * Abas do topo das telas do CRM (`DataController::abasDoCrm`, lidas pelo ModuleTabs).
 *
 * Âncora: pendências CRM-01 e CRM-02, medidas em produção em 2026-11-25 (empresa sem as telas
 * novas ligadas, usuário "Operacional" sem Admin):
 *  - CRM-02: Relatórios e Configurações apareciam para quem leva 403 nelas. A aba tem de seguir o
 *    MESMO portão do controller da rota (ReportController/CrmSettingsController exigem Admin;
 *    Leads, Acompanhamentos, Campanhas e Login de contatos pedem a permissão own/all deles).
 *  - CRM-01: com a chave da tela nova desligada a rota devolve a Blade; a aba precisa sair com
 *    `recarrega` para não ser aberta como visita Inertia (janela de erro).
 *
 * Não toca banco: usuário e chaves são dublês. Não há tenant de dado aqui; o business_id 98 é só
 * o atributo passado ao serviço de chaves (ADR 0358).
 */
function abasUsuario(array $perms): User
{
    $user = Mockery::mock(User::class)->makePartial();
    $user->shouldReceive('can')->andReturnUsing(fn ($p) => in_array($p, $perms, true));
    auth()->setUser($user);

    return $user;
}

function abasChaves(array $ligadas): void
{
    app()->instance(FeatureFlagService::class, new class($ligadas)
    {
        public function __construct(private array $ligadas) {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return in_array($flag, $this->ligadas, true) && ($attrs['business_id'] ?? null) === 98;
        }
    });
}

function abasKeys(array $abas): array
{
    return array_column($abas, 'key');
}

it('CRM-02 · Operacional sem Admin não vê Relatórios nem Configurações', function () {
    abasUsuario(['crm.access_all_leads', 'crm.access_all_schedule', 'crm.access_all_campaigns', 'crm.access_contact_login']);
    abasChaves([]);

    $keys = abasKeys(DataController::abasDoCrm(98, false));

    expect($keys)->toBe(['dashboard', 'leads', 'follow-ups', 'campaigns', 'contacts-login', 'proposal-template', 'proposals']);
});

it('CRM-02 · Admin vê Relatórios e Configurações', function () {
    abasUsuario([]);
    abasChaves([]);

    $keys = abasKeys(DataController::abasDoCrm(98, true));

    expect($keys)->toContain('reports');
    expect($keys)->toContain('settings');
});

it('CRM-02 · sem a permissão own/all a aba some (a mesma regra do controller)', function () {
    abasUsuario(['crm.access_own_leads']);
    abasChaves([]);

    $keys = abasKeys(DataController::abasDoCrm(98, false));

    expect($keys)->toContain('leads');
    expect($keys)->not->toContain('follow-ups');
    expect($keys)->not->toContain('campaigns');
    expect($keys)->not->toContain('contacts-login');
});

it('CRM-01 · chave desligada marca a aba para recarregar; chave ligada não', function () {
    abasUsuario(['crm.access_all_campaigns', 'crm.access_contact_login']);
    abasChaves(['useV2CrmCampanhas']);

    $porKey = collect(DataController::abasDoCrm(98, true))->keyBy('key');

    expect($porKey['campaigns'])->not->toHaveKey('recarrega');
    expect($porKey['contacts-login']['recarrega'] ?? null)->toBeTrue();
    expect($porKey['proposals']['recarrega'] ?? null)->toBeTrue();
    expect($porKey['reports']['recarrega'] ?? null)->toBeTrue();
    // Configurações saiu da Blade no F5 (2026-12-17): é Inertia com qualquer chave.
    expect($porKey['settings'])->not->toHaveKey('recarrega');
    // Painel, Leads e Acompanhamentos são Inertia sem chave.
    expect($porKey['dashboard'])->not->toHaveKey('recarrega');
});

it('CRM-01 · a chave é lida para a empresa da sessão, não para outra', function () {
    abasUsuario(['crm.access_all_campaigns']);
    abasChaves(['useV2CrmCampanhas']);

    $porKey = collect(DataController::abasDoCrm(99, false))->keyBy('key');

    expect($porKey['campaigns']['recarrega'] ?? null)->toBeTrue();
});

it('CRM-03 · Pedido de ordem aparece com so.view_all ou so.view_own, e some sem as duas', function () {
    abasUsuario(['so.view_own']);
    abasChaves(['useV2CrmPedidos']);

    $porKey = collect(DataController::abasDoCrm(98, false))->keyBy('key');
    expect($porKey)->toHaveKey('order-request');
    expect($porKey['order-request']['href'])->toBe('/crm/order-request');
    expect($porKey['order-request'])->not->toHaveKey('recarrega');

    abasUsuario(['crm.access_all_leads']);
    expect(abasKeys(DataController::abasDoCrm(98, false)))->not->toContain('order-request');
});

it('CRM-04 · Modelo de proposta aparece para quem tem o módulo, antes de Propostas', function () {
    abasUsuario([]);
    abasChaves(['useV2CrmModeloProposta']);

    $abas = DataController::abasDoCrm(98, false);
    $keys = abasKeys($abas);
    $porKey = collect($abas)->keyBy('key');

    expect($porKey['proposal-template']['href'])->toBe('/crm/proposal-template');
    expect($porKey['proposal-template'])->not->toHaveKey('recarrega');
    expect(array_search('proposal-template', $keys, true))->toBe(array_search('proposals', $keys, true) - 1);

    // F5 (2026-12-17): a Blade saiu, então nem com a chave desligada a aba recarrega.
    abasChaves([]);
    $porKey = collect(DataController::abasDoCrm(98, false))->keyBy('key');
    expect($porKey['proposal-template'])->not->toHaveKey('recarrega');
});

it('CRM-05 · Marketplace B2B só para Admin e com o marketplace ligado (a regra do CrmMarketplaceController)', function () {
    abasUsuario([]);
    abasChaves(['useV2CrmMarketplace']);

    config()->set('constants.enable_b2b_marketplace', true);
    $abas = DataController::abasDoCrm(98, true);
    $keys = abasKeys($abas);
    $porKey = collect($abas)->keyBy('key');
    expect($porKey['b2b-marketplace']['href'])->toBe('/crm/b2b-marketplace');
    expect($porKey['b2b-marketplace'])->not->toHaveKey('recarrega');
    expect(array_search('b2b-marketplace', $keys, true))->toBe(array_search('proposals', $keys, true) + 1);

    // Sem Admin: o controller dá 403, a aba não aparece.
    expect(abasKeys(DataController::abasDoCrm(98, false)))->not->toContain('b2b-marketplace');

    // Admin, mas marketplace desligado na instalação: também 403.
    config()->set('constants.enable_b2b_marketplace', false);
    expect(abasKeys(DataController::abasDoCrm(98, true)))->not->toContain('b2b-marketplace');
});

it('CRM-06 · Fontes e estágios aparece com crm.access_sources ou crm.access_life_stage, antes de Configurações', function () {
    abasChaves(['useV2Taxonomias']);

    foreach (['crm.access_sources', 'crm.access_life_stage'] as $perm) {
        abasUsuario([$perm]);
        $abas = DataController::abasDoCrm(98, true);
        $keys = abasKeys($abas);
        $porKey = collect($abas)->keyBy('key');
        expect($porKey['taxonomies']['href'])->toBe('/taxonomies?type=source');
        expect($porKey['taxonomies'])->not->toHaveKey('recarrega');
        expect(array_search('taxonomies', $keys, true))->toBe(array_search('settings', $keys, true) - 1);
    }

    abasUsuario(['crm.access_all_leads']);
    expect(abasKeys(DataController::abasDoCrm(98, true)))->not->toContain('taxonomies');

    abasUsuario(['crm.access_sources']);
    abasChaves([]);
    $porKey = collect(DataController::abasDoCrm(98, true))->keyBy('key');
    expect($porKey['taxonomies']['recarrega'] ?? null)->toBeTrue();
});
