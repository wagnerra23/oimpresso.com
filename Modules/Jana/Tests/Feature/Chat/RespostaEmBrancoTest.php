<?php

declare(strict_types=1);

use App\Contracts\Ia\LimiteDeIa;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Responses\Data\ToolCall;
use Modules\Jana\Ai\Agents\ChatCopilotoAgent;
use Modules\Jana\Contracts\AiAdapter;
use Modules\Jana\Entities\Conversa;
use Modules\Jana\Entities\Mensagem;
use Modules\Jana\Http\Controllers\ChatController;
use Modules\Jana\Services\Ai\LaravelAiSdkDriver;
use Modules\Jana\Services\ChatTurnoService;
use Modules\Jana\Services\IaFora\MonitorDaIa;
use Modules\Jana\Support\RespostaQueFalhou;

/**
 * UC-IALIM-10 — a Jana nunca responde em branco, e resposta que falhou não gasta o limite.
 *
 * O driver é o de verdade; de mentira é só o que a IA devolve pela rede (HTTP 200 com o erro dentro do fluxo, ou
 * fim sem texto). Empresas fictícias 98 e 99 (ADR 0358). Roda no MySQL da lane da Jana.
 *
 * @covers-us US-COPI-072
 * @covers-us UC-IALIM-10 UC-IALIM-11
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Controller de teste: guarda os eventos em vez de escrever (o fluxo fecha todo buffer de saída). */
final class RebRecordingController extends ChatController
{
    /** @var list<array<string, mixed>> */
    public array $eventos = [];

    protected function enviarEvento(array $payload): void
    {
        $this->eventos[] = $payload;
    }
}

beforeEach(function () {
    if (config('database.default') === 'sqlite') {
        $this->markTestSkipped('Precisa do MySQL da lane da Jana.');
    }
    Cache::flush();
    config([
        'copiloto.dry_run' => false, 'copiloto.cache.enabled' => false, 'copiloto.chat_motor.enabled' => false, 'copiloto.chat_tools.enabled' => false,
        'copiloto.memoria.recall_enabled' => false, 'copiloto.memoria.write_enabled' => false, 'copiloto.clarify.enabled' => false,
        'copiloto.summarizer.enabled' => false, 'ai.default' => 'openai', 'ai.providers.openai.key' => 'chave-de-teste',
    ]);
    app()->instance(AiAdapter::class, app(LaravelAiSdkDriver::class));
    $this->seededTenant();
    $this->pessoa = User::where('business_id', 98)->firstOrFail();
    $id = (int) DB::table('jana_conversas')->insertGetId(['business_id' => 98, 'user_id' => $this->pessoa->id, 'titulo' => 'em branco', 'status' => 'ativa',
        'iniciada_em' => now(), 'created_at' => now(), 'updated_at' => now()]);
    $this->conversa = Conversa::withoutGlobalScopes()->findOrFail($id);
    $this->usoAntes = app(LimiteDeIa::class)->estado(98)['respostas'];
    $this->uso = fn (): int => app(LimiteDeIa::class)->estado(98)['respostas'] - $this->usoAntes;
});

/** @param  list<array<string, mixed>>  $eventos  o que a IA manda pela rede, com HTTP 200 */
function rebIaManda(array $eventos): void
{
    $corpo = implode('', array_map(fn (array $e): string => 'data: '.json_encode($e)."\n\n", $eventos));
    Http::fake(['*' => Http::response($corpo, 200, ['Content-Type' => 'text/event-stream'])]);
}

/** @return array{gravada: string, eventos: list<array<string, mixed>>} o turno inteiro, pela rota da tela */
function rebPerguntar(object $t): array
{
    app()->instance(ChatController::class, $controller = app(RebRecordingController::class));
    $r = $t->actingAs($t->pessoa)->withoutMiddleware()->post(route('jana.conversas.mensagens.stream', $t->conversa->id), ['content' => 'quanto vendi hoje?']);
    $r->assertOk();
    $nivel = ob_get_level();
    ob_start();
    try {
        $r->baseResponse->sendContent();
    } finally {
        while (ob_get_level() > $nivel) {
            ob_end_clean();
        }
        while (ob_get_level() < $nivel) {
            ob_start();
        }
    }

    return ['gravada' => (string) Mensagem::withoutGlobalScopes()->where('conversa_id', $t->conversa->id)->where('role', 'assistant')->latest('id')->value('content'),
        'eventos' => $controller->eventos];
}

const REB_COMECO = ['type' => 'response.created', 'response' => ['id' => 'r1', 'model' => 'modelo-de-teste']];

it('UC-IALIM-10 · a IA falha dentro do fluxo ou termina sem texto: a conversa mostra o aviso e o limite não anda', function (array $eventos) {
    rebIaManda($eventos);
    $r = rebPerguntar($this);

    expect(trim($r['gravada']))->toBe(MonitorDaIa::MENSAGEM_NA_CONVERSA)
        ->and(trim(implode('', array_column(array_filter($r['eventos'], fn (array $e): bool => $e['type'] === 'chunk'), 'content'))))->toBe(MonitorDaIa::MENSAGEM_NA_CONVERSA)
        ->and(app(AiAdapter::class)->ultimoResultadoStream()['status'])->toBe('error')
        ->and(($this->uso)())->toBe(0);
})->with([
    'erro no fluxo' => [[REB_COMECO, ['type' => 'error', 'error' => ['code' => 'insufficient_quota', 'message' => 'texto cru do provedor']]]],
    'erro sem começo' => [[['type' => 'error', 'error' => ['code' => 'server_error', 'message' => 'texto cru do provedor']]]],
    'parou no limite de tamanho' => [[REB_COMECO, ['type' => 'response.incomplete', 'response' => ['id' => 'r1', 'status' => 'incomplete']]]],
    'terminou sem texto' => [[REB_COMECO, ['type' => 'response.completed', 'response' => ['id' => 'r1', 'status' => 'completed', 'output' => [], 'usage' => ['input_tokens' => 9, 'output_tokens' => 0]]]]],
    'só quebra de linha' => [[REB_COMECO, ['type' => 'response.output_text.delta', 'delta' => "\n"], ['type' => 'response.completed', 'response' => ['id' => 'r1', 'status' => 'completed']]]],
    'não mandou nada' => [[]],
]);

it('UC-IALIM-10 · caiu no meio: fica o pedaço que chegou, com o aviso, e não conta', function () {
    rebIaManda([REB_COMECO, ['type' => 'response.output_text.delta', 'delta' => 'Você vendeu'], ['type' => 'error', 'error' => ['code' => 'server_error', 'message' => 'texto cru do provedor']]]);
    $r = rebPerguntar($this);

    expect($r['gravada'])->toBe("Você vendeu\n\n".MonitorDaIa::MENSAGEM_NA_CONVERSA)->not->toContain('texto cru')
        ->and(app(AiAdapter::class)->ultimoResultadoStream()['status'])->toBe('partial_error')
        ->and(($this->uso)())->toBe(0)
        ->and((int) DB::table('jana_mensagens')->where('conversa_id', $this->conversa->id)->where('role', 'assistant')->value('falhou'))->toBe(1);
});

it('UC-IALIM-10 · resposta boa segue igual e conta uma', function () {
    rebIaManda([REB_COMECO, ['type' => 'response.output_text.delta', 'delta' => 'Você vendeu 10.'], ['type' => 'response.completed', 'response' => ['id' => 'r1', 'status' => 'completed']]]);

    expect(rebPerguntar($this)['gravada'])->toBe('Você vendeu 10.')
        ->and(app(AiAdapter::class)->ultimoResultadoStream()['status'])->toBe('ok')
        ->and(($this->uso)())->toBe(1);
});

it('UC-IALIM-10 · sem texto, mas com o gráfico pronto: não manda tentar de novo', function () {
    Gate::before(fn () => true);
    ChatCopilotoAgent::fake([new ToolCall('1', 'CaixaNaConversaTool', ['dias' => 7]), '']);
    $r = rebPerguntar($this);

    expect(array_column($r['eventos'], 'type'))->toBe(['start', 'grafico', 'end'])
        ->and(app(AiAdapter::class)->ultimoResultadoStream()['status'])->toBe('ok');
});

it('UC-IALIM-10 · no aplicativo e no envio sem fluxo, resposta vazia também vira aviso e não conta', function () {
    ChatCopilotoAgent::fake(['']);
    expect(app(ChatTurnoService::class)->responder($this->conversa, 'quanto vendi hoje?')->content)->toBe(MonitorDaIa::MENSAGEM_NA_CONVERSA)
        ->and(($this->uso)())->toBe(0);

    ChatCopilotoAgent::fake(['Você vendeu 10.']);
    expect(app(ChatTurnoService::class)->responder($this->conversa, 'quanto vendi hoje?')->content)->toBe('Você vendeu 10.')
        ->and(($this->uso)())->toBe(1);
});

it('UC-IALIM-10 · [T0] a falha já gravada deixa de contar, sem apagar nada, e a empresa vizinha não muda', function () {
    $gravar = fn (string $texto) => DB::table('jana_mensagens')->insert(['conversa_id' => $this->conversa->id, 'role' => 'assistant', 'content' => $texto, 'created_at' => now(), 'falhou' => null]);
    $vizinha = app(LimiteDeIa::class)->estado(99)['respostas'];
    foreach (['', "\n\n".MonitorDaIa::MENSAGEM_NA_CONVERSA, ChatTurnoService::RESPOSTA_FALHA, RespostaQueFalhou::ERRO_NO_FLUXO, RespostaQueFalhou::SEM_CONEXAO,
        "\n\n".RespostaQueFalhou::erroNosso('coluna que não existe'), \Modules\Jana\Services\BriefDiarioChatTrigger::FORA_DO_AR] as $falha) {
        $gravar($falha);
    }
    expect(($this->uso)())->toBe(0);

    $gravar('Você tem 3 vendas com erro de imposto (veja na lista).');
    expect(($this->uso)())->toBe(1)
        ->and(DB::table('jana_mensagens')->where('conversa_id', $this->conversa->id)->count())->toBe(8)
        ->and(app(LimiteDeIa::class)->estado(99)['respostas'])->toBe($vizinha);
});

it('UC-IALIM-11 · o estado vem de quem respondeu, e não do texto: resposta boa conta, diga o que disser', function (string $fala) {
    rebIaManda([REB_COMECO, ['type' => 'response.output_text.delta', 'delta' => $fala], ['type' => 'response.completed', 'response' => ['id' => 'r1', 'status' => 'completed']]]);
    expect(rebPerguntar($this)['gravada'])->toBe($fala)->and(($this->uso)())->toBe(1);

    ChatCopilotoAgent::fake([$fala]);
    app(ChatTurnoService::class)->responder($this->conversa, 'e ontem?');
    expect(($this->uso)())->toBe(2);
})->with([
    'cita o aviso' => ['Você vendeu 10. '.MonitorDaIa::MENSAGEM_NA_CONVERSA],
    'cita o erro' => ['Você vendeu 10. '.RespostaQueFalhou::erroNosso('x')],
]);

it('UC-IALIM-11 · a falha é gravada com a resposta, inteira ou pela metade, e a resposta só com gráfico conta', function () {
    $falhou = fn (): array => DB::table('jana_mensagens')->where('conversa_id', $this->conversa->id)->where('role', 'assistant')->orderBy('id')->pluck('falhou')->map(fn ($f) => (int) $f)->all();
    ChatCopilotoAgent::fake(['']);
    app(ChatTurnoService::class)->responder($this->conversa, 'quanto vendi hoje?');
    expect($falhou())->toBe([1]);

    Gate::before(fn () => true);
    ChatCopilotoAgent::fake([new ToolCall('1', 'CaixaNaConversaTool', ['dias' => 7]), '']);
    rebPerguntar($this);
    expect($falhou())->toBe([1, 0])->and(($this->uso)())->toBe(1);
});
