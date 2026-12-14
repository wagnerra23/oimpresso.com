<?php

declare(strict_types=1);
// @covers-us US-ASSOC-040
// @covers-us US-ASSOC-041
// @covers-us US-ASSOC-042
// @covers-us US-ASSOC-043

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Modules\Arquivos\Entities\Arquivo;
use Modules\Fisio\Entities\Checkin;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Services\MedicamentosDoPaciente;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\NucleoPaciente\Entities\Auditoria;
use Modules\NucleoPaciente\Entities\DocumentoDeSaude;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Entities\Remedio;
use Modules\NucleoPaciente\Http\Controllers\DataController as Nucleo;
use Modules\NucleoPaciente\Services\Portal\AcessoDoPortal;
use Modules\NucleoPaciente\Services\Saude\RelatorioDoApp;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Telas de saúde do app do paciente (US-ASSOC-040 a 043 · ADR 0488 D2 · ADR 0487), em
 * `/paciente/{token}/saude/*`. Contrato: Membro.casos.md (UC-AMB-40 a 48).
 *
 * Meus exercícios mostra só o programa do fisioterapeuta, com a versão leve dele em dia ruim; o
 * documento entra em um toque e a foto nova nunca apaga a anterior; Meus remédios é só da pessoa (nem
 * a ficha da clínica, nem outro paciente vê); a receita pela foto fica desligada até a consultoria e,
 * ligada, só entra o que a pessoa conferiu; o exame digitado fica sem faixa; o relatório é só
 * contagem; o histórico reaproveita o do Fisio; a linha do tempo é só da pessoa. Tenants 98 × 99
 * (ADR 0358). ⚠️ SKIP em SQLite (LC-13: leia as assertions).
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['np_pacientes', 'np_saude_documentos', 'np_remedios', 'np_auditoria', 'fisio_portal_tokens', 'fisio_consents', 'arquivos'])) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    config(['nucleopaciente.saude.receita_pela_foto' => false, 'nucleopaciente.saude.leitor_receita' => null]);
    Storage::fake(config('arquivos.disk_default', 'local'));
    Storage::fake(config('arquivos.disk_vault', 'vault'));

    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $GLOBALS['np_saude_pacotes'] = [$this->b98 => [F::PACOTE, Nucleo::PACOTE], $this->b99 => [F::PACOTE, Nucleo::PACOTE]];
    $util = Mockery::mock(ModuleUtil::class)->makePartial();
    $util->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => in_array($perm, $GLOBALS['np_saude_pacotes'][(int) $biz] ?? [], true));
    app()->instance(ModuleUtil::class, $util);

    $this->u98 = $this->usuarioComPermissoes([], $this->seededTenant());
    $this->acesso = app(AcessoDoPortal::class);

    /** Link + PIN + teleatendimento pelas rotas do app; devolve o token. */
    $this->entrar = function (array $g): string {
        $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();
        $this->postJson('/paciente/'.$g['token'].'/consentimentos', ['purpose' => 'teleatendimento', 'aceito' => true])->assertStatus(201);

        return (string) $g['token'];
    };
    /** Associado sem ficha no Fisio: só paciente do núcleo. */
    $this->semFicha = function (int $biz, int $autor, string $nome = 'Associada Teste'): array {
        $p = Paciente::garantir($biz, F::contato($biz, $autor, $nome));

        return ['paciente' => $p, 'g' => $this->acesso->emitir($p)];
    };
    $this->props = function (string $url, string $componente): array {
        $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        $r = $this->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);
        $r->assertOk();
        expect($r->json('component'))->toBe($componente);

        return (array) $r->json('props');
    };
    $this->foto = fn () => UploadedFile::fake()->image('doc-'.uniqid().'.jpg', 64, 64);
});

afterEach(function () {
    unset($GLOBALS['np_saude_pacotes']);
    Carbon::setTestNow();
});

it('UC-AMB-40 · Meus exercícios mostra o programa do fisioterapeuta e, em dia ruim, a versão leve dele', function () {
    $ficha = F::paciente($this->b98, (int) $this->u98->id);
    $prog = F::programa($ficha, [F::exercicio(null, 'Ponte glútea')], (int) $this->u98->id, ['crisis_items' => ['Respiração 5 minutos', 'Caminhada leve 5 minutos']]);
    $token = ($this->entrar)(F::emitirPortal($ficha));

    $p = ($this->props)("/paciente/{$token}/saude/exercicios", 'NucleoPaciente/Public/Saude/Exercicios');
    expect($p['programa']['itens'])->toHaveCount(1)
        ->and($p['programa']['itens'][0]['nome'])->toStartWith('Ponte glútea')
        ->and($p['programa']['itens'][0]['series'])->toBe(3)
        ->and($p['programa']['leve'])->toBe(['Respiração 5 minutos', 'Caminhada leve 5 minutos'])
        ->and($p['programa']['dia_ruim'])->toBeFalse()
        // Nada de queixa ou marcador de condição sai para a tela.
        ->and(json_encode($p['programa']))->not->toContain('Lombalgia');

    Checkin::withoutGlobalScopes()->create(['business_id' => $this->b98, 'patient_id' => $ficha->id, 'program_id' => $prog->id,
        'date' => now()->toDateString(), 'done_item_ids' => [], 'pain' => 5, 'effort' => 'adequado', 'red_flags' => [], 'crisis' => true]); // SUPERADMIN: fixture.
    expect(($this->props)("/paciente/{$token}/saude/exercicios", 'NucleoPaciente/Public/Saude/Exercicios')['programa']['dia_ruim'])->toBeTrue();

    // Sem ficha no Fisio: a tela abre sem programa, sem inventar exercício.
    $s = ($this->semFicha)($this->b98, (int) $this->u98->id);
    $t2 = ($this->entrar)($s['g']);
    expect(($this->props)("/paciente/{$t2}/saude/exercicios", 'NucleoPaciente/Public/Saude/Exercicios')['programa'])->toBeNull();
});

it('UC-AMB-41 · documento pela foto em um toque; foto nova soma-se e a anterior continua guardada', function () {
    $s = ($this->semFicha)($this->b98, (int) $this->u98->id);
    $token = ($this->entrar)($s['g']);

    $id1 = (int) $this->post("/paciente/{$token}/saude/documentos", ['arquivo' => ($this->foto)(), 'tipo' => 'laudo'], ['Accept' => 'application/json'])
        ->assertCreated()->json('documento.id');
    $d1 = DocumentoDeSaude::withoutGlobalScopes()->findOrFail($id1); // SUPERADMIN: conferência.
    expect((int) $d1->business_id)->toBe($this->b98)->and((int) $d1->paciente_id)->toBe((int) $s['paciente']->id)->and($d1->tipo)->toBe('laudo');
    $a = Arquivo::withoutGlobalScope('business_id')->where('arquivable_type', DocumentoDeSaude::class)->where('arquivable_id', $id1)->sole(); // SUPERADMIN: conferência.
    expect((int) $a->business_id)->toBe($this->b98);

    // Foto nova do mesmo documento: linha nova apontando a anterior; nenhuma some.
    $id2 = (int) $this->post("/paciente/{$token}/saude/documentos", ['arquivo' => ($this->foto)(), 'tipo' => 'outro', 'anterior_id' => $id1], ['Accept' => 'application/json'])
        ->assertCreated()->json('documento.id');
    $d2 = DocumentoDeSaude::withoutGlobalScopes()->findOrFail($id2); // SUPERADMIN: conferência.
    expect($d2->anterior_id)->toBe($id1)->and($d2->tipo)->toBe('laudo')
        ->and(DocumentoDeSaude::withoutGlobalScopes()->whereKey($id1)->exists())->toBeTrue(); // SUPERADMIN: conferência.

    $p = ($this->props)("/paciente/{$token}/saude/documentos", 'NucleoPaciente/Public/Saude/Documentos');
    expect($p['documentos'])->toHaveCount(1)
        ->and($p['documentos'][0]['id'])->toBe($id2)
        ->and(array_column($p['documentos'][0]['anteriores'], 'id'))->toBe([$id1])
        ->and(json_encode($p['documentos']))->not->toContain('biz-');

    $this->get("/paciente/{$token}/saude/documentos/{$id1}/arquivo")->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    expect(fn () => $d1->delete())->toThrow(DomainException::class);
});

it('UC-AMB-42 · remédio acrescentado aparece só na lista da própria pessoa; nem a ficha da clínica nem outro paciente vê', function () {
    $ficha = F::paciente($this->b98, (int) $this->u98->id);
    $token = ($this->entrar)(F::emitirPortal($ficha));

    $this->postJson("/paciente/{$token}/saude/remedios", ['nome' => 'Remédio Teste A', 'como_toma' => '1 comprimido à noite'])->assertCreated();
    $p = ($this->props)("/paciente/{$token}/saude/documentos", 'NucleoPaciente/Public/Saude/Documentos');
    expect($p['remedios'])->toHaveCount(1)
        ->and($p['remedios'][0]['nome'])->toBe('Remédio Teste A')
        ->and($p['remedios'][0]['como_toma'])->toBe('1 comprimido à noite')
        ->and($p['remedios'][0]['lido_da_foto'])->toBeFalse();

    // A lista da clínica (ficha do Fisio, que a equipe da empresa vê) não recebe o remédio da pessoa.
    F::como($this, $this->u98);
    expect(app(MedicamentosDoPaciente::class)->daFicha($ficha))->toBe([]);

    // Outro paciente da MESMA empresa não vê.
    $outro = ($this->semFicha)($this->b98, (int) $this->u98->id, 'Outra Pessoa');
    $t2 = ($this->entrar)($outro['g']);
    expect(($this->props)("/paciente/{$t2}/saude/documentos", 'NucleoPaciente/Public/Saude/Documentos')['remedios'])->toBe([]);

    $this->postJson("/paciente/{$token}/saude/remedios", ['nome' => ''])->assertUnprocessable();
});

it('UC-AMB-43 · receita pela foto desligada por padrão; ligada, só entra o que a pessoa conferiu', function () {
    $s = ($this->semFicha)($this->b98, (int) $this->u98->id);
    $token = ($this->entrar)($s['g']);
    $receita = (int) $this->post("/paciente/{$token}/saude/documentos", ['arquivo' => ($this->foto)(), 'tipo' => 'receita'], ['Accept' => 'application/json'])->json('documento.id');
    $exame = (int) $this->post("/paciente/{$token}/saude/documentos", ['arquivo' => ($this->foto)(), 'tipo' => 'exame'], ['Accept' => 'application/json'])->json('documento.id');

    // Desligada (padrão): o botão não aparece e as rotas respondem como se não existissem.
    expect(($this->props)("/paciente/{$token}/saude/documentos", 'NucleoPaciente/Public/Saude/Documentos')['ler_receita'])->toBeFalse();
    $this->postJson("/paciente/{$token}/saude/remedios/receita/{$receita}/leitura")->assertNotFound();
    $this->postJson("/paciente/{$token}/saude/remedios/receita/{$receita}", ['itens' => [['nome' => 'X', 'conferido' => true]]])->assertNotFound();

    config(['nucleopaciente.saude.receita_pela_foto' => true]);
    expect(($this->props)("/paciente/{$token}/saude/documentos", 'NucleoPaciente/Public/Saude/Documentos')['ler_receita'])->toBeTrue();
    // Sem leitor configurado: nada é inventado, a conferência abre vazia e nada entra na lista.
    $this->postJson("/paciente/{$token}/saude/remedios/receita/{$receita}/leitura")->assertOk()->assertJson(['itens' => [], 'conferir' => true]);
    expect(Remedio::withoutGlobalScopes()->where('paciente_id', $s['paciente']->id)->count())->toBe(0); // SUPERADMIN: conferência.

    // Item não conferido não entra; nada é gravado.
    $this->postJson("/paciente/{$token}/saude/remedios/receita/{$receita}", ['itens' => [['nome' => 'Remédio Lido', 'conferido' => true], ['nome' => 'Sem conferir', 'conferido' => false]]])->assertUnprocessable();
    expect(Remedio::withoutGlobalScopes()->where('paciente_id', $s['paciente']->id)->count())->toBe(0); // SUPERADMIN: conferência.

    $this->postJson("/paciente/{$token}/saude/remedios/receita/{$receita}", ['itens' => [['nome' => 'Remédio Lido', 'como_toma' => '1 de manhã', 'conferido' => true]]])
        ->assertCreated()->assertJson(['incluidos' => 1]);
    $r = Remedio::withoutGlobalScopes()->where('paciente_id', $s['paciente']->id)->sole(); // SUPERADMIN: conferência.
    expect($r->origem)->toBe(Remedio::RECEITA)->and($r->documento_id)->toBe($receita)->and((int) $r->business_id)->toBe($this->b98);

    // Só foto de receita passa pela leitura.
    $this->postJson("/paciente/{$token}/saude/remedios/receita/{$exame}/leitura")->assertNotFound();
});

it('UC-AMB-44 · valor do exame digitado fica ao lado da foto, marcado como digitado por você, sem faixa de referência', function () {
    $s = ($this->semFicha)($this->b98, (int) $this->u98->id);
    $token = ($this->entrar)($s['g']);
    $exame = (int) $this->post("/paciente/{$token}/saude/documentos", ['arquivo' => ($this->foto)(), 'tipo' => 'exame'], ['Accept' => 'application/json'])->json('documento.id');
    $laudo = (int) $this->post("/paciente/{$token}/saude/documentos", ['arquivo' => ($this->foto)(), 'tipo' => 'laudo'], ['Accept' => 'application/json'])->json('documento.id');

    $this->postJson("/paciente/{$token}/saude/documentos/{$exame}/exame", ['nome' => 'Vitamina D', 'valor' => '18', 'unidade' => 'ng/mL'])->assertOk();
    $doc = collect(($this->props)("/paciente/{$token}/saude/documentos", 'NucleoPaciente/Public/Saude/Documentos')['documentos'])->firstWhere('id', $exame);
    // Exatamente estes quatro campos: nenhuma faixa de referência, cor ou "alto/baixo" sai para a tela.
    expect($doc['exame'])->toBe(['nome' => 'Vitamina D', 'valor' => '18', 'unidade' => 'ng/mL', 'digitado_por_voce' => true])
        ->and(array_keys($doc))->toBe(['id', 'tipo', 'rotulo', 'guardado_em', 'url', 'exame', 'anteriores']);

    // Digitar de novo (corrigir é outro caso) e digitar em documento que não é exame: recusado, nada muda.
    $this->postJson("/paciente/{$token}/saude/documentos/{$exame}/exame", ['nome' => 'Vitamina D', 'valor' => '30'])->assertStatus(409);
    $this->postJson("/paciente/{$token}/saude/documentos/{$laudo}/exame", ['nome' => 'X', 'valor' => '1'])->assertStatus(409);
    expect(DocumentoDeSaude::withoutGlobalScopes()->findOrFail($exame)->exame_valor)->toBe('18'); // SUPERADMIN: conferência.
});

it('UC-AMB-45 · relatório de 30 ou 90 dias em PDF só com contagens do diário', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-04T12:00:00'));
    $ficha = F::paciente($this->b98, (int) $this->u98->id);
    foreach ([['2026-12-01', 8, true], ['2026-11-25', 4, false], ['2026-11-20', 6, false], ['2026-08-01', 9, true]] as [$dia, $dor, $crise]) {
        Checkin::withoutGlobalScopes()->create(['business_id' => $this->b98, 'patient_id' => $ficha->id, 'program_id' => null, 'date' => $dia,
            'done_item_ids' => [], 'pain' => $dor, 'effort' => 'adequado', 'red_flags' => [], 'crisis' => $crise]); // SUPERADMIN: fixture.
    }
    $token = ($this->entrar)(F::emitirPortal($ficha));

    $c = app(RelatorioDoApp::class)->contagens(Paciente::withoutGlobalScopes()->findOrFail($ficha->id), 30); // SUPERADMIN: conferência.
    expect($c['dias_com_registro'])->toBe(3)
        ->and($c['dias_de_crise'])->toBe(1)
        ->and($c['dor_media'])->toBe(6.0)
        ->and($c['dias_dor_alta'])->toBe(1)
        // O check-in do Fisio não pergunta se precisou de ajuda: não se inventa a contagem.
        ->and($c['dias_com_ajuda'])->toBeNull()
        ->and($c)->not->toHaveKey('tendencia');

    $r = $this->get("/paciente/{$token}/saude/relatorio.pdf?dias=30")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(substr((string) $r->getContent(), 0, 5))->toBe('%PDF-')
        ->and(Auditoria::withoutGlobalScopes()->where('business_id', $this->b98)->where('paciente_id', $ficha->id)->where('evento', 'download')->count())->toBe(1); // SUPERADMIN: conferência.
    $this->get("/paciente/{$token}/saude/relatorio.pdf?dias=90")->assertOk();
    $this->get("/paciente/{$token}/saude/relatorio.pdf?dias=7")->assertStatus(422);
});

it('UC-AMB-46 · Meu histórico leva ao PDF, ao FHIR e ao envio por código do mesmo link; sem histórico, nada', function () {
    $ficha = F::paciente($this->b98, (int) $this->u98->id);
    $token = ($this->entrar)(F::emitirPortal($ficha));

    $p = ($this->props)("/paciente/{$token}/saude/relatorio", 'NucleoPaciente/Public/Saude/Relatorio');
    expect($p['periodos'])->toBe([30, 90])
        ->and($p['historicos'])->toHaveCount(1)
        ->and($p['historicos'][0]['pdf'])->toEndWith("/fisio/p/{$token}/historico.pdf")
        ->and($p['historicos'][0]['fhir'])->toEndWith("/fisio/p/{$token}/historico.json")
        ->and($p['historicos'][0]['envio'])->toEndWith("/fisio/p/{$token}/envio");
    // O FHIR do link abre com a mesma sessão do app (PIN já dado aqui).
    $this->get("/fisio/p/{$token}/historico.json")->assertOk();

    // Pacote do núcleo desligado: o histórico some, sem dizer por quê.
    $GLOBALS['np_saude_pacotes'][$this->b98] = [F::PACOTE];
    expect(($this->props)("/paciente/{$token}/saude/relatorio", 'NucleoPaciente/Public/Saude/Relatorio')['historicos'])->toBe([]);
});

it('UC-AMB-47 · Linha do tempo em ordem de data, só com o que é da própria pessoa', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-04T12:00:00'));
    $ficha = F::paciente($this->b98, (int) $this->u98->id);
    Checkin::withoutGlobalScopes()->create(['business_id' => $this->b98, 'patient_id' => $ficha->id, 'program_id' => null, 'date' => '2026-12-02',
        'done_item_ids' => [], 'pain' => 9, 'effort' => 'adequado', 'red_flags' => [], 'crisis' => true]); // SUPERADMIN: fixture.
    Checkin::withoutGlobalScopes()->create(['business_id' => $this->b98, 'patient_id' => $ficha->id, 'program_id' => null, 'date' => '2026-11-28',
        'done_item_ids' => [], 'pain' => 3, 'effort' => 'adequado', 'red_flags' => [], 'crisis' => false]); // SUPERADMIN: fixture.
    $token = ($this->entrar)(F::emitirPortal($ficha));
    $this->post("/paciente/{$token}/saude/documentos", ['arquivo' => ($this->foto)(), 'tipo' => 'atestado'], ['Accept' => 'application/json'])->assertCreated();

    $outro = ($this->semFicha)($this->b98, (int) $this->u98->id, 'Outra Pessoa');
    $t2 = ($this->entrar)($outro['g']);
    $this->post("/paciente/{$t2}/saude/documentos", ['arquivo' => ($this->foto)(), 'tipo' => 'cipf'], ['Accept' => 'application/json'])->assertCreated();

    $itens = ($this->props)("/paciente/{$token}/saude/linha", 'NucleoPaciente/Public/Saude/Linha')['itens'];
    expect(array_column($itens, 'tipo'))->toBe(['documento', 'crise', 'diario'])
        ->and(array_column($itens, 'data'))->toBe(['2026-12-04', '2026-12-02', '2026-11-28'])
        ->and(array_column($itens, 'titulo'))->not->toContain('Carteira (CIPF)');
});

it('UC-AMB-48 · Tier 0 — sem PIN nada abre, link inválido não diz nada e o token da 99 não chega à foto da 98', function () {
    $s = ($this->semFicha)($this->b98, (int) $this->u98->id);
    $token = ($this->entrar)($s['g']);
    $doc = (int) $this->post("/paciente/{$token}/saude/documentos", ['arquivo' => ($this->foto)(), 'tipo' => 'laudo'], ['Accept' => 'application/json'])->json('documento.id');

    $u99 = $this->usuarioComPermissoes([], $this->seededSupportClientTenant());
    $s99 = ($this->semFicha)($this->b99, (int) $u99->id, 'Pessoa da 99');
    $t99 = ($this->entrar)($s99['g']);
    $this->get("/paciente/{$t99}/saude/documentos/{$doc}/arquivo")->assertNotFound();
    $this->postJson("/paciente/{$t99}/saude/documentos/{$doc}/exame", ['nome' => 'X', 'valor' => '1'])->assertNotFound();
    $this->post("/paciente/{$t99}/saude/documentos", ['arquivo' => ($this->foto)(), 'tipo' => 'laudo', 'anterior_id' => $doc], ['Accept' => 'application/json'])->assertNotFound();
    expect(($this->props)("/paciente/{$t99}/saude/documentos", 'NucleoPaciente/Public/Saude/Documentos')['documentos'])->toBe([]);

    // Link válido sem PIN (sessão nova): a tela volta ao app e a ação é recusada, sem gravar.
    $semPin = ($this->semFicha)($this->b98, (int) $this->u98->id, 'Sem Pin');
    $this->get("/paciente/{$semPin['g']['token']}/saude/documentos")->assertRedirect("/paciente/{$semPin['g']['token']}");
    $this->postJson("/paciente/{$semPin['g']['token']}/saude/remedios", ['nome' => 'X'])->assertForbidden()->assertJson(['erro' => 'pin_pendente']);
    $this->postJson('/paciente/nao-existe.'.str_repeat('a', 64).'/saude/remedios', ['nome' => 'X'])->assertNotFound()->assertJson(['erro' => 'link_invalido']);
    expect(Remedio::withoutGlobalScopes()->where('paciente_id', $semPin['paciente']->id)->count())->toBe(0); // SUPERADMIN: conferência.
});
