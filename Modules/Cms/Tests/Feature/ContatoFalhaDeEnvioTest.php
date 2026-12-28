<?php

declare(strict_types=1);

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Modules\Cms\Entities\CmsSiteDetail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

uses(Tests\TestCase::class);

/**
 * Formulário público de contato (`POST /c/submit-contact-form`) quando o e-mail não sai.
 *
 * O `catch (Exception $e)` do controller não tinha barra nem `use`: no namespace do módulo não
 * casava nada, a falha de SMTP virava 500 e o log com PII mascarada nunca rodava.
 *
 * O envio é o real até o transporte, que aqui recusa como um servidor SMTP recusaria.
 * `cms_site_details` é global (sem business_id); a escrita fica em transação revertida.
 * SKIP em SQLite: leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('cms_site_details')) {
        $this->markTestSkipped('Schema MySQL do CMS ausente.');
    }
    DB::beginTransaction();
    // Um visitante por teste: o limite de envios é por IP e o cache pode persistir entre testes (CT 100).
    $this->withServerVariables(['REMOTE_ADDR' => long2ip(random_int(ip2long('10.0.0.1'), ip2long('10.255.255.254')))]);
    CmsSiteDetail::createOrUpdateSiteDetails(['notifiable_email' => 'destino@exemplo.test']);
    config(['mail.from' => ['address' => 'site@exemplo.test', 'name' => 'Site']]);

    $this->registros = [];
    Event::listen(MessageLogged::class, function (MessageLogged $m) {
        $this->registros[] = $m;
    });
});

afterEach(fn () => DB::rollBack());

function contatoLead(): array
{
    return [
        'name' => 'Visitante Teste',
        'email' => 'visitante@exemplo.test',
        'mobile' => '(48) 99999-1234',
        'message' => 'Quero conhecer o sistema',
    ];
}

function contatoEnviar(): \Illuminate\Testing\TestResponse
{
    return test()->postJson('/c/submit-contact-form', contatoLead(), ['X-Requested-With' => 'XMLHttpRequest']);
}

it('falha no envio do e-mail responde success=false, sem 500, e o log sai sem e-mail nem telefone', function () {
    Mail::extend('smtp-recusa', fn () => new class extends AbstractTransport
    {
        protected function doSend(SentMessage $message): void
        {
            throw new TransportException('550 recusado: visitante@exemplo.test, fone (48) 99999-1234');
        }

        public function __toString(): string
        {
            return 'smtp-recusa://';
        }
    });
    config(['mail.default' => 'smtp-recusa', 'mail.mailers.smtp-recusa' => ['transport' => 'smtp-recusa']]);

    contatoEnviar()->assertOk()->assertJson([
        'success' => false,
        'msg' => __('messages.something_went_wrong'),
    ]);

    $erros = collect($this->registros)->filter(fn ($m) => str_starts_with((string) $m->message, '[cms.lead.error]'));
    expect($erros)->toHaveCount(1);
    expect($erros->first()->message)->toContain('550 recusado')
        ->toContain('[REDACTED:EMAIL]')
        ->toContain('[REDACTED:PHONE]');

    // Nenhum registro da requisição, não só o do catch, leva o dado em claro.
    $tudo = collect($this->registros)->map(fn ($m) => $m->message.' '.json_encode($m->context))->implode("\n");
    expect(str_contains($tudo, 'visitante@exemplo.test'))->toBeFalse('e-mail em claro no log');
    expect(str_contains($tudo, '99999-1234'))->toBeFalse('telefone em claro no log');
});

it('com o e-mail saindo, a resposta segue success=true e a mensagem chega ao destinatário', function () {
    config(['mail.default' => 'array']);

    contatoEnviar()->assertOk()->assertJson(['success' => true]);

    $enviadas = Mail::mailer('array')->getSymfonyTransport()->messages();
    expect($enviadas)->toHaveCount(1);
    expect($enviadas->first()->getEnvelope()->getRecipients()[0]->getAddress())->toBe('destino@exemplo.test');
});

// O campo `sent` só existe no CmsLeadService: prova que o formulário passa por ele, uma vez por envio.
it('cada envio deixa um registro só, mascarado, dizendo se o aviso saiu', function (?string $destino, bool $enviado) {
    config(['mail.default' => 'array']);
    CmsSiteDetail::createOrUpdateSiteDetails(['notifiable_email' => $destino]);

    // Sem destino nenhum o contato se perdeu: o visitante precisa saber.
    contatoEnviar()->assertOk()->assertJson(['success' => $enviado]);

    $leads = collect($this->registros)->filter(fn ($m) => str_starts_with((string) $m->message, '[cms.lead.captured]'));
    expect($leads)->toHaveCount(1);
    $contexto = $leads->first()->context;
    expect($contexto['sent'])->toBe($enviado);
    expect($contexto['lead'])->toHaveKeys(['name', 'email', 'mobile', 'message'])->not->toHaveKey('_gotcha');
    expect(json_encode($contexto))->not->toContain('visitante@exemplo.test')->not->toContain('99999-1234');
    expect(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount($enviado ? 1 : 0);
})->with([
    'com destinatário' => ['destino@exemplo.test', true],
    'sem destinatário' => [null, false],
    'endereço de fábrica' => [\Modules\Cms\Console\Commands\CmsHealthCommand::EMAIL_DE_FABRICA, false],
]);
