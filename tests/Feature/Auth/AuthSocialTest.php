<?php

namespace Tests\Feature\Auth;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Login social do núcleo (`/auth/{provider}/redirect` e `/callback`).
 *
 * Um 302 sozinho não prova nada: toda saída do controller é 302. Cada teste confere para onde a pessoa
 * vai e qual mensagem ela lê. As credenciais são fictícias.
 */
class AuthSocialTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Um visitante por teste: as rotas aceitam 10 por minuto por IP e o cache do CT 100 persiste.
        $this->withServerVariables(['REMOTE_ADDR' => long2ip(random_int(ip2long('10.0.0.1'), ip2long('10.255.255.254')))]);
    }

    private function mensagem(string $url): string
    {
        $this->get($url)->assertRedirect('/login')->assertSessionHas('status.success', 0);
        $this->assertGuest();

        return (string) session('status.msg');
    }

    public function test_sem_credencial_volta_ao_login_dizendo_o_que_configurar(): void
    {
        config(['services.google.client_id' => null, 'services.microsoft.client_id' => null]);

        $this->assertStringContainsString('GOOGLE_CLIENT_ID', $this->mensagem('/auth/google/redirect'));
        $this->assertStringContainsString('MICROSOFT_CLIENT_ID', $this->mensagem('/auth/microsoft/redirect'));
    }

    /**
     * O pacote laravel/socialite não está no composer.json: mesmo com credencial, o login social não
     * começa, e a pessoa volta ao login com aviso em vez de erro 500. Quando o pacote entrar, este teste
     * fica vermelho e deve passar a exigir o endereço do provedor.
     */
    public function test_com_credencial_e_sem_o_pacote_volta_ao_login_com_aviso(): void
    {
        config(['services.google.client_id' => 'cliente-ficticio', 'services.microsoft.client_id' => 'cliente-ficticio']);

        $this->assertSame('Não foi possível iniciar o login com Google.', $this->mensagem('/auth/google/redirect'));
        $this->assertSame('Não foi possível iniciar o login com Microsoft.', $this->mensagem('/auth/microsoft/redirect'));
    }

    public function test_retorno_sem_autorizacao_nao_abre_sessao(): void
    {
        $this->assertSame('Falha ao autenticar com Google. Tente novamente.', $this->mensagem('/auth/google/callback'));
    }

    public function test_provider_invalido_retorna_404(): void
    {
        // O regex where('provider', 'google|microsoft') barra os outros provedores.
        $this->get('/auth/facebook/redirect')->assertNotFound();
        $this->get('/auth/facebook/callback')->assertNotFound();
    }

    public function test_pagina_de_login_renderiza_inertia_site_login(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page->component('Site/Login'));
    }

    public function test_pagina_de_register_renderiza_inertia_site_register(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page->component('Site/Register'));
    }
}
