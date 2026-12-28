<?php

declare(strict_types=1);

/**
 * Pest 4 Browser — Caixa e Canais do Atendimento num browser de verdade, com axe:
 *   - Atendimento/CaixaUnificada/Index (/atendimento/caixa-unificada)  CaixaUnificada/Index.casos.md
 *   - Atendimento/Channels/Index       (/atendimento/canais)           Channels/Index.casos.md
 *
 * ── O BURACO QUE ISTO FECHA ───────────────────────────────────────────────────
 * Auditoria Whatsapp, lote 4: as duas telas só tinham teste de payload (CaixaUnificadaControllerTest,
 * AtendimentoChannelsContratoTest). Nenhum provava que a tela MONTA depois dos `<Deferred>` nem
 * passava axe no DOM.
 *
 * ── O QUE PROVA (viewport 1280) ───────────────────────────────────────────────
 *   - UC-CXU-01: a Caixa abre com a conversa da empresa na lista, sem escolher nada. A fila
 *     derivada não aparece como texto na linha; quem a prova é o CaixaUnificadaControllerTest.
 *   - UC-CXU-02: a conversa da empresa 99 não está na lista nem no HTML (nome e telefone).
 *   - UC-CNL-01: Canais lista o canal da 98 e não o da 99.
 *   - UC-CNL-02: no cadastro, Instagram, Messenger e Email desabilitados; Meta habilitado.
 *   - Nas duas telas: 0 violações axe-core CRITICAL (`level: 0`, piso do A11yAxeBrowserTest).
 *
 * ── DADO ──────────────────────────────────────────────────────────────────────
 * Tenant 98 contra 99 (ADR 0358; nunca biz=4 nem biz=1). Admin 98 com role `Admin#98` (o
 * Gate::before libera as permissões do WhatsApp). Canais e conversas são fixtures sem
 * credencial, com telefone fictício (WAB_ID / WAB_ID_ALHEIO), apagadas antes e depois.
 *
 * ── ONDE RODA ─────────────────────────────────────────────────────────────────
 * CI apenas (memory/proibicoes.md §Ambiente): step "E2E de comportamento + axe · Atendimento
 * (ADVISORY)" do `visual-regression.yml`.
 */

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const WAB_BIZ = 98;
const WAB_ADMIN = 98;
const WAB_ADVERSARIO = 99;
const WAB_ASSINATURA = 900094;
const WAB_ID = '+5548900000098';
const WAB_ID_ALHEIO = '+5548900000099';
const WAB_CANAL = 'Canal E2E proprio';
const WAB_CANAL_ALHEIO = 'Canal E2E alheio';
const WAB_CONTATO = 'Contato E2E Proprio';
const WAB_CONTATO_ALHEIO = 'Contato E2E Alheio';

beforeEach(function () {
    config(['database.default' => 'mysql', 'database.connections.mysql.database' => 'oimpresso_test']);
    DB::purge('mysql');

    // Falha alto: tenant ausente não pode virar verde por pulo.
    if (! DB::table('users')->where('id', WAB_ADMIN)->where('business_id', WAB_BIZ)->exists()) {
        throw new RuntimeException('Admin do tenant 98 ausente: o VisregEmptyTenantSeeder não rodou.');
    }
    if (! DB::table('business')->where('id', WAB_ADVERSARIO)->exists()) {
        throw new RuntimeException('Business 99 ausente: o VisregTenantBLeakSeeder não rodou.');
    }

    wabLimpar();
    DB::table('subscriptions')->insert([
        'id' => WAB_ASSINATURA, 'business_id' => WAB_BIZ, 'package_id' => 900001,
        'start_date' => '2026-01-01', 'end_date' => '2099-12-31', 'package_price' => 0,
        'package_details' => json_encode(['name' => 'Fixture Atendimento', 'whatsapp_module' => '1']),
        'created_id' => WAB_ADMIN, 'status' => 'approved',
    ]);

    [$this->canal, $this->conversa] = wabCanalComConversa(WAB_BIZ, WAB_CANAL, WAB_ID, WAB_CONTATO);
    [$this->canalAlheio, $this->conversaAlheia] = wabCanalComConversa(WAB_ADVERSARIO, WAB_CANAL_ALHEIO, WAB_ID_ALHEIO, WAB_CONTATO_ALHEIO);
});

afterEach(function () {
    wabLimpar();
});

/** @return array{0:int,1:int} id do canal e da conversa */
function wabCanalComConversa(int $biz, string $rotulo, string $telefone, string $contato): array
{
    $canal = (int) DB::table('channels')->insertGetId([
        'business_id' => $biz, 'channel_uuid' => (string) Str::uuid(), 'label' => $rotulo,
        'type' => 'whatsapp_meta', 'status' => 'active', 'channel_health' => 'healthy',
        'display_identifier' => $telefone, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $conversa = (int) DB::table('conversations')->insertGetId([
        'business_id' => $biz, 'channel_id' => $canal, 'customer_external_id' => $telefone,
        'phone_e164' => $telefone, 'contact_name' => $contato, 'status' => 'open',
        'last_message_at' => now(), 'last_inbound_at' => now(), 'last_message_direction' => 'inbound',
        'last_message_preview' => 'Mensagem de teste', 'unread_count' => 1,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return [$canal, $conversa];
}

/** Apaga só o que este arquivo cria, por tenant + telefone fictício. */
function wabLimpar(): void
{
    DB::table('subscriptions')->where('id', WAB_ASSINATURA)->delete();
    foreach ([WAB_BIZ => WAB_ID, WAB_ADVERSARIO => WAB_ID_ALHEIO] as $biz => $telefone) {
        DB::table('conversations')->where('business_id', $biz)->where('customer_external_id', $telefone)->delete();
        DB::table('channels')->where('business_id', $biz)->where('display_identifier', $telefone)->delete();
    }
}

/** Espera a expressão JS devolver 'PRONTO'. Falha dizendo o último estado lido. */
function wabEsperar($page, string $js, string $oQue): void
{
    $ultimo = null;
    for ($i = 0; $i < 60; $i++) {
        $ultimo = (string) $page->script($js);
        if ($ultimo === 'PRONTO') {
            return;
        }
        $page->wait(0.25);
    }

    throw new RuntimeException("{$oQue} não estabilizou — último estado: '{$ultimo}'.");
}

/** Loga como o admin 98, abre a rota e espera o h1 e o seletor que só existe depois do `<Deferred>`. */
function wabAbrir(string $rota, string $titulo, string $seletor)
{
    $page = visit('/_visreg-login/'.WAB_ADMIN.'?to='.urlencode($rota))->resize(1280, 800);

    $t = json_encode($titulo);
    $s = json_encode($seletor);
    wabEsperar($page, '(() => {'
        ." const h1 = (document.querySelector('h1')?.textContent ?? '').trim();"
        ." if (!h1.includes({$t})) return 'H1 ' + h1 + ' | ' + (document.body?.innerText ?? '').slice(0, 160);"
        ." return document.querySelector({$s}) ? 'PRONTO' : 'SEM ' + {$s}; })()", "A tela {$rota}");

    return $page;
}

function wabHtml($page): string
{
    return (string) $page->script('document.documentElement.outerHTML');
}

it('UC-CXU-01 · Atendimento/CaixaUnificada/Index abre com a conversa da empresa na lista, sem violação axe CRITICAL', function () {
    $linha = '[data-contract="atend-lista"] [data-testid="caixa-unif-conv-row-'.$this->conversa.'"]';
    $page = wabAbrir('/atendimento/caixa-unificada', 'Atendimento', $linha);

    $texto = (string) $page->script('document.querySelector('.json_encode($linha).').innerText');
    expect(str_contains($texto, WAB_CONTATO))->toBeTrue("A linha da conversa não trouxe o contato: '{$texto}'");
    $page->assertNoAccessibilityIssues(level: 0);
});

it('UC-CXU-02 · Atendimento/CaixaUnificada/Index não traz a conversa de outra empresa', function () {
    // Espera a conversa própria: sem ela, "a alheia não aparece" passaria com a lista vazia.
    $page = wabAbrir('/atendimento/caixa-unificada', 'Atendimento', '[data-testid="caixa-unif-conv-row-'.$this->conversa.'"]');

    $html = wabHtml($page);
    expect(str_contains($html, 'caixa-unif-conv-row-'.$this->conversaAlheia))->toBeFalse();
    expect(str_contains($html, WAB_CONTATO_ALHEIO))->toBeFalse();
    expect(str_contains($html, WAB_ID_ALHEIO))->toBeFalse();
    expect(str_contains($html, WAB_CANAL_ALHEIO))->toBeFalse();
});

it('UC-CNL-01 · Atendimento/Channels/Index lista o canal da empresa, não o de outra, sem violação axe CRITICAL', function () {
    $page = wabAbrir('/atendimento/canais', 'Canais de Atendimento', '[data-testid="channel-card-link-'.$this->canal.'"]');

    $html = wabHtml($page);
    expect(str_contains($html, WAB_CANAL))->toBeTrue();
    expect(str_contains($html, 'channel-card-link-'.$this->canalAlheio))->toBeFalse();
    expect(str_contains($html, WAB_CANAL_ALHEIO))->toBeFalse();
    expect(str_contains($html, WAB_ID_ALHEIO))->toBeFalse();
    $page->assertNoAccessibilityIssues(level: 0);
});

it('UC-CNL-02 · Atendimento/Channels/Index oferece Instagram, Messenger e Email desabilitados no cadastro', function () {
    $page = wabAbrir('/atendimento/canais', 'Canais de Atendimento', '[data-testid="channel-card-link-'.$this->canal.'"]');

    $page->click('Adicionar canal');
    wabEsperar($page, "document.querySelector('[role=\"dialog\"] #type') ? 'PRONTO' : 'SEM DIALOGO'", 'O cadastro de canal');
    $page->click('#type');
    wabEsperar($page, "document.querySelectorAll('[role=\"option\"]').length > 0 ? 'PRONTO' : 'SEM OPCOES'", 'A lista de tipos');

    $opcoes = json_decode((string) $page->script(
        "JSON.stringify([...document.querySelectorAll('[role=\"option\"]')].map(o => [o.textContent.trim(), o.getAttribute('aria-disabled') === 'true']))"
    ), true);
    $desabilitada = fn (string $nome) => collect($opcoes)->first(fn ($o) => str_contains($o[0], $nome))[1] ?? null;

    expect($desabilitada('Meta Cloud'))->toBeFalse();
    foreach (['Instagram', 'Messenger', 'E-mail'] as $nome) {
        expect($desabilitada($nome))->toBeTrue("{$nome} deveria aparecer desabilitado: ".json_encode($opcoes));
    }
});
