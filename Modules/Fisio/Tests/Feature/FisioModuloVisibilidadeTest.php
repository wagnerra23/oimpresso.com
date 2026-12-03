<?php

declare(strict_types=1);
// Cobre UC-FPN-01 (Fisio/Painel.casos.md) e UC-FPI-04 (Fisio/Pacientes/Index.casos.md).
// @covers-us US-FISIO-002
// @covers-us US-FISIO-070

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Fisio\Http\Controllers\DataController;
use Modules\Fisio\Tests\Support\FisioFixtures as F;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Módulo invisível para quem não o contratou (T-02): sem o pacote `fisio_module`, nem o
 * menu nem as rotas existem para o business. Habilitação é SÓ por pacote + permissão.
 *
 * Tenant 98 (com pacote) contra o 99 (sem). Usuários novos com EXATAMENTE as permissões
 * do caso (usuarioComPermissoes). ⚠️ SKIP em SQLite: leia assertions, não "0 failed" (LC-13).
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip()) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    $this->b98 = $this->seededTenant();
    $this->b99 = $this->seededSupportClientTenant();
    $this->u98 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->b98);
    $this->u99 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->b99);
    F::pacote([(int) $this->b98->id]);
});

/** Labels publicados na sidebar depois do modifyAdminMenu do Fisio (caminho real, não o fonte). */
function fisioMenuLabels(): array
{
    \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
    (new DataController())->modifyAdminMenu();

    return array_column((new \App\Services\LegacyMenuAdapter())->build(), 'label');
}

it('UC-FPN-01 · menu Fisio aparece para quem tem pacote e permissão, e some sem pacote', function () {
    F::como($this, $this->u98);
    expect(fisioMenuLabels())->toContain('Fisioterapia')->toContain('Pacientes');

    // Controle negativo 1: mesmo usuário com permissão, business SEM pacote → sem menu.
    F::como($this, $this->u99);
    expect(fisioMenuLabels())->not->toContain('Fisioterapia')->not->toContain('Pacientes');

    // Controle negativo 2: business COM pacote, usuário sem fisio.access → sem menu.
    $semPermissao = $this->usuarioComPermissoes([], $this->b98);
    F::como($this, $semPermissao);
    expect(fisioMenuLabels())->not->toContain('Fisioterapia');
});

it('UC-FPN-01 · o menu Fisio declara as abas do módulo na ordem do protótipo, cada uma apontando para a rota real', function () {
    F::como($this, $this->u98);
    \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
    (new DataController())->modifyAdminMenu();
    $fisio = collect((new \App\Services\LegacyMenuAdapter())->build())->firstWhere('label', 'Fisioterapia');

    $this->assertNotNull($fisio, 'o grupo Fisio deveria estar na sidebar');
    // Desde a US-FISIO-070 o Fisio é um link + `ghosts` (ADR 0182), como o Ponto: as abas de
    // toda tela saem desta lista. Antes eram 11 filhos de um dropdown, sem abas nas telas.
    $itens = collect($fisio['ghosts'] ?? [])
        ->map(fn ($g) => [$g['label'], parse_url($g['href'], PHP_URL_PATH)])
        ->all();

    expect($itens)->toBe([
        ['Painel', '/fisio'],
        ['Agenda', '/fisio/agenda'],
        ['Biblioteca', '/fisio/biblioteca'],
        ['Protocolos', '/fisio/protocolos'],
        // [W] 2026-12-03 ("pode colocar no menu"): Questionários ganhou a aba que não tinha.
        ['Questionários', '/fisio/questionarios'],
        ['Fila fiscal', '/fisio/fiscal'],
        // Recepção (declaração de comparecimento): quem tem fisio.access também abre
        // (US-FISIO-085, decisão [W] 2026-12-02).
        ['Recepção', '/fisio/recepcao'],
        // Configurações reúne WhatsApp, Agendamento pelo app e Primeira configuração.
        ['Configurações', '/fisio/configuracoes/whatsapp'],
    ]);

    // Lote N1 ([W] 2026-12-02): Pacientes saiu das abas do Fisio e virou item de topo do grupo SAÚDE.
    $pacientes = collect((new \App\Services\LegacyMenuAdapter())->build())->firstWhere('label', 'Pacientes');
    $this->assertNotNull($pacientes, 'Pacientes deveria ser item de topo da SAÚDE');
    expect($pacientes['group'] ?? null)->toBe('saude');
    expect(parse_url($pacientes['href'] ?? '', PHP_URL_PATH))->toBe('/fisio/pacientes');

    // Cada item abre: link de menu para rota inexistente seria 404 para a clínica.
    foreach ($itens as [, $rota]) {
        $this->get($rota)->assertOk();
    }
});

it('UC-FPN-01 · rotas do Fisio respondem 403 para business sem o pacote, e 200 com', function () {
    F::como($this, $this->u98);
    $this->get('/fisio')->assertOk();
    $this->get('/fisio/pacientes')->assertOk();
    $this->get('/fisio/biblioteca')->assertOk();
    $this->get('/fisio/agenda')->assertOk();
    $this->get('/fisio/protocolos')->assertOk();

    F::como($this, $this->u99);
    foreach (['/fisio', '/fisio/pacientes', '/fisio/biblioteca', '/fisio/agenda', '/fisio/protocolos',
              '/fisio/fiscal', '/fisio/configuracoes/agendamento', '/fisio/configuracoes/whatsapp', '/fisio/onboarding'] as $rota) {
        $this->get($rota)->assertForbidden();
    }
    // Escrita também barrada — nada é gravado no business sem módulo.
    $contato = F::contato((int) $this->b99->id, $this->u99->id);
    $this->post('/fisio/pacientes', ['contact_id' => $contato, 'sessions_per_week' => 3, 'main_complaint' => 'x'])->assertForbidden();
    expect(\Modules\Fisio\Entities\Patient::withoutGlobalScopes()->where('contact_id', $contato)->exists())->toBeFalse(); // SUPERADMIN: controle negativo
});

it('UC-FPI-04 · desligar o pacote corta o acesso no request seguinte (não depende de cache de menu)', function () {
    F::como($this, $this->u98);
    $this->get('/fisio/pacientes')->assertOk();

    F::trocarPacote((int) $this->b98->id, false);
    $this->get('/fisio/pacientes')->assertForbidden();

    F::trocarPacote((int) $this->b98->id, true);
    $this->get('/fisio/pacientes')->assertOk();
});

it('UC-FPI-04 · sem fisio.access, 403 mesmo com o pacote ativo', function () {
    // Âncora: na mesma empresa, com o pacote ligado, quem tem fisio.access entra — o 403 abaixo
    // vem da permissão que falta, não do pacote nem da rota.
    F::como($this, $this->usuarioComPermissoes([F::PERM_ACESSO], $this->b98));
    $this->get('/fisio/pacientes')->assertOk();

    $semAcesso = $this->usuarioComPermissoes([], $this->b98);
    F::como($this, $semAcesso);
    $this->get('/fisio/pacientes')->assertForbidden();
    expect($semAcesso->can(F::PERM_ACESSO))->toBeFalse()
        ->and(fisioMenuLabels())->not->toContain('Fisioterapia');
});
