<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Ai\Messages\Message;
use Modules\Jana\Ai\Agents\ChatCopilotoAgent;
use Modules\Jana\Entities\Conversa;
use Modules\Jana\Entities\Mensagem;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * L1 da auditoria da Jana (2026-12-22, P5.1 do eixo segurança) — o HISTÓRICO não sai cru.
 *
 * O turno atual já passava pelo `PiiRedactor` (`LaravelAiSdkDriver::mascararDocumentos`),
 * mas `ChatCopilotoAgent::messages()` mandava as últimas 8 a 20 mensagens como estavam em
 * `jana_mensagens`. Um CPF dito no turno 1 saía mascarado no turno 1 e em claro no turno 2.
 *
 * O que NÃO muda, e o teste confere: a mensagem segue gravada crua no banco, porque o
 * próprio usuário vê o texto que escreveu.
 *
 * CPF usado: 111.444.777-35 — número de teste de domínio público, não é de ninguém. (pii-allowlist)
 * Tenant fictício via `seededTenant()` (98, ADR 0358). NUNCA biz=4.
 *
 * ⚠️ NÃO RODADO LOCAL: Pest é CT 100/CI only (proibicoes.md §Ambiente).
 */
function historicoSemPiiConversa(): Conversa
{
    $tenant = test()->seededTenant();
    $dono = \App\User::factory()->create(['business_id' => $tenant->id]);

    test()->actingAs($dono);
    session(['user.business_id' => $tenant->id]);

    return Conversa::create([
        'business_id' => $tenant->id,
        'user_id'     => $dono->id,
        'titulo'      => 'Conversa com documento no turno 1',
        'status'      => 'ativa',
    ]);
}

/** @return list<string> o conteúdo de cada mensagem que vai ao provedor. */
function historicoSemPiiPayload(Conversa $conversa): array
{
    $msgs = (new ChatCopilotoAgent($conversa))->messages();

    return array_map(fn (Message $m) => (string) $m->content, is_array($msgs) ? $msgs : iterator_to_array($msgs));
}

it('UC-JANA-L1-01 — CPF dito no turno 1 não aparece no payload do turno 2', function () {
    $conversa = historicoSemPiiConversa();

    Mensagem::create(['conversa_id' => $conversa->id, 'role' => 'user', 'content' => 'Meu CPF é 111.444.777-35, confere o cadastro?']); // pii-allowlist (CPF de teste)
    Mensagem::create(['conversa_id' => $conversa->id, 'role' => 'assistant', 'content' => 'Conferi o cadastro do CPF 111.444.777-35.']); // pii-allowlist (CPF de teste)

    $payload = historicoSemPiiPayload($conversa);

    expect($payload)->toHaveCount(2);
    expect(implode("\n", $payload))->not->toContain('111.444.777-35'); // pii-allowlist (CPF de teste)
    expect($payload[0])->toContain('[REDACTED:CPF]');
    expect($payload[1])->toContain('[REDACTED:CPF]');
    // O resto da frase continua indo: a redação troca o documento, não a mensagem.
    expect($payload[0])->toContain('confere o cadastro?');

    // Por design o banco guarda o texto original (o usuário vê o que escreveu).
    expect(Mensagem::query()->where('conversa_id', $conversa->id)->where('role', 'user')->value('content'))
        ->toContain('111.444.777-35'); // pii-allowlist (CPF de teste)
});

it('UC-JANA-L1-02 — o texto do motor (`para_ia`) também passa pela redação', function () {
    $conversa = historicoSemPiiConversa();

    Mensagem::create([
        'conversa_id' => $conversa->id,
        'role'        => 'assistant',
        'content'     => 'Resposta mostrada na tela',
        'motor'       => ['para_ia' => 'Cliente com e-mail fulano@exemplo.com.br em atraso'],
    ]);

    $payload = historicoSemPiiPayload($conversa);

    expect($payload)->toHaveCount(1);
    expect($payload[0])->not->toContain('fulano@exemplo.com.br');
    expect($payload[0])->toContain('[REDACTED:EMAIL]');
});

it('UC-JANA-L1-03 — o resumo dos turnos antigos também passa pela redação', function () {
    $conversa = historicoSemPiiConversa();
    Mensagem::create(['conversa_id' => $conversa->id, 'role' => 'user', 'content' => 'E agora?']);

    // `jana_conversas` não tem coluna `metadata` (o `update()` do ConversationSummarizer é descartado pelo
    // `$fillable`), então o resumo entra em memória: o que se mede aqui é a redação dele, não a gravação.
    $conversa = $conversa->fresh();
    $conversa->setAttribute('metadata', ['summary' => 'O usuário informou o CPF 111.444.777-35 no começo.']); // pii-allowlist (CPF de teste)

    $payload = historicoSemPiiPayload($conversa);

    expect($payload)->toHaveCount(2);
    expect($payload[0])->toContain('Resumo do histórico anterior');
    expect($payload[0])->not->toContain('111.444.777-35'); // pii-allowlist (CPF de teste)
    expect($payload[0])->toContain('[REDACTED:CPF]');
});
