<?php

declare(strict_types=1);

use App\Exceptions\Handler;
use Illuminate\Support\Facades\Route;

/** UC-SHELL-45: a página de acesso negado fala português e diz o que fazer. */
it('UC-SHELL-45 · a página de acesso negado sai em português, com o caminho de volta', function () {
    foreach (['fabrica' => 'Unauthorized action.', 'vazia' => '', 'propria' => 'Seu usuário só fecha o próprio caixa.'] as $rota => $motivo) {
        Route::get("/zz-negado/{$rota}", fn () => abort(403, $motivo));
    }
    $this->actingAs(new \App\User);
    foreach (['fabrica', 'vazia'] as $rota) {
        $this->get("/zz-negado/{$rota}")->assertForbidden()->assertSee('Seu usuário não tem acesso a esta tela')->assertSee('peça o acesso a quem administra o sistema')
            ->assertSee('Ir para o início')->assertDontSee('Unauthorized')->assertDontSee('Forbidden');
    }
    $this->get('/zz-negado/propria')->assertForbidden()->assertSee('Seu usuário só fecha o próprio caixa.');
    // Quem chama por programa continua lendo o mesmo texto.
    $this->getJson('/zz-negado/fabrica')->assertForbidden()->assertJsonPath('message', 'Unauthorized action.');
});

it('UC-SHELL-45 · quem abre um link sem ter usuário não lê sobre usuário nem administrador', function () {
    Route::get('/zz-link', fn () => 'ok')->middleware('signed')->name('zz.link');
    Route::getRoutes()->refreshNameLookups();
    Route::get('/zz-publica', fn () => abort(403, 'Link expirado ou bloqueado. Peça um novo à empresa.'));
    $vencido = \Illuminate\Support\Facades\URL::temporarySignedRoute('zz.link', now()->subMinute());

    $this->get($vencido)->assertForbidden()->assertSee('Este link não vale mais')->assertSee('Peça um novo a quem enviou')
        ->assertDontSee('Invalid signature')->assertDontSee('usuário')->assertDontSee('administra')->assertDontSee('/home');
    $this->get('/zz-publica')->assertForbidden()->assertSee('Link expirado ou bloqueado.')->assertDontSee('usuário')->assertDontSee('administra')->assertDontSee('/home');

    // Com usuário, o link vencido diz a mesma coisa e deixa voltar.
    $this->actingAs(new \App\User)->get($vencido)->assertForbidden()->assertSee('Este link não vale mais')->assertSee('Ir para o início');
});

it('UC-SHELL-45 · o motivo de fábrica não é mostrado; o escrito em português, sim', function (string $mensagem, ?string $motivo) {
    expect(Handler::motivoDaRecusa($mensagem))->toBe($motivo);
})->with([['Forbidden', null], ['Invalid signature.', null], ['This action is unauthorized.', null], ['User does not have the right permissions.', null], ['  ', null], ['Sem permissão para esta tela.', 'Sem permissão para esta tela.']]);
