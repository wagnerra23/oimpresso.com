<?php

declare(strict_types=1);

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Ponto\Tests\Feature\PontoTestCase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

uses(PontoTestCase::class);

/**
 * Permissão específica por ação nas rotas do Ponto ([W] 2026-12-22, "Sim, exigir").
 *
 * Até esta data as ações abaixo só exigiam `ponto.access`: `ponto.aprovacoes.manage`,
 * `ponto.colaboradores.manage`, `ponto.relatorios.view` e `ponto.configuracoes.manage` só
 * escondiam a aba (DataController / topnav). Quem tinha a URL decidia, gravava e gerava.
 *
 * Cada caso tem duas pontas: sem a permissão → 403; com ela → qualquer coisa menos 403 (o id
 * não existe, então o controller responde 404/422/redirect). A segunda ponta prova que o 403 vem
 * da permissão, e não de outra trava que barraria todo mundo.
 *
 * Tenant fictício 98 (ADR 0358). Nunca biz=4.
 *
 * @see Modules/Ponto/Http/routes.php
 */

const PERMROT_BIZ = 98;

function permRotUsuario(array $perms): User
{
    if (! DB::table('business')->where('id', PERMROT_BIZ)->exists()) {
        test()->markTestSkipped('Tenant fictício 98 ausente nesta lane.');
    }
    $u = User::factory()->create([
        'business_id' => PERMROT_BIZ,
        'user_type'   => 'user',
        'username'    => 'permrot-' . uniqid(),
        'allow_login' => 1,
    ]);
    foreach ($perms as $perm) {
        Permission::findOrCreate($perm, 'web');
        $u->givePermissionTo($perm);
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    session(['user.business_id' => PERMROT_BIZ, 'business.id' => PERMROT_BIZ]);

    // `fresh()`: o default de `allow_login` só existe no banco (ver IntercorrenciaContratoTest).
    return $u->fresh();
}

afterEach(function () {
    try {
        $ids = DB::table('users')->where('username', 'like', 'permrot-%')->pluck('id');
        foreach (User::whereIn('id', $ids)->get() as $u) {
            $u->syncPermissions([]);
        }
        DB::table('users')->whereIn('id', $ids)->delete();
    } catch (\Throwable $e) {
        // best-effort
    }
});

$uuid = '00000000-0000-4000-8000-000000000000';

dataset('rotas_com_permissao', [
    'aprovar intercorrência'    => ['post',   "/ponto/aprovacoes/{$uuid}/aprovar",   'ponto.aprovacoes.manage'],
    'rejeitar intercorrência'   => ['post',   "/ponto/aprovacoes/{$uuid}/rejeitar",  'ponto.aprovacoes.manage'],
    'aprovar em lote'           => ['post',   '/ponto/aprovacoes/lote',               'ponto.aprovacoes.manage'],
    'validar marcação REP-P'    => ['post',   '/ponto/aprovacoes/mobile/999999999/validar', 'ponto.aprovacoes.manage'],
    'nova escala (tela)'        => ['get',    '/ponto/escalas/create',                'ponto.configuracoes.manage'],
    'gravar escala'             => ['post',   '/ponto/escalas',                       'ponto.configuracoes.manage'],
    'editar escala (tela)'      => ['get',    '/ponto/escalas/999999999/edit',        'ponto.configuracoes.manage'],
    'atualizar escala'          => ['put',    '/ponto/escalas/999999999',             'ponto.configuracoes.manage'],
    'remover escala'            => ['delete', '/ponto/escalas/999999999',             'ponto.configuracoes.manage'],
    'turnos da escala'          => ['put',    '/ponto/escalas/999999999/turnos',      'ponto.configuracoes.manage'],
    'gravar colaborador'        => ['put',    '/ponto/colaboradores/999999999',       'ponto.colaboradores.manage'],
    // UC-BHSHOW-06 (BancoHoras/Show.casos.md)
    'ajustar banco de horas'    => ['post',   '/ponto/banco-horas/999999999/ajuste',  'ponto.colaboradores.manage'],
    'gerar relatório'           => ['get',    '/ponto/relatorios/he',                 'ponto.relatorios.view'],
    'cadastrar REP'             => ['post',   '/ponto/configuracoes/reps',            'ponto.configuracoes.manage'],
]);

it('sem a permissão específica a ação dá 403; com ela, não', function (string $metodo, string $url, string $perm) {
    $this->actingAs(permRotUsuario(['ponto.access']));
    $this->{$metodo . 'Json'}($url)->assertStatus(403);

    $this->actingAs(permRotUsuario(['ponto.access', $perm]));
    $status = $this->{$metodo . 'Json'}($url)->getStatusCode();
    expect($status)->not->toBe(403);
})->with('rotas_com_permissao');

it('as listas seguem abertas a ponto.access', function () {
    $this->actingAs(permRotUsuario(['ponto.access']));

    foreach (['/ponto/aprovacoes', '/ponto/escalas', '/ponto/colaboradores', '/ponto/relatorios'] as $url) {
        $this->inertiaGet($url)->assertStatus(200);
    }
});
