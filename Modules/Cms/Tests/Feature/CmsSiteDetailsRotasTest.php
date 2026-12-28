<?php

declare(strict_types=1);

use App\Business;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

/**
 * `/cms/site-details` é uma tela só: abre em `index` e salva em `store`.
 *
 * O resource completo publicava também create/show/edit, que chamavam views que nunca existiram
 * (500), e update/destroy vazios, que respondiam 200 sem gravar nada.
 *
 * Tenant fictício 98 (ADR 0358), em transação revertida. SKIP em SQLite: leia assertions (LC-13).
 */
it('só index e store de site-details existem', function () {
    $rotas = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r) => str_starts_with($r->uri(), 'cms/site-details'))
        ->map(fn ($r) => $r->getActionMethod().' '.$r->uri())
        ->sort()->values()->all();

    expect($rotas)->toBe(['index cms/site-details', 'store cms/site-details']);
});

describe('com banco', function () {
    beforeEach(function () {
        if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('cms_site_details') || ! Schema::hasTable('business')) {
            $this->markTestSkipped('Schema MySQL do CMS ausente.');
        }
        DB::beginTransaction();
        config(['constants.administrator_usernames' => 'cmsrotas_superadmin_test']);

        Business::firstOrCreate(['id' => 98], ['name' => 'Tenant fictício cms', 'currency_id' => 1]);
        $this->actingAs(User::firstOrCreate(['username' => 'cmsrotas_superadmin_test'], [
            'email' => 'cmsrotas_superadmin_test@test.local',
            'password' => bcrypt('secret'),
            'business_id' => 98,
            'first_name' => 'Cmsrotas',
            'last_name' => 'Teste',
        ]));
    });

    afterEach(fn () => DB::rollBack());

    it('os endereços sem tela dão 404 para o superadmin, em vez de erro 500', function (string $caminho) {
        $this->get('/cms/site-details/'.$caminho)->assertNotFound();
    })->with(['create', '1', '1/edit']);

    it('gravar ou apagar por id não responde mais 200 sem fazer nada', function (string $verbo) {
        $this->{$verbo}('/cms/site-details/1')->assertNotFound();
    })->with(['put', 'delete']);

    it('a tela continua abrindo', function () {
        $this->get('/cms/site-details')->assertOk();
    });
});
