<?php

declare(strict_types=1);

// @covers-uc UC-JUNICA-63 — o gráfico que a ferramenta devolveu vai num evento `grafico` próprio, antes do fim.

use App\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Contracts\AiAdapter;
use Modules\Jana\Entities\Conversa;
use Modules\Jana\Http\Controllers\ChatController;
use Modules\Jana\Support\ContextoNegocio;

uses(Tests\TestCase::class);

/** Dublê do contrato: responde dois pedaços e devolve o resultado do turno que o teste pedir. */
final class GraficoStreamAdapterFake implements AiAdapter
{
    /** @param array<string, mixed> $outcome */
    public function __construct(private readonly array $outcome) {}

    public function gerarBriefing(ContextoNegocio $ctx): string { return ''; }

    public function sugerirMetas(ContextoNegocio $ctx, string $prompt): array { return []; }

    public function responderChat(Conversa $conv, string $mensagem): string { return 'O caixa está no previsto.'; }

    public function responderChatStream(Conversa $conv, string $mensagem): Generator
    {
        yield 'O caixa está ';
        yield 'no previsto.';
    }

    public function ultimoResultadoStream(): array { return $this->outcome; }

    public function ultimoUsoTokens(): array { return ['tokens_in' => 1, 'tokens_out' => 1]; }
}

/** Controller de teste: guarda os eventos em vez de escrever (o stream fecha todo buffer de saída). */
final class GraficoStreamRecordingController extends ChatController
{
    /** @var list<array<string, mixed>> */
    public array $eventos = [];

    protected function enviarEvento(array $payload): void
    {
        $this->eventos[] = $payload;
    }
}

/**
 * Os eventos SSE do stream, na ordem. Um pedido por teste: a rota guarda o controller do primeiro.
 *
 * @return list<array<string, mixed>>
 */
function gnsEventos(object $test, array $outcome): array
{
    app()->instance(AiAdapter::class, new GraficoStreamAdapterFake($outcome + [
        'path' => 'llm', 'status' => 'ok', 'cache_hit' => false, 'recall_count' => 0, 'jobs_dispatched' => 0, 'error_class' => null,
    ]));
    app()->instance(ChatController::class, $controller = app(GraficoStreamRecordingController::class));
    $response = $test->actingAs(User::findOrFail(10))->withoutMiddleware()
        ->post(route('jana.conversas.mensagens.stream', 20), ['content' => 'mostra o saldo previsto']);
    $response->assertOk();

    $level = ob_get_level();
    ob_start();
    try {
        $response->baseResponse->sendContent();
    } finally {
        while (ob_get_level() > $level) {
            ob_end_clean();
        }
        while (ob_get_level() < $level) {
            ob_start();
        }
    }

    return $controller->eventos;
}

const GNS_TABELAS = [
    'users' => ['business_id', 'first_name', 'last_name', 'username', 'email', 'password', 'surname', 'language'],
    'jana_conversas' => ['business_id', 'user_id', 'titulo', 'status'],
    'jana_mensagens' => ['conversa_id', 'role', 'content', 'tokens_in', 'tokens_out'],
];

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('Cria tabelas sintéticas: só na lane SQLite.');
    }
    foreach (GNS_TABELAS as $tabela => $colunas) {
        Schema::dropIfExists($tabela);
        Schema::create($tabela, function (Blueprint $t) use ($tabela, $colunas) {
            $t->increments('id');
            foreach ($colunas as $c) {
                str_ends_with($c, '_id') || str_starts_with($c, 'tokens') ? $t->unsignedInteger($c)->nullable() : $t->text($c)->nullable();
            }
            $tabela === 'users' ? $t->rememberToken() : null;
            $tabela === 'users' ? $t->softDeletes() : null;
            $tabela === 'jana_conversas' ? $t->timestamp('iniciada_em')->nullable() : null;
            $t->timestamps();
        });
    }
    // Empresa fictícia 98 (ADR 0358).
    DB::table('users')->insert(['id' => 10, 'business_id' => 98, 'first_name' => 'Teste', 'username' => 'grafico98', 'password' => 'x', 'surname' => '', 'language' => 'pt']);
    DB::table('jana_conversas')->insert(['id' => 20, 'business_id' => 98, 'user_id' => 10, 'titulo' => 'caixa', 'status' => 'ativa']);
});

afterEach(function () {
    if (config('database.default') === 'sqlite') {
        array_map(fn (string $t) => Schema::dropIfExists($t), array_keys(GNS_TABELAS));
    }
});

it('UC-JUNICA-63: o gráfico do turno sai num evento próprio, depois do texto e antes do fim', function () {
    $grafico = ['titulo' => 'Saldo previsto, dia a dia', 'serie' => [['rotulo' => '14/12', 'valor' => 130.0], ['rotulo' => '17/12', 'valor' => 10.0]]];
    $tipos = fn (array $ev) => array_column($ev, 'type');
    $eventos = gnsEventos($this, ['graficos' => [$grafico]]);
    $doGrafico = array_values(array_filter($eventos, fn (array $e) => $e['type'] === 'grafico'));

    expect($doGrafico)->toHaveCount(1)
        ->and($doGrafico[0]['graficos'])->toBe([$grafico])
        ->and(array_search('grafico', $tipos($eventos), true))->toBeGreaterThan(array_search('chunk', $tipos($eventos), true))
        ->and(array_search('grafico', $tipos($eventos), true))->toBeLessThan(array_search('end', $tipos($eventos), true));
});

it('UC-JUNICA-63: turno sem gráfico não manda o evento', function (array $outcome) {
    $tipos = array_column(gnsEventos($this, $outcome), 'type');

    expect($tipos)->not->toContain('grafico')
        ->and($tipos)->toContain('end');
})->with([
    'sem a chave' => [[]],
    'lista vazia' => [['graficos' => []]],
]);
