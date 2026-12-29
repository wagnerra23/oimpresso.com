<?php

declare(strict_types=1);

// @covers-us US-NFE-073 — pacote mensal de XML ao contador, agora pela tela.
// Contrato da tela: resources/js/Pages/Fiscal/Nfe.casos.md — UC-FNFE-94

use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Modules\NfeBrasil\Mail\PacoteXmlContadorMail;

uses(Tests\TestCase::class);

/**
 * UC-FNFE-94 · "Eventos" e "Enviar p/ contabilidade" no topo da lista de NF-e.
 *
 * A gaveta usa a máquina que já existia (PacoteXmlContadorService, US-NFE-073) por três portas
 * novas: resumo, ZIP e e-mail. Os casos derivam do protótipo (`fiscal-page.jsx` §FxContabilDrawer:
 * pré-checagem, conteúdo, histórico, "Enviar por e-mail" e "Baixar pacote (ZIP)") e do serviço.
 *
 * Tenant 98 (dono) × 99 (vizinho), ADR 0358: cada caso grava nas duas empresas e mede que a
 * vizinha não entra. Números 9_742_xxx em `nfe_emissoes` e o marcador `CTB94` são deste arquivo.
 * As contagens do resumo são medidas como DIFERENÇA (antes × depois): o CT 100 não limpa a base
 * entre runs, e uma nota de outro teste no mesmo mês não pode fazer este caso mentir.
 */

beforeEach(function () {
    if (DB::getDriverName() !== 'mysql'
        || ! Schema::hasTable('nfe_emissoes')
        || ! Schema::hasTable('nfe_contadores')
        || ! Schema::hasTable('nfe_envios_contador')) {
        $this->markTestSkipped('precisa do schema MySQL de nfe_emissoes, nfe_contadores e nfe_envios_contador');
    }
    Storage::fake();
    Storage::fake('nfe_fiscal');
    Mail::fake();
    $this->a = $this->seededTenant()->id;
    $this->b = $this->seededSupportClientTenant()->id;
    // Mês anterior: a competência padrão da gaveta (o fechamento que o contador espera).
    $this->comp = now('America/Sao_Paulo')->subMonthNoOverflow()->format('Y-m');
    $this->dia = $this->comp . '-15 12:00:00';
    ctb94Limpar([$this->a, $this->b]);
});

afterEach(function () {
    if (isset($this->a) && Schema::hasTable('nfe_envios_contador')) {
        ctb94Limpar([$this->a, $this->b]);
    }
});

function ctb94Limpar(array $bizs): void
{
    DB::table('nfe_emissoes')->whereBetween('numero', [9_742_000, 9_742_999])->delete();
    DB::table('nfe_envios_contador')->whereIn('business_id', $bizs)->delete();
    DB::table('nfe_contadores')->whereIn('business_id', $bizs)->delete();
    if (Schema::hasTable('nfe_eventos')) {
        DB::table('nfe_eventos')->where('justificativa', 'like', 'CTB94%')->delete();
    }
    if (Schema::hasTable('nfe_inutilizacoes')) {
        DB::table('nfe_inutilizacoes')->where('justificativa', 'like', 'CTB94%')->delete();
    }
}

function ctb94Nota(int $biz, int $numero, string $status, string $quando, string $modelo = '55'): int
{
    $path = "nfe-brasil/{$biz}/notas/974-{$numero}.xml";
    Storage::put($path, "<nfeProc><numero>{$numero}</numero></nfeProc>");

    return DB::table('nfe_emissoes')->insertGetId([
        'business_id' => $biz, 'modelo' => $modelo, 'serie' => '974', 'numero' => $numero,
        'status' => $status, 'valor_total' => 10.00, 'xml_path' => $path,
        'emitido_em' => $quando, 'created_at' => $quando, 'updated_at' => $quando,
    ]);
}

function ctb94Contador(int $biz, string $email): void
{
    DB::table('nfe_contadores')->insert([
        'business_id' => $biz, 'nome' => 'Contador Fixture', 'email' => $email,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function ctb94Como(\App\User $u, int $biz): void
{
    test()->actingAs($u)->withSession(['business.id' => $biz, 'user.business_id' => $biz]);
}

function ctb94Resumo(int $biz, \App\User $u): array
{
    ctb94Como($u, $biz);

    return test()->getJson('/fiscal/contabilidade/resumo')->assertOk()->json();
}

it('UC-FNFE-94 · o resumo conta o pacote do mês, só da empresa, com contador e histórico', function () {
    $quem = $this->usuarioComPermissoes(['fiscal.nfe.view', 'fiscal.nfe.acoes']);
    $antes = ctb94Resumo($this->a, $quem)['conteudo'];

    ctb94Nota($this->a, 9_742_001, 'autorizada', $this->dia);
    ctb94Nota($this->a, 9_742_002, 'autorizada', $this->dia, '65');
    ctb94Nota($this->a, 9_742_003, 'cancelada', $this->dia);
    ctb94Nota($this->a, 9_742_004, 'rejeitada', $this->dia);
    // A vizinha tem notas no mesmo mês, contador e um envio: nada disso pode aparecer.
    ctb94Nota($this->b, 9_742_101, 'autorizada', $this->dia);
    ctb94Nota($this->b, 9_742_102, 'rejeitada', $this->dia);
    ctb94Contador($this->a, 'contadora-a@contador.test');
    ctb94Contador($this->b, 'contadora-b@contador.test');
    DB::table('nfe_envios_contador')->insert([
        ['business_id' => $this->a, 'competencia' => $this->comp, 'email' => 'contadora-a@contador.test', 'qtd_xml' => 3,
            'qtd_sem_xml' => 0, 'bytes' => 2048, 'status' => 'enviado', 'enviado_em' => now(), 'created_at' => now(), 'updated_at' => now()],
        ['business_id' => $this->b, 'competencia' => $this->comp, 'email' => 'contadora-b@contador.test', 'qtd_xml' => 9,
            'qtd_sem_xml' => 0, 'bytes' => 4096, 'status' => 'enviado', 'enviado_em' => now(), 'created_at' => now(), 'updated_at' => now()],
    ]);

    $r = ctb94Resumo($this->a, $quem);

    expect($r['competencia'])->toBe($this->comp)
        ->and($r['conteudo']['nfe'] - $antes['nfe'])->toBe(1)
        ->and($r['conteudo']['nfce'] - $antes['nfce'])->toBe(1)
        ->and($r['conteudo']['canceladas'] - $antes['canceladas'])->toBe(1)
        ->and($r['conteudo']['fora'] - $antes['fora'])->toBe(1)
        ->and($r['contador']['email'])->toBe('contadora-a@contador.test')
        ->and(array_column($r['historico'], 'email'))->toBe(['contadora-a@contador.test'])
        ->and($r['jaEnviadoEm'])->not->toBeNull()
        ->and($r['podeEnviar'])->toBeTrue()
        ->and(count($r['competencias']))->toBe(6);

    // A nota rejeitada vira aviso com atalho para a lista filtrada.
    $aviso = collect($r['validacoes'])->firstWhere('goto', '/fiscal/nfe?status=rejeitadas');
    expect($aviso)->not->toBeNull()
        ->and($aviso['ok'])->toBe('warn');
});

it('UC-FNFE-94 · ver não é tirar do sistema: sem as ações de nota, nada de ZIP nem e-mail', function () {
    ctb94Nota($this->a, 9_742_011, 'autorizada', $this->dia);
    ctb94Contador($this->a, 'contadora-a@contador.test');

    ctb94Como($this->usuarioComPermissoes(['fiscal.access']), $this->a);
    $this->getJson('/fiscal/contabilidade/resumo')->assertForbidden();

    $leitor = $this->usuarioComPermissoes(['fiscal.nfe.view']);
    expect(ctb94Resumo($this->a, $leitor)['podeEnviar'])->toBeFalse();
    $this->get('/fiscal/contabilidade/pacote')->assertForbidden();
    $this->postJson('/fiscal/contabilidade/enviar', [])->assertForbidden();
    Mail::assertNothingSent();
    expect(DB::table('nfe_envios_contador')->where('business_id', $this->a)->count())->toBe(0);

    // Competência fora da janela de seis meses: recusada, não montada.
    $this->getJson('/fiscal/contabilidade/resumo?competencia=2001-01')->assertStatus(422);
});

it('UC-FNFE-94 · o ZIP leva os XML do mês da empresa e nenhum da vizinha', function () {
    ctb94Nota($this->a, 9_742_021, 'autorizada', $this->dia);
    ctb94Nota($this->b, 9_742_121, 'autorizada', $this->dia);

    ctb94Como($this->usuarioComPermissoes(['fiscal.nfe.view', 'fiscal.nfe.acoes']), $this->a);
    $res = $this->get('/fiscal/contabilidade/pacote?competencia=' . $this->comp);
    $res->assertOk();
    expect($res->headers->get('Content-Type'))->toContain('application/zip');

    $zip = new ZipArchive();
    expect($zip->open($res->baseResponse->getFile()->getPathname()))->toBeTrue();
    $nomes = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $nomes[] = $zip->getNameIndex($i);
    }
    $zip->close();

    expect(collect($nomes)->contains(fn ($n) => str_ends_with($n, '-9742021.xml')))->toBeTrue()
        ->and(collect($nomes)->contains(fn ($n) => str_ends_with($n, '-9742121.xml')))->toBeFalse();
});

it('UC-FNFE-98 · a gaveta avisa a nota de teste, e o mês só com ela não tem ZIP nem e-mail', function () {
    ctb94Contador($this->a, 'contadora-a@contador.test');
    // O mês mais antigo da janela: os outros testes da base gravam notas perto de hoje.
    $comp = now('America/Sao_Paulo')->startOfMonth()->subMonthsNoOverflow(5)->format('Y-m');

    $id = ctb94Nota($this->a, 9_742_051, 'autorizada', $comp . '-15 12:00:00');
    Storage::put((string) DB::table('nfe_emissoes')->where('id', $id)->value('xml_path'),
        '<nfeProc><NFe><infNFe><ide><tpAmb>2</tpAmb></ide></infNFe></NFe></nfeProc>');

    ctb94Como($this->usuarioComPermissoes(['fiscal.nfe.view', 'fiscal.nfe.acoes']), $this->a);
    $r = $this->getJson('/fiscal/contabilidade/resumo?competencia=' . $comp)->assertOk()->json();
    expect($r['conteudo']['nfe'])->toBe(0)
        ->and($r['conteudo']['teste'])->toBe(1)
        ->and(array_column($r['validacoes'], 'label'))
        ->toContain('Nenhuma nota com valor fiscal no período — não há o que enviar')
        ->toContain('1 nota de teste (homologação) — não entra no pacote');

    $this->getJson('/fiscal/contabilidade/pacote?competencia=' . $comp)->assertStatus(422);
    $this->postJson('/fiscal/contabilidade/enviar', ['competencia' => $comp])->assertStatus(422)->assertJsonPath('status', 'sem_notas');
    Mail::assertNothingSent();
});

it('UC-FNFE-94 · o e-mail vai ao contador da empresa, registra, e reenviar exige pedido explícito', function () {
    ctb94Nota($this->a, 9_742_031, 'autorizada', $this->dia);
    ctb94Contador($this->b, 'contadora-b@contador.test');
    ctb94Como($this->usuarioComPermissoes(['fiscal.nfe.view', 'fiscal.nfe.acoes']), $this->a);
    $corpo = ['competencia' => $this->comp];
    // Este caso faz quatro envios seguidos de propósito; a rota limita a três por minuto, e o limite
    // não é o que se mede aqui.
    $this->withoutMiddleware(ThrottleRequests::class);

    // Sem contador DESTA empresa (o da vizinha não serve): recusa, nada sai.
    $this->postJson('/fiscal/contabilidade/enviar', $corpo)->assertStatus(422)->assertJsonPath('status', 'sem_contador');
    Mail::assertNothingSent();

    ctb94Contador($this->a, 'contadora-a@contador.test');
    $this->postJson('/fiscal/contabilidade/enviar', $corpo)->assertOk()->assertJsonPath('status', 'enviado');
    Mail::assertSent(PacoteXmlContadorMail::class, fn ($m) => $m->hasTo('contadora-a@contador.test'));
    Mail::assertNotSent(PacoteXmlContadorMail::class, fn ($m) => $m->hasTo('contadora-b@contador.test'));
    expect(DB::table('nfe_envios_contador')->where('business_id', $this->a)->where('competencia', $this->comp)->value('status'))
        ->toBe('enviado');

    // Já enviado: só sai de novo com `reenviar`, que a gaveta manda depois de mostrar a data.
    $this->postJson('/fiscal/contabilidade/enviar', $corpo)->assertStatus(409)->assertJsonPath('status', 'ja_enviado');
    Mail::assertSentCount(1);
    $this->postJson('/fiscal/contabilidade/enviar', $corpo + ['reenviar' => true])->assertOk()->assertJsonPath('status', 'enviado');
    Mail::assertSentCount(2);
});

it('UC-FNFE-94 · o botão Eventos conta os eventos e faixas dos últimos 30 dias, só da empresa', function () {
    if (! Schema::hasTable('nfe_eventos') || ! Schema::hasTable('nfe_inutilizacoes')) {
        $this->markTestSkipped('precisa de nfe_eventos e nfe_inutilizacoes');
    }
    $quem = $this->usuarioComPermissoes(['fiscal.nfe.view']);
    $ler = function () use ($quem): int {
        $n = null;
        ctb94Como($quem, $this->a);
        $this->get('/fiscal/nfe')->assertOk()->assertInertia(function (AssertableInertia $p) use (&$n) {
            $p->missing('eventos30d')->loadDeferredProps(function (AssertableInertia $r) use (&$n) {
                $n = $r->toArray()['props']['eventos30d'];
            });
        });
        expect($n)->toBeInt('A prop deferida eventos30d não chegou no 2º pedido.');

        return $n;
    };
    $antes = $ler();

    $notaA = ctb94Nota($this->a, 9_742_041, 'autorizada', now()->toDateTimeString());
    $notaB = ctb94Nota($this->b, 9_742_141, 'autorizada', now()->toDateTimeString());
    $evento = fn (int $biz, int $nota, $quando) => DB::table('nfe_eventos')->insert([
        'business_id' => $biz, 'emissao_id' => $nota, 'tipo' => '110111', 'justificativa' => 'CTB94 evento',
        'status' => 'autorizado', 'created_at' => $quando, // só-inserção: a tabela não tem updated_at
    ]);
    $evento($this->a, $notaA, now());
    $evento($this->a, $notaA, now()->subDays(45)); // fora da janela de 30 dias
    $evento($this->b, $notaB, now());              // da vizinha
    foreach ([$this->a, $this->b] as $biz) {
        DB::table('nfe_inutilizacoes')->insert([
            'business_id' => $biz, 'modelo' => '55', 'serie' => '974', 'numero_de' => 9_742_901, 'numero_ate' => 9_742_902,
            'justificativa' => 'CTB94 faixa', 'status' => 'autorizado', 'cstat' => '102', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    expect($ler() - $antes)->toBe(2);
});
