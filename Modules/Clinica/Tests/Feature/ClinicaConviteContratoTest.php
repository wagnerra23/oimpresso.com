<?php

declare(strict_types=1);
// @covers-us US-CLIN-001
// @covers-us US-NP-011
// @covers-us US-ASSOC-029

use App\Contracts\Atendimento\EnviaConviteWhatsapp;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Modules\Clinica\Services\RegistroPeloConselho;
use Modules\Clinica\Tests\Support\ClinicaFixtures as F;
use Modules\NucleoPaciente\Mail\ConviteProfissionalMail;
use Modules\NucleoPaciente\Support\ConvitesProfissionais;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * PR C4 · lista fechada C4-01, C4-02, C4-12 (ADR 0474). Contratos:
 * Modules/Clinica/Resources/js/Pages/Clinica/Public/SouProfissional.casos.md (UC-CLINCAD-01..05) e
 * Modules/Associacoes/Resources/js/Pages/Associacoes/Public/MeusProfissionais.casos.md (UC-AMPROF-01..06).
 *
 * A associação é a 98 (tenant fictício, ADR 0358); cada clínica nasce aqui pelo cadastro público e
 * some com a transação. WhatsApp por driver falso; e-mail por Mail::fake. Nenhum dado real.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS + triggers. A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('np_convites_profissional') || ! Schema::hasTable('clinica_clinicas')) {
        $this->markTestSkipped('Exige MySQL com as migrations do C4 (ADR 0358).');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-03T12:00:00-03:00'));
    $this->withoutVite();
    // O limite por IP do cadastro público é da rota, não do contrato: fora do caminho no teste.
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    $this->b98 = (int) $this->seededTenant()->id;
    F::ambiente();
    F::conselhoFalso();
    $GLOBALS['c4_whatsapp'] = [];
    app()->instance(EnviaConviteWhatsapp::class, new class implements EnviaConviteWhatsapp
    {
        public function enviar(int $businessId, string $celular, string $nome, string $texto): array
        {
            $GLOBALS['c4_whatsapp'][] = compact('businessId', 'celular', 'nome', 'texto');

            return ['enviado' => true, 'motivo' => null];
        }
    });
    $this->dono98 = (int) DB::table('business')->where('id', $this->b98)->value('owner_id');
    $this->portal = F::associadoNoPortal($this->b98, $this->dono98);
});

afterEach(fn () => Carbon::setTestNow());

function c4Convidar($t, string $token, array $o = []): array
{
    $r = $t->postJson("/associacoes/m/{$token}/profissionais/convites", array_replace([
        'nome' => 'Dra. Fixture', 'canal' => 'whatsapp', 'contato' => '(48) 99999-1234',
        'permissoes' => ['ver_etapas' => true, 'ver_documentos' => true, 'ver_evolucao' => false, 'escrever_plano' => true],
    ], $o));
    $r->assertCreated();

    return ['link' => (string) $r->json('link'), 'token' => basename((string) $r->json('link')), 'json' => $r->json()];
}

function c4Tela($t, string $url): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);
    $r->assertOk();

    return (array) $r->json();
}

it('C4-01 · UC-CLINCAD-01 · UC-AMPROF-01 · convite do paciente gera link único, de uso único e com validade, e sai pelo WhatsApp', function () {
    $c = c4Convidar($this, $this->portal['token']);

    expect($c['token'])->toHaveLength(ConvitesProfissionais::TAMANHO)
        ->and($GLOBALS['c4_whatsapp'])->toHaveCount(1)
        ->and($GLOBALS['c4_whatsapp'][0]['texto'])->toContain($c['link'])
        ->and($GLOBALS['c4_whatsapp'][0]['businessId'])->toBe($this->b98)
        ->and($GLOBALS['c4_whatsapp'][0]['texto'])->not->toContain('cura');
    $linha = (array) DB::table('np_convites_profissional')->where('business_id', $this->b98)->latest('id')->first();
    expect($linha['token_hash'])->toBe(hash('sha256', $c['token']))
        ->and(json_encode($linha))->not->toContain($c['token'])
        ->and(json_encode($linha))->not->toContain('99999-1234')
        ->and($linha['contato_mascara'])->toBe('(48) *****-1234')
        ->and(Carbon::parse($linha['expira_em'])->equalTo(now()->addDays(7)))->toBeTrue();

    // Abre enquanto vale: a tela mostra só o primeiro nome do paciente e o que ele liberou.
    $p = c4Tela($this, '/convite/profissional/'.$c['token']);
    expect($p['component'])->toBe('Clinica/Public/SouProfissional')
        ->and($p['props']['erro'])->toBeNull()
        ->and($p['props']['convite']['paciente'])->toBe('Maria')
        ->and($p['props']['convite']['permissoes'])->toContain('Ver as etapas do meu laudo');

    // Usado: não abre mais, nem aceita de novo.
    F::cadastrar($this, ['token' => $c['token']]);
    expect(c4Tela($this, '/convite/profissional/'.$c['token'])['props']['erro'])->toBe('convite_invalido');
    $this->post('/cadastro/profissional', F::dadosCadastro(['token' => $c['token']]))->assertSessionHasErrors('convite');

    // Vencido: 7 dias e 1 segundo depois, não abre.
    $vencido = c4Convidar($this, $this->portal['token'], ['nome' => 'Dr. Fixture Dois']);
    Carbon::setTestNow(now()->addDays(7)->addSecond());
    expect(c4Tela($this, '/convite/profissional/'.$vencido['token'])['props']['erro'])->toBe('convite_invalido')
        ->and(c4Tela($this, '/convite/profissional/'.str_repeat('A', 48))['props']['erro'])->toBe('convite_invalido');
});

it('C4-01 · UC-AMPROF-02 · convite por e-mail; sem o PIN do portal ninguém convida', function () {
    Mail::fake();
    c4Convidar($this, $this->portal['token'], ['canal' => 'email', 'contato' => 'dra.fixture@exemplo.test']);
    Mail::assertSent(ConviteProfissionalMail::class, fn ($m) => $m->hasTo('dra.fixture@exemplo.test') && str_contains($m->link, '/convite/profissional/'));
    expect(DB::table('np_convites_profissional')->where('business_id', $this->b98)->latest('id')->value('contato_mascara'))->toBe('d***@exemplo.test');

    session()->flush();
    $this->postJson("/associacoes/m/{$this->portal['token']}/profissionais/convites", ['nome' => 'X', 'canal' => 'email', 'contato' => 'x@exemplo.test'])
        ->assertForbidden();
    $this->get("/associacoes/m/{$this->portal['token']}/profissionais")->assertRedirect('/associacoes/m/'.$this->portal['token']);
});

it('C4-02 · UC-CLINCAD-02 · o profissional cria a conta pelo convite e a clínica nasce no plano Grátis, já com o paciente', function () {
    $c = c4Convidar($this, $this->portal['token']);
    $nova = F::cadastrar($this, ['token' => $c['token'], 'profissao' => 'psicologia']);
    $biz = $nova['biz'];

    expect($biz)->not->toBe($this->b98)
        ->and((int) DB::table('business')->where('id', $biz)->value('owner_id'))->toBe((int) $nova['user']->id);
    $clinica = (array) DB::table('clinica_clinicas')->where('business_id', $biz)->first();
    expect($clinica['origem'])->toBe('convite')->and($clinica['plano'])->toBe('gratis');
    $sub = DB::table('subscriptions')->where('business_id', $biz)->where('status', 'approved')->first();
    expect($sub)->not->toBeNull()
        ->and((float) DB::table('packages')->where('id', $sub->package_id)->value('price'))->toBe(0.0);
    $dono = User::query()->findOrFail($nova['user']->id);
    expect($dono->hasRole('clinica.responsavel_tecnico#'.$biz))->toBeTrue();

    // O paciente já está na clínica e o compartilhamento nasceu com as permissões que ELE marcou.
    $comp = (array) DB::table('np_compartilhamentos')->where('business_id', $this->b98)->where('contact_id', $this->portal['contato'])->first();
    expect((int) $comp['destino_business_id'])->toBe($biz)
        ->and((int) $comp['destino_user_id'])->toBe((int) $dono->id)
        ->and((bool) $comp['ver_etapas'])->toBeTrue()->and((bool) $comp['ver_evolucao'])->toBeFalse()
        ->and(DB::table('contacts')->where('business_id', $biz)->where('id', $comp['destino_contact_id'])->value('name'))->toStartWith('Maria Fixture da Silva');
});

it('C4-02 · UC-CLINCAD-03 · o conselho do profissional é conferido pelo serviço do C3 ao criar a clínica', function () {
    if (! RegistroPeloConselho::c3Presente()) {
        $this->markTestSkipped('Espera o C3 no main (#11838): ConferenciaDoConselho.');
    }
    // O phpunit.xml do C3 desliga a exigência por padrão; aqui ela vale, como em produção.
    config(['linhacuidado.conselho.exigir_conferencia' => true]);
    app()->forgetInstance(\Modules\Clinica\Contracts\RegistroProfissional::class);
    app()->bind('Modules\\LinhaCuidado\\Contracts\\ConsultaDoConselho', 'Modules\\LinhaCuidado\\Services\\Profissional\\Conselho\\ConsultaDeTeste');
    $c = c4Convidar($this, $this->portal['token']);
    $nova = F::cadastrar($this, ['token' => $c['token'], 'profissao' => 'medicina', 'numero' => '12345']);

    $reg = (array) DB::table('lc_registros_conselho')->where('business_id', $nova['biz'])->where('user_id', $nova['user']->id)->first();
    expect($reg['conselho'])->toBe('CRM')->and($reg['situacao'])->toBe('ativo')->and($reg['conferido_em'])->not->toBeNull();
    expect(app(RegistroPeloConselho::class)->podeEscrever($nova['user'], 'medicina', $nova['biz']))->toBeTrue()
        ->and(app(RegistroPeloConselho::class)->podeEscrever($nova['user'], 'psicologia', $nova['biz']))->toBeFalse();
});

it('C4-12 · UC-CLINCAD-04 · UC-CLINCAD-05 · "Sou profissional" pelo site cria a clínica no Grátis; os planos pagos aparecem "em breve", sem cobrar', function () {
    // O site comercial leva ao cadastro do profissional.
    expect((string) file_get_contents(resource_path('vivafibro/home.html')))->toContain('https://oimpresso.com/cadastro/profissional');
    $tela = c4Tela($this, '/cadastro/profissional');
    expect($tela['component'])->toBe('Clinica/Public/SouProfissional')
        ->and($tela['props']['planos']['pagos'][0]['em_breve'])->toBeTrue()
        ->and(json_encode($tela['props'], JSON_UNESCAPED_UNICODE))->not->toMatch('/R\$\s*\d/')
        ->and(array_keys($tela['props']['planos']['pagos'][0]))->not->toContain('preco');

    $nova = F::cadastrar($this);
    expect(DB::table('clinica_clinicas')->where('business_id', $nova['biz'])->value('origem'))->toBe('site')
        ->and(DB::table('clinica_clinicas')->where('business_id', $nova['biz'])->value('plano'))->toBe('gratis');
    // Nenhuma cobrança nasce: sem assinatura recorrente, sem fatura, sem pagamento.
    foreach (['rb_subscriptions', 'rb_invoices'] as $tab) {
        if (Schema::hasTable($tab)) {
            expect(DB::table($tab)->where('business_id', $nova['biz'])->count())->toBe(0);
        }
    }
    // Cadastro repetido: e-mail e usuário já usados são recusados com mensagem clara.
    $this->post('/cadastro/profissional', F::dadosCadastro(['email' => $nova['dados']['email'], 'usuario' => $nova['dados']['usuario']]))
        ->assertSessionHasErrors(['email', 'usuario']);
    // Sem aceite, não há clínica.
    $this->post('/cadastro/profissional', F::dadosCadastro(['aceite' => false]))->assertSessionHasErrors('aceite');
});

it('C4-01 · UC-AMPROF-01 · pelo Modules/Whatsapp de verdade: sai pelo canal da associação, para o número, sem virar contato', function () {
    if (! Schema::hasColumn('channels', 'handles_outbound_default')) {
        $this->markTestSkipped('Requer channels.handles_outbound_default (Modules/Whatsapp).');
    }
    \Illuminate\Support\Facades\Bus::fake([\Modules\Whatsapp\Jobs\DespacharMensagemDoSistemaJob::class]);
    app()->forgetInstance(EnviaConviteWhatsapp::class);
    app()->bind(EnviaConviteWhatsapp::class, \Modules\Whatsapp\Services\Notify\ConviteAoNumeroPeloNotificador::class);
    $canal = (int) \Modules\Whatsapp\Entities\Channel::query()->withoutGlobalScopes()->forceCreate([
        'business_id' => $this->b98, 'channel_uuid' => (string) \Illuminate\Support\Str::uuid(), 'label' => 'Canal fixture C4',
        'type' => \Modules\Whatsapp\Entities\Channel::TYPE_WHATSAPP_WHATSMEOW, 'status' => 'active', 'channel_health' => 'healthy',
        'handles_outbound_default' => true, 'display_identifier' => '+55 48 3'.random_int(100, 999).'-'.random_int(1000, 9999),
    ])->id;
    $contatos = DB::table('contacts')->where('business_id', $this->b98)->count();

    $c = c4Convidar($this, $this->portal['token'], ['contato' => '(48) 98888-7766']);
    expect($c['json']['envio']['enviado'])->toBeTrue();
    $msg = DB::table('messages')->where('business_id', $this->b98)->where('sender_kind', 'system')->latest('id')->first();
    $conversa = DB::table('conversations')->where('id', $msg->conversation_id)->first();
    expect($msg->body)->toContain($c['link'])
        ->and((int) $conversa->channel_id)->toBe($canal)
        ->and($conversa->contact_id)->toBeNull()
        ->and($conversa->customer_external_id)->toBe('+5548988887766')
        ->and(DB::table('contacts')->where('business_id', $this->b98)->count())->toBe($contatos);
    \Illuminate\Support\Facades\Bus::assertDispatched(\Modules\Whatsapp\Jobs\DespacharMensagemDoSistemaJob::class);
});