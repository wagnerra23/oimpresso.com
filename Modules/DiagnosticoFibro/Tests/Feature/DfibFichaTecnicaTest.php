<?php

declare(strict_types=1);
// @covers-us US-DFIB-016

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\DiagnosticoFibro\Services\DfibConfirmacao;
use Modules\DiagnosticoFibro\Services\DfibFichaTecnica;
use Modules\DiagnosticoFibro\Services\DfibModos;
use Modules\DiagnosticoFibro\Tests\Support\DfibCenario as C;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-DFIB-016 (ADR 0458 D12 · CFM 2.454/2026): a clínica baixa a ficha técnica em PDF com a frase do
 * D2, a versão do núcleo, o modo, os limites do D9 e os dados de entrada; só o administrador da
 * empresa baixa. Tenant 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite (LC-13): roda na lane MySQL.
 */
beforeEach(function () {
    if ($motivo = C::motivoDeSkip()) {
        $this->markTestSkipped($motivo);
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->modos = C::liberar([$this->b98, $this->b99]);
    $this->admin = $this->usuarioComPermissoes([], $this->seededTenant());
    $papel = Role::firstOrCreate(['name' => "Admin#{$this->b98}", 'business_id' => $this->b98, 'guard_name' => 'web']);
    $this->admin->assignRole($papel);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->actingAs($this->admin->fresh());
    session(['user.business_id' => $this->b98]);
});

it('US-DFIB-016 · contrato da rota: sem login 302 /login, módulo desligado 404, quem não é administrador 403', function () {
    $this->get('/diagnostico-fibro/ficha-tecnica')->assertNotFound(); // pacote, mas modo desligado

    C::pesquisa($this->modos, $this->b98);
    $this->actingAs($this->usuarioComPermissoes([DfibModos::PERMISSAO], $this->seededTenant()))
        ->get('/diagnostico-fibro/ficha-tecnica')->assertForbidden();
    $this->actingAs($this->usuarioComPermissoes([], $this->seededTenant()))
        ->get('/diagnostico-fibro/ficha-tecnica')->assertForbidden();

    auth()->logout();
    $this->get('/diagnostico-fibro/ficha-tecnica')->assertRedirect('/login');
});

it('US-DFIB-016 · o administrador baixa um PDF não vazio', function () {
    C::pesquisa($this->modos, $this->b98);
    $r = $this->get('/diagnostico-fibro/ficha-tecnica')->assertOk();

    expect($r->headers->get('content-type'))->toContain('application/pdf')
        ->and((string) $r->headers->get('content-disposition'))->toContain('attachment')
        ->and(substr((string) $r->getContent(), 0, 5))->toBe('%PDF-')
        ->and(strlen((string) $r->getContent()))->toBeGreaterThan(1000);
});

it('US-DFIB-016 · administrador de outra empresa não baixa a ficha da 98', function () {
    C::pesquisa($this->modos, $this->b98);
    $outro = $this->usuarioComPermissoes([], $this->seededSupportClientTenant());
    $outro->assignRole(Role::firstOrCreate(['name' => "Admin#{$this->b99}", 'business_id' => $this->b99, 'guard_name' => 'web']));
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->actingAs($outro->fresh());
    session(['user.business_id' => $this->b98]);
    $this->get('/diagnostico-fibro/ficha-tecnica')->assertForbidden();
});

it('US-DFIB-016 · a ficha traz a frase do D2, a versão da constante do núcleo, o modo, os limites e os dados de entrada', function () {
    C::pesquisa($this->modos, $this->b98);
    $ficha = app(DfibFichaTecnica::class);
    $dados = $ficha->dados($this->b98, 'Clínica fictícia 98');
    $html = $ficha->html($dados);

    expect($dados['versao'])->toBe(DfibConfirmacao::VERSAO_NUCLEO)
        ->and($dados['versao'])->toBe(config('diagnosticofibro.versao_algoritmo'))
        ->and($dados['modo'])->toBe(DfibModos::PESQUISA)
        ->and($html)->toContain((string) config('diagnosticofibro.uso_pretendido'))
        ->and($html)->toContain('Não emite diagnóstico; a decisão diagnóstica é exclusiva do médico.')
        ->and($html)->toContain('Versão do núcleo de cálculo: '.DfibConfirmacao::VERSAO_NUCLEO)
        ->and($html)->toContain('Modo vigente nesta empresa: pesquisa')
        ->and($html)->toContain('Dados de entrada ('.DfibConfirmacao::ITENS.' itens)');
    foreach ([...config('diagnosticofibro.limites_criterio'), ...config('diagnosticofibro.dados_entrada')] as $texto) {
        expect($html)->toContain(e($texto));
    }

    // Modo de cada empresa: a 99, com pacote e sem troca, fica desligada.
    expect($ficha->dados($this->b99, 'Clínica fictícia 99')['modo'])->toBe(DfibModos::DESLIGADO);
});

it('US-DFIB-016 · os limites têm fonte única: o JSON do componente regulado, que a tela importa', function () {
    $regulado = dirname(__DIR__, 2).'/Resources/js/Regulado';
    $json = json_decode((string) file_get_contents("{$regulado}/limites-criterio.json"), true);
    $tsx = (string) file_get_contents("{$regulado}/ConfirmacaoItens.tsx");

    expect($json)->toBeArray()->toHaveCount(4)
        ->and(config('diagnosticofibro.limites_criterio'))->toEqual($json)
        ->and($tsx)->toContain("import LIMITES from './limites-criterio.json';");
    foreach ($json as $limite) {
        expect($tsx)->not->toContain($limite); // nenhuma cópia literal na tela
    }
});
