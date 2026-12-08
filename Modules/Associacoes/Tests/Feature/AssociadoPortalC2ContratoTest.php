<?php

declare(strict_types=1);
// @covers-us US-ASSOC-027
// @covers-us US-ASSOC-019

use App\Contracts\Atendimento\AvisaClienteWhatsapp;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\ConsentimentoAssociada;
use Modules\Associacoes\Entities\Representante;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\AvisosDoAssociado;
use Modules\Associacoes\Services\CarteirinhaConferivel;
use Modules\Associacoes\Services\LinkDoAppDaAssociada;
use Modules\NucleoPaciente\Entities\Paciente;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * C2 · Associado (US-ASSOC-027): portal do associado no app e no navegador — a lista fechada
 * C2-01..C2-06 da aba "Comercialização" do plano (o C2-07 é o E2E em
 * `e2e/portal-associada/associado-c2.spec.ts`). Contrato da tela:
 * `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro.casos.md` (UC-AMB-10..16).
 *
 * Entrada pelo link do app do paciente (`/paciente/{token}`) e o PIN dele (ADR 0488): desde 2026-12-05 é o
 * único link ([W]: "pode remover o link antigo"); a trava de PINs errados é a do app.
 *
 * Tenant 98 × 99 (ADR 0358): o pacote fica ligado só para a 98. Nenhum dado de paciente real: nomes
 * fictícios. Nenhum WhatsApp sai: o contrato `AvisaClienteWhatsapp` é sempre um dublê que grava.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('assoc_avisos') || ! Schema::hasTable('np_pacientes') || ! Schema::hasTable('fisio_portal_tokens')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Associacoes (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE && (int) $biz === $this->b98);
    app()->instance(ModuleUtil::class, $fake);

    $this->u98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->seededTenant());
    $this->a98 = c2Associada($this->b98, (int) $this->u98->id, ['associada', 'whatsapp']);
    // O usuário representa a associação do associado (alcance D4): marca etapa e abre o dossiê dele.
    // SUPERADMIN: fixture.
    Representante::withoutGlobalScopes()->create(['business_id' => $this->b98, 'associacao_id' => $this->a98->associacao_id, 'user_id' => $this->u98->id]);
    $this->servico = app(LinkDoAppDaAssociada::class);

    // Dublê do Modules/Whatsapp: grava as chamadas, nunca envia.
    $this->enviados = new ArrayObject();
    app()->instance(AvisaClienteWhatsapp::class, new class($this->enviados) implements AvisaClienteWhatsapp
    {
        public function __construct(private ArrayObject $log) {}

        public function avisar(int $businessId, int $contactId, string $texto): array
        {
            $this->log->append(['business_id' => $businessId, 'contact_id' => $contactId, 'texto' => $texto]);

            return ['enviado' => true, 'motivo' => null];
        }
    });
    config(['associacoes.avisos.ligado' => true]);
});

afterEach(function () {
    app()->forgetInstance(AvisaClienteWhatsapp::class);
});

/**
 * Associação + associado (contato fictício) + os aceites pedidos, no business dado.
 *
 * @param  list<string>  $finalidades
 */
function c2Associada(int $biz, int $userId, array $finalidades, ?int $associacaoId = null): Associada
{
    // SUPERADMIN: fixture grava na empresa do teste; o isolamento é provado nos asserts.
    $assoc = $associacaoId ?? (int) Associacao::withoutGlobalScopes()->create(['business_id' => $biz, 'nome' => 'Associação C2 '.uniqid(), 'cidade' => 'Cidade Fixture'])->id;
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Associado Ficticio '.uniqid(),
        'mobile' => '48999990000', 'contact_status' => 'active', 'created_by' => $userId,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    // SUPERADMIN: idem.
    $a = Associada::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associacao_id' => $assoc, 'contact_id' => $contato, 'entrou_em' => now()->subYear()->toDateString(),
    ]);
    foreach ($finalidades as $finalidade) {
        // SUPERADMIN: idem.
        ConsentimentoAssociada::withoutGlobalScopes()->create([
            'business_id' => $biz, 'associada_id' => $a->id, 'finalidade' => $finalidade,
            'versao' => (string) config("associacoes.consentimento_versoes.{$finalidade}"), 'concedido_em' => now(), 'canal' => 'cadastro',
        ]);
    }

    // SUPERADMIN: recarrega com a situação default do banco.
    return Associada::withoutGlobalScopes()->findOrFail($a->id);
}

/** Visita Inertia (o que o app recebe) a uma rota GET. */
function c2Inertia($t, string $url): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);
    $r->assertOk();

    return ['component' => $r->json('component'), 'props' => (array) $r->json('props'), 'bruto' => (string) $r->getContent()];
}

function c2Nome(Associada $a): string
{
    return (string) DB::table('contacts')->where('id', $a->contact_id)->value('name');
}

function c2Entrar($t, array $g): void
{
    $t->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();
}

it('C2-01 · UC-AMB-10 · acesso por link + PIN; 5 erros travam por 30 minutos', function () {
    $g = $this->servico->emitir($this->a98);
    $errado = $g['pin'] === '0000' ? '1111' : '0000';

    // Sem PIN, a área leva ao app (que pede o PIN), sem dado nenhum.
    $this->get('/associacoes/m/'.$g['token'])->assertRedirect('/paciente/'.$g['token']);

    for ($i = 4; $i >= 1; $i--) {
        $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $errado])->assertStatus(422)->assertJsonPath('tentativas_restantes', $i);
    }
    $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $errado])->assertStatus(423)->assertJsonPath('erro', 'bloqueado');
    // Travado, nem o PIN certo entra, e a área segue sem abrir.
    $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertStatus(423);
    $this->get('/associacoes/m/'.$g['token'])->assertRedirect('/paciente/'.$g['token']);

    // A trava é de 30 minutos, gravada na linha do link do app.
    // SUPERADMIN: leitura da linha da fixture (só hash do token no banco).
    $travadoAte = DB::table('fisio_portal_tokens')->where('business_id', $this->b98)->where('token_hash', hash('sha256', $g['token']))->value('locked_until');
    expect(now()->diffInMinutes(\Illuminate\Support\Carbon::parse($travadoAte), false))->toBeGreaterThanOrEqual(29)->toBeLessThanOrEqual(30);

    // Passados os 30 minutos, o PIN certo entra e a área abre.
    $this->travel(31)->minutes();
    c2Entrar($this, $g);
    expect(c2Inertia($this, '/associacoes/m/'.$g['token'])['props']['etapa'])->toBe('dados');
});

it('C2-02 · UC-AMB-11 · carteirinha mostra só os dados dele e o QR confere na associação', function () {
    $outro = c2Associada($this->b98, (int) $this->u98->id, ['associada'], (int) $this->a98->associacao_id);
    $g = $this->servico->emitir($this->a98);
    c2Entrar($this, $g);

    $v = c2Inertia($this, '/associacoes/m/'.$g['token']);
    $c = $v['props']['area']['carteirinha_digital'];
    expect($c['nome'])->toBe(c2Nome($this->a98))
        ->and($c['situacao'])->toBe('ativa')
        ->and($c['numero'])->toBe(CarteirinhaConferivel::numero($this->a98))
        ->and($c['conferir_url'])->toEndWith('/associacoes/carteirinha/'.$c['codigo'])
        ->and($c['qr'])->toStartWith('data:image/svg+xml;base64,');
    $this->assertStringNotContainsString(c2Nome($outro), $v['bruto'], 'a carteirinha trouxe dado de outro associado');

    // Quem lê o QR de fora: confere, com associação e iniciais, sem o nome completo.
    auth()->logout();
    $fora = $this->get('/associacoes/carteirinha/'.$c['codigo'])->assertOk()->getContent();
    expect($fora)->toContain('Carteirinha confere')
        ->toContain(CarteirinhaConferivel::iniciais(c2Nome($this->a98)))
        ->not->toContain(c2Nome($this->a98));

    // A associação, logada na empresa dela, vê o nome completo.
    $this->actingAs($this->u98);
    session(['user.business_id' => $this->b98]);
    $this->get('/associacoes/carteirinha/'.$c['codigo'])->assertOk()->assertSee(c2Nome($this->a98))->assertSee('Conferida pela associação');

    // Código adulterado não confere.
    $adulterado = substr($c['codigo'], 0, -1).(str_ends_with($c['codigo'], '0') ? '1' : '0');
    $this->get('/associacoes/carteirinha/'.$adulterado)->assertNotFound()->assertSee('não confere');

    // Associado desligado: a mesma carteirinha deixa de conferir na hora.
    // SUPERADMIN: fixture.
    Associada::withoutGlobalScopes()->whereKey($this->a98->id)->update(['situacao' => 'desligada']);
    $this->get('/associacoes/carteirinha/'.$c['codigo'])->assertNotFound();
});

it('C2-03 · UC-AMB-12 · laudo nas 6 etapas reflete o que a equipe registrou, sem nota privada de nenhuma profissão', function () {
    // A associação registra a etapa e o recado pela tela dela.
    $this->actingAs($this->u98);
    session(['user.business_id' => $this->b98]);
    $this->post('/associacoes/associadas/'.$this->a98->id.'/carteirinha', ['etapa' => 4, 'recado' => 'Leve o RG na avaliação.'])->assertRedirect();

    // A equipe tem um laudo conjunto em andamento, com texto de seção e dado de módulo (privados).
    // O paciente é do NucleoPaciente desde o lote N2 (ADR 0466).
    if (Schema::hasTable('np_pacientes') && Schema::hasTable('ss_laudos')) {
        $paciente = DB::table('np_pacientes')->insertGetId(['business_id' => $this->b98, 'contact_id' => $this->a98->contact_id, 'created_at' => now(), 'updated_at' => now()]);
        $laudo = DB::table('ss_laudos')->insertGetId(['business_id' => $this->b98, 'fhir_id' => (string) Str::uuid(), 'plano_id' => 0, 'paciente_id' => $paciente, 'conclusao_texto' => 'CONCLUSAO-PRIVADA-C2', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ss_laudo_secoes')->insert([
            ['business_id' => $this->b98, 'laudo_id' => $laudo, 'profissao' => 'psicologia', 'texto' => 'NOTA-PRIVADA-PSICOLOGIA-C2', 'dados_modulo' => json_encode(['registro' => 'REGISTRO-PRIVADO-C2']), 'assinada_em' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['business_id' => $this->b98, 'laudo_id' => $laudo, 'profissao' => 'servico_social', 'texto' => 'SIGILOSO-SERVICO-SOCIAL-C2', 'dados_modulo' => null, 'assinada_em' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    auth()->logout();
    $g = $this->servico->emitir($this->a98);
    c2Entrar($this, $g);
    $v = c2Inertia($this, '/associacoes/m/'.$g['token']);

    // As 6 etapas, a atual (4) com a data de hoje e o recado da associação.
    expect($v['props']['carteirinha']['etapa'])->toBe(4)
        ->and($v['props']['carteirinha']['etapas'])->toHaveCount(6)
        ->and($v['props']['carteirinha']['etapas'][3]['data'])->toBe(now()->toDateString())
        ->and($v['props']['carteirinha']['recado'])->toBe('Leve o RG na avaliação.')
        // Da etapa 2 em diante os documentos da carteirinha contam como entregues.
        ->and(collect($v['props']['area']['documentos'])->every(fn ($d) => $d['entregue'] === true))->toBeTrue();

    if (Schema::hasTable('ss_laudos')) {
        $l = $v['props']['area']['laudo_equipe'];
        expect($l['situacao'])->toBe('em_secoes')
            ->and(collect($l['profissoes'])->pluck('assinada')->all())->toBe([true, false])
            ->and(array_keys($l['profissoes'][0]))->toBe(['rotulo', 'assinada']);
    }
    // Nenhuma nota privada de profissão sai do servidor.
    foreach (['NOTA-PRIVADA-PSICOLOGIA-C2', 'REGISTRO-PRIVADO-C2', 'SIGILOSO-SERVICO-SOCIAL-C2', 'CONCLUSAO-PRIVADA-C2', 'dados_modulo', 'conclusao_texto'] as $privado) {
        $this->assertStringNotContainsString($privado, $v['bruto'], "o portal entregou {$privado}");
    }
});

it('C2-04 · UC-AMB-13 · revogar autorização tira o acesso na hora (CID, dor e laudo somem para a associação)', function () {
    // SUPERADMIN: fixture — o associado autorizou a saúde no cadastro.
    ConsentimentoAssociada::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'associada_id' => $this->a98->id, 'finalidade' => 'dossie_saude',
        'versao' => (string) config('associacoes.consentimento_versoes.dossie_saude'), 'concedido_em' => now(), 'canal' => 'cadastro',
    ]);

    $dossie = function (): array {
        $this->actingAs($this->u98);
        session(['user.business_id' => $this->b98]);

        return c2Inertia($this, '/associacoes/associadas/'.$this->a98->id.'/dossie');
    };
    expect($dossie()['props']['saude'])->not->toBeNull();

    // O associado retira pela área dele.
    auth()->logout();
    $g = $this->servico->emitir($this->a98);
    c2Entrar($this, $g);
    $this->deleteJson('/associacoes/m/'.$g['token'].'/consentimentos/dossie_saude')->assertOk();

    // Na mesma hora, a associação deixa de ver o bloco de saúde: nenhuma chave clínica sai.
    $depois = $dossie();
    expect($depois['props']['saude'])->toBeNull()
        ->and($depois['props']['autorizacoes']['dossie_saude'])->toBeFalse();
    foreach (['"cid":', '"dor":', '"laudo":'] as $chave) {
        $this->assertStringNotContainsString($chave, $depois['bruto']);
    }

    // E dar de novo devolve na hora: a decisão é dele, nos dois sentidos.
    auth()->logout();
    c2Entrar($this, $g);
    $this->postJson('/associacoes/m/'.$g['token'].'/consentimentos/dossie_saude')->assertOk();
    expect($dossie()['props']['saude'])->not->toBeNull();
});

it('C2-05 · UC-AMB-14 · sem aceite de WhatsApp nenhuma mensagem sai; com aceite, sai pelo módulo Whatsapp', function () {
    $this->actingAs($this->u98);
    session(['user.business_id' => $this->b98]);

    // Sem aceite (o associado retirou): a etapa nova não chama o WhatsApp.
    // SUPERADMIN: fixture.
    ConsentimentoAssociada::withoutGlobalScopes()->where('associada_id', $this->a98->id)->where('finalidade', 'whatsapp')->update(['revoked_at' => now()]);
    $this->post('/associacoes/associadas/'.$this->a98->id.'/carteirinha', ['etapa' => 2])->assertRedirect();
    $avisos = app(AvisosDoAssociado::class);
    expect($avisos->consulta($this->a98, 1, now()->addDay()))->toBe(['enviado' => false, 'motivo' => 'sem_aceite'])
        ->and($avisos->prazoDireitos($this->a98, 1, 'recurso', now()->addDays(3)))->toBe(['enviado' => false, 'motivo' => 'sem_aceite'])
        ->and($this->enviados->count())->toBe(0);

    // Com aceite: sai uma vez, pelo contrato do Modules/Whatsapp, para o contato dele na empresa dele.
    app(\Modules\Associacoes\Services\Consentimentos::class)->conceder($this->a98, 'whatsapp', 'app');
    $this->post('/associacoes/associadas/'.$this->a98->id.'/carteirinha', ['etapa' => 3])->assertRedirect();
    expect($this->enviados->count())->toBe(1)
        ->and($this->enviados[0]['business_id'])->toBe($this->b98)
        ->and($this->enviados[0]['contact_id'])->toBe((int) $this->a98->contact_id)
        ->and($this->enviados[0]['texto'])->toContain('etapa 3 de 6');

    // A mesma etapa de novo não repete o aviso; consulta e prazo saem uma vez cada.
    $this->post('/associacoes/associadas/'.$this->a98->id.'/carteirinha', ['etapa' => 3, 'recado' => 'ok'])->assertRedirect();
    $avisos->consulta($this->a98, 77, now()->addDay());
    $avisos->consulta($this->a98, 77, now()->addDay());
    $avisos->prazoDireitos($this->a98, 5, 'pericia', now()->addDay());
    expect($this->enviados->count())->toBe(3);

    // Nenhum texto promete resultado ou cura.
    foreach ($this->enviados as $e) {
        expect(mb_strtolower($e['texto']))->not->toContain('cura')->not->toContain('garant');
    }

    // Desligado na config: nada sai, mesmo com aceite.
    config(['associacoes.avisos.ligado' => false]);
    expect($avisos->consulta($this->a98, 99, now()->addDay())['motivo'])->toBe('desligado')->and($this->enviados->count())->toBe(3);

    // Em produção o contrato é ligado ao Modules/Whatsapp (sem o dublê).
    app()->forgetInstance(AvisaClienteWhatsapp::class);
    if (class_exists(\Modules\Whatsapp\Services\Notify\AvisoAoClientePeloNotificador::class) && app()->bound(AvisaClienteWhatsapp::class)) {
        expect(app(AvisaClienteWhatsapp::class))->toBeInstanceOf(\Modules\Whatsapp\Services\Notify\AvisoAoClientePeloNotificador::class);
    }
});

it('C2-06 · UC-AMB-15 · link de um associado não abre o de outro nem de outra empresa', function () {
    $b = c2Associada($this->b98, (int) $this->u98->id, ['associada', 'whatsapp'], (int) $this->a98->associacao_id);
    $gA = $this->servico->emitir($this->a98);
    $gB = $this->servico->emitir($b);

    // Entrou com o PIN de A: o link de B continua levando ao app, que pede o PIN de B.
    c2Entrar($this, $gA);
    $vA = c2Inertia($this, '/associacoes/m/'.$gA['token']);
    expect($vA['props']['etapa'])->toBe('dados');
    $this->assertStringNotContainsString(c2Nome($b), $vA['bruto']);
    $this->get('/associacoes/m/'.$gB['token'])->assertRedirect('/paciente/'.$gB['token']);
    $this->deleteJson('/associacoes/m/'.$gB['token'].'/consentimentos/whatsapp')->assertForbidden();

    // O PIN de A não abre o link de B.
    $this->postJson('/paciente/'.$gB['token'].'/pin', ['pin' => $gA['pin']])->assertStatus($gA['pin'] === $gB['pin'] ? 200 : 422);

    // Token forjado apontando a ficha de B com a assinatura de A: link inválido.
    // SUPERADMIN: leitura da ficha da fixture, na empresa do teste.
    $pacienteB = (int) Paciente::withoutGlobalScopes()->where('business_id', $this->b98)->where('contact_id', $b->contact_id)->value('id');
    [, $assinatura] = explode('.', $gA['token']);
    $forjado = rtrim(strtr(base64_encode(json_encode(['b' => $this->b98, 'p' => $pacienteB, 'n' => 'x'])), '+/', '-_'), '=').'.'.$assinatura;
    expect(c2Inertia($this, '/associacoes/m/'.$forjado)['props']['erro'])->toBe('link_invalido');

    // Outra empresa (99, sem o pacote): o link não abre, nem a carteirinha confere.
    $u99 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededSupportClientTenant());
    $a99 = c2Associada($this->b99, (int) $u99->id, ['associada']);
    $g99 = $this->servico->emitir($a99);
    expect(c2Inertia($this, '/associacoes/m/'.$g99['token'])['props']['erro'])->toBe('link_invalido');
    $this->get('/associacoes/carteirinha/'.app(CarteirinhaConferivel::class)->codigo($a99))->assertNotFound();

    // Carteirinha de A com o id trocado para B: a assinatura não confere.
    [, $sig] = explode('.', app(CarteirinhaConferivel::class)->codigo($this->a98));
    $trocado = rtrim(strtr(base64_encode(json_encode(['b' => $this->b98, 'a' => (int) $b->id])), '+/', '-_'), '=').'.'.$sig;
    $this->get('/associacoes/carteirinha/'.$trocado)->assertNotFound();
});
