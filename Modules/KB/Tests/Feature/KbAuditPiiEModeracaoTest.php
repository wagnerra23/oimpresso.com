<?php

declare(strict_types=1);

use App\Support\Privacy\PiiRedactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\KB\Http\Controllers\KbAiController;
use Modules\KB\Services\Dtos\RagResult;

/**
 * Auditoria KB 2026-12-22, eixo 5:
 *   P7  — o audit da IA gravava os primeiros 80 caracteres da pergunta CRUA em
 *         `mcp_audit_log`, que é append-only e retido para sempre.
 *   P15 — a exceção de superadmin para apagar comentário alheio usava
 *         `hasRole('superadmin')`, que nunca é verdadeiro no UltimatePOS (superadmin é a
 *         ability `superadmin` do Gate::before, pela lista `administrator_usernames`).
 *
 * Dado pessoal dos casos é fictício (CPF de exemplo com DV válido, e-mail em `.test`).
 * Tenant 98 (ADR 0358). Nunca biz=4.
 */

const KB_PII_CPF   = '111.444.777-35'; // pii-allowlist: CPF de teste, de domínio público
const KB_PII_EMAIL = 'fulana.teste@exemplo.test';

beforeEach(function () {
    kbBootstrapSchema();
    kbCreateBusinessRow(98);
});

afterEach(function () {
    kbTeardownSchema();
});

// ── P7: trecho da pergunta no audit ─────────────────────────────────────────────

it('o trecho da pergunta sai sem CPF e sem e-mail', function () {
    $preview = KbAiController::previewDaPergunta('Cliente CPF '.KB_PII_CPF.' email '.KB_PII_EMAIL.' pediu 2a via');

    expect($preview)->not->toContain(KB_PII_CPF)
        ->and($preview)->not->toContain(KB_PII_EMAIL)
        ->and($preview)->toContain('[REDACTED:CPF]')
        ->and($preview)->toContain('[REDACTED:EMAIL]');
});

it('redige antes de cortar: CPF na marca dos 80 caracteres não sobra partido', function () {
    // O CPF começa no caractere 75: cortar antes de redigir deixaria "111.4".
    $query = str_repeat('a', 74).' '.KB_PII_CPF.' fim';

    $preview = KbAiController::previewDaPergunta($query);

    expect(mb_strlen($preview))->toBeLessThanOrEqual(KbAiController::QUERY_PREVIEW_CHARS)
        ->and($preview)->not->toContain('111.4')
        ->and($preview)->not->toContain('111');
});

it('se o redactor falhar, grava o marcador e nunca o texto', function () {
    app()->instance(PiiRedactor::class, new class {
        public function redact(string $input): string
        {
            throw new \RuntimeException('redactor fora');
        }
    });

    expect(KbAiController::previewDaPergunta('CPF '.KB_PII_CPF))
        ->toBe(KbAiController::QUERY_PREVIEW_INDISPONIVEL);
});

it('a linha que auditAsk grava em mcp_audit_log não tem o dado pessoal', function () {
    // A tabela vem do migrate da lane; ausente é setup quebrado, não verde.
    expect(Schema::hasTable('mcp_audit_log'))->toBeTrue();

    // user_id tem FK para users: o usuário precisa existir.
    kbActAsUser(bizId: 98, userId: 9811, permissions: ['kb.ai.ask']);

    // Chama o método de audit direto, sem a rota: o middleware da rota
    // (`can:kb.ai.ask|jana.mcp.memory.manage`) não é o assunto deste teste.
    $controller = app(KbAiController::class);
    $request = Request::create('/kb/ai/ask', 'POST', [], [], [], ['REMOTE_ADDR' => '127.0.0.1']);
    $result = new RagResult(answer: 'ok', sources: [], latencyMs: 1, tokensIn: 0, tokensOut: 0, costEstimatedBrl: 0.0);
    $query = 'Cliente CPF '.KB_PII_CPF.' email '.KB_PII_EMAIL;

    // mcp_audit_log é append-only: a linha do teste não pode ficar. Transação revertida.
    DB::beginTransaction();
    try {
        $antes = (int) DB::table('mcp_audit_log')->max('id');
        (fn () => $this->auditAsk($request, $result, 98, 9811, $query))->call($controller);

        $linha = DB::table('mcp_audit_log')->where('id', '>', $antes)
            ->where('business_id', 98)->where('user_id', 9811)->where('tool_or_resource', 'kb.ai.ask')
            ->first();

        expect($linha)->not->toBeNull();
        $payload = (string) $linha->payload_summary;
        expect($payload)->not->toContain(KB_PII_CPF)
            ->and($payload)->not->toContain(KB_PII_EMAIL)
            ->and(json_decode($payload, true)['query_preview'])->toContain('[REDACTED:CPF]');
    } finally {
        DB::rollBack();
    }
});

// ── P15: superadmin apaga comentário alheio ─────────────────────────────────────

function kbModComentarioDe(int $autorId): int
{
    kbActAsUser(bizId: 98, userId: $autorId); // o autor precisa existir (FK para users)

    $nodeId = DB::table('kb_nodes')->insertGetId([
        'business_id' => 98, 'type' => 'article', 'slug' => 'moderacao-'.$autorId,
        'title' => 'Moderação', 'is_editable' => true,
        'body_blocks' => json_encode([['kind' => 'para', 'text' => 'x']]),
        'status' => 'ok', 'created_at' => now(), 'updated_at' => now(),
    ]);

    return (int) DB::table('kb_comments')->insertGetId([
        'business_id' => 98, 'node_id' => $nodeId, 'block_idx' => 0,
        'text' => 'comentário de outro usuário', 'author_user_id' => $autorId,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('superadmin (administrator_usernames) apaga comentário de outro usuário', function () {
    $id = kbModComentarioDe(9821);
    $admin = kbActAsUser(bizId: 98, userId: 9822, permissions: ['jana.mcp.memory.manage', 'kb.view']);
    config(['constants.administrator_usernames' => 'outro_admin,'.$admin->username]);

    expect($admin->can('superadmin'))->toBeTrue();
    $this->deleteJson("/kb/comments/{$id}")->assertOk();
    expect(DB::table('kb_comments')->where('id', $id)->value('deleted_at'))->not->toBeNull();
});

it('quem não é autor nem superadmin segue recebendo 403', function () {
    $id = kbModComentarioDe(9831);
    kbActAsUser(bizId: 98, userId: 9832, permissions: ['jana.mcp.memory.manage', 'kb.view']);
    config(['constants.administrator_usernames' => 'outro_admin']);

    $this->deleteJson("/kb/comments/{$id}")->assertForbidden();
    expect(DB::table('kb_comments')->where('id', $id)->value('deleted_at'))->toBeNull();
});
