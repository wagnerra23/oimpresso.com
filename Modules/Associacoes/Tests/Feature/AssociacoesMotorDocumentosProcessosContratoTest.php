<?php

declare(strict_types=1);
// @covers-us US-ASSOC-007
// @covers-us US-ASSOC-008
// @covers-us US-ASSOC-009
// @covers-us US-ASSOC-012
// @covers-us US-ASSOC-013
// @covers-us US-ASSOC-014
// Cobre UC-ASSOCD-07..12 (Documentos.casos.md), UC-INICIO-10..11 (Inicio.casos.md), UC-PACPR-01 e
// UC-PACLD-01 (Paciente.casos.md), UC-ASSOCR-05 (Relatorios.casos.md), UC-AMB-50 (Public/Membro.casos.md),
// UC-ASSOCP-01..02 (Processos.casos.md) e UC-AMDOC-01..03 (Public/MeusDocumentos.casos.md). ADR 0463 D3/D4.

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\DocumentoAssociacao;
use Modules\Associacoes\Entities\Processo;
use Modules\Associacoes\Entities\ProcessoModelo;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\MotorDeProcessos;
use Modules\Associacoes\Services\LinkDoAppDaAssociada;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Motor de documentos e de processos da associação (ADR 0463 D3/D4). A 98 e a 99 são duas
 * associações-empresa (ADR 0358). Arquivos fictícios; nenhum dado de saúde entra no módulo.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('assoc_processos')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Associacoes (ADR 0358).');
    }
    Storage::fake(config('arquivos.disk_default', 'local'));
    Storage::fake(config('arquivos.disk_vault', 'vault'));
    $this->t98 = $this->seededTenant();
    $this->t99 = $this->seededSupportClientTenant();
    $this->b98 = (int) $this->t98->id;
    $this->b99 = (int) $this->t99->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    // SUPERADMIN: a ficha de cada empresa-associação, gravada direto na empresa do teste.
    $this->a98 = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b98, 'nome' => 'Associação Motor 98 '.uniqid(), 'cidade' => 'Cidade Fixture']);
    // SUPERADMIN: idem, na 99.
    $this->a99 = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b99, 'nome' => 'Associação Motor 99 '.uniqid(), 'cidade' => 'Cidade Fixture']);
    $perms = [AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR];
    $this->editor98 = $this->usuarioComPermissoes($perms, $this->t98);
    $this->leitor98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->t98);
    $this->editor99 = $this->usuarioComPermissoes($perms, $this->t99);
    $this->s98 = motorAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    $this->portal = app(LinkDoAppDaAssociada::class);
});

function motorComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

function motorPdf(string $nome = 'doc.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($nome, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF ".uniqid('', true));
}

function motorAssociada(int $biz, int $associacaoId, int $criadoPor): Associada
{
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Associada Motor '.uniqid(),
        'mobile' => '4891'.str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT),
        'contact_status' => 'active', 'created_by' => $criadoPor, 'created_at' => now(), 'updated_at' => now(),
    ]);

    // SUPERADMIN: fixture direto no banco.
    return Associada::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associacao_id' => $associacaoId, 'contact_id' => $contato,
        'entrou_em' => now()->subMonths(2)->toDateString(), 'situacao' => 'ativa',
    ])->refresh();
}

/** Props Inertia (inteiras ou só uma prop deferida). @return array<string, mixed> */
function motorProps($t, string $url, string $componente, ?string $prop = null): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $h = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao, 'X-Requested-With' => 'XMLHttpRequest'];
    if ($prop !== null) {
        $h += ['X-Inertia-Partial-Component' => $componente, 'X-Inertia-Partial-Data' => $prop];
    }
    // withHeaders acumula entre chamadas do mesmo teste: sem limpar, o pedido parcial anterior
    // (X-Inertia-Partial-Data) vazaria para a chamada seguinte e esconderia as props eager.
    $t->flushHeaders();
    $r = $t->withHeaders($h)->get($url);
    $r->assertOk();
    expect($r->json('component'))->toBe($componente);

    return (array) $r->json('props');
}

/** Link do app + PIN aceito da associada (ADR 0488). @return string o token */
function motorEntrar($t, LinkDoAppDaAssociada $portal, Associada $a): string
{
    $g = $portal->emitir($a);
    $t->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();

    return $g['token'];
}

/** Documento da associação gravado direto (sem arquivo), na empresa do teste. */
function motorDoc(int $biz, int $associacaoId, string $tipo, ?string $validade, array $extra = []): int
{
    return (int) DB::table('assoc_documentos')->insertGetId($extra + [
        'business_id' => $biz, 'associacao_id' => $associacaoId, 'tipo' => $tipo, 'validade' => $validade,
        'enviado_em' => now(), 'situacao' => 'aceito', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

// ── Motor de documentos (US-ASSOC-007) ─────────────────────────────────────

it('UC-ASSOCD-07 · o catálogo diz quem envia, a validade, os formatos e se é sensível', function () {
    motorComo($this, $this->editor98);
    $cat = collect(motorProps($this, '/associacoes/documentos', 'Associacoes/Documentos')['catalogo'])->keyBy('chave');

    expect($cat['certidao_fgts'])->toMatchArray(['quem_envia' => 'associacao', 'validade_dias' => 30, 'esfera' => 'federal', 'sensivel' => false])
        ->and($cat['certidao_fgts']['formatos'])->toBe(['pdf', 'foto'])
        ->and($cat['documento_identidade']['quem_envia'])->toBe('associada')
        ->and($cat['laudo']['sensivel'])->toBeTrue()
        ->and($cat['exame']['sensivel'])->toBeTrue()
        ->and($cat['estatuto']['validade_dias'])->toBeNull();
});

it('UC-ASSOCD-08 · UC-AMDOC-02 · enviado pelo link + PIN passa por conferência, e a recusa mostra o motivo a quem enviou [T0]', function () {
    $token = motorEntrar($this, $this->portal, $this->s98);
    $this->post("/associacoes/m/{$token}/documentos", ['tipo' => 'documento_identidade', 'arquivo' => motorPdf()], ['Accept' => 'application/json'])->assertOk();
    // SUPERADMIN: leitura de conferência.
    $doc = DocumentoAssociacao::withoutGlobalScopes()->where('associada_id', $this->s98->id)->firstOrFail();
    expect($doc->situacao)->toBe('enviado')
        ->and((int) $doc->business_id)->toBe($this->b98)
        ->and($doc->hash_sha256)->toHaveLength(64);

    motorComo($this, $this->editor98);
    $fila = motorProps($this, '/associacoes/documentos', 'Associacoes/Documentos', 'a_conferir')['a_conferir'];
    expect(collect($fila)->pluck('id')->all())->toBe([(int) $doc->id]);
    // O documento da associada não entra na lista da associação.
    expect(collect(motorProps($this, '/associacoes/documentos', 'Associacoes/Documentos')['documentos'])->pluck('id')->all())->not->toContain((int) $doc->id);

    $this->post("/associacoes/documentos/{$doc->id}/conferir", ['acao' => 'em_conferencia'])->assertRedirect();
    expect($doc->refresh()->situacao)->toBe('em_conferencia');
    $this->post("/associacoes/documentos/{$doc->id}/conferir", ['acao' => 'recusado'])->assertSessionHasErrors('motivo');
    $this->post("/associacoes/documentos/{$doc->id}/conferir", ['acao' => 'recusado', 'motivo' => 'A foto ficou cortada'])->assertRedirect();
    expect($doc->refresh()->situacao)->toBe('recusado')->and($doc->recusa_motivo)->toBe('A foto ficou cortada')
        ->and((int) $doc->conferido_por)->toBe((int) $this->editor98->id);

    // Quem lê não confere; a 99 não acha o documento da 98.
    motorComo($this, $this->leitor98);
    $this->post("/associacoes/documentos/{$doc->id}/conferir", ['acao' => 'aceito'])->assertForbidden();
    motorComo($this, $this->editor99);
    $this->post("/associacoes/documentos/{$doc->id}/conferir", ['acao' => 'aceito'])->assertNotFound();

    // A associada vê o motivo na área dela.
    auth()->logout();
    $estado = motorProps($this, "/associacoes/m/{$token}/documentos", 'Associacoes/Public/MeusDocumentos');
    expect($estado['documentos'][0])->toMatchArray(['situacao' => 'recusado', 'recusa_motivo' => 'A foto ficou cortada']);
});

it('UC-ASSOCD-09 · aviso 30 dias antes, versão nova sem apagar a anterior e trilha de quem viu', function () {
    motorComo($this, $this->editor98);
    $this->post("/associacoes/{$this->a98->id}/documentos", ['arquivo' => motorPdf(), 'tipo' => 'certidao_municipal', 'validade' => now()->addDays(20)->toDateString(), 'voltar' => 'documentos'])->assertRedirect('/associacoes/documentos');
    $this->post("/associacoes/{$this->a98->id}/documentos", ['arquivo' => motorPdf(), 'tipo' => 'certidao_estadual', 'validade' => now()->addDays(40)->toDateString(), 'voltar' => 'documentos'])->assertRedirect('/associacoes/documentos');
    // SUPERADMIN: leitura de conferência.
    $velha = DocumentoAssociacao::withoutGlobalScopes()->where('associacao_id', $this->a98->id)->where('tipo', 'certidao_municipal')->firstOrFail();

    $avisos = motorProps($this, '/associacoes/documentos', 'Associacoes/Documentos')['avisos'];
    expect(collect($avisos)->pluck('tipo')->all())->toBe(['certidao_municipal'])->and($avisos[0]['dias'])->toBe(20);

    $this->post("/associacoes/{$this->a98->id}/documentos", ['arquivo' => motorPdf(), 'tipo' => 'certidao_municipal', 'validade' => now()->addDays(90)->toDateString(), 'substitui_id' => $velha->id, 'voltar' => 'documentos'])->assertRedirect();
    // SUPERADMIN: leitura de conferência.
    $nova = DocumentoAssociacao::withoutGlobalScopes()->where('substitui_id', $velha->id)->firstOrFail();
    expect($velha->refresh()->substituido_em)->not->toBeNull()
        ->and($velha->removido_em)->toBeNull();
    $lista = collect(motorProps($this, '/associacoes/documentos', 'Associacoes/Documentos')['documentos'])->pluck('id')->all();
    expect($lista)->toContain((int) $nova->id)->not->toContain((int) $velha->id);
    expect(motorProps($this, '/associacoes/documentos', 'Associacoes/Documentos')['avisos'])->toBe([]);

    $this->get("/associacoes/documentos/{$nova->id}/arquivo")->assertOk();
    expect(DB::table('assoc_documento_vistas')->where('business_id', $this->b98)->where('documento_id', $nova->id)->where('user_id', $this->editor98->id)->count())->toBe(1);
    // A 99 não substitui a versão da 98.
    motorComo($this, $this->editor99);
    $this->post("/associacoes/{$this->a99->id}/documentos", ['arquivo' => motorPdf(), 'tipo' => 'estatuto', 'substitui_id' => $nova->id])->assertRedirect();
    expect($nova->refresh()->substituido_em)->toBeNull();
});

it('UC-ASSOCD-10 · laudo, exame e receita são recusados na associação e vão para o núcleo do paciente', function () {
    motorComo($this, $this->editor98);
    $this->post("/associacoes/{$this->a98->id}/documentos", ['arquivo' => motorPdf(), 'tipo' => 'laudo'])->assertSessionHasErrors('tipo');
    expect(session('errors')->first('tipo'))->toContain('núcleo do paciente');

    $token = motorEntrar($this, $this->portal, $this->s98);
    auth()->logout();
    $r = $this->post("/associacoes/m/{$token}/documentos", ['tipo' => 'exame', 'arquivo' => motorPdf()], ['Accept' => 'application/json']);
    $r->assertStatus(422);
    expect((string) $r->json('errors.tipo.0'))->toContain('app de saúde');
    // SUPERADMIN: leitura de conferência.
    expect(DocumentoAssociacao::withoutGlobalScopes()->where('associacao_id', $this->a98->id)->whereIn('tipo', ['laudo', 'exame'])->exists())->toBeFalse();
});

// ── Prontidão e cadastros oficiais (US-ASSOC-009) ──────────────────────────

it('UC-ASSOCD-11 · as 5 certidões por esfera: verde só com todas em dia e o tempo de CNPJ de cada esfera', function () {
    DB::table('assoc_associacoes')->where('id', $this->a98->id)->update(['fundada_em' => now()->subYears(2)->toDateString()]);
    $futuro = now()->addMonths(2)->toDateString();
    foreach (['certidao_federal', 'certidao_fgts', 'certidao_estadual', 'certidao_municipal'] as $t) {
        motorDoc($this->b98, (int) $this->a98->id, $t, $futuro);
    }
    $vencida = motorDoc($this->b98, (int) $this->a98->id, 'certidao_trabalhista', now()->subDay()->toDateString());
    motorDoc($this->b99, (int) $this->a99->id, 'certidao_trabalhista', $futuro);
    motorComo($this, $this->editor98);

    $p = motorProps($this, '/associacoes/documentos', 'Associacoes/Documentos', 'prontidao')['prontidao'];
    $esf = collect($p['esferas'])->keyBy('chave');
    expect($p['verde'])->toBeFalse()->and($p['em_dia'])->toBe(4)->and($p['total'])->toBe(5)
        ->and($esf['federal']['certidoes_em_dia'])->toBeFalse()
        ->and($esf['municipal']['pronta'])->toBeTrue()
        // 2 anos de CNPJ: o estado pede 3.
        ->and($esf['estadual']['certidoes_em_dia'])->toBeTrue()
        ->and($esf['estadual']['tempo_ok'])->toBeFalse();

    DB::table('assoc_documentos')->where('id', $vencida)->update(['validade' => $futuro]);
    expect(motorProps($this, '/associacoes/documentos', 'Associacoes/Documentos', 'prontidao')['prontidao']['verde'])->toBeTrue();
    // Recusada não conta.
    DB::table('assoc_documentos')->where('id', $vencida)->update(['situacao' => 'recusado']);
    expect(motorProps($this, '/associacoes/documentos', 'Associacoes/Documentos', 'prontidao')['prontidao']['verde'])->toBeFalse();
});

it('UC-ASSOCD-12 · cadastros oficiais (SIGEF, Transferegov, conselhos, utilidade pública) viram processo com etapa e o que falta', function () {
    motorComo($this, $this->editor98);
    $this->post('/associacoes/processos/modelos/prontos', ['categoria' => 'cadastro_oficial'])->assertRedirect();
    $cad = collect(motorProps($this, '/associacoes/documentos', 'Associacoes/Documentos', 'cadastros_oficiais')['cadastros_oficiais'])->keyBy('nome');
    expect($cad->keys()->all())->toContain('Cadastro no SIGEF (Santa Catarina)', 'Cadastro no Transferegov', 'Inscrição em conselho municipal', 'Utilidade pública municipal', 'Utilidade pública estadual')
        ->and($cad['Cadastro no Transferegov']['processo'])->toBeNull();

    motorDoc($this->b98, (int) $this->a98->id, 'estatuto', null);
    $this->post('/associacoes/processos', ['modelo_id' => $cad['Cadastro no Transferegov']['modelo_id']])->assertRedirect();
    $cad = collect(motorProps($this, '/associacoes/documentos', 'Associacoes/Documentos', 'cadastros_oficiais')['cadastros_oficiais'])->keyBy('nome');
    expect($cad['Cadastro no Transferegov']['processo']['etapa'])->toBe('Reunir os documentos')
        ->and($cad['Cadastro no Transferegov']['processo']['faltam'])->toContain('Ata da diretoria')->not->toContain('Estatuto');

    // Idempotente, e a 99 não enxerga os modelos da 98.
    $this->post('/associacoes/processos/modelos/prontos', ['categoria' => 'cadastro_oficial'])->assertRedirect();
    expect(ProcessoModelo::withoutGlobalScopes()->where('business_id', $this->b98)->where('categoria', 'cadastro_oficial')->count())->toBe(5); // SUPERADMIN: contagem de conferência.
    motorComo($this, $this->editor99);
    expect(motorProps($this, '/associacoes/documentos', 'Associacoes/Documentos', 'cadastros_oficiais')['cadastros_oficiais'])->toBe([]);
});

// ── Motor de processos (US-ASSOC-008) ──────────────────────────────────────

it('UC-INICIO-10 · UC-ASSOCP-01 · processo novo nasce por cadastro e cada pedido tem a linha do tempo [T0]', function () {
    motorComo($this, $this->editor98);
    $this->post('/associacoes/processos/modelos', [
        'nome' => 'Renovação do alvará', 'categoria' => 'associacao',
        'etapas' => [['nome' => 'Juntar papéis', 'prazo_dias' => 10], ['nome' => 'Protocolar']],
        'documentos' => ['estatuto', 'comprovante_endereco'],
    ])->assertRedirect()->assertSessionHasNoErrors();
    // SUPERADMIN: leitura de conferência.
    $modelo = ProcessoModelo::withoutGlobalScopes()->where('business_id', $this->b98)->where('nome', 'Renovação do alvará')->firstOrFail();
    expect($modelo->chave)->toBeNull()->and(count($modelo->etapas))->toBe(2);

    $this->post('/associacoes/processos', ['modelo_id' => $modelo->id, 'responsavel_id' => $this->editor98->id])->assertRedirect();
    // SUPERADMIN: leitura de conferência.
    $p = Processo::withoutGlobalScopes()->where('modelo_id', $modelo->id)->firstOrFail();
    $this->post("/associacoes/processos/{$p->id}/notas", ['texto' => 'Pedi o comprovante ao contador'])->assertRedirect();
    $this->post("/associacoes/processos/{$p->id}/avancar")->assertRedirect();

    $d = motorProps($this, "/associacoes/processos?ver={$p->id}", 'Associacoes/Processos', 'detalhe')['detalhe'];
    expect($d['etapa'])->toBe(1)
        ->and(collect($d['linha_do_tempo'])->pluck('tipo')->all())->toBe(['aberto', 'nota', 'etapa'])
        ->and(collect($d['checklist'])->firstWhere('tipo', 'estatuto')['estado'])->toBe('falta');
    $this->post("/associacoes/processos/{$p->id}/avancar")->assertRedirect();
    expect($p->refresh()->situacao)->toBe('concluido');

    // A 99 não abre com o modelo da 98, nem mexe no processo dela; quem só lê não grava.
    motorComo($this, $this->editor99);
    $this->post('/associacoes/processos', ['modelo_id' => $modelo->id])->assertNotFound();
    $this->post("/associacoes/processos/{$p->id}/notas", ['texto' => 'invasão'])->assertNotFound();
    expect(motorProps($this, '/associacoes/processos', 'Associacoes/Processos', 'processos')['processos'])->toBe([]);
    motorComo($this, $this->leitor98);
    $this->post('/associacoes/processos/modelos', ['nome' => 'X', 'categoria' => 'associacao', 'etapas' => [['nome' => 'A']]])->assertForbidden();
});

it('UC-INICIO-11 · UC-ASSOCP-02 · etapa atrasada aparece no Início e nada fica travado', function () {
    app(MotorDeProcessos::class)->instalarProntos($this->b98, null, 'cadastro_oficial');
    // SUPERADMIN: leitura de conferência.
    $modelo = ProcessoModelo::withoutGlobalScopes()->where('business_id', $this->b98)->where('chave', 'sigef')->firstOrFail();
    $p = app(MotorDeProcessos::class)->abrir($modelo, $this->a98, null, [], (int) $this->editor98->id);
    DB::table('assoc_processos')->where('id', $p->id)->update(['etapa_desde' => now()->subDays(20)->toDateString()]);
    motorComo($this, $this->editor98);

    $atrasados = motorProps($this, '/associacoes/inicio', 'Associacoes/Inicio', 'processos_atrasados')['processos_atrasados'];
    expect($atrasados)->toHaveCount(1)
        ->and($atrasados[0])->toMatchArray(['id' => (int) $p->id, 'etapa' => 'Reunir os documentos', 'dias' => 5, 'href' => "/associacoes/processos?ver={$p->id}"]);

    // Atraso avisa e não trava: a etapa anda e o resto da tela abre normal.
    $this->post("/associacoes/processos/{$p->id}/avancar")->assertRedirect()->assertSessionHas('success');
    expect($p->refresh()->etapa)->toBe(1);
    expect(motorProps($this, '/associacoes/inicio', 'Associacoes/Inicio', 'processos_atrasados')['processos_atrasados'])->toBe([]);
    motorComo($this, $this->editor99);
    expect(motorProps($this, '/associacoes/inicio', 'Associacoes/Inicio', 'processos_atrasados')['processos_atrasados'])->toBe([]);
});

// ── Ficha do associado: pedido de direito e laudo (US-ASSOC-012 · 013) ─────

it('UC-PACPR-01 · pedido de direito segue o modelo com checklist e o documento do site [T0]', function () {
    motorComo($this, $this->editor98);
    $this->post('/associacoes/processos/modelos/prontos', ['categoria' => 'direito'])->assertRedirect();
    $m = motorProps($this, "/associacoes/associados/{$this->s98->id}", 'Associacoes/Paciente', 'pedidos_de_direito')['pedidos_de_direito'];
    $ipva = collect($m['modelos'])->firstWhere('nome', 'Isenção de IPVA e ICMS no carro');
    expect(collect($m['modelos'])->pluck('nome')->all())->toContain('CNH especial e carro adaptado', 'Benefício no INSS', 'Passe livre no transporte', 'Cota para pessoa com deficiência')
        ->and($ipva['modelo_url'])->toBe('/uniafibro/modelos/checklist-ipva-icms.pdf');

    $this->post('/associacoes/processos', ['modelo_id' => $ipva['id'], 'associada_id' => $this->s98->id])
        ->assertRedirect("/associacoes/associados/{$this->s98->id}?aba=direitos");
    $pedido = motorProps($this, "/associacoes/associados/{$this->s98->id}", 'Associacoes/Paciente', 'pedidos_de_direito')['pedidos_de_direito']['pedidos'][0];
    $check = collect($pedido['checklist'])->keyBy('tipo');
    expect($pedido['modelo_url'])->toBe('/uniafibro/modelos/checklist-ipva-icms.pdf')
        ->and($pedido['etapas'][0]['nome'])->toBe('Laudo do médico')
        // O laudo fica no app de saúde da pessoa: o checklist só diz onde está.
        ->and($check['laudo']['estado'])->toBe('no_nucleo')
        ->and($check['documento_identidade']['estado'])->toBe('falta');

    motorComo($this, $this->editor99);
    $this->post('/associacoes/processos', ['modelo_id' => $ipva['id'], 'associada_id' => $this->s98->id])->assertNotFound();
});

it('UC-PACLD-01 · conferência dos 7 itens: a ficha mostra só "6 de 7" e o que falta chega a quem enviou [T0]', function () {
    motorComo($this, $this->editor98);
    $itens = ['cid' => true, 'inicio' => true, 'longo_prazo' => true, 'tratamento' => true, 'limitacoes' => true, 'efeitos' => true, 'assinatura' => false];
    $this->post("/associacoes/associados/{$this->s98->id}/laudo/conferencia", ['itens' => $itens])->assertRedirect()->assertSessionHas('success');

    $l = motorProps($this, "/associacoes/associados/{$this->s98->id}", 'Associacoes/Paciente', 'laudo_conferencia')['laudo_conferencia'];
    expect($l['situacao'])->toMatchArray(['conferidos' => 6, 'total' => 7, 'situacao' => 'recusado'])
        ->and($l['situacao']['motivo'])->toContain('Assinatura com CRM')
        ->and(array_keys($l['itens']))->toHaveCount(7)
        // Só a situação: nada de conteúdo do laudo (CID, texto do médico) sai daqui.
        ->and(array_keys($l['situacao']))->toEqualCanonicalizing(['conferidos', 'total', 'situacao', 'motivo', 'itens', 'em']);

    // A associada vê o mesmo "6 de 7" e o motivo na área dela.
    $token = motorEntrar($this, $this->portal, $this->s98);
    auth()->logout();
    $estado = motorProps($this, "/associacoes/m/{$token}/documentos", 'Associacoes/Public/MeusDocumentos');
    expect($estado['laudo'])->toMatchArray(['conferidos' => 6, 'total' => 7])->and($estado['laudo']['motivo'])->toContain('Assinatura com CRM');

    motorComo($this, $this->leitor98);
    $this->post("/associacoes/associados/{$this->s98->id}/laudo/conferencia", ['itens' => $itens])->assertForbidden();
    motorComo($this, $this->editor99);
    $this->post("/associacoes/associados/{$this->s98->id}/laudo/conferencia", ['itens' => $itens])->assertNotFound();
});

// ── Onde o pedido travou (US-ASSOC-014) ────────────────────────────────────

it('UC-AMB-50 · UC-AMDOC-03 · a associada registra onde o pedido travou, e o registro fica só na área dela [T0]', function () {
    $token = motorEntrar($this, $this->portal, $this->s98);
    $this->post("/associacoes/m/{$token}/negativas", [
        'orgao' => 'inss', 'etapa' => 'pericia', 'cidade' => 'Cidade Fixture', 'o_que_disseram' => 'Disseram que faltou exame', 'arquivo' => motorPdf('negativa.pdf'),
    ], ['Accept' => 'application/json'])->assertOk();

    $n = DB::table('assoc_negativas')->where('associada_id', $this->s98->id)->first();
    expect((int) $n->business_id)->toBe($this->b98)->and($n->documento_id)->not->toBeNull()->and((bool) $n->pela_associada)->toBeTrue();
    $estado = motorProps($this, "/associacoes/m/{$token}/documentos", 'Associacoes/Public/MeusDocumentos');
    expect($estado['negativas'][0])->toMatchArray(['orgao' => 'INSS', 'etapa' => 'Na perícia ou avaliação', 'tem_documento' => true]);

    // Outra associada (outra empresa) não vê; sem PIN não se registra nada.
    $a99 = motorAssociada($this->b99, (int) $this->a99->id, (int) $this->editor99->id);
    $token99 = motorEntrar($this, $this->portal, $a99);
    expect(motorProps($this, "/associacoes/m/{$token99}/documentos", 'Associacoes/Public/MeusDocumentos')['negativas'])->toBe([]);
    $semPin = $this->portal->emitir(motorAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id));
    $this->postJson("/associacoes/m/{$semPin['token']}/negativas", ['orgao' => 'inss', 'etapa' => 'pericia'])->assertStatus(403);
});

it('UC-ASSOCR-05 · a associação vê os casos agrupados por órgão e etapa, só em números', function () {
    $outra = motorAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    $svc = app(\Modules\Associacoes\Services\NegativasDosPedidos::class);
    $svc->registrar($this->s98, ['orgao' => 'inss', 'etapa' => 'pericia', 'cidade' => 'A', 'o_que_disseram' => 'texto sigiloso'], null, true);
    $svc->registrar($outra, ['orgao' => 'inss', 'etapa' => 'pericia', 'cidade' => 'B'], null, true);
    $svc->registrar($outra, ['orgao' => 'detran', 'etapa' => 'pedido'], null, true);
    $a99 = motorAssociada($this->b99, (int) $this->a99->id, (int) $this->editor99->id);
    $svc->registrar($a99, ['orgao' => 'sefaz', 'etapa' => 'analise'], null, true);
    motorComo($this, $this->editor98);

    $painel = motorProps($this, '/associacoes/relatorios', 'Associacoes/Relatorios', 'painel')['painel'];
    expect($painel['negativas'])->toBe([
        ['orgao' => 'INSS', 'etapa' => 'Na perícia ou avaliação', 'casos' => 2, 'cidades' => 2],
        ['orgao' => 'Detran', 'etapa' => 'No pedido', 'casos' => 1, 'cidades' => 0],
    ]);
    expect(json_encode($painel['negativas']))->not->toContain('texto sigiloso');
});

it('UC-AMDOC-01 · sem o PIN nada sai: a tela volta para o PIN e as ações dão 403', function () {
    $g = $this->portal->emitir($this->s98);
    $this->get("/associacoes/m/{$g['token']}/documentos")->assertRedirect("/associacoes/m/{$g['token']}");
    $this->post("/associacoes/m/{$g['token']}/documentos", ['tipo' => 'documento_identidade', 'arquivo' => motorPdf()], ['Accept' => 'application/json'])->assertStatus(403);
    // SUPERADMIN: leitura de conferência.
    expect(DocumentoAssociacao::withoutGlobalScopes()->where('associada_id', $this->s98->id)->exists())->toBeFalse();
});
