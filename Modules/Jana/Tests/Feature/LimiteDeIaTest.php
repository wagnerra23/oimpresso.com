<?php

declare(strict_types=1);

use App\Contracts\Ia\LimiteDeIa;
use App\Exceptions\LimiteDeIaAtingido;
use App\Support\Plataforma\PlanoDaJana;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Attributes\Model as ModeloDeIa;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Promptable;
use Modules\Jana\Contracts\AiAdapter;
use Modules\Jana\Entities\Conversa;
use Modules\Jana\Services\ChatTurnoService;
use Modules\Jana\Services\LimiteDeIa\LimiteDeIaDaJana;

/**
 * O limite de IA da empresa: uma conta só para a conversa da Jana e para as funções dos ramos.
 *
 * @covers-us US-COPI-072
 * @covers-us US-COPI-075
 * @covers-us UC-IALIM-01 UC-IALIM-02 UC-IALIM-03 UC-IALIM-04 UC-IALIM-05 UC-IALIM-06
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

const LIA_EMPRESA = 98;
const LIA_VIZINHA = 99;

/** Agente de uma função nova, como os dos ramos: empresa no construtor (ADR 0141). */
#[ModeloDeIa('gpt-4o-mini')]
class LiaAgente implements Agent
{
    use Promptable;

    public function __construct(public readonly ?int $businessId) {}

    public function instructions(): string
    {
        return 'Teste.';
    }
}

beforeEach(function () {
    Carbon::setTestNow('2027-01-15 10:00:00');
    Cache::flush();
    config(['copiloto.pro_franquia.respostas' => 3, 'copiloto.limite_ia' => [
        'respostas_sem_pro' => null, 'gasto_maximo_brl' => null, 'para_conversa_desde' => '2027-01-01',
    ]]);
    foreach ([LIA_EMPRESA, LIA_VIZINHA] as $biz) {
        DB::table('ai_usage_log')->where('business_id', $biz)->delete();
        DB::table('jana_mensagens')->whereIn('conversa_id', DB::table('jana_conversas')->where('business_id', $biz)->pluck('id'))->delete();
    }
    liaPro([LIA_EMPRESA, LIA_VIZINHA]);
});

afterEach(fn () => Carbon::setTestNow());

/** @param  list<int>  $empresas  as que têm o Jana Pro */
function liaPro(array $empresas): void
{
    app()->instance(PlanoDaJana::class, new class($empresas) extends PlanoDaJana
    {
        public function __construct(private array $empresas) {}

        public function ehPro(int $businessId): bool
        {
            return in_array($businessId, $this->empresas, true);
        }
    });
}

function liaConversa(int $empresa): Conversa
{
    $id = (int) DB::table('jana_conversas')->insertGetId([
        'business_id' => $empresa, 'user_id' => (int) DB::table('users')->where('business_id', $empresa)->value('id'),
        'titulo' => 'limite', 'status' => 'ativa', 'iniciada_em' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    return Conversa::withoutGlobalScopes()->findOrFail($id);
}

function liaResposta(Conversa $c, string $de = 'assistant', ?Carbon $em = null): void
{
    DB::table('jana_mensagens')->insert(['conversa_id' => $c->id, 'role' => $de, 'content' => 'x', 'created_at' => $em ?? now()]);
}

function liaLimite(): LimiteDeIa
{
    return app(LimiteDeIa::class);
}

it('UC-IALIM-01 · [T0] a conta junta a conversa da Jana e as outras funções, por empresa e por mês', function () {
    $c = liaConversa(LIA_EMPRESA);
    liaResposta($c);
    liaResposta($c, 'user');                                            // fala da pessoa: não conta
    liaResposta($c, 'assistant', Carbon::parse('2026-12-31 23:59:00')); // mês passado: não conta
    liaResposta(liaConversa(LIA_VIZINHA));

    expect(liaLimite()->usar(LIA_EMPRESA, 'oficina.laudo', fn () => 'laudo pronto', 7))->toBe('laudo pronto');
    $linha = DB::table('ai_usage_log')->where('business_id', LIA_EMPRESA)->first();
    expect([$linha->feature, $linha->operation, (int) $linha->user_id])->toBe(['oficina.laudo', 'uso', 7]);

    expect(liaLimite()->estado(LIA_EMPRESA))->toBe([
        'respostas' => 2, 'franquia' => 3, 'parada' => false, 'conversa_parada' => false, 'volta_em' => '2027-02-01',
    ])->and(liaLimite()->estado(LIA_VIZINHA)['respostas'])->toBe(1);
});

it('UC-IALIM-02 · [T0] no limite a função nova não chama a IA e diz por quê; a empresa vizinha segue', function () {
    $chamadas = 0;
    $chama = function () use (&$chamadas) {
        return ++$chamadas;
    };
    foreach ([1, 2, 3] as $vez) {
        expect(liaLimite()->usar(LIA_EMPRESA, 'grafica.preco', $chama))->toBe($vez);
    }
    $erro = null;
    try {
        liaLimite()->usar(LIA_EMPRESA, 'grafica.preco', $chama);
    } catch (LimiteDeIaAtingido $e) {
        $erro = $e;
    }
    expect($chamadas)->toBe(3)
        ->and($erro?->getMessage())->toBe('A sua empresa chegou no limite de IA deste mês. A IA volta em 01/02; o resto do sistema funciona normalmente.')
        ->and(liaLimite()->usar(LIA_VIZINHA, 'grafica.preco', $chama))->toBe(4);

    // Sem ninguém capturar, vira resposta: 429 com a mensagem para quem pede JSON.
    $pedido = Request::create('/x');
    $pedido->headers->set('Accept', 'application/json');
    $json = $erro->render($pedido);
    expect($json->getStatusCode())->toBe(429)->and($json->getData(true)['message'])->toBe($erro->getMessage());

    // Virou o mês: volta a valer.
    Carbon::setTestNow('2027-02-01 00:01:00');
    expect(liaLimite()->usar(LIA_EMPRESA, 'grafica.preco', $chama))->toBe(5);
});

it('UC-IALIM-02 · chamada que falha não gasta o limite', function () {
    expect(fn () => liaLimite()->usar(LIA_EMPRESA, 'roupa.descricao', fn () => throw new RuntimeException('IA fora')))->toThrow(RuntimeException::class);
    expect(liaLimite()->estado(LIA_EMPRESA)['respostas'])->toBe(0);
});

it('UC-IALIM-03 · empresa sem limite definido não roda função nova com IA, e a conversa segue como antes', function () {
    liaPro([]);
    expect(liaLimite()->estado(LIA_EMPRESA))->toMatchArray(['franquia' => null, 'parada' => true, 'conversa_parada' => false]);
    expect(fn () => liaLimite()->usar(LIA_EMPRESA, 'oficina.laudo', fn () => 'não'))
        ->toThrow(LimiteDeIaAtingido::class, 'Esta função usa IA e a sua empresa ainda não tem limite de IA definido.');

    // Definido o limite de quem não tem o Pro, passa a valer.
    config(['copiloto.limite_ia.respostas_sem_pro' => 1]);
    expect(liaLimite()->usar(LIA_EMPRESA, 'oficina.laudo', fn () => 'sim'))->toBe('sim')
        ->and(liaLimite()->estado(LIA_EMPRESA)['parada'])->toBeTrue();
});

it('UC-IALIM-03 · com os valores publicados, quem não tem o Pro roda até 100 respostas no mês e para; a vizinha segue', function () {
    config(['copiloto.limite_ia' => (require base_path('Modules/Jana/Config/config.php'))['limite_ia']]);
    liaPro([]);
    $usos = array_fill(0, 99, ['business_id' => LIA_EMPRESA, 'feature' => 'oficina.laudo', 'provider' => 'openai', 'model' => '', 'operation' => 'uso',
        'cost_usd' => 0, 'status' => 'ok', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('ai_usage_log')->insert($usos);
    expect(liaLimite()->estado(LIA_EMPRESA))->toMatchArray(['respostas' => 99, 'franquia' => 100, 'parada' => false]);

    expect(liaLimite()->usar(LIA_EMPRESA, 'oficina.laudo', fn () => 'sim'))->toBe('sim');
    expect(fn () => liaLimite()->usar(LIA_EMPRESA, 'oficina.laudo', fn () => 'não'))->toThrow(LimiteDeIaAtingido::class, 'chegou no limite de IA deste mês');
    expect(liaLimite()->estado(LIA_VIZINHA)['parada'])->toBeFalse()
        ->and(config('copiloto.limite_ia.gasto_maximo_brl'))->toBeGreaterThan(0);
});

it('UC-IALIM-04 · no limite a conversa da Jana avisa e não grava o turno; antes da data marcada, segue respondendo', function () {
    $c = liaConversa(LIA_EMPRESA);
    foreach ([1, 2, 3] as $_) {
        liaResposta($c);
    }
    $ia = Mockery::mock(AiAdapter::class);
    $ia->shouldReceive('responderChat')->once()->andReturn('resposta');
    $ia->shouldReceive('ultimoUsoTokens')->andReturn(['tokens_in' => 1, 'tokens_out' => 1]);
    app()->instance(AiAdapter::class, $ia);
    $falas = fn () => DB::table('jana_mensagens')->where('conversa_id', $c->id)->count();

    $aviso = app(ChatTurnoService::class)->responder($c, 'Quanto vendi?');
    expect($aviso->exists)->toBeFalse()->and($aviso->content)->toContain('chegou no limite de IA deste mês')->and($falas())->toBe(3);

    config(['copiloto.limite_ia.para_conversa_desde' => '2027-02-01']);
    expect(liaLimite()->estado(LIA_EMPRESA))->toMatchArray(['parada' => true, 'conversa_parada' => false]);
    expect(app(ChatTurnoService::class)->responder($c, 'Quanto vendi?')->content)->toBe('resposta')->and($falas())->toBe(5);
});

it('UC-IALIM-05 · toda chamada do SDK grava o gasto da empresa sem contar uso, e no limite nem sai', function () {
    LiaAgente::fake(['um', 'dois', 'três']);
    expect((string) (new LiaAgente(LIA_EMPRESA))->prompt('oi'))->toBe('um');
    $linha = DB::table('ai_usage_log')->where('business_id', LIA_EMPRESA)->first();
    expect([$linha->feature, $linha->operation])->toBe(['agente.LiaAgente', 'llm'])
        ->and(liaLimite()->estado(LIA_EMPRESA)['respostas'])->toBe(0);

    foreach ([1, 2, 3] as $_) {
        liaLimite()->usar(LIA_EMPRESA, 'roupa.descricao', fn () => 'ok');
    }
    expect(fn () => (new LiaAgente(LIA_EMPRESA))->prompt('oi'))->toThrow(LimiteDeIaAtingido::class);
    expect((string) (new LiaAgente(LIA_VIZINHA))->prompt('oi'))->toBe('dois')
        // Rotina da plataforma, sem empresa: passa e não grava.
        ->and((string) (new LiaAgente(null))->prompt('oi'))->toBe('três');
});

it('UC-IALIM-06 · o teto de gasto para a IA mesmo com resposta sobrando; sem teto, só as respostas contam', function () {
    config(['copiloto.ai.cambio_brl_usd' => 5.0, 'copiloto.ai.pricing' => ['gpt-4o' => ['input' => 0.0025, 'output' => 0.01], 'gpt-4o-mini' => ['input' => 0.0, 'output' => 0.0]]]);
    $jana = app(LimiteDeIaDaJana::class);
    // 1 milhão de entrada e 100 mil de saída: 2,50 + 1,00 = US$ 3,50 = 17,50 reais. O nome com data usa o preço da família.
    $jana->registrar(LIA_EMPRESA, 'oficina.laudo', LimiteDeIaDaJana::CHAMADA_INTERNA, 'openai', 'gpt-4o-2024-08-06', 1_000_000, 100_000);
    expect($jana->gastoNoMes(LIA_EMPRESA))->toBe(17.5)->and($jana->gastoNoMes(LIA_VIZINHA))->toBe(0.0)
        ->and($jana->estado(LIA_EMPRESA)['parada'])->toBeFalse();

    config(['copiloto.limite_ia.gasto_maximo_brl' => 17.5]);
    expect($jana->estado(LIA_EMPRESA))->toMatchArray(['respostas' => 0, 'parada' => true])
        ->and($jana->estado(LIA_VIZINHA)['parada'])->toBeFalse();
});

it('UC-IALIM-09 · o agente que não diz a empresa conta o gasto para quem o usou, e o teto em reais vale para ele', function () {
    LiaAgente::fake(['um', 'dois', 'três']);
    $gasto = fn (int $biz) => DB::table('ai_usage_log')->where('business_id', $biz)->where('operation', 'llm')->count();
    expect((string) liaLimite()->usar(LIA_EMPRESA, 'comvis.medida', fn () => (new LiaAgente(null))->prompt('oi')))->toBe('um')
        ->and($gasto(LIA_EMPRESA))->toBe(1)->and($gasto(LIA_VIZINHA))->toBe(0)
        ->and(liaLimite()->estado(LIA_EMPRESA)['respostas'])->toBe(1); // um uso, e não dois
    // Falhou no meio: a empresa não fica presa para a próxima chamada da plataforma.
    rescue(fn () => liaLimite()->usar(LIA_EMPRESA, 'comvis.medida', fn () => throw new RuntimeException('caiu')), report: false);
    (new LiaAgente(null))->prompt('oi');
    expect($gasto(LIA_EMPRESA))->toBe(1)->and(LimiteDeIaDaJana::empresaEmUso())->toBeNull();
});

it('UC-IALIM-12 · [T0] duas chamadas na última unidade: uma passa, e a vaga volta se a IA falhar', function () {
    $usar = fn (callable $ia, int $biz = LIA_EMPRESA) => liaLimite()->usar($biz, 'grafica.preco', $ia);
    foreach ([1, 2] as $_) {
        $usar(fn () => 'ok');
    }

    // A segunda chega enquanto a primeira ainda espera a IA. Em outro processo não há vaga própria: zera o que é deste.
    $doOutroProcesso = function () use ($usar) {
        $minhas = new ReflectionProperty(LimiteDeIaDaJana::class, 'minhasReservas');
        $antes = $minhas->getValue();
        $minhas->setValue(null, []);
        try {
            return $usar(fn () => 'não devia');
        } finally {
            $minhas->setValue(null, $antes);
        }
    };
    $segunda = null;
    $vizinha = null;
    expect($usar(function () use ($doOutroProcesso, $usar, &$segunda, &$vizinha) {
        try {
            $doOutroProcesso();
        } catch (LimiteDeIaAtingido $e) {
            $segunda = $e;
        }
        $vizinha = $usar(fn () => 'segue', LIA_VIZINHA);

        return 'passou';
    }))->toBe('passou')
        ->and($segunda)->toBeInstanceOf(LimiteDeIaAtingido::class)
        ->and($vizinha)->toBe('segue')
        ->and(liaLimite()->estado(LIA_EMPRESA)['respostas'])->toBe(3)
        ->and(DB::table('ai_usage_log')->where('status', 'reserva')->count())->toBe(0);
});

it('UC-IALIM-12 · na última unidade, a IA chamada por dentro do uso não é barrada pela própria vaga', function () {
    LiaAgente::fake(['sim']);
    foreach ([1, 2] as $_) {
        liaLimite()->usar(LIA_EMPRESA, 'grafica.preco', fn () => 'ok');
    }
    expect((string) liaLimite()->usar(LIA_EMPRESA, 'grafica.preco', fn () => (new LiaAgente(LIA_EMPRESA))->prompt('oi')))->toBe('sim');
});

it('UC-IALIM-12 · a conversa guarda a vaga enquanto responde, conta uma resposta só, e vaga esquecida expira', function () {
    $c = liaConversa(LIA_EMPRESA);
    liaResposta($c);
    $vagas = null;
    $ia = Mockery::mock(AiAdapter::class);
    $ia->shouldReceive('responderChat')->once()->andReturnUsing(function () use (&$vagas) {
        $vagas = DB::table('ai_usage_log')->where('business_id', LIA_EMPRESA)->where('status', 'reserva')->count();

        return 'resposta';
    });
    $ia->shouldReceive('ultimoUsoTokens')->andReturn(['tokens_in' => 1, 'tokens_out' => 1]);
    app()->instance(AiAdapter::class, $ia);

    app(ChatTurnoService::class)->responder($c, 'Quanto vendi?');
    expect($vagas)->toBe(1)->and(liaLimite()->estado(LIA_EMPRESA)['respostas'])->toBe(2);

    // Processo derrubado no meio: a vaga dele vale 10 minutos.
    app(App\Support\Plataforma\RegistroDeUsoDeIa::class)->reservar(LIA_EMPRESA, 'grafica.preco', 'uso', null);
    expect(liaLimite()->estado(LIA_EMPRESA)['parada'])->toBeTrue();
    Carbon::setTestNow(now()->addMinutes(11));
    expect(liaLimite()->estado(LIA_EMPRESA)['parada'])->toBeFalse();
});
