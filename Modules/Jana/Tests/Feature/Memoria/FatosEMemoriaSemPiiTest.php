<?php

declare(strict_types=1);

use App\Contracts\Motor\MemoriaDoDono;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Ai\Prompts\AgentPrompt;
use Modules\Jana\Ai\Agents\ExtrairFatosAgent;
use Modules\Jana\Contracts\MemoriaContrato;
use Modules\Jana\Contracts\MemoriaPersistida;
use Modules\Jana\Entities\Conversa;
use Modules\Jana\Entities\Mensagem;
use Modules\Jana\Jobs\ExtrairFatosDaConversaJob;
use Modules\Jana\Services\Ai\LaravelAiSdkDriver;
use Modules\Jana\Services\Memoria\SupersedeDetector;
use Modules\Jana\Support\ContextoNegocio;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * L1 da auditoria da Jana (2026-12-22) — PR 2: memória e fatos não saem crus.
 *
 * - P5.3: o `ExtrairFatosDaConversaJob` mandava o transcript cru ao `ExtrairFatosAgent`
 *   e gravava o fato devolvido sem redação (depois reinjetado no prompt pelo recall).
 * - P2.3: na fila não há sessão, então `Conversa::find` não filtra por empresa; o job
 *   agora confere `business_id` da conversa contra o do construtor antes de qualquer coisa.
 * - P5.2: a memória recuperada (`recallMemoria`) e o nome da meta no snapshot entravam
 *   no prompt sem redação.
 *
 * CPF de teste de domínio público (111.444.777-35), não é de ninguém. (pii-allowlist)
 * Tenant fictício via `seededTenant()` (98), adversário 99 (ADR 0358). NUNCA biz=4.
 *
 * ⚠️ NÃO RODADO LOCAL: Pest é CT 100/CI only (proibicoes.md §Ambiente).
 */
const FMS_CPF = '111.444.777-35'; // pii-allowlist (CPF de teste)

beforeEach(function () {
    config([
        'copiloto.dry_run'                  => false,
        // A fila não tem sessão: o scope de empresa fica aberto, como em produção hoje.
        'tenancy.escopo_sem_contexto'       => 'aberto',
        'jana.memoria.supersede_detection.enabled' => false,
    ]);

    // Memória única do dono fora do caminho: o fato segue para a memória de sempre.
    $this->mock(MemoriaDoDono::class, function ($m) {
        $m->shouldReceive('guardarPalpite')->andReturn(false);
        $m->shouldReceive('paraConversa')->andReturn('');
    });

    $this->gravados = [];
    $teste = $this;
    $this->memoria = Mockery::mock(MemoriaContrato::class);
    $this->memoria->shouldReceive('lembrar')->andReturnUsing(function (int $b, int $u, string $fato, array $meta = []) use ($teste) {
        $teste->gravados[] = ['business_id' => $b, 'fato' => $fato];

        return new MemoriaPersistida(id: 1, businessId: $b, userId: $u, fato: $fato, metadata: $meta);
    });
});

function fmsConversa(int $businessId): Conversa
{
    $user = \App\User::factory()->create(['business_id' => $businessId]);

    $conversa = Conversa::create([
        'business_id' => $businessId,
        'user_id'     => $user->id,
        'titulo'      => 'Conversa com documento',
        'status'      => 'ativa',
    ]);

    Mensagem::create(['conversa_id' => $conversa->id, 'role' => 'user', 'content' => 'Sou o responsável, CPF ' . FMS_CPF . '.']);
    Mensagem::create(['conversa_id' => $conversa->id, 'role' => 'assistant', 'content' => 'Anotado.']);

    return $conversa;
}

it('UC-JANA-L1-04 — o transcript vai ao extrator sem o CPF', function () {
    $tenant = $this->seededTenant();
    $conversa = fmsConversa($tenant->id);

    ExtrairFatosAgent::fake([['fatos' => []]]);

    (new ExtrairFatosDaConversaJob($conversa->id, $tenant->id, (int) $conversa->user_id))
        ->handle($this->memoria, app(SupersedeDetector::class));

    ExtrairFatosAgent::assertPrompted(fn (AgentPrompt $p) => $p->contains('[REDACTED:CPF]'));
    ExtrairFatosAgent::assertNotPrompted(fn (AgentPrompt $p) => $p->contains(FMS_CPF));
});

it('UC-JANA-L1-05 — o fato que o modelo copiou com documento é gravado redigido', function () {
    $tenant = $this->seededTenant();
    $conversa = fmsConversa($tenant->id);

    ExtrairFatosAgent::fake([['fatos' => [
        ['fato' => 'O responsável tem CPF ' . FMS_CPF, 'categoria' => 'cliente', 'relevancia' => 5],
    ]]]);

    (new ExtrairFatosDaConversaJob($conversa->id, $tenant->id, (int) $conversa->user_id))
        ->handle($this->memoria, app(SupersedeDetector::class));

    expect($this->gravados)->toHaveCount(1);
    expect($this->gravados[0]['business_id'])->toBe($tenant->id);
    expect($this->gravados[0]['fato'])->not->toContain(FMS_CPF);
    expect($this->gravados[0]['fato'])->toContain('[REDACTED:CPF]');
});

it('UC-JANA-L1-06 — conversa de outra empresa não vira fato (P2.3)', function () {
    $tenant = $this->seededTenant();
    $conversa = fmsConversa($tenant->id);

    ExtrairFatosAgent::fake([['fatos' => [
        ['fato' => 'Fato qualquer', 'categoria' => 'cliente', 'relevancia' => 5],
    ]]]);

    // Job enfileirado com o business_id errado (99, o adversário da ADR 0358).
    (new ExtrairFatosDaConversaJob($conversa->id, 99, (int) $conversa->user_id))
        ->handle($this->memoria, app(SupersedeDetector::class));

    ExtrairFatosAgent::assertNeverPrompted();
    expect($this->gravados)->toBe([]);
});

it('UC-JANA-L1-07 — a memória recuperada entra no prompt sem o CPF', function () {
    $tenant = $this->seededTenant();
    $conversa = fmsConversa($tenant->id);

    config(['copiloto.memoria.recall_enabled' => true]);
    $memoria = Mockery::mock(MemoriaContrato::class);
    $memoria->shouldReceive('buscar')->andReturn([
        new MemoriaPersistida(id: 7, businessId: $tenant->id, userId: (int) $conversa->user_id, fato: 'Responsável com CPF ' . FMS_CPF),
    ]);
    app()->instance(MemoriaContrato::class, $memoria);

    $driver = app(LaravelAiSdkDriver::class);
    $recall = (fn () => $this->recallMemoria($conversa, 'quem é o responsável?'))->call($driver);

    expect($recall['ids'])->toBe([7]);
    expect($recall['texto'])->not->toContain(FMS_CPF);
    expect($recall['texto'])->toContain('[REDACTED:CPF]');
});

it('UC-JANA-L1-08 — o nome da meta sai mascarado no snapshot', function () {
    $ctx = new ContextoNegocio(
        businessId: 98,
        businessName: 'Empresa Teste',
        faturamento90d: [],
        clientesAtivos: 1,
        modulosAtivos: [],
        metasAtivas: [['nome' => 'Meta do CPF ' . FMS_CPF, 'valor_alvo' => 10, 'realizado' => 1]],
        observacoes: null,
    );

    $driver = app(LaravelAiSdkDriver::class);
    $limpo = (fn () => $this->sanitizarContexto($ctx))->call($driver);

    expect($limpo->metasAtivas[0]['nome'])->not->toContain(FMS_CPF);
    expect($limpo->metasAtivas[0]['nome'])->toContain('[REDACTED:CPF]');
    // O resto da meta não muda.
    expect($limpo->metasAtivas[0]['valor_alvo'])->toBe(10);
});
