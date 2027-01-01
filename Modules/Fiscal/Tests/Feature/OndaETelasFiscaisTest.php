<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Fiscal\Http\Controllers\AcoesController;
use Modules\Fiscal\Http\Controllers\DfeController;
use Modules\Fiscal\Http\Controllers\NfeCockpitController;
use Modules\NfeBrasil\Models\NfeDfeRecebido;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeEvento;
use Modules\NfeBrasil\Services\NfeCartaCorrecaoService;

uses(Tests\TestCase::class);

/**
 * Onda E (2026-12-14) — telas do Fiscal prontas para a gráfica, lado servidor.
 *
 *  - UC-FNFE-84 · o número da carta de correção vem do servidor (a 2ª carta da mesma nota passa).
 *  - UC-FNFE-85 · o chip "Rejeitadas" inclui a nota que nem chegou à SEFAZ (`erro_envio`), e
 *    "Processando" a que está `enviando`.
 *  - UC-FNFE-86 · `/fiscal/nfe?nota={id}` traz a linha da nota em `notaFoco`, só da empresa.
 *  - UC-FDFE-19 · `/fiscal/dfe?ordem=prazo` põe o prazo mais curto primeiro; `?nota=` só realça
 *    nota da empresa.
 *
 * Tenants fictícios 98 (o da sessão) e 99 (a vizinha), ADR 0358. Nunca biz=4 nem biz=1.
 * Nada aqui fala com a SEFAZ: a carta de correção usa um serviço de teste que só registra a chamada.
 */
const OE4_TAG = 'OE4FISCAL';
const OE4_BIZ = 98;
const OE4_VIZINHA = 99;

function oe4ExigeBanco(\Tests\TestCase $t, string ...$tabelas): void
{
    if (DB::connection()->getDriverName() === 'sqlite') {
        $t->markTestSkipped('SQLite-incompatível: tabelas do NfeBrasil exigem o schema MySQL (ADR 0101)');
    }
    foreach ($tabelas as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $t->markTestSkipped("{$tabela} ausente — rode as migrations do NfeBrasil");
        }
    }
}

/** Usuário comum do 98 (sem superadmin): o escopo filtra só pela empresa da sessão. */
function oe4Usuario(bool $podeAcoes = false): void
{
    $u = $podeAcoes
        ? new class extends \App\User
        {
            public function can($abilities, $arguments = []): bool
            {
                return $abilities === 'fiscal.nfe.acoes';
            }
        }
        : new class extends \App\User
        {
            public function can($abilities, $arguments = []): bool
            {
                return false;
            }
        };
    \Illuminate\Support\Facades\Auth::setUser($u);
    session(['user.business_id' => OE4_BIZ, 'business.id' => OE4_BIZ]);
}

function oe4Nota(int $biz, int $numero, string $status): int
{
    // SUPERADMIN: plantar o fixture das duas empresas fora do escopo é o setup do teste de isolamento
    return (int) NfeEmissao::withoutGlobalScopes()->create([
        'business_id' => $biz, 'modelo' => '55', 'serie' => '947', 'numero' => $numero,
        'status' => $status, 'cstat' => $status === 'autorizada' ? 100 : null, 'valor_total' => 10.00,
        'emitido_em' => now()->addYears(5)->subMinutes($numero % 1000),
        'chave_44' => str_pad($numero . OE4_TAG, 44, '0', STR_PAD_RIGHT),
    ])->id;
}

function oe4Dfe(int $biz, string $sufixo, ?string $prazo, int $minutosAtras = 0, string $status = 'pendente'): NfeDfeRecebido
{
    // SUPERADMIN: fixture das duas empresas, idem
    return NfeDfeRecebido::withoutGlobalScopes()->create([
        'business_id' => $biz,
        'chave_44' => '4299' . str_pad('', 32, '0') . $sufixo,
        'nsu' => (int) $sufixo,
        'cnpj_emitente' => '12345678000199',
        'nome_emitente' => 'FORNECEDOR ' . OE4_TAG,
        'valor_total' => 100,
        'data_emissao' => now()->addYears(6)->subMinutes($minutosAtras),
        'status_manifestacao' => $status,
        'prazo_confirmacao_em' => $prazo,
    ]);
}

afterEach(function () {
    if (Schema::hasTable('nfe_emissoes')) {
        $ids = NfeEmissao::withoutGlobalScopes() // SUPERADMIN: limpeza do fixture das duas empresas
            ->where('chave_44', 'like', '%' . OE4_TAG . '%')->pluck('id');
        if (Schema::hasTable('nfe_eventos') && $ids->isNotEmpty()) {
            NfeEvento::withoutGlobalScopes()->whereIn('emissao_id', $ids)->delete(); // SUPERADMIN: idem
        }
        NfeEmissao::withoutGlobalScopes()->whereIn('id', $ids)->forceDelete(); // SUPERADMIN: idem
    }
    if (Schema::hasTable('nfe_dfe_recebidos')) {
        NfeDfeRecebido::withoutGlobalScopes() // SUPERADMIN: idem
            ->where('nome_emitente', 'FORNECEDOR ' . OE4_TAG)->delete();
    }
});

// ── UC-FNFE-85 ──────────────────────────────────────────────────────────────────────────────

it('UC-FNFE-85 · "Rejeitadas" inclui a nota com erro de envio; "Processando" a que está enviando; a vizinha fica fora', function () {
    oe4ExigeBanco($this, 'nfe_emissoes');
    oe4Usuario();

    $rejeitada = oe4Nota(OE4_BIZ, 9471001, 'rejeitada');
    $erroEnvio = oe4Nota(OE4_BIZ, 9471002, 'erro_envio');
    $enviando = oe4Nota(OE4_BIZ, 9471003, 'enviando');
    $autorizada = oe4Nota(OE4_BIZ, 9471004, 'autorizada');
    $vizinha = oe4Nota(OE4_VIZINHA, 9471005, 'erro_envio');

    $metodo = new ReflectionMethod(NfeCockpitController::class, 'buildRowsPayload');
    $metodo->setAccessible(true);
    $ids = function (string $status) use ($metodo): array {
        $payload = $metodo->invoke(new NfeCockpitController(), ['search' => '9471', 'status' => $status, 'tab' => 'todos', 'focus' => '']);
        $ids = array_map(fn ($r) => (int) $r['id'], $payload['data']);
        sort($ids);

        return $ids;
    };

    $esperadoRejeitadas = [$rejeitada, $erroEnvio];
    sort($esperadoRejeitadas);
    expect($ids('rejeitadas'))->toBe($esperadoRejeitadas)
        ->and($ids('processando'))->toBe([$enviando])
        ->and($ids('todas'))->not->toContain($vizinha)
        ->and($ids('todas'))->toContain($autorizada); // controle: a busca acha as minhas
});

it('UC-FNFE-159 · "Canceladas" e "Substituídas e inutilizadas" listam só as suas, e os contadores batem', function () {
    oe4ExigeBanco($this, 'nfe_emissoes');
    oe4Usuario();

    $contar = new ReflectionMethod(NfeCockpitController::class, 'computeCounts');
    $contar->setAccessible(true);
    $antes = $contar->invoke(new NfeCockpitController());
    $cancelada = oe4Nota(OE4_BIZ, 9472001, 'cancelada');
    $substituida = oe4Nota(OE4_BIZ, 9472002, 'inutilizada');
    oe4Nota(OE4_BIZ, 9472003, 'autorizada');
    oe4Nota(OE4_VIZINHA, 9472004, 'inutilizada');
    $depois = $contar->invoke(new NfeCockpitController());

    $listar = new ReflectionMethod(NfeCockpitController::class, 'buildRowsPayload');
    $listar->setAccessible(true);
    $ids = fn (string $status): array => array_map(fn ($r) => (int) $r['id'],
        $listar->invoke(new NfeCockpitController(), ['search' => '9472', 'status' => $status, 'tab' => 'todos', 'focus' => ''])['data']);

    expect($ids('canceladas'))->toBe([$cancelada])
        ->and($ids('inutilizadas'))->toBe([$substituida])
        ->and($depois['canceladas'] - $antes['canceladas'])->toBe(1)
        ->and($depois['inutilizadas'] - $antes['inutilizadas'])->toBe(1);
});

// ── UC-FNFE-86 ──────────────────────────────────────────────────────────────────────────────

it('UC-FNFE-86 · ?nota= devolve a linha da nota da empresa; o id da vizinha volta null', function () {
    oe4ExigeBanco($this, 'nfe_emissoes');
    oe4Usuario();

    $minha = oe4Nota(OE4_BIZ, 9472001, 'erro_envio');
    $vizinha = oe4Nota(OE4_VIZINHA, 9472002, 'erro_envio');

    $foco = fn (int $id) => (fn () => $this->notaFoco($id))->call(new NfeCockpitController());

    expect($foco($minha))->toBeArray()
        ->and($foco($minha)['id'])->toBe($minha)
        ->and($foco($minha)['status'])->toBe('erro_envio')
        ->and($foco($vizinha))->toBeNull()
        ->and($foco(0))->toBeNull();
});

it('UC-FNFE-86 · a tela /fiscal/nfe?nota= responde 200 e entrega notaFoco para quem tem fiscal.nfe.view', function () {
    oe4ExigeBanco($this, 'nfe_emissoes');
    $tenant = $this->seededTenant();
    $biz = (int) $tenant->id;
    $minha = oe4Nota($biz, 9473001, 'rejeitada');

    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.nfe.view'], $tenant));
    session(['business.id' => $biz, 'user.business_id' => $biz]);

    $daVizinha = oe4Nota((int) $this->seededSupportClientTenant()->id, 9473002, 'rejeitada');

    $this->get('/fiscal/nfe?status=rejeitadas&nota=' . $minha)
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Fiscal/Nfe')->where('notaFoco.id', $minha));

    // a nota da vizinha não abre, nem com o id certo na URL
    $this->get('/fiscal/nfe?status=rejeitadas&nota=' . $daVizinha)
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Fiscal/Nfe')->where('notaFoco', null));

    // controle: sem a permissão da tela, a mesma URL recusa
    $this->actingAs($this->usuarioComPermissoes(['fiscal.access'], $tenant));
    $this->get('/fiscal/nfe?nota=' . $minha)->assertStatus(403);
});

// ── UC-FNFE-84 ──────────────────────────────────────────────────────────────────────────────

function oe4Cce(int $biz, int $emissaoId, int $seq, string $status): void
{
    NfeEvento::withoutGlobalScopes()->create([ // SUPERADMIN: fixture
        'business_id' => $biz, 'emissao_id' => $emissaoId, 'tipo' => '110110',
        'justificativa' => 'Correção de teste da onda E', 'status' => $status,
        'cstat_evento' => $status === 'autorizado' ? '135' : null,
        'payload_json' => ['n_seq_evento' => $seq],
    ]);
}

it('UC-FNFE-84 · a próxima carta de correção é a maior autorizada + 1; rejeitada e vizinha não contam', function () {
    oe4ExigeBanco($this, 'nfe_emissoes', 'nfe_eventos');

    $minha = oe4Nota(OE4_BIZ, 9474001, 'autorizada');
    $servico = app(NfeCartaCorrecaoService::class);

    expect($servico->proximaSequencia(OE4_BIZ, $minha))->toBe(1);

    oe4Cce(OE4_BIZ, $minha, 1, 'autorizado');
    oe4Cce(OE4_BIZ, $minha, 2, 'rejeitado');      // a SEFAZ não registrou: o 2 pode ser usado
    oe4Cce(OE4_VIZINHA, $minha, 7, 'autorizado'); // outra empresa com o mesmo id não interfere

    expect($servico->proximaSequencia(OE4_BIZ, $minha))->toBe(2);
});

it('UC-FNFE-84 · a tela manda 1 de novo, mas o serviço recebe o número certo; passou de 20, nem chama', function () {
    oe4ExigeBanco($this, 'nfe_emissoes', 'nfe_eventos');
    oe4Usuario(podeAcoes: true);
    $minha = oe4Nota(OE4_BIZ, 9475001, 'autorizada');
    oe4Cce(OE4_BIZ, $minha, 1, 'autorizado');

    $log = new ArrayObject();
    $servico = new class($log) extends NfeCartaCorrecaoService
    {
        public function __construct(private ArrayObject $log) {}

        public function aplicar(int $businessId, int $nfeEmissaoId, string $textoCorrecao, int $nSeqEvento): NfeEvento
        {
            $this->log[] = $nSeqEvento;
            $e = new NfeEvento();
            $e->forceFill(['id' => 1, 'cstat_evento' => '135']);

            return $e;
        }
    };
    $corpo = ['texto_correcao' => 'Onde se lê Rua A 123, leia-se Rua A 1234', 'n_seq_evento' => 1];

    (new AcoesController())->cartaCorrecao(Request::create('/x', 'POST', $corpo), $servico, $minha);
    expect($log->getArrayCopy())->toBe([2])
        ->and((string) session('success'))->toContain('Carta de correção nº 2');

    // com 20 cartas autorizadas, a 21ª nem chega ao serviço
    for ($i = 2; $i <= 20; $i++) {
        oe4Cce(OE4_BIZ, $minha, $i, 'autorizado');
    }
    $log->exchangeArray([]);
    (new AcoesController())->cartaCorrecao(Request::create('/x', 'POST', $corpo), $servico, $minha);
    expect($log->getArrayCopy())->toBe([])
        ->and((string) session('error'))->toContain('limite');
});

// ── UC-FDFE-19 ──────────────────────────────────────────────────────────────────────────────

it('UC-FDFE-19 · ordem=prazo põe o prazo mais curto primeiro (vencida no topo, sem prazo no fim)', function () {
    oe4ExigeBanco($this, 'nfe_dfe_recebidos');
    oe4Usuario();

    // a mais recente é a de prazo mais longe: a ordem padrão (recentes) fica diferente da do prazo
    $semPrazo = oe4Dfe(OE4_BIZ, '47190001', null, 40);
    $longe = oe4Dfe(OE4_BIZ, '47190002', now()->addDays(40)->toDateString(), 0);
    $vencida = oe4Dfe(OE4_BIZ, '47190003', now()->subDays(2)->toDateString(), 30);
    $perto = oe4Dfe(OE4_BIZ, '47190004', now()->addDays(3)->toDateString(), 20);
    $vizinha = oe4Dfe(OE4_VIZINHA, '47190005', now()->subDays(9)->toDateString(), 10);

    $ordem = function (string $ordem): array {
        $payload = (fn () => $this->buildRowsPayload(['status' => 'pendentes', 'search' => '471900', 'ordem' => $ordem]))
            ->call(new DfeController());

        return array_map(fn (array $r) => (int) $r['id'], $payload['data']);
    };

    expect($ordem('prazo'))->toBe([$vencida->id, $perto->id, $longe->id, $semPrazo->id])
        ->and($ordem('prazo'))->not->toContain($vizinha->id)
        // controle: a ordem padrão (mais recentes) é outra
        ->and($ordem('recentes'))->toBe([$longe->id, $perto->id, $vencida->id, $semPrazo->id]);
});

it('UC-FDFE-19 · ?nota= realça só nota da empresa; id da vizinha volta null', function () {
    oe4ExigeBanco($this, 'nfe_dfe_recebidos');
    oe4Usuario();

    $minha = oe4Dfe(OE4_BIZ, '47191001', now()->addDays(5)->toDateString());
    $vizinha = oe4Dfe(OE4_VIZINHA, '47191002', now()->addDays(5)->toDateString());

    $foco = fn (int $id) => (fn () => $this->notaFoco($id))->call(new DfeController());

    expect($foco($minha->id))->toBe($minha->id)
        ->and($foco($vizinha->id))->toBeNull()
        ->and($foco(0))->toBeNull();
});
