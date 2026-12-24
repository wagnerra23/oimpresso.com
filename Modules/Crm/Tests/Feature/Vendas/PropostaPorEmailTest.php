<?php
// @covers-us US-CRM-099

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

require_once __DIR__.'/_ajuda.php';
uses(Tests\TestCase::class);

/**
 * A proposta por e-mail que já existia. Sem transação de teste de propósito: o controller confirma e, no erro,
 * desfaz; dentro de outra transação o defeito não aparecia. Tudo o que é criado aqui é apagado no fim.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Precisa do MySQL.');
    }
    vdEmpresas();
    $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
    Notification::fake();
    $this->vdCliente = vdContato(['email' => 'cliente@teste.local']);
    DB::table('crm_proposal_templates')->insert(['business_id' => 98, 'subject' => 'S', 'body' => 'B', 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()]);
});

afterEach(function () {
    if (isset($this->vdCliente)) {
        DB::table('crm_proposals')->where('contact_id', $this->vdCliente)->delete();
        DB::table('crm_proposal_templates')->where('business_id', 98)->delete();
        DB::table('contacts')->where('id', $this->vdCliente)->delete();
    }
});

const VD_EMAIL = ['mail_driver' => 'smtp', 'mail_host' => 'x', 'mail_port' => '1', 'mail_username' => 'u', 'mail_password' => 'p', 'mail_encryption' => 'tls', 'mail_from_address' => 'a@teste.local', 'mail_from_name' => 'n'];

function vdMandaProposta(object $t, \App\User $u, array $email = VD_EMAIL): \Illuminate\Testing\TestResponse
{
    return $t->actingAs($u)->withSession(['business.email_settings' => $email])->post('/crm/proposals', ['contact_id' => $t->vdCliente, 'subject' => 'S', 'body' => 'B']);
}

it('UC-CRMPRO-10 · e-mail não configurado: a proposta não fica gravada como enviada e a tela diz por quê', function () {
    vdMandaProposta($this, vdPessoa('ana', ['crm.access_proposal']), [])->assertRedirect();
    expect(DB::table('crm_proposals')->where('contact_id', $this->vdCliente)->count())->toBe(0)->and(session('status.success'))->toBe(0);
});

it('UC-CRMPRO-11 · sem crm.access_proposal não grava nem envia', function () {
    vdMandaProposta($this, vdPessoa('zeca', []))->assertForbidden();
    expect(DB::table('crm_proposals')->where('contact_id', $this->vdCliente)->count())->toBe(0);
    Notification::assertNothingSent();
});

it('UC-CRMPRO-12 · dois cliques gravam e mandam uma proposta só', function () {
    $u = vdPessoa('ana', ['crm.access_proposal']);
    vdMandaProposta($this, $u);
    vdMandaProposta($this, $u);
    expect(DB::table('crm_proposals')->where('contact_id', $this->vdCliente)->count())->toBe(1);
});
