<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Cms\Entities\CmsSiteDetail;

uses(Tests\TestCase::class);

/**
 * Página pública de contato (`/c/contact-us`, Blade `cms::frontend.pages.contact_us`).
 *
 * Medido em produção em 2026-11-14: textos fixos em inglês ("Contact Us", "Send Message",
 * "Call Us", "All Rights Reserved"), `lang="en"` e os valores de exemplo do instalador
 * aparecendo como contato real (telefone `0000000000`, e-mail `*@example.com`).
 *
 * Os contatos vêm de Cms › Detalhes do site (`cms_site_details`, chaves `contact_us` e
 * `mail_us`). `cms_site_details` não tem business_id: é o site da instalação. Toda escrita
 * fica em transação revertida (§5 2026-09-18). SKIP em SQLite — leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: a página lê o schema MySQL do CMS.');
    }
    if (! Schema::hasTable('cms_site_details')) {
        $this->markTestSkipped('Schema ausente — rode migrations primeiro.');
    }
    DB::beginTransaction();
    // Um visitante por teste: o limite de envios é por IP e o cache pode persistir entre testes (CT 100).
    $this->withServerVariables(['REMOTE_ADDR' => long2ip(random_int(ip2long('10.0.0.1'), ip2long('10.255.255.254')))]);

    // Produção tem a página de sistema layout=contact (criada pela migration de dados padrão
    // do Cms, id 4). O banco do CI vem do schema e não traz a linha.
    if (! DB::table('cms_pages')->where('type', 'page')->where('layout', 'contact')->exists()) {
        DB::table('cms_pages')->insert([
            // Mesmos valores da migration de dados padrão (o que está em produção hoje):
            // o título e o parágrafo do topo são DADO do Cms, não texto fixo da view.
            'type' => 'page', 'layout' => 'contact', 'title' => 'Contact Us',
            'content' => '<p>We are happy to receive your message.</p>',
            'created_by' => 0, 'is_enabled' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
});

afterEach(fn () => DB::rollBack());

/** Com destinatário e o e-mail preso em memória: sem destino nenhum, a resposta é de falha. */
function contatoPublicoDados(array $troca = []): array
{
    CmsSiteDetail::createOrUpdateSiteDetails(['notifiable_email' => 'destino@exemplo.test']);
    config(['mail.default' => 'array', 'mail.from' => ['address' => 'site@exemplo.test', 'name' => 'Site']]);

    return array_merge([
        'name' => 'Visitante Teste',
        'email' => 'visitante@exemplo.test',
        'mobile' => '',
        'message' => 'Quero conhecer o sistema',
    ], $troca);
}

it('o envio tem limite próprio: navegar no site não gasta, e o 6º envio no minuto dá 429', function () {
    $dados = contatoPublicoDados();
    foreach (range(1, 6) as $i) {
        $this->get('/c/contact-us')->assertOk();
    }
    foreach (range(1, 5) as $i) {
        $this->postJson('/c/submit-contact-form', $dados)->assertOk()->assertJson(['success' => true]);
    }

    $this->postJson('/c/submit-contact-form', $dados)->assertStatus(429);
    $this->get('/c/contact-us')->assertOk(); // o site segue aberto para quem estourou o envio

    // Outro visitante não é afetado.
    $this->withServerVariables(['REMOTE_ADDR' => long2ip(random_int(ip2long('11.0.0.1'), ip2long('11.255.255.254')))])
        ->postJson('/c/submit-contact-form', $dados)->assertOk();
});

it('sem AJAX, o envio volta para a página de contato com a mensagem', function () {
    $this->post('/c/submit-contact-form', contatoPublicoDados())
        ->assertRedirect(route('cms.contact.us'))
        ->assertSessionHas('status', ['success' => true, 'msg' => __('cms::lang.we_will_contact_soon')]);
});

it('sem AJAX, dado inválido ou campo-isca preenchido volta com o erro', function (array $troca, string $campo) {
    $this->post('/c/submit-contact-form', contatoPublicoDados($troca))
        ->assertRedirect(route('cms.contact.us'))
        ->assertSessionHasErrors($campo)
        ->assertSessionMissing('status');
})->with([
    'e-mail inválido' => [['email' => 'nao-e-email'], 'email'],
    'campo-isca' => [['_gotcha' => 'sou um robô'], '_gotcha'],
]);

it('sem JavaScript, a página diz que a mensagem foi enviada, uma vez só, e limpa o formulário', function () {
    $this->get('/c/contact-us')->assertOk()->assertDontSee('resultado-envio');

    $html = $this->followingRedirects()->post('/c/submit-contact-form', contatoPublicoDados())->assertOk()->getContent();
    expect($html)->toContain('role="status" id="resultado-envio"', 'Mensagem enviada. Nossa equipe entrará em contato.');
    expect(str_contains($html, 'Quero conhecer o sistema'))->toBeFalse('mensagem enviada continuou no formulário');

    $this->get('/c/contact-us')->assertOk()->assertDontSee('resultado-envio');
});

it('sem JavaScript, dado inválido mostra o motivo e mantém o que foi digitado, escapado', function () {
    $html = $this->followingRedirects()->post('/c/submit-contact-form', contatoPublicoDados([
        'email' => 'nao-e-email', 'name' => '"><script>alert(1)</script>',
    ]))->assertOk()->getContent();

    expect($html)->toContain('role="alert" id="resultado-envio"', 'E-mail inválido.', 'value="nao-e-email"', 'Quero conhecer o sistema</textarea>');
    expect(str_contains($html, 'Mensagem enviada. Nossa equipe entrará em contato.</p>'))->toBeFalse('disse que enviou');
    expect(str_contains($html, '<script>alert(1)</script>'))->toBeFalse('texto do visitante saiu sem escape');
});

it('sem JavaScript, falha no envio avisa e mantém o que foi digitado', function () {
    $this->mock(\Modules\Cms\Services\CmsLeadService::class, fn ($m) => $m->shouldReceive('capturar')->once()->andThrow(new \RuntimeException('servidor de e-mail recusou')));

    $html = $this->followingRedirects()->post('/c/submit-contact-form', contatoPublicoDados())->assertOk()->getContent();
    expect($html)->toContain('role="alert" id="resultado-envio"', 'Não foi possível enviar. Tente novamente em alguns minutos.', 'Quero conhecer o sistema</textarea>');
    expect(str_contains($html, 'servidor de e-mail recusou'))->toBeFalse('erro técnico apareceu para o visitante');
});

it('os textos fixos da página de contato saem em português, sem login', function () {
    $html = $this->get('/c/contact-us')->assertOk()->getContent();

    expect($html)->toContain('lang="pt-BR"');
    expect($html)->toContain('Fale conosco'); // menu do layout
    expect($html)->toContain('Enviar mensagem');
    expect($html)->toContain('Todos os direitos reservados');
    // Título/parágrafo do topo NÃO entram aqui: vêm da página do Cms (dado).
    foreach (['SEND MESSAGE', 'Full Name', 'placeholder="Message"', 'Call <strong>Us</strong>', 'Mail <strong>Us</strong>', 'All Rights Reserved', 'Try For Free'] as $ingles) {
        expect(str_contains($html, $ingles))->toBeFalse("ainda em inglês: {$ingles}");
    }
});

it('valor de exemplo do instalador não aparece como contato, e as seções vazias somem', function () {
    CmsSiteDetail::createOrUpdateSiteDetails([
        'contact_us' => [['label' => 'Call', 'num' => '0000000000']],
        'mail_us' => [['label' => 'Contact', 'email' => 'contact@example.com']],
    ]);

    $html = $this->get('/c/contact-us')->assertOk()->getContent();

    expect(str_contains($html, '0000000000'))->toBeFalse('telefone de exemplo apareceu');
    expect(str_contains($html, 'example.com'))->toBeFalse('e-mail de exemplo apareceu');
    expect(str_contains($html, '<strong>Telefone</strong>'))->toBeFalse('título sem telefone apareceu');
    expect(str_contains($html, '<strong>E-mail</strong>'))->toBeFalse('título sem e-mail apareceu');
});

it('contato real cadastrado no Cms aparece com o título da seção', function () {
    CmsSiteDetail::createOrUpdateSiteDetails([
        'contact_us' => [['label' => 'Suporte', 'num' => '48 3333-1234']],
        'mail_us' => [['label' => 'Comercial', 'email' => 'comercial@contato-teste.com.br']],
    ]);

    $html = $this->get('/c/contact-us')->assertOk()->getContent();

    expect($html)->toContain('<strong>Telefone</strong>');
    expect($html)->toContain('48 3333-1234');
    expect($html)->toContain('<strong>E-mail</strong>');
    expect($html)->toContain('comercial@contato-teste.com.br');
});

it('mantém o envio público e dispensa o menu e o carrossel antigos', function () {
    $html = $this->get('/c/contact-us')->assertOk()->getContent();

    expect($html)->toContain('id="contact_form"', route('cms.submit.contact.form'), 'name="_token"', 'href="/pricing"', 'href="#contact_form"');
    foreach (['name', 'mobile', 'email', 'message'] as $campo) {
        expect($html)->toContain('name="'.$campo.'"');
    }
    foreach (['modules/cms/js/cms.js', 'ui-avatars.com', 'Começar grátis', '>Pages<', '>Dashboard<'] as $legado) {
        expect($html)->not->toContain($legado);
    }
});
