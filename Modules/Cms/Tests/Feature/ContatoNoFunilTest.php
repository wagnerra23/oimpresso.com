<?php
// @covers-us US-CRM-096

declare(strict_types=1);

use App\Contracts\Crm\RecebeContatoDoSite;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Modules\Cms\Entities\CmsSiteDetail;
use Modules\Crm\Entities\FormularioCaptura;

uses(Tests\TestCase::class);

/**
 * O contato do site do oimpresso entra no funil do CRM (US-CRM-096, critérios 8 a 10).
 *
 * Empresa 98 recebe; 99 é a outra (ADR 0358). Tudo em transação revertida.
 * SKIP em SQLite: leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: Cms e crm_deals pedem o schema MySQL.');
    }
    foreach (['cms_site_details', 'crm_deals', 'crm_formularios_captura', 'crm_recursos'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema incompleto — tabela {$t} ausente.");
        }
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->outro = (int) $this->seededSupportClientTenant()->id;
    DB::beginTransaction();
    $this->withServerVariables(['REMOTE_ADDR' => long2ip(random_int(ip2long('10.0.0.1'), ip2long('10.255.255.254')))]);
    config(['mail.default' => 'array', 'mail.from' => ['address' => 'site@exemplo.test', 'name' => 'Site'], 'crm.captura_lead_enabled' => true]);
    CmsSiteDetail::createOrUpdateSiteDetails(['notifiable_email' => null]);

    $this->form = FormularioCaptura::query()->create([
        'business_id' => $this->biz, 'chave' => FormularioCaptura::novaChave(), 'nome' => 'Site do oimpresso',
        'owner_user_id' => (int) (DB::table('users')->where('business_id', $this->biz)->min('id') ?? DB::table('users')->min('id')), 'ativo' => true,
    ]);
    config(['crm.site_formulario_chave' => $this->form->chave]);
});

afterEach(function () {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

function funilEnviar(array $troca = []): \Illuminate\Testing\TestResponse
{
    return test()->postJson('/c/submit-contact-form', array_merge([
        'name' => 'Visitante do Funil', 'email' => 'visitante.funil@exemplo.test', 'mobile' => '(48) 99999-4321',
        'message' => 'Quero conhecer o sistema',
    ], $troca));
}

function funilNegocios(int $formId): \Illuminate\Support\Collection
{
    return DB::table('crm_deals')->where('metadata->formulario_id', $formId)->get();
}

it('UC-CAP-11 · o contato do site vira negócio na empresa do formulário, mesmo sem e-mail de aviso', function () {
    funilEnviar()->assertOk()->assertJson(['success' => true]);

    $negocios = funilNegocios((int) $this->form->id);
    expect($negocios)->toHaveCount(1)
        ->and((int) $negocios[0]->business_id)->toBe($this->biz)
        ->and($negocios[0]->origem)->toBe('formulario')
        ->and(json_decode($negocios[0]->metadata, true)['mensagem'])->toBe('Quero conhecer o sistema');
    $contato = DB::table('contacts')->where('id', $negocios[0]->contact_id)->first();
    expect((int) $contato->business_id)->toBe($this->biz)->and($contato->email)->toBe('visitante.funil@exemplo.test');

    // Mandou de novo: soma no mesmo negócio.
    funilEnviar(['message' => 'Segunda mensagem'])->assertOk()->assertJson(['success' => true]);
    expect(funilNegocios((int) $this->form->id))->toHaveCount(1);
});

it('UC-CAP-12 · desligado, nada é gravado e o visitante sabe que não chegou', function (string $caso) {
    match ($caso) {
        'sem chave' => config(['crm.site_formulario_chave' => '']),
        'chave errada' => config(['crm.site_formulario_chave' => str_repeat('a', 40)]),
        'formulário inativo' => $this->form->update(['ativo' => false]),
        'recurso desligado' => [config(['crm.captura_lead_enabled' => false]), DB::table('crm_recursos')->where('business_id', $this->biz)->where('recurso', 'formulario_do_site')->delete()],
    };

    funilEnviar()->assertOk()->assertJson(['success' => false]);
    expect(funilNegocios((int) $this->form->id))->toHaveCount(0);

    // Com o e-mail configurado, o caminho de sempre continua valendo.
    CmsSiteDetail::createOrUpdateSiteDetails(['notifiable_email' => 'destino@exemplo.test']);
    funilEnviar()->assertOk()->assertJson(['success' => true]);
    expect(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(1);
})->with(['sem chave', 'chave errada', 'formulário inativo', 'recurso desligado']);

it('UC-CAP-13 · visitante logado em outra empresa não leva o contato para ela', function () {
    $visitante = User::query()->where('business_id', $this->outro)->firstOrFail();
    $antes = DB::table('contacts')->where('business_id', $this->outro)->count();
    $this->actingAs($visitante)->withSession(['user.business_id' => $this->outro]);

    funilEnviar()->assertOk()->assertJson(['success' => true]);

    expect((int) funilNegocios((int) $this->form->id)->sole()->business_id)->toBe($this->biz)
        ->and(DB::table('contacts')->where('business_id', $this->outro)->count())->toBe($antes);
});

it('UC-CAP-14 · funil com defeito não derruba o e-mail, e e-mail com defeito não derruba o funil', function () {
    CmsSiteDetail::createOrUpdateSiteDetails(['notifiable_email' => 'destino@exemplo.test']);
    config(['mail.default' => 'nao-existe']);
    funilEnviar()->assertOk()->assertJson(['success' => true]);
    expect(funilNegocios((int) $this->form->id))->toHaveCount(1);

    config(['mail.default' => 'array']);
    app()->instance(RecebeContatoDoSite::class, new class implements RecebeContatoDoSite
    {
        public function receber(array $contato): bool
        {
            throw new RuntimeException('banco fora do ar');
        }
    });
    funilEnviar()->assertOk()->assertJson(['success' => true]);
    expect(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(1);
});
