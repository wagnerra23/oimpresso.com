<?php

declare(strict_types=1);

use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Repair\Tests\Support\JobSheetFixtures as Fx;
use Spatie\Permission\Models\Permission;
use Tests\Support\WithSeededTenant;

/**
 * Contrato executável da tela de status de OS — /repair/status (listagem).
 *
 * Os aceites derivam do `Status/Index.charter.md` e do `RepairStatusController`,
 * nunca do `.tsx` (proibicoes.md §5 2026-06-05).
 *
 * ESTE ARQUIVO CUMPRE UMA PROMESSA QUE ESTAVA VAZIA. O charter declarava, sob
 * "Métricas vivas (Pest GUARD — completar em F1.5)", três testes:
 * `RepairStatusCharterTest::it_does_not_mutate_state`, `::it_does_not_emit_emails` e
 * `::it_isolates_by_business_id`. Nenhum existia — `git grep RepairStatusCharterTest`
 * em 2026-09-05 devolvia UM hit, o próprio charter. Promessa de Pest GUARD sem teste
 * é instrução ativa para a próxima sessão confiar em cobertura inexistente; a regra é
 * grep antes de confiar, e então cumprir ou revogar. Aqui se cumpre: os três anti-hooks
 * viram UC-RSTIDX-03 (isolamento), UC-RSTIDX-04 (não muta) e UC-RSTIDX-05 (não emite),
 * e o charter passa a apontar para os nomes reais.
 *
 * Tenant: `seededTenant()` = 98 (fictício, canônico). biz=4 é PROIBIDO sem exceção e
 * biz=1 é empresa real — no CT 100 a base é clone de prod e não se limpa entre runs.
 *
 * @covers-us US-REPA-005
 *
 * @see resources/js/Pages/Repair/Status/Index.charter.md
 * @see Modules/Repair/Http/Controllers/RepairStatusController.php
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md
 * @see memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md
 */
uses(Tests\TestCase::class, WithSeededTenant::class);

/** Marcador dos registros deste arquivo — o banco do CT 100 PERSISTE entre runs. */
const RST_TAG = '[rst-contrato]';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: o schema UltimatePOS de `business` exige MySQL (ADR 0358).');
    }
    foreach (['business', 'users', 'permissions', 'repair_statuses'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema incompleto — tabela {$t} ausente; rode migrate + seed mínimo.");
        }
    }
    rstLimpa();
});

afterEach(function () {
    rstLimpa();
    config(['mwart.repair_status_index.enabled' => false, 'mwart.repair_status_index.business_ids' => []]);
});

/** Apaga só o que este arquivo cria — sem global scope, em qualquer tenant. */
function rstLimpa(): void
{
    // ⚠️ Roda tambem no afterEach de teste PULADO. Na lane `modules-pest` a conexao e
    // sqlite `:memory:` SEM migrate, e nenhuma destas tabelas existe: sem o guard, o
    // delete estoura QueryException DEPOIS do skip e pinta de vermelho um teste que nem
    // chegou a rodar. Medido no CI em 2026-09-09 (run 34346422173): 8 ocorrencias de
    // "no such table: repair_statuses", apontando a linha nua desta funcao.
    // A ordem importa onde as tabelas existem (CT 100 / MySQL): a folha sai antes do
    // status, porque `status_id` e FK do catalogo - apagar o pai primeiro deixaria
    // folha orfa, que e justamente o acidente que a tela avisa.
    foreach ([
        ['repair_job_sheets', 'job_sheet_no'],
        ['repair_statuses', 'name'],
    ] as [$tabela, $coluna]) {
        if (Schema::hasTable($tabela)) {
            DB::table($tabela)->where($coluna, 'like', '%'.RST_TAG.'%')->delete();
        }
    }
}


/** Folha marcada com a tag deste arquivo, pendurada no status pedido. */
function rstFolha(int $businessId, int $statusId, int $criadoPor): int
{
    return Fx::os($businessId, Fx::cliente($businessId, $criadoPor), $statusId, $criadoPor, [
        'job_sheet_no' => 'OS-'.RST_TAG.'-'.uniqid(),
    ]);
}

/** Status cru no tenant pedido. Sem auth o global scope não filtra (ScopeByBusiness). */
function rstStatus(int $businessId, string $nome, string $cor, int $ordem, int $completo = 0): int
{
    return (int) DB::table('repair_statuses')->insertGetId([
        'business_id' => $businessId,
        'name' => $nome.' '.RST_TAG,
        'color' => $cor,
        'sort_order' => $ordem,
        'is_completed_status' => $completo,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * User do tenant. `$superadmin = false` produz um usuário que NÃO passa o gate:
 * o controller exige `superadmin` OU (`repair_module` E `repair_status.access`), e a
 * permission `repair_status.access` não existe na base (medido em 2026-09-05), de modo
 * que o segundo ramo nunca fecha nem para quem tem a assinatura do módulo.
 */
function rstUser(int $businessId, bool $superadmin = true): User
{
    $user = User::factory()->create([
        'business_id' => $businessId,
        'username' => 'rst_contrato_'.uniqid(),
    ]);

    if ($superadmin) {
        $user->givePermissionTo(Permission::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
    }

    return $user;
}

/** Sessão mínima: o layout Blade legado lê `currency['code']` sem coalescência. */
function rstSessao(int $businessId, int $userId): void
{
    session([
        'user.business_id' => $businessId,
        'user.id' => $userId,
        'business.id' => $businessId,
        'business.currency_symbol_placement' => 'before',
        'currency' => ['code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
    ]);
}

/** Liga a tela Inertia para o tenant corrente. */
function rstFlagLigada(): void
{
    config(['mwart.repair_status_index.enabled' => true, 'mwart.repair_status_index.business_ids' => []]);
}

/**
 * Só as linhas que ESTE arquivo criou, na ordem em que a tela as entregou.
 *
 * Por que filtrar em vez de comparar a lista inteira: o catálogo do tenant não começa
 * vazio. No CT 100 a base persiste entre runs e é compartilhada por várias sessões — em
 * 2026-09-05, no meio deste trabalho, `repair_statuses` ganhou 35 linhas de outra sessão
 * (nomes sem a tag deste arquivo, `sort_order` nulo). Um assert sobre a lista inteira
 * mediria o que os vizinhos fizeram, não o contrato desta tela: passava sozinho e
 * quebrava em conjunto, que é o modo de falha mais caro de diagnosticar. O contrato é a
 * ordem RELATIVA das linhas desta tela, e é isso que se afirma.
 */
function rstSoOsMeus(array $props): \Illuminate\Support\Collection
{
    return collect($props)->filter(fn ($s) => str_contains((string) ($s['name'] ?? ''), RST_TAG))->values();
}

// ─────────────────────────────────────────────────────────────────────────────

it('UC-RSTIDX-01: a lista chega na ordem de exibição configurada, não na ordem de cadastro', function () {
    $biz = $this->seededTenant();
    // Cadastrados fora de ordem de propósito: se o controller devolvesse pela ordem de
    // inserção, a tela mostraria o fluxo da oficina embaralhado e ninguém veria erro.
    rstStatus((int) $biz->id, 'Entrega', '#00ff00', 30);
    rstStatus((int) $biz->id, 'Recebido', '#ff0000', 10);
    rstStatus((int) $biz->id, 'Diagnostico', '#0000ff', 20);
    $user = rstUser((int) $biz->id);
    rstSessao((int) $biz->id, (int) $user->id);
    rstFlagLigada();

    $r = $this->actingAs($user)->get('/repair/status');

    expect($r->status())->toBe(200);
    $r->assertInertia(fn (AssertableInertia $p) => $p->component('Repair/Status/Index')->has('statuses'));

    $meus = rstSoOsMeus($r->viewData('page')['props']['statuses']);
    expect($meus)->toHaveCount(3);
    expect($meus->pluck('sort_order')->all())->toBe([10, 20, 30]);
    // E os nomes acompanham a ordem — prova que ordenou a linha inteira, não só a coluna.
    expect($meus->pluck('name')->map(fn ($n) => explode(' ', $n)[0])->all())
        ->toBe(['Recebido', 'Diagnostico', 'Entrega']);
});

it('UC-RSTIDX-02: a cor de cada status chega à tela exatamente como está no banco', function () {
    $biz = $this->seededTenant();
    // A tela pinta o swatch com `style={{ backgroundColor }}` a partir deste valor: é
    // dado do tenant, não cor de design. Normalizar (caixa, formato, token) mudaria a
    // identidade visual que o operador cadastrou.
    rstStatus((int) $biz->id, 'Aguardando', '#A1B2C3', 10);
    $user = rstUser((int) $biz->id);
    rstSessao((int) $biz->id, (int) $user->id);
    rstFlagLigada();

    $r = $this->actingAs($user)->get('/repair/status');

    $linha = rstSoOsMeus($r->viewData('page')['props']['statuses'])->first();
    expect($linha)->not->toBeNull();
    expect($linha['color'])->toBe('#A1B2C3');
});

it('UC-RSTIDX-03: status de outro tenant não aparece na lista (Tier 0 · ADR 0093)', function () {
    $biz = $this->seededTenant();
    $vizinho = $this->seededSupportClientTenant();
    rstStatus((int) $biz->id, 'Meu-Status', '#111111', 10);
    rstStatus((int) $vizinho->id, 'Status-Alheio', '#222222', 10);
    $user = rstUser((int) $biz->id);
    rstSessao((int) $biz->id, (int) $user->id);
    rstFlagLigada();

    $r = $this->actingAs($user)->get('/repair/status');

    $nomes = collect($r->viewData('page')['props']['statuses'])->pluck('name')->implode(' | ');
    expect($nomes)->toContain('Meu-Status')
        ->and($nomes)->not->toContain('Status-Alheio');
});

it('UC-RSTIDX-04: abrir a tela não escreve nada no catálogo (read-only puro)', function () {
    $biz = $this->seededTenant();
    rstStatus((int) $biz->id, 'Imutavel', '#333333', 10);
    $user = rstUser((int) $biz->id);
    rstSessao((int) $biz->id, (int) $user->id);
    rstFlagLigada();

    // Escopado às linhas deste arquivo: a base do CT 100 é compartilhada, e um snapshot
    // da tabela inteira mediria a escrita de outra sessão em vez desta tela.
    $snapshot = fn () => DB::table('repair_statuses')
        ->where('name', 'like', '%'.RST_TAG.'%')
        ->orderBy('id')->get()->toJson();

    $antes = $snapshot();

    $this->actingAs($user)->get('/repair/status');

    expect($snapshot())->toBe($antes);
});

it('UC-RSTIDX-05: abrir a tela não dispara e-mail nem notificação', function () {
    Mail::fake();
    Notification::fake();

    $biz = $this->seededTenant();
    // Os status carregam `sms_template`/`email_subject`/`email_body`: é a tela de
    // CONFIGURAÇÃO desses avisos, e listá-los não pode disparar nenhum deles.
    rstStatus((int) $biz->id, 'Pronto-para-retirada', '#444444', 10, 1);
    $user = rstUser((int) $biz->id);
    rstSessao((int) $biz->id, (int) $user->id);
    rstFlagLigada();

    $this->actingAs($user)->get('/repair/status');

    Mail::assertNothingSent();
    Notification::assertNothingSent();
});

it('UC-RSTIDX-06: sem a permissão de status a tela responde 403, mesmo com o módulo assinado', function () {
    $biz = $this->seededTenant();
    $user = rstUser((int) $biz->id, superadmin: false);
    rstSessao((int) $biz->id, (int) $user->id);
    rstFlagLigada();

    $r = $this->actingAs($user)->get('/repair/status');

    // Contraste medido com o catálogo de modelos: lá o gate é `superadmin` OU assinatura
    // do `repair_module`, e o biz=98 TEM a assinatura — então um usuário comum entra.
    // Aqui o segundo ramo exige também `repair_status.access`, que não existe na base,
    // então quem não é superadmin fica de fora. As duas telas do mesmo hub de
    // configuração têm porta de entrada diferente, e isso é contrato, não acaso.
    expect($r->status())->toBe(403);
});

// ─────────────────────────────────────────────────────────────────────────────
// UC-RSTIDX-07 / 08 — o que a FORMA do protótipo passou a exigir do payload.
// Origem: prototipo-ui/cowork/Wagner/repair-page.jsx região `Status` (L304-337), que mostra
// o modelo de SMS e "N folha(s)" em cada linha. Ver §3.4 do
// memory/requisitos/Repair/6telas-index-visual-comparison.md.
// ─────────────────────────────────────────────────────────────────────────────

it('UC-RSTIDX-07: o modelo de SMS de cada status chega à tela como está no banco', function () {
    $biz = $this->seededTenant();
    // Um com template e um sem: a tela mostra "sem modelo de SMS" no segundo, e sem os
    // dois casos o assert não distingue "veio null" de "não veio a coluna".
    $comSms = rstStatus((int) $biz->id, 'Pronto', '#00aa00', 10);
    rstStatus((int) $biz->id, 'Recebido', '#aa0000', 20);
    DB::table('repair_statuses')->where('id', $comSms)
        ->update(['sms_template' => 'Seu aparelho esta pronto para retirada.']);

    $user = rstUser((int) $biz->id);
    rstSessao((int) $biz->id, (int) $user->id);
    rstFlagLigada();

    $r = $this->actingAs($user)->get('/repair/status');

    expect($r->status())->toBe(200);
    $meus = rstSoOsMeus($r->viewData('page')['props']['statuses']);
    expect($meus)->toHaveCount(2);
    expect($meus->firstWhere('id', $comSms)['sms_template'])
        ->toBe('Seu aparelho esta pronto para retirada.');
    expect($meus->firstWhere('id', '!=', $comSms)['sms_template'])->toBeNull();
});

it('UC-RSTIDX-08: a contagem de folhas por status conta só as do próprio tenant (Tier 0 · ADR 0093)', function () {
    foreach (['contacts', 'repair_job_sheets'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema incompleto — tabela {$t} ausente.");
        }
    }

    $biz = $this->seededTenant();
    $vizinho = $this->seededSupportClientTenant();

    $usado = rstStatus((int) $biz->id, 'EmReparo', '#0000aa', 10);
    $vazio = rstStatus((int) $biz->id, 'Cancelado', '#888888', 20);

    $user = rstUser((int) $biz->id);
    $userVizinho = rstUser((int) $vizinho->id);
    rstFolha((int) $biz->id, $usado, (int) $user->id);
    rstFolha((int) $biz->id, $usado, (int) $user->id);

    // A armadilha: uma folha do VIZINHO pendurada num status do vizinho. Se a agregação
    // esquecesse o business_id, a contagem somaria — e o aviso de FK da tela mentiria
    // sobre quantas folhas ficariam órfãs.
    $statusVizinho = rstStatus((int) $vizinho->id, 'EmReparo', '#0000aa', 10);
    rstFolha((int) $vizinho->id, $statusVizinho, (int) $userVizinho->id);

    rstSessao((int) $biz->id, (int) $user->id);
    rstFlagLigada();

    $r = $this->actingAs($user)->get('/repair/status');

    expect($r->status())->toBe(200);
    $meus = rstSoOsMeus($r->viewData('page')['props']['statuses']);
    expect($meus->firstWhere('id', $usado)['job_sheets_count'])->toBe(2);
    // Status sem folha vem 0 explícito, não ausente — a tela imprime "0 folha(s)".
    expect($meus->firstWhere('id', $vazio)['job_sheets_count'])->toBe(0);
});

it('UC-RSTIDX-09: a marca de aviso ao cliente de cada status chega à tela como está no banco', function () {
    $biz = $this->seededTenant();
    // Os três valores possíveis, para o assert distinguir "veio null" de "não veio a coluna".
    $pronto = rstStatus((int) $biz->id, 'Pronto', '#00aa00', 10);
    $pecas = rstStatus((int) $biz->id, 'Aguardando', '#aaaa00', 20);
    $semAviso = rstStatus((int) $biz->id, 'Recebido', '#aa0000', 30);
    DB::table('repair_statuses')->where('id', $pronto)->update(['whatsapp_template_aviso' => 'ready']);
    DB::table('repair_statuses')->where('id', $pecas)->update(['whatsapp_template_aviso' => 'waiting_parts']);

    $user = rstUser((int) $biz->id);
    rstSessao((int) $biz->id, (int) $user->id);
    rstFlagLigada();

    $r = $this->actingAs($user)->get('/repair/status');

    expect($r->status())->toBe(200);
    $meus = rstSoOsMeus($r->viewData('page')['props']['statuses']);
    expect($meus->firstWhere('id', $pronto)['whatsapp_template_aviso'])->toBe('ready');
    expect($meus->firstWhere('id', $pecas)['whatsapp_template_aviso'])->toBe('waiting_parts');
    expect($meus->firstWhere('id', $semAviso)['whatsapp_template_aviso'])->toBeNull();
});

it('UC-RSTIDX-10: criar e editar status grava a marca de aviso; valor fora da lista vira "não avisa"; status de outra empresa não muda', function () {
    $biz = $this->seededTenant();
    $vizinho = $this->seededSupportClientTenant();
    $user = rstUser((int) $biz->id);
    rstSessao((int) $biz->id, (int) $user->id);
    $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

    $this->actingAs($user)->withHeaders($ajax)->post('/repair/status', [
        'name' => 'Pronto '.RST_TAG,
        'sort_order' => 10,
        'whatsapp_template_aviso' => 'ready',
    ])->assertJson(['success' => true]);
    $criado = DB::table('repair_statuses')->where('business_id', $biz->id)->where('name', 'Pronto '.RST_TAG)->first();
    expect($criado)->not->toBeNull();
    expect($criado->whatsapp_template_aviso)->toBe('ready');

    // Edição para a outra mensagem.
    $this->actingAs($user)->withHeaders($ajax)->put("/repair/status/{$criado->id}", [
        'name' => 'Pronto '.RST_TAG,
        'whatsapp_template_aviso' => 'waiting_parts',
    ])->assertJson(['success' => true]);
    expect(DB::table('repair_statuses')->where('id', $criado->id)->value('whatsapp_template_aviso'))->toBe('waiting_parts');

    // Valor que nenhum número de WhatsApp tem como template não é gravado.
    $this->actingAs($user)->withHeaders($ajax)->put("/repair/status/{$criado->id}", [
        'name' => 'Pronto '.RST_TAG,
        'whatsapp_template_aviso' => 'qualquer_coisa',
    ])->assertJson(['success' => true]);
    expect(DB::table('repair_statuses')->where('id', $criado->id)->value('whatsapp_template_aviso'))->toBeNull();

    // Status da outra empresa: a edição não o encontra e ele fica como estava.
    $deles = rstStatus((int) $vizinho->id, 'Deles', '#123456', 10);
    $this->actingAs($user)->withHeaders($ajax)->put("/repair/status/{$deles}", [
        'name' => 'Deles '.RST_TAG,
        'whatsapp_template_aviso' => 'ready',
    ])->assertJson(['success' => false]);
    expect(DB::table('repair_statuses')->where('id', $deles)->value('whatsapp_template_aviso'))->toBeNull();
});

it('visita Inertia (aba do topo) recebe a tela React, não o JSON do DataTables', function () {
    // O cliente Inertia manda `X-Requested-With` junto do `X-Inertia`; antes de 2026-11-27 o
    // `ajax()` vinha primeiro e a aba "Status" abria a janela de erro com o JSON da tabela
    // (medido em produção). O GET de página inteira dos outros casos não exercia esse caminho.
    $biz = $this->seededTenant();
    rstStatus((int) $biz->id, 'Recebido', '#ff0000', 10);
    $user = rstUser((int) $biz->id);
    rstSessao((int) $biz->id, (int) $user->id);
    rstFlagLigada();

    $versao = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $this->actingAs($user)
        ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'X-Inertia' => 'true', 'X-Inertia-Version' => $versao])
        ->get('/repair/status');

    expect($r->status())->toBe(200);
    expect($r->json('component'))->toBe('Repair/Status/Index');
    expect($r->json('draw'))->toBeNull();
    expect(rstSoOsMeus($r->json('props.statuses')))->toHaveCount(1);
});

// ─────────────────────────────────────────────────────────────────────────────
// UC-RSTIDX-11 / 12 — os botões "Adicionar status" e "Editar" da tela React.
//
// Reprodução (auditoria Repair 2026-12-22, lote 0.3): os dois botões são `<Link>` do
// Inertia, e o navegador manda `X-Inertia` + `X-Requested-With`. `create()` devolvia o
// fragmento de modal Blade e `edit()`, pelo `ajax()`, também — resposta sem `X-Inertia`,
// que o cliente Inertia mostra como janela de erro. Os testes abaixo mandam os MESMOS
// cabeçalhos do navegador (não `Request::create` sem header).
// ─────────────────────────────────────────────────────────────────────────────

/** Cabeçalhos que o cliente Inertia manda numa visita (medidos no `index`, teste acima). */
function rstInertia(): array
{
    return [
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
    ];
}

it('UC-RSTIDX-11 · UC-RSTFRM-01: "Adicionar status" e "Editar" abrem o formulário React, e status de outra empresa dá 404', function () {
    $biz = $this->seededTenant();
    $vizinho = $this->seededSupportClientTenant();
    $user = rstUser((int) $biz->id);
    rstSessao((int) $biz->id, (int) $user->id);

    $novo = $this->actingAs($user)->withHeaders(rstInertia())->get('/repair/status/create');
    expect($novo->status())->toBe(200);
    expect($novo->headers->get('X-Inertia'))->toBe('true');
    expect($novo->json('component'))->toBe('Repair/Status/Form');
    expect($novo->json('props.status'))->toBeNull();
    expect($novo->json('props.tags'))->toContain('{job_sheet_no}');
    // Cor inicial do status novo vem do servidor (o protótipo nasce com ela).
    expect($novo->json('props.cor_padrao'))->toBe('#2563eb');

    $meu = rstStatus((int) $biz->id, 'Recebido', '#A1B2C3', 3);
    $editar = $this->actingAs($user)->withHeaders(rstInertia())->get("/repair/status/{$meu}/edit");
    expect($editar->status())->toBe(200);
    expect($editar->json('component'))->toBe('Repair/Status/Form');
    expect($editar->json('props.status.id'))->toBe($meu);
    expect($editar->json('props.status.color'))->toBe('#A1B2C3');

    $deles = rstStatus((int) $vizinho->id, 'Deles', '#123456', 1);
    $this->actingAs($user)->withHeaders(rstInertia())->get("/repair/status/{$deles}/edit")->assertNotFound();

    // O modal Blade da tela de configurações legada (ajax sem X-Inertia) segue como era.
    $blade = $this->actingAs($user)->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/repair/status/create');
    expect($blade->status())->toBe(200);
    expect($blade->headers->get('X-Inertia'))->toBeNull();
});

it('UC-RSTIDX-12 · UC-RSTFRM-02: salvar pelo formulário React cria e edita o status e volta para a lista; nome vazio não grava', function () {
    $biz = $this->seededTenant();
    $vizinho = $this->seededSupportClientTenant();
    $user = rstUser((int) $biz->id);
    rstSessao((int) $biz->id, (int) $user->id);

    $this->actingAs($user)->withHeaders(rstInertia())->post('/repair/status', [
        'name' => 'Aguardando '.RST_TAG,
        'color' => '#2563eb',
        'sort_order' => '4',
        'is_completed_status' => 1,
        'whatsapp_template_aviso' => 'waiting_parts',
        'sms_template' => 'OS {job_sheet_no} aguardando peça',
    ])->assertRedirect('/repair/status');

    $criado = DB::table('repair_statuses')->where('business_id', $biz->id)->where('name', 'Aguardando '.RST_TAG)->first();
    expect($criado)->not->toBeNull();
    expect((int) $criado->sort_order)->toBe(4);
    expect((int) $criado->is_completed_status)->toBe(1);
    expect($criado->whatsapp_template_aviso)->toBe('waiting_parts');

    $this->actingAs($user)->withHeaders(rstInertia())->put("/repair/status/{$criado->id}", [
        'name' => 'Aguardando peça '.RST_TAG,
        'color' => '#2563eb',
        'sort_order' => '4',
        'whatsapp_template_aviso' => '',
    ])->assertRedirect('/repair/status');
    $editado = DB::table('repair_statuses')->where('id', $criado->id)->first();
    expect($editado->name)->toBe('Aguardando peça '.RST_TAG);
    expect($editado->whatsapp_template_aviso)->toBeNull();
    expect((int) $editado->is_completed_status)->toBe(0);

    // Nome vazio: o formulário recebe o erro no campo e nada é gravado.
    $antes = DB::table('repair_statuses')->where('business_id', $biz->id)->count();
    $this->actingAs($user)->withHeaders(rstInertia())->post('/repair/status', ['name' => ''])
        ->assertSessionHasErrors('name');
    expect(DB::table('repair_statuses')->where('business_id', $biz->id)->count())->toBe($antes);

    // Status da outra empresa não muda pelo formulário.
    $deles = rstStatus((int) $vizinho->id, 'Deles', '#123456', 1);
    $this->actingAs($user)->withHeaders(rstInertia())->put("/repair/status/{$deles}", ['name' => 'Tomado '.RST_TAG]);
    expect(DB::table('repair_statuses')->where('id', $deles)->value('name'))->toBe('Deles '.RST_TAG);
});
