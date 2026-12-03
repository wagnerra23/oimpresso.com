<?php

declare(strict_types=1);
// @covers-us US-SS-010
// Cobre E1-04 e E1-05 do PR E1 · ADR 0478 (resources/js/Pages/ServicoSocial/Laudo.casos.md · UC-SSL-07..11).

use App\Contracts\Atendimento\AvisaClienteWhatsapp;
use App\Contracts\Saude\EtapaDoLaudo;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Fisio\Entities\EventoDaJornada;
use Modules\Fisio\Services\Jornada\JornadaDoPaciente;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\ServicoSocial\Ai\Agents\RascunhoDaSecaoAgent;
use Modules\ServicoSocial\Entities\Laudo;
use Modules\ServicoSocial\Entities\Perfil;
use Modules\ServicoSocial\Entities\RascunhoIa;
use Modules\ServicoSocial\Services\LinguagemDoRascunho;
use Modules\ServicoSocial\Services\ServicoSocialAcesso as SS;
use Modules\ServicoSocial\Tests\Support\IcpFixture as Icp;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * O laudo que se monta sozinho (PR E1 · ADR 0478): rascunho da Jana sempre revisado e assinado pelo
 * profissional (E1-04) e o laudo conjunto com o estado de cada seção e o aviso "seu laudo ficou
 * pronto" (E1-05). IA falsa (Agent::fake), WhatsApp falso (contrato do núcleo), ICP de teste.
 * Tenant 98 × 99 (ADR 0358). Dados fictícios. ⚠️ SKIP em SQLite: leia as assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('ss_rascunhos_ia') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do ServicoSocial, LinhaCuidado e Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === SS::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);
    config(['servicosocial.jana.provider' => 'anthropic', 'servicosocial.jana.model' => 'modelo-teste']);

    $this->social = $this->usuarioComPermissoes([SS::PERMISSAO, SS::PERMISSAO_GERIR, LC::PERMISSAO_CARTEIRA], $this->seededTenant());
    $this->medico = $this->usuarioComPermissoes([SS::PERMISSAO], $this->seededTenant());
    $this->psi = $this->usuarioComPermissoes([SS::PERMISSAO], $this->seededTenant());
    $this->fisio = $this->usuarioComPermissoes([SS::PERMISSAO], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([SS::PERMISSAO, SS::PERMISSAO_GERIR, LC::PERMISSAO_CARTEIRA], $this->seededSupportClientTenant());

    $this->pac = F::paciente($this->b98, (int) $this->social->id);
    // SUPERADMIN: fixtures gravam na empresa 98; o alcance é provado nos asserts.
    $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $this->b98, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);
    // SUPERADMIN: idem.
    $this->plano = Plano::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $this->pac->id,
        'titulo' => 'Plano Fixture E1', 'situacao' => 'ativo', 'inicio' => now()->subWeeks(2)->toDateString(),
    ]);
    foreach ([[$this->medico, 'medico', 'CRM'], [$this->social, 'assistente_social', 'CRESS'], [$this->psi, 'psicologo', 'CRP'], [$this->fisio, 'fisioterapeuta', 'CREFITO']] as [$u, $papel, $conselho]) {
        // SUPERADMIN: equipe na empresa 98.
        Membro::withoutGlobalScopes()->create([
            'business_id' => $this->b98, 'plano_id' => $this->plano->id, 'tipo' => 'profissional', 'papel' => $papel, 'user_id' => $u->id,
            'conselho' => $conselho, 'registro' => (string) random_int(1000, 99999), 'uf' => 'SC', 'entrou_em' => now()->toDateString(),
        ]);
    }
    // SUPERADMIN: perfil CRESS do assistente social.
    Perfil::withoutGlobalScopes()->create(['business_id' => $this->b98, 'user_id' => $this->social->id, 'cress_numero' => '1234', 'cress_regiao' => '12ª Região', 'uf' => 'SC']);

    $this->como = function ($u): void {
        $this->actingAs($u);
        session(['user.business_id' => (int) $u->business_id]);
    };
    ($this->como)($this->social);
    $this->post('/servico-social/laudos', ['plano_id' => $this->plano->id, 'profissoes' => ['psicologo', 'fisioterapeuta']])->assertSessionHasNoErrors();
    $this->laudo = Laudo::query()->where('plano_id', $this->plano->id)->latest('id')->firstOrFail();
    $this->props = fn (): array => $this->get("/servico-social/laudos/{$this->laudo->id}")->assertOk()->viewData('page')['props'];
    $this->secao = fn (string $p): array => collect(($this->props)()['secoes'])->firstWhere('profissao', $p);
    $this->base = "/servico-social/laudos/{$this->laudo->id}";
    // Algo já registrado para a Jana ler (só o título vai: "Consulta realizada").
    app(JornadaDoPaciente::class)->registrar($this->b98, (int) $this->pac->id, 'consulta_realizada', 'fisio_appointments', 990001, now()->subWeek());
    $this->assinarSecao = function ($u, string $profissao, string $texto = 'Registro fictício da equipe.'): void {
        ($this->como)($u);
        $id = ($this->secao)($profissao)['id'];
        $this->from($this->base)->put("{$this->base}/secoes/{$id}", ['texto' => $texto])->assertSessionHasNoErrors();
        $this->from($this->base)->post("{$this->base}/secoes/{$id}/assinatura", ['assinatura' => Icp::assinar(($this->secao)($profissao)['documento'])])->assertSessionHasNoErrors();
    };
});

it('E1-04 · UC-SSL-07 · sem a autorização do paciente nada vai para a IA; com ela, a Jana escreve o rascunho só com o que foi registrado', function () {
    RascunhoDaSecaoAgent::fake([['texto' => 'Rascunho fictício.']])->preventStrayPrompts();
    ($this->como)($this->fisio);
    $id = ($this->secao)('fisioterapeuta')['id'];

    $this->from($this->base)->post("{$this->base}/secoes/{$id}/jana")->assertSessionHasErrors('jana');
    RascunhoDaSecaoAgent::assertNeverPrompted();
    expect(($this->props)()['jana']['autorizado'])->toBeFalse();

    F::consentir($this->pac, 'rascunho_ia');
    $this->from($this->base)->post("{$this->base}/secoes/{$id}/jana")->assertSessionHasNoErrors();
    RascunhoDaSecaoAgent::assertPrompted(fn ($p) => ! str_contains($p->prompt, (string) DB::table('contacts')->where('id', $this->pac->contact_id)->value('name')));
    $r = RascunhoIa::query()->where('secao_id', $id)->firstOrFail();
    expect($r->situacao)->toBe('pendente')->and($r->fontes)->not->toBeEmpty()->and((int) $r->business_id)->toBe($this->b98);
});

it('E1-04 · UC-SSL-08 · o texto da IA nunca diz "diagnóstico" nem promete cura: vira "avaliação registrada" e "escore calculado"', function () {
    F::consentir($this->pac, 'rascunho_ia');
    RascunhoDaSecaoAgent::fake([['texto' => 'Paciente com diagnóstico de fibromialgia; atesto que há cura. Pontuação FIQR 64 e escore 7.']]);
    ($this->como)($this->medico);
    $id = ($this->secao)('medico')['id'];
    $this->from($this->base)->post("{$this->base}/secoes/{$id}/jana")->assertSessionHasNoErrors();

    $texto = RascunhoIa::query()->where('secao_id', $id)->value('texto');
    expect(LinguagemDoRascunho::termoProibido((string) $texto))->toBeNull()
        ->and($texto)->toContain('avaliação registrada')->toContain('escore calculado')
        ->and(mb_strtolower((string) $texto))->not->toContain('diagn')->not->toContain(' cura');

    // As outras formas (radical diagn[oó]s(e|tic|tiqu) e a família de "cura"), também com acento
    // decomposto (NFD); "curativo" não é promessa de cura e fica.
    $formas = "Diagnose; diagnosticada; diagnostiquei; diagno\u{0301}stico; hipótese diagnóstica. Curará; curas; curam; curável; cura\u{0301}vel. Curativo no joelho.";
    $limpo = LinguagemDoRascunho::limpar($formas);
    expect(LinguagemDoRascunho::termoProibido($formas))->not->toBeNull()
        ->and(LinguagemDoRascunho::termoProibido($limpo))->toBeNull()
        ->and(mb_strtolower($limpo))->not->toContain('diagn')->not->toMatch('/(?<!\p{L})cur(?!ativ)/u')
        ->and($limpo)->toContain('Curativo no joelho');

    // Radical com prefixo colado também sai; curatela, curatelado e curetagem ficam; cura/curas/curou saem.
    $outras = 'Psicodiagnóstico, radiodiagnóstico e autodiagnóstico. Curatela, curatelado e curetagem. Cura, curas e curou.';
    $limpas = LinguagemDoRascunho::limpar($outras);
    expect(LinguagemDoRascunho::termoProibido($limpas))->toBeNull()
        ->and(mb_strtolower($limpas))->not->toContain('diagn')
        ->and($limpas)->toContain('Curatela, curatelado e curetagem')
        ->and(mb_strtolower($limpas))->not->toMatch('/(?<!\p{L})cur(a|as|ou)(?!\p{L})/u');

    // Pronome colado, prefixo e 1ª pessoa também saem; os legítimos ficam.
    $mais = 'Vamos curá-la e curá-lo; autocura; eu curo; recurar. Curativo, curatela, curetagem, curador, procura, loucura, recurso.';
    $mais2 = LinguagemDoRascunho::limpar($mais);
    expect(LinguagemDoRascunho::termoProibido($mais))->toBe('cura')
        ->and(LinguagemDoRascunho::termoProibido($mais2))->toBeNull()
        ->and($mais2)->not->toContain('curá-la')->not->toContain('curá-lo')->not->toContain('autocura')->not->toContain('curo')->not->toContain('recurar')
        ->and($mais2)->toContain('Curativo, curatela, curetagem, curador, procura, loucura, recurso.');
    // Pronome colado no "diagnóstico" sai junto; cureta, curetar e curatorial ficam.
    $ultimo = LinguagemDoRascunho::limpar('Vamos diagnosticá-la. Cureta, curetar e curatorial.');
    expect($ultimo)->toBe('Vamos avaliação registrada. Cureta, curetar e curatorial.')
        ->and(LinguagemDoRascunho::termoProibido($ultimo))->toBeNull();
});

it('E1-04 · UC-SSL-08 · se depois de limpar ainda sobra termo proibido, o rascunho não é gravado', function () {
    F::consentir($this->pac, 'rascunho_ia');
    // "curâ" escapa da troca (acento circunflexo) mas não da conferência final.
    RascunhoDaSecaoAgent::fake([['texto' => 'Texto fictício que promete curâ completa.']]);
    ($this->como)($this->medico);
    $id = ($this->secao)('medico')['id'];
    $this->from($this->base)->post("{$this->base}/secoes/{$id}/jana")->assertSessionHasErrors('jana');
    expect(RascunhoIa::query()->where('secao_id', $id)->count())->toBe(0);
});

it('E1-04 · UC-SSL-09 · texto da Jana na seção fica marcado e NÃO assina até o "Revisei" do profissional; a IA nunca assina', function () {
    F::consentir($this->pac, 'rascunho_ia');
    RascunhoDaSecaoAgent::fake([['texto' => 'Relato fictício: dor contínua há anos, segundo o registro.']]);
    ($this->como)($this->fisio);
    $id = ($this->secao)('fisioterapeuta')['id'];
    $this->from($this->base)->post("{$this->base}/secoes/{$id}/jana")->assertSessionHasNoErrors();
    $r = RascunhoIa::query()->where('secao_id', $id)->firstOrFail();

    // Outro profissional não usa o rascunho da seção alheia — e nem vê o texto dele nas props.
    ($this->como)($this->psi);
    $this->post("{$this->base}/secoes/{$id}/jana/{$r->id}/usar")->assertForbidden();
    $vistoPeloPsi = ($this->props)();
    expect(((array) $vistoPeloPsi['jana']['rascunhos'])[$id] ?? null)->toBeNull()
        ->and(json_encode($vistoPeloPsi))->not->toContain('Relato fictício: dor contínua');

    ($this->como)($this->fisio);
    $this->from($this->base)->post("{$this->base}/secoes/{$id}/jana/{$r->id}/usar")->assertSessionHasNoErrors();
    $props = ($this->props)();
    expect(collect($props['jana']['estado']['secoes'])->firstWhere('secao_id', $id)['estado'])->toBe('em_revisao')
        ->and(((array) $props['jana']['rascunhos'])[$id]['situacao'] ?? null)->toBe('em_revisao')
        ->and(($this->secao)('fisioterapeuta')['texto'])->toBe($r->texto);

    // Depois do "usar", o texto da IA está na seção mas ainda sem "Revisei": o psicólogo não o recebe.
    ($this->como)($this->psi);
    $secaoVistaPeloPsi = ($this->secao)('fisioterapeuta');
    expect($secaoVistaPeloPsi['texto'])->toBe('')
        ->and($secaoVistaPeloPsi['aguarda_revisao_ia'])->toBeTrue()
        ->and(json_encode(($this->props)()))->not->toContain('Relato fictício: dor contínua');
    ($this->como)($this->fisio);
    expect(($this->secao)('fisioterapeuta')['aguarda_revisao_ia'])->toBeFalse();

    // Assinar antes de revisar: recusado, nada assinado.
    $doc = ($this->secao)('fisioterapeuta')['documento'];
    $this->from($this->base)->post("{$this->base}/secoes/{$id}/assinatura", ['assinatura' => Icp::assinar($doc)])->assertSessionHasErrors('assinatura');
    expect(DB::table('ss_laudo_secoes')->where('id', $id)->value('assinada_em'))->toBeNull();

    // "Revisei" exige confirmação explícita; depois, o profissional assina com o certificado dele.
    $this->from($this->base)->post("{$this->base}/secoes/{$id}/jana/{$r->id}/revisei", [])->assertSessionHasErrors('confirmo');
    $this->from($this->base)->post("{$this->base}/secoes/{$id}/jana/{$r->id}/revisei", ['confirmo' => '1'])->assertSessionHasNoErrors();
    $this->from($this->base)->post("{$this->base}/secoes/{$id}/assinatura", ['assinatura' => Icp::assinar(($this->secao)('fisioterapeuta')['documento'])])->assertSessionHasNoErrors();
    $assinatura = DB::table('ss_assinaturas')->where('alvo', 'secao')->where('alvo_id', $id)->first();
    expect($assinatura)->not->toBeNull()
        ->and((int) $assinatura->user_id)->toBe((int) $this->fisio->id)
        ->and(RascunhoIa::query()->whereKey($r->id)->value('revisado_por'))->toBe((int) $this->fisio->id);

    // A 99 não alcança o laudo nem o rascunho da 98.
    ($this->como)($this->u99);
    $this->post("{$this->base}/secoes/{$id}/jana")->assertNotFound();
});

it('E1-04 · UC-SSL-09 · descartar o rascunho em revisão tira o texto da IA da seção: volta o do profissional, ou fica vazia e não assina', function () {
    F::consentir($this->pac, 'rascunho_ia');
    RascunhoDaSecaoAgent::fake([['texto' => 'Texto fictício da Jana para a fisioterapia.'], ['texto' => 'Texto fictício da Jana para a psicologia.']]);

    // Com texto do profissional antes: usar → descartar devolve o texto dele; nada da IA fica.
    ($this->como)($this->fisio);
    $id = ($this->secao)('fisioterapeuta')['id'];
    $meu = 'Texto fictício escrito pelo fisioterapeuta.';
    $this->from($this->base)->put("{$this->base}/secoes/{$id}", ['texto' => $meu])->assertSessionHasNoErrors();
    $this->from($this->base)->post("{$this->base}/secoes/{$id}/jana")->assertSessionHasNoErrors();
    $r = RascunhoIa::query()->where('secao_id', $id)->latest('id')->firstOrFail();
    $this->from($this->base)->post("{$this->base}/secoes/{$id}/jana/{$r->id}/usar")->assertSessionHasNoErrors();
    expect(($this->secao)('fisioterapeuta')['texto'])->toBe($r->texto);
    $this->from($this->base)->post("{$this->base}/secoes/{$id}/jana/{$r->id}/descartar")->assertSessionHasNoErrors();
    expect(($this->secao)('fisioterapeuta')['texto'])->toBe($meu)->not->toContain($r->texto)
        ->and(RascunhoIa::query()->whereKey($r->id)->value('situacao'))->toBe('descartado');
    // O que se assina é só o texto do profissional.
    $this->from($this->base)->post("{$this->base}/secoes/{$id}/assinatura", ['assinatura' => Icp::assinar(($this->secao)('fisioterapeuta')['documento'])])->assertSessionHasNoErrors();
    // ss_laudo_secoes.texto é cifrado em repouso (ADR 0473): lê pelo Model, que decifra.
    expect(\Modules\ServicoSocial\Entities\Secao::withoutGlobalScopes()->whereKey($id)->value('texto'))->toBe($meu); // SUPERADMIN: teste lê a própria fixture

    // Sem texto antes: usar → descartar deixa a seção vazia, e assinar dá erro (nada assinado).
    ($this->como)($this->psi);
    $idPsi = ($this->secao)('psicologo')['id'];
    $this->from($this->base)->post("{$this->base}/secoes/{$idPsi}/jana")->assertSessionHasNoErrors();
    $rp = RascunhoIa::query()->where('secao_id', $idPsi)->latest('id')->firstOrFail();
    $this->from($this->base)->post("{$this->base}/secoes/{$idPsi}/jana/{$rp->id}/usar")->assertSessionHasNoErrors();
    $this->from($this->base)->post("{$this->base}/secoes/{$idPsi}/jana/{$rp->id}/descartar")->assertSessionHasNoErrors();
    expect(trim((string) ($this->secao)('psicologo')['texto']))->toBe('');
    // Seção vazia não tem documento para assinar: qualquer assinatura é recusada antes de conferir.
    expect(($this->secao)('psicologo')['documento'] ?? null)->toBeNull();
    $this->from($this->base)->post("{$this->base}/secoes/{$idPsi}/assinatura", ['assinatura' => Icp::assinar('documento fictício')])->assertSessionHasErrors('assinatura');
    expect(DB::table('ss_laudo_secoes')->where('id', $idPsi)->value('assinada_em'))->toBeNull();
});

it('E1-05 · UC-SSL-10 · UC-SSL-11 · o laudo conjunto mostra o estado de cada seção e, quando a última assina, avisa o paciente uma vez só', function () {
    $avisos = new ArrayObject;
    app()->instance(AvisaClienteWhatsapp::class, new class($avisos) implements AvisaClienteWhatsapp {
        public function __construct(private readonly ArrayObject $avisos) {}

        public function avisar(int $businessId, int $contactId, string $texto): array
        {
            $this->avisos->append([$businessId, $contactId, $texto]);

            return ['enviado' => true, 'motivo' => null];
        }
    });
    $etapas = new ArrayObject;
    app()->instance(EtapaDoLaudo::class, new class($etapas) implements EtapaDoLaudo {
        public function __construct(private readonly ArrayObject $etapas) {}

        public function consultaRealizada(int $businessId, int $contactId): bool
        {
            return false;
        }

        public function laudoPronto(int $businessId, int $contactId): bool
        {
            $this->etapas->append([$businessId, $contactId]);

            return true;
        }
    });

    $estado = fn () => collect(($this->props)()['jana']['estado']['secoes'])->pluck('estado', 'profissao')->all();
    ($this->como)($this->social);
    expect(array_values(array_unique($estado())))->toBe(['a_fazer']);

    ($this->assinarSecao)($this->medico, 'medico');
    ($this->como)($this->social);
    expect($estado()['medico'])->toBe('assinada')->and($estado()['psicologo'])->toBe('a_fazer')
        ->and(($this->props)()['jana']['estado']['conclusao']['estado'])->toBe('aguardando_secoes');
    ($this->assinarSecao)($this->social, 'assistente_social');
    ($this->assinarSecao)($this->psi, 'psicologo');
    ($this->assinarSecao)($this->fisio, 'fisioterapeuta');

    ($this->como)($this->social);
    $resp = ['impedimento_longo_prazo' => true, 'barreiras_participacao' => true, 'recomenda_encaminhamento' => true];
    $this->from($this->base)->put("{$this->base}/conclusao", ['respostas' => $resp, 'texto' => 'Conclusão fictícia da equipe.'])->assertSessionHasNoErrors();
    expect(($this->props)()['jana']['estado']['conclusao']['estado'])->toBe('em_assinatura');

    foreach ([$this->social, $this->medico, $this->psi, $this->fisio] as $i => $u) {
        ($this->como)($u);
        $doc = ($this->props)()['conclusao']['documento'];
        $this->from($this->base)->post("{$this->base}/conclusao/assinatura", ['assinatura' => Icp::assinar($doc)])->assertSessionHasNoErrors();
        if ($i < 3) {
            expect(count($avisos))->toBe(0); // ninguém é avisado antes da última assinatura
        }
    }

    expect(count($avisos))->toBe(1)
        ->and($avisos[0][0])->toBe($this->b98)
        ->and($avisos[0][1])->toBe((int) $this->pac->contact_id)
        ->and($avisos[0][2])->toContain('Seu laudo ficou pronto')
        ->and(mb_strtolower($avisos[0][2]))->not->toContain('cid')->not->toContain('diagn')
        ->and(DB::table('ss_avisos_laudo')->where('laudo_id', $this->laudo->id)->value('resultado'))->toBe('enviado')
        ->and(count($etapas))->toBe(1)
        // SUPERADMIN: leitura do teste na 98.
        ->and(EventoDaJornada::withoutGlobalScopes()->where('patient_id', $this->pac->id)->where('tipo', 'laudo_pronto')->count())->toBe(1);
    ($this->como)($this->social);
    expect(($this->props)()['jana']['estado']['pronto'])->toBeTrue();

    // O evento de novo não avisa duas vezes.
    event(new \Modules\ServicoSocial\Events\LaudoConjuntoConcluido($this->b98, (int) $this->laudo->id));
    expect(count($avisos))->toBe(1);
});

it('E1-05 · UC-SSL-11 · o aviso é reservado antes de enviar: um segundo disparo no meio do envio não manda de novo', function () {
    DB::table('ss_laudos')->where('id', $this->laudo->id)->update(['concluido_em' => now()]);
    $evento = new \Modules\ServicoSocial\Events\LaudoConjuntoConcluido($this->b98, (int) $this->laudo->id);
    $avisos = new ArrayObject;
    app()->instance(AvisaClienteWhatsapp::class, new class($avisos, $evento) implements AvisaClienteWhatsapp {
        public function __construct(private readonly ArrayObject $avisos, private readonly object $evento) {}

        public function avisar(int $businessId, int $contactId, string $texto): array
        {
            $this->avisos->append([$businessId, $contactId]);
            // Outro processo recebe o mesmo evento enquanto este envia.
            if (count($this->avisos) === 1) {
                app(\Modules\ServicoSocial\Listeners\AvisarLaudoPronto::class)->handle($this->evento);
            }

            return ['enviado' => true, 'motivo' => null];
        }
    });

    app(\Modules\ServicoSocial\Listeners\AvisarLaudoPronto::class)->handle($evento);
    app(\Modules\ServicoSocial\Listeners\AvisarLaudoPronto::class)->handle($evento);

    expect(count($avisos))->toBe(1)
        ->and(DB::table('ss_avisos_laudo')->where('laudo_id', $this->laudo->id)->count())->toBe(1)
        ->and(DB::table('ss_avisos_laudo')->where('laudo_id', $this->laudo->id)->value('resultado'))->toBe('enviado');
});
