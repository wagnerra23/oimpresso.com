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
    $this->vdEmailDeAntes = DB::table('business')->where('id', 98)->value('email_settings');
    $this->vdCliente = vdContato(['email' => 'cliente@teste.local']);
    DB::table('crm_proposal_templates')->insert(['business_id' => 98, 'subject' => 'S', 'body' => 'B', 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()]);
});

afterEach(function () {
    if (isset($this->vdCliente)) {
        DB::table('crm_proposals')->where('contact_id', $this->vdCliente)->delete();
        DB::table('crm_proposal_templates')->where('business_id', 98)->delete();
        DB::table('business')->where('id', 98)->update(['email_settings' => $this->vdEmailDeAntes]);
        DB::table('crm_recursos')->where('business_id', 98)->where('recurso', 'permissao_de_vendas')->delete();
        DB::table('contacts')->where('id', $this->vdCliente)->delete();
    }
});

const VD_EMAIL = ['mail_driver' => 'smtp', 'mail_host' => 'x', 'mail_port' => '1', 'mail_username' => 'u', 'mail_password' => 'p', 'mail_encryption' => 'tls', 'mail_from_address' => 'a@teste.local', 'mail_from_name' => 'n'];

function vdMandaProposta(object $t, \App\User $u, array $email = VD_EMAIL): \Illuminate\Testing\TestResponse
{
    // A sessão é montada a partir da empresa gravada, no primeiro pedido.
    DB::table('business')->where('id', 98)->update(['email_settings' => $email === [] ? null : json_encode($email)]);

    return $t->actingAs($u)->post('/crm/proposals', ['contact_id' => $t->vdCliente, 'subject' => 'S', 'body' => 'B']);
}

it('UC-CRMPRO-10 · e-mail não configurado: a proposta não fica gravada como enviada e a tela diz por quê', function () {
    vdMandaProposta($this, vdPessoa('ana', ['crm.access_proposal']), [])->assertRedirect();
    expect(DB::table('crm_proposals')->where('contact_id', $this->vdCliente)->count())->toBe(0)->and(session('status.success'))->toBe(0);
});

it('UC-CRMPRO-11 · na empresa que ligou, sem crm.access_proposal não grava nem envia', function () {
    vdLigar('permissao_de_vendas');
    vdMandaProposta($this, vdPessoa('zeca', []))->assertForbidden();
    expect(DB::table('crm_proposals')->where('contact_id', $this->vdCliente)->count())->toBe(0);
    Notification::assertNothingSent();
});

it('UC-CRMPRO-13 · sem ligar a permissão, quem já mandava proposta continua mandando', function () {
    vdMandaProposta($this, vdPessoa('zeca', []))->assertRedirect();
    expect(DB::table('crm_proposals')->where('contact_id', $this->vdCliente)->count())->toBe(1);
});

it('UC-CRMPRO-12 · dois cliques gravam e mandam uma proposta só', function () {
    $u = vdPessoa('ana', ['crm.access_proposal']);
    vdMandaProposta($this, $u);
    expect(session('status.success'))->toBe(1);
    vdMandaProposta($this, $u);
    expect(session('status.msg'))->toContain('já foi enviada');
    expect(DB::table('crm_proposals')->where('contact_id', $this->vdCliente)->count())->toBe(1);
});
